<?php

namespace App\Services\Intelligence\ReporteSectorial;

use App\Enums\EstadoReporteProyecto;
use App\Enums\EstadoRevisionPasiva;
use App\Enums\OrigenCambioTecho;
use App\Exceptions\CorteCerradoException;
use App\Models\ActividadProgramacion;
use App\Models\Dependencia;
use App\Models\EjecucionFinanciera;
use App\Models\FuenteFinanciacion;
use App\Models\PasivaCarga;
use App\Models\PasivaLinea;
use App\Models\Proyecto;
use App\Models\ReporteProyecto;
use App\Models\ReporteProyectoDistribucion;
use App\Models\ReporteProyectoTrazadorDistribucion;
use App\Models\Seguimiento;
use App\Models\Techo;
use App\Models\TechoHistorial;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Techo(seguimiento, proyecto, fuente, dependencia) = Σ de la columna base (por defecto apropiación definitiva)
 * de las líneas asignadas de la pasiva vigente. Cada cambio queda en techo_historial.
 */
class CalculadoraTechos
{
    public const BASES = ['apropiacion_definitiva', 'apropiacion_inicial', 'cdp', 'compromisos'];

    public function __construct(private readonly AuditLogger $auditoria) {}

    public function base(): string
    {
        $base = (string) config('reporte_sectorial.base_techo', 'apropiacion_definitiva');

        if (! in_array($base, self::BASES, true)) {
            throw new InvalidArgumentException("Base de techo no admitida: {$base}");
        }

        return $base;
    }

