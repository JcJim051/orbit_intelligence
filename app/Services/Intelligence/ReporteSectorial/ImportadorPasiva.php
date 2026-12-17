<?php

namespace App\Services\Intelligence\ReporteSectorial;

use App\Enums\EstadoRevisionPasiva;
use App\Exceptions\CorteCerradoException;
use App\Models\Dependencia;
use App\Models\FuenteFinanciacion;
use App\Models\PasivaCarga;
use App\Models\PasivaLinea;
use App\Models\Proyecto;
use App\Models\Seguimiento;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Intelligence\ResolverDependenciaPasiva;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Carga una pasiva del PCT en un seguimiento:
 * 1. Guarda el archivo en el disco privado con su SHA-256.
 * 2. Toma las filas hoja (las que traen " - fuente"), hereda el BPIN de la fila de proyecto de inversión
 *    (rubro 2.3 de seis segmentos) y resuelve dependencia (reglas de pasiva), fuente (catálogo) y proyecto (BPIN).
 * 3. Las filas que no se pueden resolver quedan "pendientes de revisión" con su motivo; no se descartan.
 * 4. Marca la carga como vigente y recalcula los techos.
 */
class ImportadorPasiva
{
    private const PATRON_IDENTIFICACION = '/^\s*(?<unidad>\d{2,8})\s*-\s*(?<rubro>[\d.]+?)\s*(?:-\s*(?<fuente>[0-9A-Za-z]{1,6}))?\s*$/u';

    private const BPIN = '\d{4}(?:[MN]\d{9}|\d{9,11})';

    public function __construct(
        private readonly LectorPasiva $lector,
        private readonly CalculadoraTechos $calculadora,
        private readonly AuditLogger $auditoria,
    ) {}

    public function importar(Seguimiento $seguimiento, UploadedFile $archivo, User $usuario, string $entidadOrigen = 'general'): PasivaCarga
    {
        if ($seguimiento->estaCerrado()) {
            throw new CorteCerradoException;
        }

        $extension = strtolower($archivo->getClientOriginalExtension() ?: (string) $archivo->extension());
        $entidad = config("reporte_sectorial.pasiva.entidades.{$entidadOrigen}");

        if (! is_array($entidad)) {
            throw ValidationException::withMessages(['entidad_origen' => 'La entidad seleccionada no está habilitada para cargar pasivas.']);
        }

        $dependenciaForzada = $this->dependenciaForzada($entidad);
        $permitirSinFuente = (bool) ($entidad['permitir_sin_fuente'] ?? false);
        $filas = $this->lector->leer((string) $archivo->getRealPath(), $extension);
        $disk = (string) config('reporte_sectorial.disk');
        $sha256 = hash_file('sha256', (string) $archivo->getRealPath());
        $path = $archivo->store('reporte-sectorial/pasivas/'.$seguimiento->id, $disk);

        try {
            return DB::transaction(function () use ($seguimiento, $archivo, $usuario, $filas, $disk, $sha256, $path, $entidadOrigen, $dependenciaForzada, $permitirSinFuente): PasivaCarga {
                $anteriores = PasivaCarga::query()
                    ->where('seguimiento_id', $seguimiento->id)
                    ->where('entidad_origen', $entidadOrigen)
                    ->where('es_vigente', true)
                    ->lockForUpdate()
                    ->pluck('id');

                PasivaCarga::query()->whereIn('id', $anteriores)->update(['es_vigente' => false]);
                PasivaLinea::sinFiltroSectorial()->whereIn('pasiva_carga_id', $anteriores)->update(['techo_id' => null]);

                $carga = PasivaCarga::create([
                    'seguimiento_id' => $seguimiento->id,
                    'entidad_origen' => $entidadOrigen,
                    'disk' => $disk,
                    'path' => $path,
                    'nombre_original' => $archivo->getClientOriginalName(),
                    'mime' => $archivo->getClientMimeType(),
                    'bytes' => (int) $archivo->getSize(),
                    'sha256' => $sha256,
                    'base_techo' => $this->calculadora->base(),
                    'es_vigente' => false,
                    'uploaded_by' => $usuario->id,
                ]);

                $resumen = $this->guardarLineas($seguimiento, $carga, $filas, $dependenciaForzada, $permitirSinFuente);
                $carga->update($resumen);

                $this->validarConflictosEntreDescentralizadas($seguimiento, $carga);
                $carga->update(['es_vigente' => true]);
                $this->calculadora->recalcular($seguimiento, $carga, $usuario);

                $this->auditoria->log(null, 'reporte_sectorial.pasiva_cargada', $usuario, [
                    'seguimiento_id' => $seguimiento->id,
                    'pasiva_carga_id' => $carga->id,
                    'entidad_origen' => $entidadOrigen,
                    'sha256' => $sha256,
                ] + $resumen);

                return $carga->fresh();
            });
        } catch (\Throwable $error) {
            Storage::disk($disk)->delete($path);

            throw $error;
        }
    }

