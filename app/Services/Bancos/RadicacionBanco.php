<?php

namespace App\Services\Bancos;

use App\Enums\BankRequestFileKind;
use App\Enums\BankRequestStatus;
use App\Http\Requests\BankDocumentRules;
use App\Mail\Bancos\EstadoActualizado;
use App\Mail\Bancos\SolicitudRecibida;
use App\Models\BankRequest;
use App\Models\Dependencia;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class RadicacionBanco
{
    public function identificar(string $codigo): ?Dependencia
    {
        $codigo = $this->normalizarCodigo($codigo);

        if ($codigo === '') {
            return null;
        }

        return Dependencia::query()
            ->where('activo', true)
            ->where('codigo_radicacion', $codigo)
            ->first();
    }

    public function normalizarCodigo(string $codigo): string
    {
        return strtoupper(trim($codigo));
    }

    public function guardarCodigo(Dependencia $dependencia, ?string $codigo): void
    {
        $codigo = $this->normalizarCodigo($codigo ?? '');
        $codigo = $codigo === '' ? null : $codigo;

        if ($codigo !== null && preg_match('/^[A-Z0-9-]{4,20}$/', $codigo) !== 1) {
            throw ValidationException::withMessages([
                'codigo_radicacion' => 'El código debe tener entre 4 y 20 caracteres, y solo letras, números o guiones.',
            ]);
        }

        if ($codigo !== null && Dependencia::query()->where('codigo_radicacion', $codigo)->whereKeyNot($dependencia->id)->exists()) {
            throw ValidationException::withMessages([
                'codigo_radicacion' => 'Ese código ya está asignado a otra dependencia.',
            ]);
        }

        $dependencia->update(['codigo_radicacion' => $codigo]);
    }

    public function radicar(Dependencia $dependencia, string $subject, string $officialName, string $email, UploadedFile $formato, ?UploadedFile $anexo, ?string $procedureType = null, ?string $contractType = null, ?string $contractReference = null, ?UploadedFile $personas = null, ?string $budgetMode = null, array $documentos = []): BankRequest
    {
        $solicitud = $this->guardarEnvio(null, $dependencia, $subject, $officialName, $email, $formato, $anexo, $procedureType, $contractType, $contractReference, $personas, $budgetMode, $documentos);
        $this->enviar(fn () => Mail::to($solicitud->email)->send(new SolicitudRecibida($solicitud)));

        return $solicitud;
    }

    public function corregir(BankRequest $solicitud, UploadedFile $formato, ?UploadedFile $anexo, array $documentos = []): BankRequest
    {
        if ($solicitud->status !== BankRequestStatus::Devuelto) {
            throw ValidationException::withMessages([
                'numero_seguimiento' => 'Ese número no admite una corrección en este momento.',
            ]);
        }

        $dependencia = $solicitud->dependencia;
        if (! $dependencia instanceof Dependencia) {
            throw ValidationException::withMessages([
                'numero_seguimiento' => 'Ese número no admite una corrección en este momento.',
            ]);
        }

        $solicitud = $this->guardarEnvio($solicitud, $dependencia, $solicitud->subject, $solicitud->official_name, $solicitud->email, $formato, $anexo, budgetMode: $solicitud->budget_mode, documentos: $documentos);
        $this->enviar(fn () => Mail::to($solicitud->email)->send(new EstadoActualizado($solicitud, 'Recibimos la corrección y el expediente volvió a revisión.')));

        return $solicitud;
    }

    public function cambiarEstado(BankRequest $solicitud, BankRequestStatus $estado, User $revisor, ?string $observacion): BankRequest
    {
        $observacion = trim((string) $observacion);

        if ($estado === BankRequestStatus::Devuelto && mb_strlen($observacion) < 10) {
            throw ValidationException::withMessages([
                'observacion' => 'Escriba la observación que verá la secretaría, con al menos 10 caracteres.',
            ]);
        }

        $cambio = DB::transaction(function () use ($solicitud, $estado, $revisor, $observacion): bool {
            $bloqueada = BankRequest::query()->lockForUpdate()->findOrFail($solicitud->id);
            Gate::forUser($revisor)->authorize('update', $bloqueada);
            if ($bloqueada->status === $estado && $estado !== BankRequestStatus::Devuelto) {
                return false;
            }

            abort_unless($bloqueada->status->permiteDecisionInicial() && in_array($estado, [
                BankRequestStatus::EnProceso, BankRequestStatus::Devuelto, BankRequestStatus::Aceptado,
            ], true), 409, 'La solicitud ya avanzó a otra etapa.');

            $this->registrarEstado($bloqueada, $estado, $revisor, $observacion !== '' ? $observacion : null);

            return true;
        });

        $solicitud->refresh();
        if ($cambio) {
            $this->enviar(fn () => Mail::to($solicitud->email)->send(new EstadoActualizado($solicitud, $observacion !== '' ? $observacion : null)));
        }

        return $solicitud;
    }

    public function enviarAFirma(BankRequest $solicitud, User $revisor, UploadedFile $archivo): void
    {
        abort_unless($solicitud->status->permiteEnviarAFirma(), 409);
        $this->avanzarFirma($solicitud, $revisor, $solicitud->status, BankRequestStatus::EnFirma, $archivo, BankRequestFileKind::VistoBueno);
    }

    public function solicitarRevisionPublica(BankRequest $solicitud, BankRequestStatus $estado, string $motivo): void
    {
        DB::transaction(function () use ($solicitud, $estado, $motivo): void {
            $actual = BankRequest::query()->lockForUpdate()->findOrFail($solicitud->id);
            $permitido = match ($estado) {
                BankRequestStatus::AnulacionSolicitada => $actual->status->permiteSolicitarAnulacion(),
                BankRequestStatus::CorreccionSolicitada => $actual->status->permiteSolicitarCorreccion(),
                default => false,
            };
            abort_unless($permitido, 409, 'La solicitud ya avanzó a otra etapa.');
            $this->registrarEstado($actual, $estado, null, $motivo);
        });
    }

    public function iniciarCorreccion(BankRequest $solicitud, User $revisor): void
    {
        DB::transaction(function () use ($solicitud, $revisor): void {
            $actual = BankRequest::query()->lockForUpdate()->findOrFail($solicitud->id);
            Gate::forUser($revisor)->authorize('enviarAFirma', $actual);
            abort_unless($actual->status === BankRequestStatus::CorreccionSolicitada, 409);
            $this->registrarEstado($actual, BankRequestStatus::EnCorreccion, $revisor, null);
        });
    }

    public function devolverParaCorreccion(BankRequest $solicitud, User $gerente, string $motivo): void
    {
        Validator::make(['motivo' => trim($motivo)], ['motivo' => ['required', 'string', 'min:10', 'max:2000']])->validate();

        DB::transaction(function () use ($solicitud, $gerente, $motivo): void {
            $actual = BankRequest::query()->lockForUpdate()->findOrFail($solicitud->id);
            Gate::forUser($gerente)->authorize('gestionarFirma', $actual);
            abort_unless(in_array($actual->status, [BankRequestStatus::EnFirma, BankRequestStatus::Firmado], true), 409);
            $this->registrarEstado($actual, BankRequestStatus::CorreccionSolicitada, $gerente, $motivo);
        });
    }

    public function enviarCertificadoFirmado(BankRequest $solicitud, User $gerente, ?UploadedFile $archivo): void
    {
        $reemplazo = $solicitud->status === BankRequestStatus::Radicado;
        $desde = $archivo === null ? BankRequestStatus::Firmado : ($reemplazo ? BankRequestStatus::Radicado : BankRequestStatus::EnFirma);
        $this->avanzarFirma($solicitud, $gerente, $desde, BankRequestStatus::Radicado, $archivo, BankRequestFileKind::Firmado);
        $solicitud->refresh();
        $this->enviar(fn () => Mail::to($solicitud->email)->send(new EstadoActualizado(
            $solicitud,
            $reemplazo
                ? 'Se actualizó su certificado firmado. Adjuntamos el nuevo PDF; también está disponible en la consulta de solicitudes.'
                : 'Adjuntamos su certificado firmado. También está disponible en la consulta de solicitudes.',
        )));
    }

    private function avanzarFirma(
        BankRequest $solicitud,
        User $actor,
        BankRequestStatus $desde,
        BankRequestStatus $hasta,
        ?UploadedFile $archivo = null,
        ?BankRequestFileKind $kind = null,
    ): void {
        $ruta = null;

        try {
            DB::transaction(function () use ($solicitud, $actor, $desde, $hasta, $archivo, $kind, &$ruta): void {
                $bloqueada = BankRequest::query()->lockForUpdate()->findOrFail($solicitud->id);
                Gate::forUser($actor)->authorize($hasta === BankRequestStatus::EnFirma ? 'enviarAFirma' : 'gestionarFirma', $bloqueada);
                abort_unless($bloqueada->status === $desde, 409, 'La solicitud ya avanzó a otra etapa.');

                if ($hasta === BankRequestStatus::Radicado) {
                    $requerido = $desde === BankRequestStatus::EnFirma ? BankRequestFileKind::VistoBueno : BankRequestFileKind::Firmado;
                    $previo = $bloqueada->archivoActual($requerido);
                    abort_unless($previo && Storage::disk('local')->exists($previo->file_path), 409, 'No está disponible el documento de la etapa anterior.');
                }

                if ($archivo && $kind) {
                    Validator::make(['archivo' => $archivo], ['archivo' => $kind === BankRequestFileKind::Firmado
                        ? BankDocumentRules::firmado()
                        : BankDocumentRules::archivo(true),
                    ])->validate();
                    $ruta = $archivo->store('bank-requests', 'local');
                    abort_unless(is_string($ruta), 503, 'No fue posible guardar el documento.');
                    $bloqueada->files()->create([
                        'version' => ((int) $bloqueada->files()->where('kind', $kind)->max('version')) + 1,
                        'kind' => $kind,
                        'file_path' => $ruta,
                        'original_filename' => $archivo->getClientOriginalName(),
                        'file_mime_type' => $archivo->getMimeType(),
                        'file_size' => $archivo->getSize(),
                    ]);
                }

                $this->registrarEstado($bloqueada, $hasta, $actor, match ($hasta) {
                    BankRequestStatus::EnFirma => 'El documento fue enviado a gerencia con visto bueno.',
                    BankRequestStatus::Radicado => $desde === BankRequestStatus::Radicado
                        ? 'Gerencia reemplazó el certificado firmado y lo reenvió al solicitante. Se conservó la versión anterior.'
                        : 'Gerencia radicó el certificado y habilitó su descarga.',
                });
            });
        } catch (Throwable $exception) {
            if (is_string($ruta)) {
                Storage::disk('local')->delete($ruta);
            }

            throw $exception;
        }
    }

    private function registrarEstado(BankRequest $solicitud, BankRequestStatus $estado, ?User $actor, ?string $observacion): void
    {
        $anterior = $solicitud->status;
        $solicitud->update(['status' => $estado]);
        $solicitud->events()->create([
            'user_id' => $actor?->id,
            'from_status' => $anterior,
            'to_status' => $estado,
            'observation' => $observacion,
        ]);
    }

    private function guardarEnvio(?BankRequest $existente, Dependencia $dependencia, string $subject, string $officialName, string $email, UploadedFile $formato, ?UploadedFile $anexo, ?string $procedureType = null, ?string $contractType = null, ?string $contractReference = null, ?UploadedFile $personas = null, ?string $budgetMode = null, array $documentos = []): BankRequest
    {
        $rutas = [];

        try {
            return DB::transaction(function () use ($existente, $dependencia, $subject, $officialName, $email, $formato, $anexo, $procedureType, $contractType, $contractReference, $personas, $budgetMode, $documentos, &$rutas): BankRequest {
                if (! $existente instanceof BankRequest) {
                    app(HorarioRecepcionBanco::class)->exigirAbierto();
                }
                $version = $existente instanceof BankRequest
                    ? ((int) $existente->files()->max('version')) + 1
                    : 1;
                $rutaFormato = $formato->store('bank-requests', 'local');
                abort_unless(is_string($rutaFormato), 503, 'No fue posible guardar el archivo. Intente nuevamente.');
                $rutas[] = $rutaFormato;

                if ($existente instanceof BankRequest) {
                    $solicitud = BankRequest::query()->lockForUpdate()->findOrFail($existente->id);
                    if ($solicitud->status !== BankRequestStatus::Devuelto) {
                        throw ValidationException::withMessages([
                            'numero_seguimiento' => 'Ese número no admite una corrección en este momento.',
                        ]);
                    }
                    $solicitud->update([
                        'status' => BankRequestStatus::Recibido,
                        'file_path' => $rutaFormato,
                        'original_filename' => $formato->getClientOriginalName(),
                        'file_mime_type' => $formato->getMimeType(),
                        'file_size' => $formato->getSize(),
                    ]);
                    $desde = BankRequestStatus::Devuelto;
                    $observacion = 'La secretaría cargó una corrección.';
                    $usuario = null;
                } else {
                    $solicitud = BankRequest::query()->create([
                        'fecha_radicacion' => app(HorarioRecepcionBanco::class)->fechaRadicacion()->toDateString(),
                        'reference' => (string) Str::uuid(),
                        'numero_seguimiento' => $this->numeroSeguimiento(),
                        'dependencia_id' => $dependencia->id,
                        'secretariat' => $dependencia->nombre,
                        'procedure_type' => $procedureType,
                        'budget_mode' => $budgetMode,
                        'contract_type' => $procedureType === 'bank_certificate' ? $contractType : null,
                        'contract_reference' => $procedureType === 'bank_certificate' ? $contractReference : null,
                        'subject' => $subject,
                        'official_name' => $officialName,
                        'email' => strtolower($email),
                        'status' => BankRequestStatus::Recibido,
                        'file_path' => $rutaFormato,
                        'original_filename' => $formato->getClientOriginalName(),
                        'file_mime_type' => $formato->getMimeType(),
                        'file_size' => $formato->getSize(),
                    ]);
                    $desde = null;
                    $observacion = null;
                    $usuario = null;
                }

                $principal = $documentos ? BankRequestFileKind::documentosPorTramite($solicitud->procedure_type)[0] : BankRequestFileKind::Formato;
                $solicitud->files()->create([
                    'version' => $version,
                    'kind' => $principal,
                    'file_path' => $rutaFormato,
                    'original_filename' => $formato->getClientOriginalName(),
                    'file_mime_type' => $formato->getMimeType(),
                    'file_size' => $formato->getSize(),
                ]);

                unset($documentos[$principal->value]);
                $adjuntos = $documentos ? $documentos : [BankRequestFileKind::Anexo->value => $anexo, BankRequestFileKind::PersonasCps->value => $personas];
                foreach ($adjuntos as $tipo => $archivo) {
                    if (! $archivo instanceof UploadedFile) {
                        continue;
                    }
                    $ruta = $archivo->store('bank-requests', 'local');
                    abort_unless(is_string($ruta), 503, 'No fue posible guardar el archivo adjunto. Intente nuevamente.');
                    $rutas[] = $ruta;
                    $solicitud->files()->create([
                        'version' => $version,
                        'kind' => $tipo,
                        'file_path' => $ruta,
                        'original_filename' => $archivo->getClientOriginalName(),
                        'file_mime_type' => $archivo->getMimeType(),
                        'file_size' => $archivo->getSize(),
                    ]);
                }

                $solicitud->events()->create([
                    'user_id' => $usuario,
                    'from_status' => $desde,
                    'to_status' => BankRequestStatus::Recibido,
                    'observation' => $observacion,
                ]);

                return $solicitud->fresh(['dependencia', 'files', 'events']);
            });
        } catch (Throwable $exception) {
            foreach ($rutas as $ruta) {
                Storage::disk('local')->delete($ruta);
            }

            throw $exception;
        }
    }

    private function numeroSeguimiento(): string
    {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        for ($intento = 0; $intento < 8; $intento++) {
            $sufijo = '';
            for ($indice = 0; $indice < 6; $indice++) {
                $sufijo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
            $numero = 'BP-'.now()->year.'-'.$sufijo;
            if (! BankRequest::query()->where('numero_seguimiento', $numero)->exists()) {
                return $numero;
            }
        }

        throw ValidationException::withMessages([
            'bank_file' => 'No fue posible asignar el número de seguimiento. Intente nuevamente.',
        ]);
    }

    private function enviar(callable $envio): void
    {
        try {
            $envio();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