    public function recalcular(Seguimiento $seguimiento, PasivaCarga $carga, ?User $usuario): void
    {
        $base = $carga->base_techo;

        if (! in_array($base, self::BASES, true)) {
            throw new InvalidArgumentException("Base de techo no admitida: {$base}");
        }

        DB::transaction(function () use ($seguimiento, $carga, $usuario, $base): void {
            $cargasVigentes = PasivaCarga::query()
                ->where('seguimiento_id', $seguimiento->id)
                ->where('es_vigente', true)
                ->get(['id', 'entidad_origen']);
            $cargaIds = $cargasVigentes->pluck('id');
            $cargaIdsGenerales = $cargasVigentes->where('entidad_origen', 'general')->pluck('id');
            $cargaIdsDescentralizadas = $cargasVigentes->where('entidad_origen', '<>', 'general')->pluck('id');
            $bpinesDescentralizados = PasivaLinea::sinFiltroSectorial()
                ->whereIn('pasiva_carga_id', $cargaIdsDescentralizadas)
                ->where('es_inversion', true)
                ->whereNotNull('bpin')
                ->distinct()
                ->pluck('bpin');
            $lineasConPrecedencia = function () use ($cargaIds, $cargaIdsGenerales, $bpinesDescentralizados) {
                return PasivaLinea::sinFiltroSectorial()
                    ->whereIn('pasiva_carga_id', $cargaIds)
                    ->where('estado_revision', EstadoRevisionPasiva::Asignada->value)
                    ->when(
                        $cargaIdsGenerales->isNotEmpty() && $bpinesDescentralizados->isNotEmpty(),
                        fn ($query) => $query->where(fn ($precedencia) => $precedencia
                            ->whereNotIn('pasiva_carga_id', $cargaIdsGenerales)
                            ->orWhereNotIn('bpin', $bpinesDescentralizados)),
                    );
            };

            PasivaLinea::sinFiltroSectorial()
                ->where('seguimiento_id', $seguimiento->id)
                ->whereNotNull('techo_id')
                ->update(['techo_id' => null]);

            $agregados = $lineasConPrecedencia()
                ->groupBy('proyecto_id', 'fuente_financiacion_id', 'dependencia_id')
                ->selectRaw("proyecto_id, fuente_financiacion_id, dependencia_id, SUM({$base}) as total, COUNT(*) as lineas, COUNT(DISTINCT pasiva_carga_id) as cargas, MAX(pasiva_carga_id) as carga_id")
                ->get();

            $vistos = [];

            foreach ($agregados as $agregado) {
                $techo = Techo::sinFiltroSectorial()->withTrashed()->firstOrNew([
                    'seguimiento_id' => $seguimiento->id,
                    'proyecto_id' => $agregado->proyecto_id,
                    'fuente_financiacion_id' => $agregado->fuente_financiacion_id,
                    'dependencia_id' => $agregado->dependencia_id,
                ]);

                $restaurado = $techo->exists && $techo->trashed();
                $anterior = $techo->exists ? ($restaurado ? '0' : (string) $techo->valor) : null;
                $teniaAjuste = $techo->valor_ajuste !== null;

                if ($restaurado) {
                    $techo->restore();
                }

                $techo->fill([
                    'valor_pasiva' => round((float) $agregado->total, 2),
                    'valor_ajuste' => null,
                    'base' => $base,
                    'pasiva_carga_id' => (int) $agregado->cargas === 1 ? (int) $agregado->carga_id : null,
                    'lineas_count' => (int) $agregado->lineas,
                ])->save();

                $vistos[] = $techo->id;

                $lineasConPrecedencia()
                    ->where('proyecto_id', $agregado->proyecto_id)
                    ->where('fuente_financiacion_id', $agregado->fuente_financiacion_id)
                    ->where('dependencia_id', $agregado->dependencia_id)
                    ->update(['techo_id' => $techo->id]);

                if ($anterior === null || ! $this->iguales((float) $anterior, (float) $techo->valor)) {
                    $this->registrar($techo, $anterior, $carga, $usuario, $anterior === null
                        ? 'Techo calculado desde las pasivas vigentes; última carga: '.$carga->nombre_original
                        : 'Techo consolidado tras cargar '.$carga->nombre_original.($teniaAjuste ? ' (se retiró el ajuste manual anterior)' : ''));
                }
            }

            Techo::sinFiltroSectorial()
                ->where('seguimiento_id', $seguimiento->id)
                ->whereNotIn('id', $vistos === [] ? [0] : $vistos)
                ->get()
                ->each(function (Techo $techo) use ($carga, $usuario): void {
                    $anterior = (string) $techo->valor;
                    $techo->fill(['valor_pasiva' => 0, 'valor_ajuste' => null, 'pasiva_carga_id' => $carga->id, 'lineas_count' => 0])->save();

                    if (! $this->iguales((float) $anterior, 0.0)) {
                        $this->registrar($techo, $anterior, $carga, $usuario, 'El proyecto y la fuente ya no aparecen en ninguna pasiva vigente tras cargar '.$carga->nombre_original);
                    }
                });

            $this->vincularDependencias($seguimiento);
        });
    }