    /**
     * @param  list<array{fila: int, valores: array<string, mixed>}>  $filas
     * @return array{lineas_total: int, lineas_inversion: int, lineas_pendientes: int}
     */
    private function guardarLineas(
        Seguimiento $seguimiento,
        PasivaCarga $carga,
        array $filas,
        ?Dependencia $dependenciaForzada,
        bool $permitirSinFuente,
    ): array {
        $resolver = new ResolverDependenciaPasiva;
        $fuentes = FuenteFinanciacion::query()->pluck('id', 'codigo')->mapWithKeys(fn (int $id, string $codigo): array => [mb_strtoupper($codigo) => $id]);
        $proyectos = [];
        $dependenciasProyecto = [];
        $proyectoActual = null;
        $lineas = [];
        $ahora = now();

        foreach ($filas as $fila) {
            $identificacion = trim((string) $fila['valores']['identificacion']);
            $concepto = trim((string) ($fila['valores']['concepto'] ?? ''));

            if (preg_match(self::PATRON_IDENTIFICACION, $identificacion, $partes) !== 1) {
                continue;
            }

            $rubro = $partes['rubro'];
            $codigoFuente = isset($partes['fuente']) && $partes['fuente'] !== '' ? mb_strtoupper($partes['fuente']) : null;
            $segmentos = count(explode('.', rtrim($rubro, '.')));
            // Las descentralizadas pueden exportar el clasificador con ceros a la izquierda
            // (por ejemplo, Turismo usa 2.03 en lugar de 2.3).
            $esInversion = preg_match('/^2\.0*3(?:\.|$)/', $rubro) === 1;

            if (! $esInversion || $segmentos < 6) {
                $proyectoActual = null;
            }

            $bpinDetectado = $this->bpin($concepto);

            if ($esInversion && $codigoFuente === null && ($segmentos === 6 || $bpinDetectado !== null)) {
                $proyectoActual = [
                    'bpin' => $bpinDetectado,
                    'nombre' => $this->nombreProyecto($concepto),
                    'concepto' => $concepto,
                    'linea_sin_fuente' => null,
                ];

                if ($permitirSinFuente && $bpinDetectado !== null) {
                    $proyectoId = $proyectos[$bpinDetectado] ??= $this->proyecto($bpinDetectado, $proyectoActual['nombre']);
                    $dependenciaId = $dependenciaForzada?->id ?? $resolver->resolver($identificacion, $concepto, $seguimiento->vigencia);
                    $motivos = ['sin_fuente'];

                    if ($dependenciaId === null) {
                        $motivos[] = 'sin_dependencia';
                    } else {
                        $this->vincularProyectoDependencia($proyectoId, $dependenciaId);
                    }

                    $lineas[] = [
                        'pasiva_carga_id' => $carga->id,
                        'seguimiento_id' => $seguimiento->id,
                        'fila' => $fila['fila'],
                        'identificacion_presupuestal' => $identificacion,
                        'unidad_pct' => $partes['unidad'],
                        'rubro' => $rubro,
                        'codigo_fuente' => null,
                        'concepto' => $concepto,
                        'bpin' => $bpinDetectado,
                        'nombre_proyecto' => $proyectoActual['nombre'],
                        'es_inversion' => true,
                        'fuente_financiacion_id' => null,
                        'dependencia_id' => $dependenciaId,
                        'proyecto_id' => $proyectoId,
                        'techo_id' => null,
                        'apropiacion_inicial' => LectorPasiva::numero($fila['valores']['apropiacion_inicial'] ?? null),
                        'modificaciones' => LectorPasiva::numero($fila['valores']['modificaciones'] ?? null),
                        'apropiacion_definitiva' => LectorPasiva::numero($fila['valores']['apropiacion_definitiva'] ?? null),
                        'cdp' => LectorPasiva::numero($fila['valores']['cdp'] ?? null),
                        'compromisos' => LectorPasiva::numero($fila['valores']['compromisos'] ?? null),
                        'obligaciones' => LectorPasiva::numero($fila['valores']['obligaciones'] ?? null),
                        'pagos' => LectorPasiva::numero($fila['valores']['pagos'] ?? null),
                        'estado_revision' => EstadoRevisionPasiva::Pendiente->value,
                        'motivos_revision' => json_encode($motivos),
                        'created_at' => $ahora,
                        'updated_at' => $ahora,
                    ];
                    $proyectoActual['linea_sin_fuente'] = array_key_last($lineas);
                }
            }

            if ($codigoFuente === null) {
                continue;
            }

            if (($proyectoActual['linea_sin_fuente'] ?? null) !== null) {
                unset($lineas[$proyectoActual['linea_sin_fuente']]);
                $proyectoActual['linea_sin_fuente'] = null;
            }

            $motivos = [];
            $bpin = $esInversion ? ($proyectoActual['bpin'] ?? null) : null;
            $textoRegla = trim(($proyectoActual['concepto'] ?? '').' '.$concepto);
            $dependenciaId = $dependenciaForzada?->id ?? $resolver->resolver($identificacion, $textoRegla, $seguimiento->vigencia);
            $fuenteId = $fuentes[$codigoFuente] ?? null;
            $proyectoId = null;

            if ($esInversion) {
                if ($bpin === null) {
                    $motivos[] = 'sin_bpin';
                } else {
                    $proyectoId = $proyectos[$bpin] ??= $this->proyecto($bpin, $proyectoActual['nombre'] ?? $concepto);
                }

                if ($dependenciaId === null && $proyectoId !== null) {
                    if (! array_key_exists($proyectoId, $dependenciasProyecto)) {
                        $dependenciasProyecto[$proyectoId] = $this->dependenciaDelProyecto($proyectoId);
                    }

                    $dependenciaId = $dependenciasProyecto[$proyectoId];
                }

                if ($dependenciaId === null) {
                    $motivos[] = 'sin_dependencia';
                }

                if ($fuenteId === null) {
                    $motivos[] = 'fuente_no_catalogada';
                }
            }

            $estado = ! $esInversion
                ? EstadoRevisionPasiva::NoAplica
                : ($motivos === [] ? EstadoRevisionPasiva::Asignada : EstadoRevisionPasiva::Pendiente);

            $lineas[] = [
                'pasiva_carga_id' => $carga->id,
                'seguimiento_id' => $seguimiento->id,
                'fila' => $fila['fila'],
                'identificacion_presupuestal' => $identificacion,
                'unidad_pct' => $partes['unidad'],
                'rubro' => $rubro,
                'codigo_fuente' => $codigoFuente,
                'concepto' => $concepto,
                'bpin' => $bpin,
                'nombre_proyecto' => $esInversion ? ($proyectoActual['nombre'] ?? null) : null,
                'es_inversion' => $esInversion,
                'fuente_financiacion_id' => $fuenteId,
                'dependencia_id' => $dependenciaId,
                'proyecto_id' => $proyectoId,
                'techo_id' => null,
                'apropiacion_inicial' => LectorPasiva::numero($fila['valores']['apropiacion_inicial'] ?? null),
                'modificaciones' => LectorPasiva::numero($fila['valores']['modificaciones'] ?? null),
                'apropiacion_definitiva' => LectorPasiva::numero($fila['valores']['apropiacion_definitiva'] ?? null),
                'cdp' => LectorPasiva::numero($fila['valores']['cdp'] ?? null),
                'compromisos' => LectorPasiva::numero($fila['valores']['compromisos'] ?? null),
                'obligaciones' => LectorPasiva::numero($fila['valores']['obligaciones'] ?? null),
                'pagos' => LectorPasiva::numero($fila['valores']['pagos'] ?? null),
                'estado_revision' => $estado->value,
                'motivos_revision' => $motivos === [] ? null : json_encode($motivos),
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        foreach (array_chunk($lineas, 500) as $lote) {
            PasivaLinea::query()->insert($lote);
        }

        return [
            'lineas_total' => count($lineas),
            'lineas_inversion' => count(array_filter($lineas, fn (array $linea): bool => $linea['es_inversion'])),
            'lineas_pendientes' => count(array_filter($lineas, fn (array $linea): bool => $linea['estado_revision'] === EstadoRevisionPasiva::Pendiente->value)),
        ];
    }

    private function bpin(string $concepto): ?string
    {
        $patron = '/^\W*(?:(?:VF\W*)?B?BPIN|PROYECTO)\W*('.self::BPIN.')(?!\d)|^\W*('.self::BPIN.')(?!\d)/iu';

        if (preg_match($patron, $concepto, $coincidencia) !== 1) {
            return null;
        }

        return ($coincidencia[1] ?? '') !== '' ? $coincidencia[1] : ($coincidencia[2] ?? null);
    }

    private function nombreProyecto(string $concepto): string
    {
        $nombre = preg_replace('/^\W*(?:(?:VF\W*)?B?BPIN|PROYECTO)\W*'.self::BPIN.'\W*|^\W*'.self::BPIN.'\W*/iu', '', $concepto) ?? $concepto;

        return trim($nombre) !== '' ? trim($nombre) : $concepto;
    }

    /**
     * @param  array{dependencia_codigo?: string|null}  $entidad
     */
    private function dependenciaForzada(array $entidad): ?Dependencia
    {
        $codigo = trim((string) ($entidad['dependencia_codigo'] ?? ''));

        if ($codigo === '') {
            return null;
        }

        $dependencia = Dependencia::query()->where('codigo', $codigo)->first();

        if ($dependencia === null) {
            throw ValidationException::withMessages([
                'entidad_origen' => "La dependencia {$codigo} no existe o no está activa. Corrija el catálogo antes de cargar esta pasiva.",
            ]);
        }

        return $dependencia;
    }

    private function validarConflictosEntreDescentralizadas(Seguimiento $seguimiento, PasivaCarga $carga): void
    {
        if ($carga->entidad_origen === 'general') {
            return;
        }

        $conflictos = PasivaLinea::sinFiltroSectorial()
            ->where('pasiva_lineas.seguimiento_id', $seguimiento->id)
            ->where('pasiva_lineas.pasiva_carga_id', $carga->id)
            ->where('pasiva_lineas.es_inversion', true)
            ->whereNotNull('pasiva_lineas.bpin')
            ->whereExists(function ($query) use ($carga, $seguimiento): void {
                $query->selectRaw('1')
                    ->from('pasiva_lineas as otra_linea')
                    ->join('pasiva_cargas as otra_carga', 'otra_carga.id', '=', 'otra_linea.pasiva_carga_id')
                    ->whereColumn('otra_linea.bpin', 'pasiva_lineas.bpin')
                    ->where('otra_carga.es_vigente', true)
                    ->where('otra_carga.seguimiento_id', $seguimiento->id)
                    ->where('otra_carga.entidad_origen', '<>', 'general')
                    ->where('otra_carga.entidad_origen', '<>', $carga->entidad_origen);
            })
            ->limit(5)
            ->distinct()
            ->get(['bpin']);

        if ($conflictos->isEmpty()) {
            return;
        }

        $detalle = $conflictos->pluck('bpin')->implode(', ');

        throw ValidationException::withMessages([
            'archivo' => 'La carga fue cancelada porque estos BPIN ya pertenecen a otra entidad descentralizada vigente: '.$detalle.'. Un BPIN solo puede ser controlado por una descentralizada en cada corte.',
        ]);
    }

    private function proyecto(string $bpin, string $nombre): int
    {
        $proyecto = Proyecto::sinFiltroSectorial()->withTrashed()->firstOrCreate(['bpin' => $bpin], ['nombre' => $nombre, 'activo' => true]);

        return $proyecto->id;
    }

    private function dependenciaDelProyecto(int $proyectoId): ?int
    {
        $proyecto = Proyecto::sinFiltroSectorial()->find($proyectoId);

        if ($proyecto === null) {
            return null;
        }

        $principales = $proyecto->dependencias()
            ->wherePivot('es_responsable_principal', true)
            ->pluck('dependencias.id');

        if ($principales->count() === 1) {
            return (int) $principales->first();
        }

        $dependencias = $proyecto->dependencias()->pluck('dependencias.id');

        return $dependencias->count() === 1 ? (int) $dependencias->first() : null;
    }

    private function vincularProyectoDependencia(int $proyectoId, int $dependenciaId): void
    {
        $proyecto = Proyecto::sinFiltroSectorial()->find($proyectoId);

        if ($proyecto === null || $proyecto->dependencias()->whereKey($dependenciaId)->exists()) {
            return;
        }

        $proyecto->dependencias()->attach($dependenciaId, [
            'es_responsable_principal' => ! $proyecto->dependencias()->wherePivot('es_responsable_principal', true)->exists(),
            'origen' => 'pasiva',
        ]);
    }
}
