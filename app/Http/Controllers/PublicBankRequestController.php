<?php

namespace App\Http\Controllers;

use App\Enums\BankRequestFileKind;
use App\Enums\BankRequestStatus;
use App\Http\Requests\CorrectBankRequest;
use App\Http\Requests\StoreBankRequest;
use App\Mail\Bancos\ResumenPorCorreo;
use App\Models\BankRequest;
use App\Services\Bancos\HorarioRecepcionBanco;
use App\Services\Bancos\PlantillaCpsMasivo;
use App\Services\Bancos\RadicacionBanco;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PublicBankRequestController extends Controller
{
    public function __construct(private RadicacionBanco $radicacion) {}

    public function create(Request $request): View
    {
        if ($request->boolean('cambiar')) {
            $request->session()->forget('bank_codigo');
        }

        $codigo = old('codigo');
        if (! is_string($codigo) || $codigo === '') {
            $codigo = $request->session()->get('bank_codigo');
        }

        $dependencia = is_string($codigo) ? $this->radicacion->identificar($codigo) : null;

        return view('banks.create', [
            'recepcion' => app(HorarioRecepcionBanco::class)->estado(),
            'procedureTypes' => array_diff_key(config('bank_requests.procedure_types'), array_flip(['cancellation', 'release'])),
            'dependencia' => $dependencia,
            'codigo' => $dependencia ? $this->radicacion->normalizarCodigo((string) $codigo) : null,
        ]);
    }

    public function identify(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'codigo' => ['required', 'string', 'max:20'],
        ], [
            'codigo.required' => 'Ingrese el código de la dependencia.',
            'codigo.max' => 'El código no puede superar los 20 caracteres.',
        ]);

        $codigo = $this->radicacion->normalizarCodigo($validated['codigo']);
        if ($this->radicacion->identificar($codigo) === null) {
            return to_route('banks.create')->withErrors([
                'codigo' => 'No encontramos una dependencia activa con ese código. Verifique e intente de nuevo.',
            ])->withInput($request->only('codigo'));
        }

        $request->session()->put('bank_codigo', $codigo);

        return to_route('banks.create');
    }

    public function store(StoreBankRequest $request): RedirectResponse
    {
        $dependencia = $this->radicacion->identificar((string) $request->validated('codigo'));
        abort_unless($dependencia, 422);

        $subject = $request->validated('subject');
        if ($request->validated('procedure_type') === 'bank_certificate') {
            $subject = str_replace(['.', ','], ['', '.'], $subject);
        }

        $solicitud = $this->radicacion->radicar(
            $dependencia,
            $subject,
            $request->validated('official_name'),
            $request->validated('email'),
            $request->validated('documents.recursos') ?? $request->validated('documents.justificacion') ?? $request->validated('bank_file'),
            $request->validated('annex_file'),
            $request->validated('procedure_type'),
            $request->validated('contract_type'),
            $request->validated('contract_reference'),
            $request->validated('mass_file'),
            $request->validated('budget_mode'),
            $request->validated('documents', []),
        );

        $request->session()->forget('bank_codigo');

        return to_route('banks.create')->with('bank_request_reference', $solicitud->numero_seguimiento)
            ->with('bank_filing_date', $solicitud->fechaRadicacionEfectiva()?->format('d/m/Y'));
    }

    public function descargarPlantilla(PlantillaCpsMasivo $plantilla): StreamedResponse
    {
        return response()->streamDownload($plantilla->descargar(...), 'plantilla-cps-masivo.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function revisarPlantilla(Request $request, PlantillaCpsMasivo $plantilla): JsonResponse
    {
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:20'], 'mass_file' => PlantillaCpsMasivo::REGLAS]);
        abort_unless($this->radicacion->identificar($datos['codigo']), 422, 'El código de la dependencia no es válido.');

        return response()->json($plantilla->revisar($datos['mass_file']));
    }

    public function lookup(Request $request): View
    {
        if (! $request->session()->pull('bank_mostrar_resultado', false)) {
            $request->session()->forget('bank_consulta_numero');
        }

        $numero = $request->session()->get('bank_consulta_numero');
        $resultado = null;

        if (is_string($numero) && $numero !== '') {
            $solicitud = BankRequest::query()
                ->with(['events', 'files'])
                ->where('numero_seguimiento', $numero)
                ->first();

            if ($solicitud instanceof BankRequest) {
                $resultado = $this->resultado($solicitud);
            }
        }

        $codigo = $request->session()->pull('bank_consulta_dependencia');
        $pagina = (int) $request->session()->pull('bank_consulta_pagina', 1);
        $dependencia = is_string($codigo) ? $this->radicacion->identificar($codigo) : null;
        $solicitudes = $dependencia ? BankRequest::query()
            ->where('dependencia_id', $dependencia->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(15, ['*'], 'page', $pagina) : null;

        return view('banks.status', compact('resultado', 'dependencia', 'solicitudes'));
    }

    public function status(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('lookup', [
            'lookup' => ['required', 'string', 'max:254'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ], [
            'lookup.required' => 'Ingrese el radicado, el código de dependencia o su correo electrónico.',
            'lookup.max' => 'El dato de consulta no puede superar los 254 caracteres.',
        ]);

        $request->session()->forget(['bank_consulta_numero', 'bank_consulta_dependencia', 'bank_consulta_pagina', 'bank_mostrar_resultado']);
        $lookup = trim($validated['lookup']);

        if (filter_var($lookup, FILTER_VALIDATE_EMAIL)) {
            $solicitudes = BankRequest::query()
                ->where('email', strtolower($lookup))
                ->latest('id')
                ->limit(20)
                ->get();

            if ($solicitudes->isNotEmpty()) {
                try {
                    Mail::to(strtolower($lookup))->send(new ResumenPorCorreo($solicitudes));
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            $request->session()->forget('bank_consulta_numero');

            return to_route('banks.status.create')->with(
                'bank_status_notice',
                'Si ese correo tiene solicitudes, le enviamos el estado y el número de seguimiento.',
            );
        }

        $solicitud = BankRequest::query()
            ->where('numero_seguimiento', strtoupper($lookup))
            ->first();

        if ($solicitud === null) {
            $dependencia = $this->radicacion->identificar($lookup);
            if ($dependencia) {
                return to_route('banks.status.create')
                    ->with('bank_consulta_dependencia', $dependencia->codigo_radicacion)
                    ->with('bank_consulta_pagina', (int) ($validated['page'] ?? 1))
                    ->withInput($request->only('lookup', 'lookup_mode'));
            }

            return to_route('banks.status.create')->withErrors([
                'lookup' => 'No encontramos solicitudes con ese radicado o código de dependencia.',
            ], 'lookup')->withInput($request->only('lookup', 'lookup_mode'));
        }

        $request->session()->put('bank_consulta_numero', $solicitud->numero_seguimiento);
        $request->session()->flash('bank_mostrar_resultado', true);

        return to_route('banks.status.create')->withInput($request->only('lookup', 'lookup_mode'));
    }

    public function descargarCertificado(Request $request, string $numero): StreamedResponse
    {
        abort_unless($request->session()->get('bank_consulta_numero') === $numero, 404);

        $solicitud = BankRequest::query()
            ->where('numero_seguimiento', $numero)
            ->where('status', BankRequestStatus::Radicado)
            ->firstOrFail();
        $archivo = $solicitud->archivoActual(BankRequestFileKind::Firmado);
        abort_unless($archivo && Storage::disk('local')->exists($archivo->file_path), 404);

        return Storage::disk('local')->download($archivo->file_path, $archivo->original_filename, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function correct(CorrectBankRequest $request): RedirectResponse
    {
        $solicitud = BankRequest::query()
            ->where('numero_seguimiento', strtoupper(trim($request->validated('numero_seguimiento'))))
            ->first();

        if ($solicitud === null || $solicitud->status !== BankRequestStatus::Devuelto) {
            return to_route('banks.status.create')->withErrors([
                'numero_seguimiento' => 'Ese número no admite una corrección en este momento.',
            ], 'correction');
        }

        $this->radicacion->corregir(
            $solicitud,
            $request->validated('documents.recursos') ?? $request->validated('documents.justificacion') ?? $request->validated('bank_file'),
            $request->validated('annex_file'),
            $request->validated('documents', []),
        );

        $request->session()->put('bank_consulta_numero', $solicitud->numero_seguimiento);
        $request->session()->flash('bank_mostrar_resultado', true);

        return to_route('banks.status.create');
    }

    public function solicitarRevision(Request $request): RedirectResponse
    {
        $numero = $request->session()->get('bank_consulta_numero');
        abort_unless(is_string($numero) && $numero === $request->input('numero_seguimiento'), 404);

        $request->session()->flash('bank_mostrar_resultado', true);
        $validacion = Validator::make($request->only('accion', 'motivo'), [
            'accion' => ['required', 'in:anulacion,correccion'],
            'motivo' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'motivo.required' => 'Escriba el motivo de la solicitud.',
            'motivo.min' => 'El motivo debe tener al menos 10 caracteres.',
            'motivo.max' => 'El motivo no puede superar los 2.000 caracteres.',
        ]);
        if ($validacion->fails()) {
            return to_route('banks.status.create')
                ->with('bank_revision_accion', $request->input('accion'))
                ->withInput($request->only('accion', 'motivo'))
                ->withErrors($validacion, 'revision');
        }

        $datos = $validacion->validated();
        $solicitud = BankRequest::query()->where('numero_seguimiento', $numero)->firstOrFail();
        $estado = $datos['accion'] === 'anulacion'
            ? BankRequestStatus::AnulacionSolicitada
            : BankRequestStatus::CorreccionSolicitada;
        $this->radicacion->solicitarRevisionPublica($solicitud, $estado, $datos['motivo']);

        return to_route('banks.status.create')->with('bank_status_notice', 'El motivo fue enviado a Planeación para revisión.');
    }

    /**
     * @return array<string, mixed>
     */
    private function resultado(BankRequest $solicitud): array
    {
        $formato = $solicitud->archivoActual(BankRequestFileKind::Formato);
        $anexo = $solicitud->archivoActual(BankRequestFileKind::Anexo);
        $observacion = $solicitud->events
            ->where('to_status', BankRequestStatus::Devuelto)
            ->sortByDesc('id')
            ->first()
            ?->observation;

        return [
            'reference' => $solicitud->numero_seguimiento,
            'status' => $solicitud->status->label(),
            'status_value' => $solicitud->status->value,
            'secretariat' => $solicitud->secretariat,
            'subject' => $solicitud->subject,
            'procedure_type' => config('bank_requests.procedure_types')[$solicitud->procedure_type] ?? 'No registrado',
            'budget_mode' => config('bank_requests.budget_modes')[$solicitud->budget_mode] ?? null,
            'documents' => $solicitud->documentosProyecto(),
            'technical_opinion' => $solicitud->procedure_type === 'technical_opinion',
            'filename' => $formato->original_filename ?? $solicitud->original_filename,
            'annex_filename' => $anexo?->original_filename,
            'file_size' => round(($formato->file_size ?? $solicitud->file_size) / 1024 / 1024, 2),
            'received_at' => $solicitud->created_at->timezone(HorarioRecepcionBanco::ZONA_HORARIA)->format('d/m/Y, H:i'),
            'filing_date' => $solicitud->fechaRadicacionEfectiva()?->format('d/m/Y'),
            'can_correct' => $solicitud->status === BankRequestStatus::Devuelto,
            'puede_solicitar_anulacion' => $solicitud->status->permiteSolicitarAnulacion(),
            'puede_solicitar_correccion' => $solicitud->status->permiteSolicitarCorreccion(),
            'certificado_disponible' => $solicitud->status === BankRequestStatus::Radicado
                && $solicitud->files->contains('kind', BankRequestFileKind::Firmado),
            'certificado_suspendido' => $solicitud->status !== BankRequestStatus::Radicado
                && $solicitud->events->contains('to_status', BankRequestStatus::Radicado),
            'observacion' => $solicitud->status === BankRequestStatus::Devuelto ? $observacion : null,
            'historial' => $solicitud->events->sortBy('id')->map(fn ($evento): array => [
                'estado' => $evento->to_status->label(),
                'estado_valor' => $evento->to_status->value,
                'cuando' => $evento->created_at->timezone(config('app.timezone'))->format('d/m/Y, H:i'),
                'observacion' => $evento->observation,
            ])->values()->all(),
        ];
    }
}