    /**
     * Ajuste manual excepcional de la Gerencia: exige motivo y soporte, y queda trazado.
     */
    public function ajustar(Techo $techo, float $valor, float $comprometido, float $obligado, string $motivo, UploadedFile $soporte, User $usuario): Techo
    {
        if ($techo->seguimiento->estaCerrado()) {
            throw new CorteCerradoException;
        }

        $disk = (string) config('reporte_sectorial.disk');
        $sha256 = hash_file('sha256', (string) $soporte->getRealPath());
        $path = $soporte->store('reporte-sectorial/soportes-techo/'.$techo->seguimiento_id, $disk);

        $techo->loadSum('lineas as techo_comprometido_pasiva', 'compromisos');
        $techo->loadSum('lineas as techo_obligado_pasiva', 'obligaciones');

        return DB::transaction(function () use ($techo, $valor, $comprometido, $obligado, $motivo, $usuario, $disk, $sha256, $path, $soporte): Techo {
            $anteriores = [
                'asignado' => (string) $techo->valor,
                'comprometido' => $techo->valorReferencia('comprometido'),
                'obligado' => $techo->valorReferencia('obligado'),
            ];
            $techo->update([
                'valor_ajuste' => round($valor, 2),
                'valor_comprometido_manual' => round($comprometido, 2),
                'valor_obligado_manual' => round($obligado, 2),
            ]);

            TechoHistorial::create([
                'techo_id' => $techo->id,
                'seguimiento_id' => $techo->seguimiento_id,
                'dependencia_id' => $techo->dependencia_id,
                'valor_anterior' => $anteriores['asignado'],
                'valor_nuevo' => $techo->valor,
                'comprometido_anterior' => $anteriores['comprometido'],
                'comprometido_nuevo' => $comprometido,
                'obligado_anterior' => $anteriores['obligado'],
                'obligado_nuevo' => $obligado,
                'origen' => OrigenCambioTecho::AjusteManual,
                'motivo' => $motivo,
                'soporte_disk' => $disk,
                'soporte_path' => $path,
                'soporte_nombre_original' => $soporte->getClientOriginalName(),
                'soporte_sha256' => $sha256,
                'user_id' => $usuario->id,
            ]);

            $this->auditoria->log(null, 'reporte_sectorial.techo_ajustado', $usuario, ['techo_id' => $techo->id, 'motivo' => $motivo], null, $anteriores, [
                'asignado' => (string) $techo->valor,
                'comprometido' => $comprometido,
                'obligado' => $obligado,
            ]);

            return $techo;
        });
    }

    /**
     * @param  list<array{fuente_financiacion_id: int|string, valor: float|string, comprometido: float|string, obligado: float|string}>  $valores
     */
    public function crearManuales(
        Seguimiento $seguimiento,
        Proyecto $proyecto,
        Dependencia $dependencia,
        array $valores,
        string $motivo,
        User $usuario,
    ): void {
        if ($seguimiento->estaCerrado()) {
            throw new CorteCerradoException;
        }

        DB::transaction(function () use ($seguimiento, $proyecto, $dependencia, $valores, $motivo, $usuario): void {
            $fuenteIds = collect($valores)->pluck('fuente_financiacion_id')->map(fn (mixed $id): int => (int) $id)->all();
            $existentes = Techo::sinFiltroSectorial()
                ->withTrashed()
                ->where('seguimiento_id', $seguimiento->id)
                ->where('proyecto_id', $proyecto->id)
                ->where('dependencia_id', $dependencia->id)
                ->whereIn('fuente_financiacion_id', $fuenteIds)
                ->with('fuente')
                ->lockForUpdate()
                ->get();

            $activos = $existentes->filter(fn (Techo $techo): bool => ! $techo->trashed());

            if ($activos->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'techos' => 'Ya existe un techo para: '.$activos->map(fn (Techo $techo): string => $techo->fuente?->etiqueta() ?? 'fuente '.$techo->fuente_financiacion_id)->join(', ').'.',
                ]);
            }

            $fuentes = FuenteFinanciacion::query()->whereIn('id', $fuenteIds)->get()->keyBy('id');

            foreach ($valores as $fila) {
                $fuenteId = (int) $fila['fuente_financiacion_id'];
                $valor = round((float) $fila['valor'], 2);
                $techo = $existentes->firstWhere('fuente_financiacion_id', $fuenteId);
                $valorAnterior = null;

                if ($techo?->trashed()) {
                    $techo->restore();
                    $valorAnterior = 0;
                } else {
                    $techo = new Techo;
                }

                $techo->fill([
                    'seguimiento_id' => $seguimiento->id,
                    'proyecto_id' => $proyecto->id,
                    'fuente_financiacion_id' => $fuenteId,
                    'dependencia_id' => $dependencia->id,
                    'valor_pasiva' => 0,
                    'valor_ajuste' => $valor,
                    'valor_comprometido_manual' => round((float) $fila['comprometido'], 2),
                    'valor_obligado_manual' => round((float) $fila['obligado'], 2),
                    'base' => 'manual',
                    'pasiva_carga_id' => null,
                    'lineas_count' => 0,
                ])->save();

                TechoHistorial::query()->create([
                    'techo_id' => $techo->id,
                    'seguimiento_id' => $seguimiento->id,
                    'dependencia_id' => $dependencia->id,
                    'valor_anterior' => $valorAnterior,
                    'valor_nuevo' => $techo->valor,
                    'comprometido_anterior' => $valorAnterior === null ? null : 0,
                    'comprometido_nuevo' => $techo->valor_comprometido_manual,
                    'obligado_anterior' => $valorAnterior === null ? null : 0,
                    'obligado_nuevo' => $techo->valor_obligado_manual,
                    'origen' => OrigenCambioTecho::AjusteManual,
                    'motivo' => $motivo,
                    'user_id' => $usuario->id,
                ]);

                $this->auditoria->log(null, 'reporte_sectorial.techo_creado_manual', $usuario, [
                    'techo_id' => $techo->id,
                    'seguimiento_id' => $seguimiento->id,
                    'proyecto_id' => $proyecto->id,
                    'dependencia_id' => $dependencia->id,
                    'fuente' => $fuentes->get($fuenteId)?->etiqueta(),
                    'motivo' => $motivo,
                ], null, [], ['valor' => (string) $techo->valor]);
            }

            $this->devolverReporteABorrador($seguimiento, $proyecto, $dependencia, $usuario, 'Se agregaron fuentes de financiación al proyecto.');
        });
    }

    public function retirar(Techo $techo, string $motivo, User $usuario): void
    {
        if ($techo->seguimiento->estaCerrado()) {
            throw new CorteCerradoException;
        }

        DB::transaction(function () use ($techo, $motivo, $usuario): void {
            $techo = Techo::sinFiltroSectorial()->lockForUpdate()->findOrFail($techo->id);
            $reporte = ReporteProyecto::sinFiltroSectorial()->where([
                'seguimiento_id' => $techo->seguimiento_id,
                'proyecto_id' => $techo->proyecto_id,
                'dependencia_id' => $techo->dependencia_id,
            ])->first();

            $usos = $this->usosPositivos($techo, $reporte);

            if ($usos !== []) {
                throw ValidationException::withMessages([
                    'techo' => 'No se puede retirar la fuente porque tiene valores positivos en: '.implode(', ', $usos).'. Corrija primero esos registros.',
                ]);
            }

            $this->limpiarRegistrosEnCero($techo, $reporte);
            PasivaLinea::sinFiltroSectorial()->where('techo_id', $techo->id)->update(['techo_id' => null]);

            TechoHistorial::create([
                'techo_id' => $techo->id,
                'seguimiento_id' => $techo->seguimiento_id,
                'dependencia_id' => $techo->dependencia_id,
                'valor_anterior' => $techo->valor,
                'valor_nuevo' => 0,
                'origen' => OrigenCambioTecho::RetiroManual,
                'motivo' => $motivo,
                'pasiva_carga_id' => $techo->pasiva_carga_id,
                'user_id' => $usuario->id,
            ]);

            $this->auditoria->log(null, 'reporte_sectorial.techo_retirado', $usuario, [
                'techo_id' => $techo->id,
                'seguimiento_id' => $techo->seguimiento_id,
                'proyecto_id' => $techo->proyecto_id,
                'dependencia_id' => $techo->dependencia_id,
                'fuente_financiacion_id' => $techo->fuente_financiacion_id,
                'motivo' => $motivo,
            ], null, ['valor' => (string) $techo->valor], ['valor' => '0']);

            $techo->delete();

            if ($reporte !== null) {
                $this->devolverReporteABorrador($techo->seguimiento, $techo->proyecto, $techo->dependencia, $usuario, 'Se retiró una fuente de financiación del proyecto.');
            }
        });
    }

    /** @return list<string> */
    private function usosPositivos(Techo $techo, ?ReporteProyecto $reporte): array
    {
        $actividadIds = DB::table('actividades')
            ->where('proyecto_id', $techo->proyecto_id)
            ->where('dependencia_id', $techo->dependencia_id)
            ->pluck('id');
        $usos = [];

        if (DB::table('actividad_programaciones')
            ->whereIn('actividad_id', $actividadIds)
            ->where('fuente_financiacion_id', $techo->fuente_financiacion_id)
            ->where('vigencia', $techo->seguimiento->vigencia)
            ->where('valor_asignado', '>', 0)
            ->exists()) {
            $usos[] = 'programación por meta';
        }

        if ($reporte === null) {
            return $usos;
        }

        if ($reporte->ejecuciones()
            ->where('fuente_financiacion_id', $techo->fuente_financiacion_id)
            ->where(fn ($query) => $query->where('comprometido', '>', 0)->orWhere('obligado', '>', 0)->orWhere('pagado', '>', 0))
            ->exists()) {
            $usos[] = 'ejecución financiera';
        }

        if ($reporte->distribuciones()
            ->where('fuente_financiacion_id', $techo->fuente_financiacion_id)
            ->where(fn ($query) => $query
                ->where('programado', '>', 0)
                ->orWhere('comprometido', '>', 0)
                ->orWhere('obligado', '>', 0)
                ->orWhere('pagado', '>', 0)
                ->orWhere('cantidad', '>', 0))
            ->exists()) {
            $usos[] = 'distribución municipal o focalización';
        }

        if ($reporte->distribucionesTrazadores()
            ->where('fuente_financiacion_id', $techo->fuente_financiacion_id)
            ->where(fn ($query) => $query
                ->where('asignado', '>', 0)
                ->orWhere('comprometido', '>', 0)
                ->orWhere('obligado', '>', 0)
                ->orWhere('pagado', '>', 0))
            ->exists()) {
            $usos[] = 'distribución por trazadores';
        }

        return $usos;
    }

    private function limpiarRegistrosEnCero(Techo $techo, ?ReporteProyecto $reporte): void
    {
        $actividadIds = DB::table('actividades')
            ->where('proyecto_id', $techo->proyecto_id)
            ->where('dependencia_id', $techo->dependencia_id)
            ->pluck('id');

        ActividadProgramacion::sinFiltroSectorial()
            ->whereIn('actividad_id', $actividadIds)
            ->where('fuente_financiacion_id', $techo->fuente_financiacion_id)
            ->where('vigencia', $techo->seguimiento->vigencia)
            ->where('valor_asignado', '<=', 0)
            ->delete();

        if ($reporte === null) {
            return;
        }

        EjecucionFinanciera::sinFiltroSectorial()
            ->where('reporte_proyecto_id', $reporte->id)
            ->where('fuente_financiacion_id', $techo->fuente_financiacion_id)
            ->where('comprometido', '<=', 0)
            ->where('obligado', '<=', 0)
            ->where('pagado', '<=', 0)
            ->delete();

        ReporteProyectoDistribucion::query()
            ->where('reporte_proyecto_id', $reporte->id)
            ->where('fuente_financiacion_id', $techo->fuente_financiacion_id)
            ->where('programado', '<=', 0)
            ->where('comprometido', '<=', 0)
            ->where('obligado', '<=', 0)
            ->where('pagado', '<=', 0)
            ->whereRaw('COALESCE(cantidad, 0) <= 0')
            ->delete();

        ReporteProyectoTrazadorDistribucion::query()
            ->where('reporte_proyecto_id', $reporte->id)
            ->where('fuente_financiacion_id', $techo->fuente_financiacion_id)
            ->where('asignado', '<=', 0)
            ->where('comprometido', '<=', 0)
            ->where('obligado', '<=', 0)
            ->where('pagado', '<=', 0)
            ->delete();
    }

    private function devolverReporteABorrador(
        Seguimiento $seguimiento,
        Proyecto $proyecto,
        Dependencia $dependencia,
        User $usuario,
        string $motivo,
    ): void {
        $reporte = ReporteProyecto::sinFiltroSectorial()->where([
            'seguimiento_id' => $seguimiento->id,
            'proyecto_id' => $proyecto->id,
            'dependencia_id' => $dependencia->id,
        ])->first();

        if ($reporte === null || ! in_array($reporte->estado, [EstadoReporteProyecto::Reportado, EstadoReporteProyecto::Aprobado], true)) {
            return;
        }

        $anterior = $reporte->estado->value;
        $reporte->update([
            'estado' => EstadoReporteProyecto::Borrador,
            'reportado_por' => null,
            'reportado_at' => null,
            'revisado_por' => null,
            'revisado_at' => null,
            'observacion_revision' => null,
            'trazadores_confirmados_at' => null,
            'trazadores_confirmados_por' => null,
        ]);

        $this->auditoria->log(null, 'reporte_sectorial.reabierto_por_cambio_techo', $usuario, [
            'reporte_proyecto_id' => $reporte->id,
            'motivo' => $motivo,
        ], null, ['estado' => $anterior], ['estado' => EstadoReporteProyecto::Borrador->value]);
    }

    public function techo(Seguimiento $seguimiento, int $proyectoId, int $fuenteId, int $dependenciaId): float
    {
        return (float) Techo::sinFiltroSectorial()
            ->where('seguimiento_id', $seguimiento->id)
            ->where('proyecto_id', $proyectoId)
            ->where('fuente_financiacion_id', $fuenteId)
            ->where('dependencia_id', $dependenciaId)
            ->value('valor');
    }

    private function iguales(float $primero, float $segundo): bool
    {
        return abs($primero - $segundo) < 0.005;
    }

    private function registrar(Techo $techo, ?string $anterior, PasivaCarga $carga, ?User $usuario, string $motivo): void
    {
        TechoHistorial::create([
            'techo_id' => $techo->id,
            'seguimiento_id' => $techo->seguimiento_id,
            'dependencia_id' => $techo->dependencia_id,
            'valor_anterior' => $anterior,
            'valor_nuevo' => $techo->valor,
            'origen' => OrigenCambioTecho::CargaPasiva,
            'motivo' => $motivo,
            'pasiva_carga_id' => $carga->id,
            'user_id' => $usuario?->id,
        ]);
    }

    /**
     * Relaciona cada proyecto con las dependencias a las que la pasiva le asignó recursos.
     * La dependencia con mayor techo queda como responsable principal si el proyecto aún no tiene una.
     */
    private function vincularDependencias(Seguimiento $seguimiento): void
    {
        $totales = Techo::sinFiltroSectorial()
            ->where('seguimiento_id', $seguimiento->id)
            ->where('valor', '>', 0)
            ->groupBy('proyecto_id', 'dependencia_id')
            ->selectRaw('proyecto_id, dependencia_id, SUM(valor) as total')
            ->orderByDesc('total')
            ->get()
            ->groupBy('proyecto_id');

        foreach ($totales as $proyectoId => $porDependencia) {
            $proyecto = Proyecto::sinFiltroSectorial()->find($proyectoId);

            if ($proyecto === null) {
                continue;
            }

            $tienePrincipal = $proyecto->dependencias()->wherePivot('es_responsable_principal', true)->exists();
            $existentes = $proyecto->dependencias()->pluck('dependencias.id')->all();

            foreach ($porDependencia->values() as $indice => $fila) {
                if (in_array($fila->dependencia_id, $existentes)) {
                    continue;
                }

                $proyecto->dependencias()->attach($fila->dependencia_id, [
                    'es_responsable_principal' => ! $tienePrincipal && $indice === 0,
                    'origen' => 'pasiva',
                ]);
            }
        }
    }
}
