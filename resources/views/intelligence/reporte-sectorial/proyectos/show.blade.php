@extends('layouts.app', ['title' => $proyecto->bpin.' · Reporte mensual · SIID 2.0'])

@php($pesos = fn ($valor) => App\Services\Intelligence\ReporteSectorial\ServicioReporteSectorial::pesos($valor))
@php($pesosDosDecimales = fn ($valor) => '$'.number_format((float) $valor, 2, ',', '.'))
@php($rutaBase = [$seguimiento, $proyecto, 'dependencia' => $reporte->dependencia_id])
@php($rubrosFinancieros = [
    'asignado' => ['label' => 'Asignado'],
    'comprometido' => ['label' => 'Comprometido'],
    'obligado' => ['label' => 'Obligado'],
])
@php($techoRubro = fn ($techo, string $rubro): float => $techo->valorReferencia($rubro))
@php($totalTechoPorRubro = collect($rubrosFinancieros)->mapWithKeys(fn (array $rubro, string $clave): array => [$clave => (float) $techos->sum(fn ($techo) => $techoRubro($techo, $clave))]))
@php($totalProgramadoFinanciero = (float) $actividades->sum(fn ($actividad) => (float) $actividad->programaciones->whereIn('fuente_financiacion_id', $techos->pluck('fuente_financiacion_id'))->sum('valor_asignado')))
@php($totalComprometido = (float) $ejecuciones->sum('comprometido'))
@php($totalObligado = (float) $ejecuciones->sum('obligado'))
@php($totalReportadoPorRubro = [
    'asignado' => $totalProgramadoFinanciero,
    'comprometido' => $totalComprometido,
    'obligado' => $totalObligado,
])
@php($diferenciasTechoReporte = collect($rubrosFinancieros)->mapWithKeys(fn (array $rubro, string $clave): array => [$clave => [
    'label' => $rubro['label'],
    'diferencia' => (float) ($totalTechoPorRubro[$clave] ?? 0) - (float) ($totalReportadoPorRubro[$clave] ?? 0),
]])->filter(fn (array $dato): bool => abs($dato['diferencia']) > 0.01))
@php($porcentajeEjecucionTecho = (float) ($totalTechoPorRubro['asignado'] ?? 0) > 0 ? ((float) ($totalTechoPorRubro['comprometido'] ?? 0) / (float) $totalTechoPorRubro['asignado']) * 100 : 0)
@php($porcentajeEjecucionReportada = $totalProgramadoFinanciero > 0 ? ($totalComprometido / $totalProgramadoFinanciero) * 100 : 0)

@section('content')
<div class="space-y-4">
    @if($filamentEmbedded ?? false)
        @if(session('status'))
            <div class="flash-message is-success" role="status">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="flash-message is-error" role="alert">
                <strong>No fue posible guardar. Revise estos valores:</strong>
                <ul class="mt-2 list-disc pl-5">
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif
    @endif

    <header class="sticky top-16 z-20 rounded-2xl border border-slate-200 bg-white/95 px-4 py-3 shadow-sm backdrop-blur">
        <div class="grid gap-3 xl:grid-cols-[minmax(0,1fr)_auto] xl:items-start">
            <div class="min-w-0 pr-2">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-700">Reporte mensual · {{ $seguimiento->etiqueta() }}</p>
                    <span class="status {{ $reporte->estado->cssClass() }}">{{ $reporte->estado->label() }}</span>
                </div>
                <h1 class="mt-1 text-[15px] font-black leading-snug text-slate-950 sm:text-base" title="{{ $proyecto->etiqueta() }}">{{ $proyecto->bpin }} — {{ $proyecto->nombre }}</h1>
                <p class="mt-1 text-xs leading-snug text-slate-500">
                    {{ $reporte->dependencia->etiqueta() }} · Regionalización: {{ $proyecto->tipo_focalizacion?->label() ?? 'por definir' }}
                    @if($proyecto->tipo_focalizacion === App\Enums\TipoFocalizacion::Municipal && $proyecto->municipio) · {{ $proyecto->municipio->codigo_dane }} — {{ $proyecto->municipio->nombre }} @endif
                </p>
            </div>
            <div class="flex flex-wrap items-end gap-2 xl:justify-end">
            @if($dependencias->count() > 1)
                <form method="get" class="flex items-end gap-2">
                    <label class="field"><span>Dependencia</span>
                        <select name="dependencia" onchange="this.form.submit()">
                            @foreach($dependencias as $dependencia)
                                <option value="{{ $dependencia->id }}" @selected($dependencia->id === $reporte->dependencia_id)>{{ $dependencia->etiqueta() }}</option>
                            @endforeach
                        </select>
                    </label>
                </form>
            @endif
            <a class="btn-secondary" href="{{ \App\Filament\Pages\Workspace::getUrl(['workspace' => 'seguimiento-dependencia-reportar', 'record' => $reporte->dependencia_id, 'seguimiento' => $seguimiento->id]) }}">Volver a la dependencia</a>
            </div>
        </div>
        @if($reporte->observacion_revision)
            <details class="mt-2 text-xs text-slate-600">
                <summary class="cursor-pointer font-semibold text-slate-700">Ver observación de devolución</summary>
                <p class="mt-1 rounded-xl bg-amber-50 p-3 text-amber-900">{{ $reporte->observacion_revision }}</p>
            </details>
        @endif
    </header>

    @if($pendientes['mensajes'] !== [] && $puedeEditar)
        <section class="panel border-amber-200 bg-amber-50">
            <details>
                <summary class="cursor-pointer text-base font-semibold text-amber-900">
                    Pendientes del proyecto · {{ count($pendientes['mensajes']) }}
                </summary>
                <ul class="mt-2 list-disc pl-5 text-sm text-amber-900">
                    @foreach($pendientes['mensajes'] as $mensaje)<li>{{ $mensaje }}</li>@endforeach
                </ul>
            </details>
        </section>
    @endif

    @if($puedeEditar && $pendientes['mensajes'] === [])
        <section class="panel border-emerald-200 bg-emerald-50 text-sm text-emerald-900">
            <strong>Proyecto completo.</strong> Regrese a la dependencia cuando termine. El envío a revisión se realizará conjuntamente con los demás proyectos y los indicadores territoriales.
        </section>
    @endif

    @if($puedeRevisar)
        <section class="panel">
            <h2 class="text-lg font-semibold">Revisión de la Gerencia</h2>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <form method="post" action="{{ route('intelligence.reporte-mensual.proyectos.aprobar', $rutaBase) }}" class="space-y-2">
                    @csrf
                    <label class="field"><span>Observación (opcional)</span><textarea name="observacion" rows="2"></textarea></label>
                    <button class="btn-primary">Aprobar</button>
                </form>
                <form method="post" action="{{ route('intelligence.reporte-mensual.proyectos.devolver', $rutaBase) }}" class="space-y-2">
                    @csrf
                    <label class="field"><span>Motivo de la devolución</span><textarea name="observacion" rows="2" required></textarea></label>
                    <button class="btn-danger">Devolver al sector</button>
                </form>
            </div>
        </section>
    @endif

    <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-0.5 border-b border-slate-100 px-3 py-1.5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h2 class="text-sm font-bold text-slate-950">Techos por fuente</h2>
                <p class="text-slate-500" style="font-size: 11px;">Valores de control de la pasiva vigente o del registro manual.</p>
            </div>
            <div class="flex items-center gap-2">
                <p class="text-slate-400" style="font-size: 11px;">{{ number_format($techos->count(), 0, ',', '.') }} fuente(s)</p>
                @can('crearManual', [App\Models\Techo::class, $seguimiento, $reporte->dependencia])
                    <a class="btn-small" href="{{ route('intelligence.reporte-mensual.techos.create-manual', [$seguimiento, $reporte->dependencia, $proyecto]) }}">Administrar fuentes</a>
                @endcan
            </div>
        </div>
        <div class="p-2">
            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
                <div style="min-width: 920px;">
                    <div class="grid gap-3 border-b border-slate-200 bg-slate-50 px-3 py-1.5 font-semibold uppercase tracking-wide text-slate-500"
                         style="grid-template-columns: minmax(220px, 1.8fr) repeat(3, minmax(100px, 1fr)) minmax(90px, .7fr) 70px; font-size: 10px;">
                        <span>Fuente de financiación</span>
                        @foreach($rubrosFinancieros as $rubro)
                            <span>{{ $rubro['label'] }}</span>
                        @endforeach
                        <span>% ejecución</span>
                        <span class="text-right">Acciones</span>
                    </div>

                    <div class="divide-y divide-slate-100">
                        @forelse($techos as $techo)
                            @php($asignadoTechoFuente = $techoRubro($techo, 'asignado'))
                            @php($comprometidoTechoFuente = $techoRubro($techo, 'comprometido'))
                            @php($porcentajeTechoFuente = $asignadoTechoFuente > 0 ? ($comprometidoTechoFuente / $asignadoTechoFuente) * 100 : 0)
                            <div class="grid items-center gap-3 px-3 py-1.5"
                                 style="grid-template-columns: minmax(220px, 1.8fr) repeat(3, minmax(100px, 1fr)) minmax(90px, .7fr) 70px;">
                            <div class="min-w-0">
                                <div class="min-w-0">
                                    <div class="font-semibold leading-tight text-slate-900" style="font-size: 11px;">{{ $techo->fuente->etiqueta() }}</div>
                                    <div class="flex flex-wrap items-center gap-1.5 text-slate-500" style="font-size: 9px;">
                                        <span>{{ number_format((int) $techo->lineas_count, 0, ',', '.') }} línea(s) de pasiva</span>
                                        @if($techo->valor_ajuste !== null)<span class="status status-pending_review">Ajustado</span>@endif
                                    </div>
                                </div>
                            </div>

                                @foreach($rubrosFinancieros as $clave => $rubro)
                                    @php($techoValor = $techoRubro($techo, $clave))
                                    <strong class="whitespace-nowrap text-slate-950" style="font-size: 12px;">{{ $pesosDosDecimales($techoValor) }}</strong>
                                @endforeach

                                <strong class="whitespace-nowrap text-slate-950" style="font-size: 12px;">{{ number_format($porcentajeTechoFuente, 1, ',', '.') }}%</strong>

                                <div class="flex shrink-0 items-center justify-end gap-1.5">
                                    @if($techo->historial->count() > 0)
                                        <button type="button"
                                                class="count-detail-trigger inline-flex h-7 w-7 items-center justify-center rounded-full border border-slate-200 bg-white text-emerald-700 shadow-sm hover:bg-emerald-50"
                                                data-count-detail-url="{{ route('intelligence.reporte-mensual.proyectos.detalle', $rutaBase + ['relacion' => 'historial_techos', 'techo' => $techo->id]) }}"
                                                aria-haspopup="dialog"
                                                aria-controls="count-detail-dialog"
                                                title="Ver historial del techo">
                                            <span class="sr-only">Ver historial del techo</span>
                                            <span class="text-xs font-black">{{ $techo->historial->count() }}</span>
                                        </button>
                                    @else
                                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-400" title="Sin historial">0</span>
                                    @endif
                                    @can('ajustar', $techo)
                                        <button type="button"
                                                class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-amber-200 bg-amber-50 text-amber-700 shadow-sm hover:bg-amber-100"
                                                data-adjustment-modal-target="ajuste-techo-{{ $techo->id }}"
                                                title="Ajuste excepcional">
                                            <span class="sr-only">Ajuste excepcional</span>
                                            ✎
                                        </button>
                                    @endcan
                                </div>
                            </div>
                        @empty
                            <p class="px-4 py-6 text-center text-sm text-slate-500">Este proyecto no tiene techos por fuente registrados.</p>
                        @endforelse
                    </div>

                    @if($techos->isNotEmpty())
                        <div class="grid items-center gap-3 border-t border-slate-200 bg-slate-50 px-3 py-1.5"
                             style="grid-template-columns: minmax(220px, 1.8fr) repeat(3, minmax(100px, 1fr)) minmax(90px, .7fr) 70px; font-size: 11px;">
                            <strong class="text-slate-950">Total del techo</strong>
                            @foreach($rubrosFinancieros as $clave => $rubro)
                                <strong class="whitespace-nowrap text-slate-950">{{ $pesosDosDecimales((float) ($totalTechoPorRubro[$clave] ?? 0)) }}</strong>
                            @endforeach
                            <strong class="whitespace-nowrap text-slate-950">{{ number_format($porcentajeEjecucionTecho, 1, ',', '.') }}%</strong>
                            <span></span>
                        </div>
                        <div class="grid items-center gap-3 border-t border-slate-200 bg-emerald-50/60 px-3 py-1.5"
                             style="grid-template-columns: minmax(220px, 1.8fr) repeat(3, minmax(100px, 1fr)) minmax(90px, .7fr) 70px; font-size: 11px;">
                            <strong class="text-emerald-950">Total reportado por metas</strong>
                            <strong class="whitespace-nowrap text-emerald-950">{{ $pesosDosDecimales($totalProgramadoFinanciero) }}</strong>
                            <strong class="whitespace-nowrap text-emerald-950">{{ $pesosDosDecimales($totalComprometido) }}</strong>
                            <strong class="whitespace-nowrap text-emerald-950">{{ $pesosDosDecimales($totalObligado) }}</strong>
                            <strong class="whitespace-nowrap text-emerald-950">{{ number_format($porcentajeEjecucionReportada, 1, ',', '.') }}%</strong>
                            <span></span>
                        </div>
                        @if($diferenciasTechoReporte->isNotEmpty())
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-amber-200 bg-amber-50 px-3 py-2 text-amber-900" role="alert" style="font-size: 10px;">
                                <strong class="shrink-0">⚠ El reporte por metas no coincide con el techo.</strong>
                                @foreach($diferenciasTechoReporte as $dato)
                                    <span>
                                        <strong>{{ $dato['label'] }}:</strong>
                                        {{ $dato['diferencia'] > 0 ? 'faltan' : 'excede por' }}
                                        {{ $pesosDosDecimales(abs($dato['diferencia'])) }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>

        @foreach($techos as $techo)
            @can('ajustar', $techo)
                <dialog id="ajuste-techo-{{ $techo->id }}" class="w-full max-w-xl rounded-3xl border border-slate-200 p-0 shadow-2xl backdrop:bg-slate-950/50">
                    <form method="post" action="{{ route('intelligence.reporte-mensual.techos.ajustar', $techo) }}" enctype="multipart/form-data" class="bg-white">
                        @csrf
                        <div class="border-b border-slate-100 px-6 py-4">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <p class="eyebrow">Ajuste excepcional</p>
                                    <h3 class="text-xl font-bold text-slate-950">{{ $techo->fuente->etiqueta() }}</h3>
                                    <p class="mt-1 text-sm text-slate-500">Use esta opción solo si el techo calculado desde la pasiva requiere corrección soportada.</p>
                                </div>
                                <button type="button" class="btn-small" data-adjustment-modal-close>Cerrar</button>
                            </div>
                        </div>
                        <div class="space-y-4 px-6 py-5">
                            <label class="field"><span>Asignado</span><input type="number" step="0.01" min="0" name="valor" value="{{ old('valor', $techo->valorReferencia('asignado')) }}" required></label>
                            <label class="field"><span>Comprometido</span><input type="number" step="0.01" min="0" name="comprometido" value="{{ old('comprometido', $techo->valorReferencia('comprometido')) }}" required></label>
                            <label class="field"><span>Obligado</span><input type="number" step="0.01" min="0" name="obligado" value="{{ old('obligado', $techo->valorReferencia('obligado')) }}" required></label>
                            <label class="field"><span>Motivo</span><textarea name="motivo" rows="3" required minlength="10">{{ old('motivo') }}</textarea></label>
                            <label class="field"><span>Soporte</span><input type="file" name="soporte" required></label>
                            <div class="flex justify-end gap-2">
                                <button type="button" class="btn-secondary" data-adjustment-modal-close>Cancelar</button>
                                <button class="btn-primary">Guardar ajuste</button>
                            </div>
                        </div>
                    </form>
                </dialog>
            @endcan
        @endforeach
    </section>

    <section class="panel space-y-3" style="padding: 12px;">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-bold text-slate-950">Reporte de Ejecución por meta producto</h2>
            <span class="text-slate-500" style="font-size: 11px;">Guarde cada meta por separado. El sistema controla los techos acumulados por fuente.</span>
        </div>
        @if($actividades->isEmpty())
            <p class="text-sm text-slate-500">Primero vincule el proyecto con sus metas producto desde la carga masiva de relaciones.</p>
        @else
            <div class="space-y-3">
                @php($fila = 0)
                @foreach($actividades as $actividad)
                        @php($avance = $avances->get($actividad->id))
                        @php($tieneAvanceFisico = (bool) ($avance?->reportado_fisico ?? false))
                        @php($tieneObservacion = $avance && trim((string) $avance->descripcion) !== '')
                        @php($cantidadProgramadaFisica = (float) ($actividad->cantidad_programada ?? 0))
                        @php($avanceActualFisico = $avance ? (float) $avance->cantidad : 0.0)
                        @php($porcentajeFisico = $cantidadProgramadaFisica > 0 ? min(100, ($avanceActualFisico / $cantidadProgramadaFisica) * 100) : 0)
                        @php($formatoFisicoResumen = fn (float $valor): string => rtrim(rtrim(number_format($valor, 4, ',', '.'), '0'), ',') ?: '0')
                        @php($programadoActividad = (float) $actividad->programaciones->whereIn('fuente_financiacion_id', $techos->pluck('fuente_financiacion_id'))->sum('valor_asignado'))
                        @php($comprometidoActividad = (float) $techos->sum(fn ($techo) => (float) ($ejecuciones->get($actividad->id.'-'.$techo->fuente_financiacion_id)?->comprometido ?? 0)))
                        @php($obligadoActividad = (float) $techos->sum(fn ($techo) => (float) ($ejecuciones->get($actividad->id.'-'.$techo->fuente_financiacion_id)?->obligado ?? 0)))
                        @php($porcentajeFinanciero = $programadoActividad > 0 ? ($comprometidoActividad / $programadoActividad) * 100 : 0)
                        @php($metaFinancieraGuardada = $techos->every(fn ($techo): bool => $ejecuciones->has($actividad->id.'-'.$techo->fuente_financiacion_id)))
                        <details class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 bg-slate-50 px-3 py-2 marker:hidden">
                                <div class="min-w-0">
                                    <h3 class="font-semibold leading-snug text-slate-900" style="font-size: 13px;" title="{{ $actividad->metaProducto?->codigo ? $actividad->metaProducto->codigo.' — '.$actividad->metaProducto->nombre : $actividad->etiqueta() }}">
                                        {{ $actividad->metaProducto?->codigo ? $actividad->metaProducto->codigo.' — '.$actividad->metaProducto->nombre : $actividad->etiqueta() }}
                                    </h3>
                                    <p class="mt-0.5 text-slate-500" style="font-size: 10px;">
                                        Avance financiero {{ number_format($porcentajeFinanciero, 1, ',', '.') }}% · Meta física {{ number_format($porcentajeFisico, 1, ',', '.') }}%
                                    </p>
                                </div>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <span class="status {{ $metaFinancieraGuardada ? 'status-approved' : 'status-pending_review' }}">{{ $metaFinancieraGuardada ? 'Financiero guardado' : 'Financiero pendiente' }}</span>
                                    <button type="button" class="btn-small {{ $tieneAvanceFisico ? 'border-emerald-300 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' : '' }}" data-physical-modal-target="meta-fisica-{{ $actividad->id }}">
                                        {{ $puedeEditar ? ($tieneAvanceFisico ? 'Actualizar avance físico' : 'Reportar avance físico') : 'Ver avance físico' }}
                                    </button>
                                    @if($puedeEditar)
                                        <button type="button" class="btn-small {{ $tieneObservacion ? 'border-amber-300 bg-amber-50 text-amber-700 hover:bg-amber-100' : '' }}" data-observation-modal-target="meta-observacion-{{ $actividad->id }}">
                                            {{ $tieneObservacion ? 'Actualizar observación' : 'Agregar observación' }}
                                        </button>
                                    @endif
                                </div>
                            </summary>
                            <form method="post" action="{{ route('intelligence.reporte-mensual.proyectos.ejecucion.update', $rutaBase) }}" class="p-3">
                                @csrf
                                @method('PUT')
                                <div class="overflow-x-auto rounded-xl border border-slate-200">
                                    <div style="min-width: 850px;">
                                        <div class="grid gap-3 border-b border-slate-200 bg-slate-50 px-3 py-2 font-semibold uppercase tracking-wide text-slate-500"
                                             style="grid-template-columns: minmax(230px, 1.6fr) repeat(3, minmax(125px, 1fr)); font-size: 10px;">
                                            <span>Fuente de financiación</span>
                                            <span>Asignado</span>
                                            <span>Comprometido</span>
                                            <span>Obligado</span>
                                        </div>
                                        <div class="divide-y divide-slate-100">
                                            @foreach($techos as $techo)
                                                @php($ejecucion = $ejecuciones->get($actividad->id.'-'.$techo->fuente_financiacion_id))
                                                @php($programado = $actividad->programaciones->firstWhere('fuente_financiacion_id', $techo->fuente_financiacion_id))
                                                @php($programadoValor = (float) ($programado?->valor_asignado ?? 0))
                                                <div class="grid items-center gap-3 px-3 py-2"
                                                     style="grid-template-columns: minmax(230px, 1.6fr) repeat(3, minmax(125px, 1fr));">
                                                    <div class="min-w-0">
                                                        <p class="font-semibold leading-snug text-slate-900" style="font-size: 11px;" title="{{ $techo->fuente->etiqueta() }}">{{ $techo->fuente->etiqueta() }}</p>
                                                        <input type="hidden" name="ejecucion[{{ $fila }}][actividad_id]" value="{{ $actividad->id }}">
                                                        <input type="hidden" name="ejecucion[{{ $fila }}][fuente_financiacion_id]" value="{{ $techo->fuente_financiacion_id }}">
                                                    </div>
                                                    <label>
                                                        <span class="sr-only">Asignado</span>
                                                        <input data-execution-currency-visible class="w-full rounded-lg border border-slate-300 bg-white px-2 text-right text-slate-950"
                                                               style="height: 32px; font-size: 12px;"
                                                               type="text"
                                                               inputmode="decimal"
                                                               value="{{ old("ejecucion.$fila.programado", $programadoValor) }}"
                                                               @disabled(! $puedeEditar)>
                                                        <input data-execution-currency-hidden type="hidden" name="ejecucion[{{ $fila }}][programado]" value="{{ old("ejecucion.$fila.programado", $programadoValor) }}" @disabled(! $puedeEditar)>
                                                    </label>
                                                    @foreach(['comprometido' => 'Comprometido', 'obligado' => 'Obligado'] as $campo => $label)
                                                        <label>
                                                            <span class="sr-only">{{ $label }}</span>
                                                            <input data-execution-currency-visible class="w-full rounded-lg border border-slate-300 bg-white px-2 text-right text-slate-950"
                                                                   style="height: 32px; font-size: 12px;"
                                                                   type="text"
                                                                   inputmode="decimal"
                                                                   value="{{ old("ejecucion.$fila.$campo", $ejecucion?->{$campo} ?? 0) }}"
                                                                   @disabled(! $puedeEditar)>
                                                            <input data-execution-currency-hidden type="hidden" name="ejecucion[{{ $fila }}][{{ $campo }}]" value="{{ old("ejecucion.$fila.$campo", $ejecucion?->{$campo} ?? 0) }}" @disabled(! $puedeEditar)>
                                                        </label>
                                                    @endforeach
                                                </div>
                                                @php($fila++)
                                            @endforeach
                                        </div>
                                        <div class="grid items-center gap-3 border-t border-slate-200 bg-slate-50 px-3 py-2"
                                             style="grid-template-columns: minmax(230px, 1.6fr) repeat(3, minmax(125px, 1fr)); font-size: 11px;">
                                            <strong class="text-slate-950">Total meta producto · {{ number_format($porcentajeFinanciero, 1, ',', '.') }}%</strong>
                                            <strong class="whitespace-nowrap">{{ $pesos($programadoActividad) }}</strong>
                                            <strong class="whitespace-nowrap">{{ $pesos($comprometidoActividad) }}</strong>
                                            <strong class="whitespace-nowrap">{{ $pesos($obligadoActividad) }}</strong>
                                        </div>
                                    </div>
                                </div>
                                @if($puedeEditar)
                                    <div class="mt-2 flex justify-end">
                                        <button class="btn-primary">Guardar esta meta producto</button>
                                    </div>
                                @endif
                            </form>
                        </details>
                @endforeach
            </div>
        @endif
    </section>

    @foreach($actividades as $actividad)
        @php($avance = $avances->get($actividad->id))
        @php($cantidadProgramadaFisica = (float) ($actividad->cantidad_programada ?? 0))
        @php($avanceActualFisico = $avance ? (float) $avance->cantidad : 0.0)
        @php($saldoFisico = max(0, $cantidadProgramadaFisica - $avanceActualFisico))
        @php($formatoFisico = fn (float $valor): string => rtrim(rtrim(number_format($valor, 4, ',', '.'), '0'), ',') ?: '0')
        <dialog id="meta-fisica-{{ $actividad->id }}"
                class="w-full max-w-4xl overflow-hidden rounded-2xl border border-slate-200 p-0 shadow-2xl backdrop:bg-slate-950/55"
                style="position: fixed; inset: 0; margin: auto; width: min(920px, calc(100vw - 32px)); max-height: calc(100vh - 32px);">
            <div class="flex max-h-[calc(100vh-32px)] flex-col bg-white">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-4 py-3">
                    <div class="min-w-0">
                        <p class="font-bold uppercase tracking-[0.16em] text-emerald-700" style="font-size: 9px;">Reporte de avance físico</p>
                        <h2 class="mt-0.5 font-bold leading-snug text-slate-950" style="font-size: 14px;">
                            {{ $actividad->metaProducto?->codigo ? $actividad->metaProducto->codigo.' — '.$actividad->metaProducto->nombre : $actividad->etiqueta() }}
                        </h2>
                    </div>
                    <button type="button" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-slate-200 text-lg font-bold text-slate-500 hover:bg-slate-50" data-physical-modal-close aria-label="Cerrar">×</button>
                </div>

                <div class="space-y-3 overflow-y-auto p-4">
                    <dl class="grid rounded-xl border border-slate-200 bg-slate-50 px-3 py-2"
                        style="grid-template-columns: repeat(4, minmax(120px, 1fr)); gap: 12px;">
                        <div><dt class="font-semibold uppercase tracking-wide text-slate-500" style="font-size: 9px;">Programado físico</dt><dd class="mt-0.5 font-bold text-slate-950" style="font-size: 12px;">{{ $formatoFisico($cantidadProgramadaFisica) }} {{ $actividad->unidad_medida }}</dd></div>
                        <div><dt class="font-semibold uppercase tracking-wide text-slate-500" style="font-size: 9px;">Reportado</dt><dd class="mt-0.5 font-bold text-slate-950" style="font-size: 12px;">{{ $formatoFisico($avanceActualFisico) }} {{ $actividad->unidad_medida }}</dd></div>
                        <div><dt class="font-semibold uppercase tracking-wide text-slate-500" style="font-size: 9px;">Saldo</dt><dd class="mt-0.5 font-bold text-slate-950" style="font-size: 12px;">{{ $formatoFisico($saldoFisico) }} {{ $actividad->unidad_medida }}</dd></div>
                        <div><dt class="font-semibold uppercase tracking-wide text-slate-500" style="font-size: 9px;">Fecha del reporte</dt><dd class="mt-0.5 font-bold text-slate-950" style="font-size: 12px;">{{ $avance?->fecha_ejecucion?->format('d/m/Y') ?? 'Sin reporte' }}</dd></div>
                    </dl>

                    @if($avance?->descripcion)
                        <div class="rounded-xl border border-slate-200 px-3 py-2 text-slate-700" style="font-size: 11px;"><strong>Descripción:</strong> {{ $avance->descripcion }}</div>
                    @endif

                    @if($avance && $avance->evidencias->isNotEmpty())
                        <section class="overflow-hidden rounded-xl border border-slate-200">
                            <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-3 py-1.5">
                                <h3 class="font-semibold uppercase tracking-wide text-slate-600" style="font-size: 10px;">Evidencias y enlaces</h3>
                                <span class="font-semibold text-slate-500" style="font-size: 10px;">{{ $avance->evidencias->count() }} registro(s)</span>
                            </div>
                            <ul class="divide-y divide-slate-100">
                                @foreach($avance->evidencias as $evidencia)
                                    <li class="flex items-center justify-between gap-3 px-3 py-2">
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-slate-900" style="font-size: 11px;" title="{{ $evidencia->path }}">{{ $evidencia->disk === 'url' ? 'Carpeta de evidencia en Drive' : $evidencia->nombre_original }}</p>
                                            <p class="text-slate-500" style="font-size: 9px;">{{ $evidencia->subidoPor?->name }} · {{ $evidencia->created_at->format('d/m/Y H:i') }}</p>
                                        </div>
                                        <div class="flex shrink-0 items-center gap-1.5">
                                            @if($evidencia->disk === 'url')
                                                <a class="btn-small" href="{{ $evidencia->path }}" target="_blank" rel="noopener">Abrir carpeta</a>
                                            @else
                                                <a class="btn-small" href="{{ route('intelligence.reporte-mensual.evidencias.preview', $evidencia) }}" target="_blank" rel="noopener">Ver archivo</a>
                                                <a class="btn-small" href="{{ route('intelligence.reporte-mensual.evidencias.show', $evidencia) }}">Descargar</a>
                                            @endif
                                            @can('delete', $evidencia)
                                                <form method="post" action="{{ route('intelligence.reporte-mensual.evidencias.destroy', $evidencia) }}">@csrf @method('DELETE')<button class="btn-small">Quitar</button></form>
                                            @endcan
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @elseif($avance && (float) $avance->cantidad > 0 && $actividad->exigeEvidencia())
                        <p class="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-red-700" style="font-size: 11px;">Falta la evidencia de este avance.</p>
                    @elseif($avance && (float) $avance->cantidad > 0)
                        <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-emerald-700" style="font-size: 11px;">Avance histórico validado; no requiere evidencia.</p>
                    @endif

                    @if($puedeEditar)
                        <form method="post" action="{{ route('intelligence.reporte-mensual.proyectos.avances.store', [$seguimiento, $proyecto, $actividad, 'dependencia' => $reporte->dependencia_id]) }}" enctype="multipart/form-data" class="space-y-2 border-t border-slate-200 pt-3" data-physical-form data-programado="{{ $cantidadProgramadaFisica }}">
                            @csrf
                            <div class="grid gap-2" style="grid-template-columns: minmax(140px, .8fr) minmax(160px, .9fr) minmax(300px, 2fr);">
                                <label class="field"><span>Cantidad del periodo</span><input data-physical-quantity type="number" step="0.0001" min="0" name="cantidad" value="{{ $avance ? (float) $avance->cantidad : 0 }}" required></label>
                                <label class="field"><span>Fecha de ejecución</span><input type="date" name="fecha_ejecucion" value="{{ $avance?->fecha_ejecucion?->toDateString() ?? $seguimiento->fecha_corte->toDateString() }}" max="{{ $seguimiento->fecha_corte->toDateString() }}"></label>
                                <label class="field"><span>Descripción del avance</span><input type="text" name="descripcion" value="{{ $avance?->descripcion }}"></label>
                            </div>
                            <div class="grid items-end gap-2" style="grid-template-columns: minmax(280px, 1.5fr) minmax(280px, 1.5fr) auto;">
                                <label class="field">
                                    <span>Enlace de carpeta de Drive {{ $actividad->exigeEvidencia() ? '' : '(opcional)' }}</span>
                                    <input type="url" name="evidencia_url" placeholder="https://drive.google.com/drive/folders/...">
                                </label>
                                <label class="field"><span>Descripción del enlace</span><input type="text" name="descripcion_evidencia"></label>
                                <button class="btn-primary whitespace-nowrap">Guardar avance físico</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </dialog>
    @endforeach

    @foreach($actividades as $actividad)
        @php($avance = $avances->get($actividad->id))
        <dialog id="meta-observacion-{{ $actividad->id }}"
                class="w-full max-w-xl overflow-hidden rounded-2xl border border-slate-200 p-0 shadow-2xl backdrop:bg-slate-950/55"
                style="position: fixed; inset: 0; margin: auto; width: min(560px, calc(100vw - 32px));">
            <form method="post" action="{{ route('intelligence.reporte-mensual.proyectos.observaciones.store', [$seguimiento, $proyecto, $actividad, 'dependencia' => $reporte->dependencia_id]) }}" class="bg-white">
                @csrf
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-4 py-3">
                    <div class="min-w-0">
                        <p class="font-bold uppercase tracking-[0.16em] text-emerald-700" style="font-size: 9px;">Observación</p>
                        <h2 class="mt-0.5 font-bold leading-snug text-slate-950" style="font-size: 14px;">{{ $actividad->metaProducto?->codigo ? $actividad->metaProducto->codigo.' — '.$actividad->metaProducto->nombre : $actividad->etiqueta() }}</h2>
                    </div>
                    <button type="button" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-slate-200 text-lg font-bold text-slate-500 hover:bg-slate-50" data-observation-modal-close aria-label="Cerrar">×</button>
                </div>
                <div class="space-y-3 p-4">
                    <label class="field"><span>Observación de la meta producto</span><textarea name="observacion" rows="5" required placeholder="Escriba una observación para este reporte...">{{ $avance?->descripcion }}</textarea></label>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn-secondary" data-observation-modal-close>Cancelar</button>
                        <button class="btn-primary">Guardar observación</button>
                    </div>
                </div>
            </form>
        </dialog>
    @endforeach

    @if($seguimiento->usaDistribucionFinanciera() && $proyecto->requiereFocalizacionMensual())
        @php($distribucionPorClave = $distribuciones->keyBy(fn ($fila) => ($fila->actividad_id ?? 'proyecto').'-'.$fila->municipio_id))
        <section class="panel space-y-3">
            <div class="panel-head"><h2>Regionalización y población atendida por municipio</h2><span>{{ $regionalizaPorMeta ? 'Distribuya las metas producto seleccionadas.' : 'Distribuya el total del proyecto.' }} Registre el comprometido y sus beneficiarios.</span></div>
            @unless($regionalizaPorMeta)
            <div class="grid gap-2 rounded-xl border border-emerald-100 bg-emerald-50 px-3 py-2 text-xs sm:grid-cols-4">
                <div><span class="block uppercase tracking-wide text-slate-500">Techo comprometido de la pasiva</span><strong class="text-sm text-slate-900">{{ $pesos($totalTechoPorRubro['comprometido'] ?? 0) }}</strong></div>
                <div><span class="block uppercase tracking-wide text-slate-500">Comprometido reportado</span><strong class="text-sm text-slate-900">{{ $pesos($totalComprometido) }}</strong></div>
                <div><span class="block uppercase tracking-wide text-slate-500">Pendiente por distribuir</span><strong id="distribucion-restante" data-total-comprometido="{{ $totalComprometido }}" class="text-sm {{ abs((float) ($totalComprometido ?? 0) - (float) ($distribuciones->sum('comprometido') ?? 0)) > 0.01 ? 'text-amber-700' : 'text-emerald-700' }}">{{ $pesos((float) $totalComprometido - (float) $distribuciones->sum('comprometido')) }}</strong></div>
                <div><span class="block uppercase tracking-wide text-slate-500">Total atendido</span><strong class="text-sm text-slate-900" data-distribucion-total-atendido>{{ number_format((int) $distribuciones->sum('cantidad'), 0, ',', '.') }} personas</strong></div>
            </div>
            @endunless
            <form method="post" action="{{ route('intelligence.reporte-mensual.proyectos.distribucion.update', $rutaBase) }}" class="space-y-3" data-distribucion-form>
                @csrf @method('PUT')
                <input type="hidden" name="unidad_focalizacion" value="personas" data-distribucion-unidad>
                @php($indiceDistribucion = 0)
                <details class="rounded-xl border border-slate-200 bg-white" data-distribucion-details>
                    <summary class="cursor-pointer px-3 py-2 text-sm font-semibold text-slate-700">Abrir municipios para distribuir el comprometido</summary>
                    <div class="space-y-3 border-t border-slate-100 p-3">
                        @foreach(($regionalizaPorMeta ? $actividadesRegionalizadas : [null]) as $actividadDistribucion)
                            @if($actividadDistribucion)
                                <h3 class="text-xs font-semibold text-slate-600">{{ $actividadDistribucion->etiqueta() }}</h3>
                                @php($techoComprometidoMeta = (float) $techos->sum(fn ($techo) => (float) ($ejecuciones->get($actividadDistribucion->id.'-'.$techo->fuente_financiacion_id)?->comprometido ?? 0)))
                                @php($distribuidoMeta = (float) $distribuciones->where('actividad_id', $actividadDistribucion->id)->sum('comprometido'))
                                <div class="grid gap-2 rounded-lg border border-emerald-100 bg-emerald-50 px-3 py-2 text-xs sm:grid-cols-4" data-distribucion-meta="{{ $actividadDistribucion->id }}">
                                    <div><span class="block uppercase tracking-wide text-slate-500">Techo comprometido de la meta</span><strong class="text-sm text-slate-900">{{ $pesos($techoComprometidoMeta) }}</strong></div>
                                    <div><span class="block uppercase tracking-wide text-slate-500">Comprometido reportado</span><strong class="text-sm text-slate-900">{{ $pesos($techoComprometidoMeta) }}</strong></div>
                                    <div><span class="block uppercase tracking-wide text-slate-500">Pendiente por distribuir</span><strong data-distribucion-meta-pendiente data-total-comprometido="{{ $techoComprometidoMeta }}" class="text-sm {{ abs($techoComprometidoMeta - $distribuidoMeta) > 0.01 ? 'text-amber-700' : 'text-emerald-700' }}">{{ $pesos($techoComprometidoMeta - $distribuidoMeta) }}</strong></div>
                                    <div><span class="block uppercase tracking-wide text-slate-500">Total atendido</span><strong class="text-sm text-slate-900" data-distribucion-meta-total="{{ $actividadDistribucion->id }}">{{ number_format((int) $distribuciones->where('actividad_id', $actividadDistribucion->id)->sum('cantidad'), 0, ',', '.') }} personas</strong></div>
                                </div>
                            @endif
                            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                @foreach($municipios as $municipio)
                                    @php($claveDistribucion = ($actividadDistribucion?->id ?? 'proyecto').'-'.$municipio->id)
                                    @php($actualDistribucion = $distribucionPorClave->get($claveDistribucion))
                                    <div class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-2 text-xs">
                                        <span class="mb-1 block truncate font-medium text-slate-700" title="{{ $municipio->nombre }}">{{ $municipio->nombre }}</span>
                                        <input type="hidden" name="distribucion[{{ $indiceDistribucion }}][actividad_id]" value="{{ $actividadDistribucion?->id }}">
                                        <input type="hidden" name="distribucion[{{ $indiceDistribucion }}][municipio_id]" value="{{ $municipio->id }}">
                                        @php($valorComprometido = $actualDistribucion ? (float) $actualDistribucion->comprometido : 0)
                                        <label class="block"><span class="mb-1 block text-[9px] uppercase tracking-wide text-slate-500">Comprometido</span><input data-distribucion-comprometido data-distribucion-actividad="{{ $actividadDistribucion?->id ?? 'proyecto' }}" data-currency-visible class="w-full rounded border border-slate-300 bg-white px-1.5 py-1 text-right" type="text" inputmode="decimal" value="{{ $valorComprometido }}" @disabled(! $puedeEditar)><input data-currency-hidden type="hidden" name="distribucion[{{ $indiceDistribucion }}][comprometido]" value="{{ $valorComprometido }}" @disabled(! $puedeEditar)></label>
                                        <label class="mt-2 block" data-distribucion-cantidad-wrap><span class="mb-1 block text-[9px] uppercase tracking-wide text-slate-500" data-distribucion-cantidad-label>Población atendida</span><input class="w-full rounded border border-slate-300 bg-white px-1.5 py-1 text-right" type="number" step="1" min="1" name="distribucion[{{ $indiceDistribucion }}][cantidad]" value="{{ $actualDistribucion && $actualDistribucion->cantidad > 0 ? $actualDistribucion->cantidad : ($poblacionDistribucionPrevia[$claveDistribucion] ?? '') }}" data-distribucion-cantidad @disabled(! $puedeEditar)></label>
                                        <p class="mt-2 hidden rounded bg-emerald-50 px-2 py-1 text-center font-semibold text-emerald-700" data-distribucion-municipio-auto>Se cuenta automáticamente si tiene recurso.</p>
                                    </div>
                                    @php($indiceDistribucion++)
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </details>
                <div class="grid gap-3 md:grid-cols-[1fr_auto] md:items-end">
                    <label class="field"><span>Justificación del cambio frente al corte anterior</span><textarea name="justificacion_focalizacion" rows="2" @disabled(! $puedeEditar)>{{ old('justificacion_focalizacion', $reporte->justificacion_focalizacion) }}</textarea></label>
                    @if($puedeEditar)<button class="btn-primary">Guardar regionalización</button>@endif
                </div>
            </form>
        </section>
    @endif

    @if($proyectoTrazadores->isNotEmpty())
        <details class="panel space-y-4">
            <summary class="panel-head cursor-pointer list-none marker:hidden">
                <div><h2>Distribución por trazadores presupuestales</h2><span>Valores acumulados al corte. El saldo no distribuido se calcula como “Sin trazador”.</span></div>
                <span class="status {{ $reporte->trazadores_confirmados_at ? 'status-approved' : 'status-pending_review' }}">{{ $reporte->trazadores_confirmados_at ? 'Trazadores confirmados' : 'Trazadores pendientes' }}</span>
            </summary>
            <form method="post" action="{{ route('intelligence.reporte-mensual.proyectos.trazadores.update', $rutaBase) }}" class="space-y-5" data-trazadores-form>
                @csrf @method('PUT')
                @php($indiceTrazador = 0)
                <div class="space-y-3">
                    @foreach($proyectoTrazadores as $proyectoTrazador)
                        <details class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 bg-slate-50 px-4 py-3 marker:hidden">
                                <div class="min-w-0">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-emerald-600">Trazador presupuestal</p>
                                    <h3 class="font-semibold leading-snug text-slate-900" style="font-size: 13px;">{{ $proyectoTrazador->trazador->codigo }} — {{ $proyectoTrazador->trazador->nombre }}</h3>
                                    <p class="mt-0.5 text-slate-500" style="font-size: 10px;">{{ $proyectoTrazador->politicaPublica?->nombre ?? 'Sin política pública' }}</p>
                                </div>
                                <span class="status">{{ $proyectoTrazador->categorias->count() }} {{ $proyectoTrazador->categorias->count() === 1 ? 'categoría' : 'categorías' }}</span>
                            </summary>
                            <div class="space-y-2 border-t border-slate-200 p-3">
                                @foreach($proyectoTrazador->categorias as $asociacionCategoria)
                                    <details class="overflow-hidden rounded-lg border border-slate-200 bg-white">
                                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-3 py-2 marker:hidden">
                                            <div class="min-w-0">
                                                <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400">Categoría</span>
                                                <strong class="text-xs text-slate-700">{{ $asociacionCategoria->categoria->nombre }}</strong>
                                            </div>
                                            <span class="text-[10px] text-slate-500">{{ $totalesTrazadores->count() }} {{ $totalesTrazadores->count() === 1 ? 'fuente' : 'fuentes' }}</span>
                                        </summary>
                                        <div class="overflow-x-auto border-t border-slate-100">
                                            <table class="min-w-full text-sm">
                                                <thead class="bg-slate-50 text-left text-[10px] uppercase tracking-wide text-slate-500">
                                                    <tr>
                                                        <th class="min-w-64 px-3 py-2">Fuente</th>
                                                        @foreach(['asignado', 'comprometido', 'obligado'] as $campo)
                                                            <th class="min-w-40 px-3 py-2 text-right">{{ $campo }}</th>
                                                        @endforeach
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-100">
                                                    @foreach($totalesTrazadores as $fuenteId => $totalFuente)
                                                        @php($claveTrazador = $proyectoTrazador->id.'-'.$asociacionCategoria->trazador_categoria_id.'-'.$fuenteId)
                                                        @php($actualTrazador = $distribucionesTrazadores->get($claveTrazador))
                                                        <tr data-trazador-fuente-row="{{ $fuenteId }}">
                                                            <td class="px-3 py-2 align-top">
                                                                <strong class="block text-xs text-slate-700">{{ $fuentesTrazadores->get($fuenteId)?->etiqueta() ?? 'Fuente '.$fuenteId }}</strong>
                                                                <input type="hidden" name="trazadores[{{ $indiceTrazador }}][proyecto_trazador_id]" value="{{ $proyectoTrazador->id }}">
                                                                <input type="hidden" name="trazadores[{{ $indiceTrazador }}][trazador_categoria_id]" value="{{ $asociacionCategoria->trazador_categoria_id }}">
                                                                <input type="hidden" name="trazadores[{{ $indiceTrazador }}][fuente_financiacion_id]" value="{{ $fuenteId }}">
                                                            </td>
                                                            @foreach(['asignado', 'comprometido', 'obligado'] as $campo)
                                                                <td class="px-3 py-2 text-right align-top">
                                                                    <input data-trazador-valor="{{ $campo }}" class="w-36 rounded-lg border border-slate-300 px-2 py-1 text-right" type="number" step="0.01" min="0" name="trazadores[{{ $indiceTrazador }}][{{ $campo }}]" value="{{ old("trazadores.$indiceTrazador.$campo", $actualTrazador ? (float) $actualTrazador->{$campo} : 0) }}" @disabled(! $puedeEditar)>
                                                                    <span class="mt-1 block whitespace-nowrap text-[9px] text-slate-400">Total fuente: {{ $pesosDosDecimales($totalFuente[$campo]) }}</span>
                                                                </td>
                                                            @endforeach
                                                        </tr>
                                                        @php($indiceTrazador++)
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </details>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </div>

                <details class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                    <summary class="cursor-pointer list-none bg-slate-50 px-4 py-3 marker:hidden">
                        <strong class="text-sm text-slate-800">Conciliación y saldo “Sin trazador” por fuente</strong>
                        <span class="ml-2 text-xs text-slate-500">Calculado con todas las categorías</span>
                    </summary>
                    <div class="space-y-3 border-t border-slate-200 p-3">
                        @foreach($totalesTrazadores as $fuenteId => $totalFuente)
                            <article class="overflow-hidden rounded-lg border border-slate-200" data-trazador-fuente-resumen="{{ $fuenteId }}">
                                <header class="bg-slate-50 px-3 py-2"><strong class="text-xs text-slate-800">{{ $fuentesTrazadores->get($fuenteId)?->etiqueta() ?? 'Fuente '.$fuenteId }}</strong></header>
                                <div class="overflow-x-auto">
                                    <table class="min-w-full text-xs">
                                        <thead class="text-right uppercase tracking-wide text-slate-500"><tr><th class="px-3 py-2 text-left">Concepto</th>@foreach(['asignado', 'comprometido', 'obligado'] as $campo)<th class="px-3 py-2">{{ $campo }}</th>@endforeach</tr></thead>
                                        <tbody>
                                            <tr class="border-t border-slate-100"><td class="px-3 py-2">Total financiero</td>@foreach(['asignado', 'comprometido', 'obligado'] as $campo)<td class="px-3 py-2 text-right">{{ $pesosDosDecimales($totalFuente[$campo]) }}</td>@endforeach</tr>
                                            <tr class="border-t border-slate-100 bg-slate-50 font-semibold"><td class="px-3 py-2">Sin trazador (calculado)</td>@foreach(['asignado', 'comprometido', 'obligado'] as $campo)<td class="px-3 py-2 text-right" data-trazador-residual="{{ $campo }}" data-total="{{ $totalFuente[$campo] }}">{{ $pesosDosDecimales($totalFuente[$campo]) }}</td>@endforeach</tr>
                                        </tbody>
                                    </table>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </details>
                <label class="field"><span>Justificación de disminuciones o reclasificaciones frente al corte anterior</span><textarea name="justificacion_trazadores" rows="2" @disabled(! $puedeEditar)>{{ old('justificacion_trazadores', $reporte->justificacion_trazadores) }}</textarea></label>
                @if($puedeEditar)<button class="btn-primary">Guardar y confirmar trazadores</button>@endif
            </form>
        </details>
    @endif

</div>

<script>
    document.querySelectorAll('[data-physical-modal-target]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const dialog = document.getElementById(button.dataset.physicalModalTarget);
            if (!dialog) return;
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        });
    });

    document.querySelectorAll('[data-physical-modal-close]').forEach((button) => {
        button.addEventListener('click', () => button.closest('dialog')?.close());
    });

    document.querySelectorAll('[data-physical-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const cantidad = Number(form.querySelector('[data-physical-quantity]')?.value || 0);
            const programado = Number(form.dataset.programado || 0);
            if (cantidad > programado + 0.0000001) {
                const unidad = form.closest('dialog')?.querySelector('h2')?.textContent?.trim() || 'esta meta';
                const continuar = window.confirm(
                    `El avance físico reportado (${cantidad}) supera la programación física (${programado}) de ${unidad}. ¿Desea guardar de todas formas?`,
                );
                if (!continuar) event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-observation-modal-target]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const dialog = document.getElementById(button.dataset.observationModalTarget);
            if (!dialog) return;
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        });
    });

    document.querySelectorAll('[data-observation-modal-close]').forEach((button) => {
        button.addEventListener('click', () => button.closest('dialog')?.close());
    });

    document.querySelectorAll('[data-financial-toggle]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const details = button.closest('details');
            if (details) details.open = true;
        });
    });

    document.querySelectorAll('[data-adjustment-modal-target]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const dialog = document.getElementById(button.dataset.adjustmentModalTarget);
            if (!dialog) return;
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        });
    });

    document.querySelectorAll('[data-adjustment-modal-close]').forEach((button) => {
        button.addEventListener('click', () => button.closest('dialog')?.close());
    });

    const formatearValor = (valor) => new Intl.NumberFormat('es-CO', { maximumFractionDigits: 2 }).format(Number(valor || 0));
    const convertirNumero = (texto) => {
        let valor = String(texto || '').trim().replace(/[^0-9,.-]/g, '');
        if (valor.includes(',')) {
            valor = valor.replace(/\./g, '').replace(',', '.');
        } else if ((valor.match(/\./g) || []).length > 1) {
            valor = valor.replace(/\./g, '');
        } else if (valor.includes('.') && valor.split('.')[1].length > 2) {
            valor = valor.replace('.', '');
        }
        return Number(valor) || 0;
    };
    document.querySelectorAll('[data-execution-currency-visible]').forEach((input) => {
        const oculto = input.parentElement.querySelector('[data-execution-currency-hidden]');
        if (!oculto) return;
        input.value = formatearValor(oculto.value);
        input.addEventListener('input', () => { oculto.value = convertirNumero(input.value).toFixed(2); });
        input.addEventListener('blur', () => { input.value = formatearValor(oculto.value); });
    });

    const restante = document.getElementById('distribucion-restante');
    const formularioDistribucion = document.querySelector('[data-distribucion-form]');
    const unidadDistribucion = formularioDistribucion?.querySelector('[data-distribucion-unidad]');
    const totalAtendidoDistribucion = document.querySelector('[data-distribucion-total-atendido]');
    const actualizarTotalAtendido = () => {
        if (!formularioDistribucion || !unidadDistribucion) return;
        let total = 0;
        const totalesPorMeta = new Map();
        formularioDistribucion.querySelectorAll('[data-distribucion-cantidad]').forEach((input) => {
            const tarjeta = input.closest('.rounded-lg');
            const visible = tarjeta?.querySelector('[data-distribucion-comprometido]');
            const cantidad = Number(input.value || 0);
            const actividad = visible?.dataset.distribucionActividad || 'proyecto';
            total += cantidad;
            totalesPorMeta.set(actividad, (totalesPorMeta.get(actividad) || 0) + cantidad);
        });
        const formatearTotal = (valor) => `${new Intl.NumberFormat('es-CO', { maximumFractionDigits: 0 }).format(valor)} personas`;
        if (totalAtendidoDistribucion) totalAtendidoDistribucion.textContent = formatearTotal(total);
        formularioDistribucion.querySelectorAll('[data-distribucion-meta-total]').forEach((elemento) => {
            elemento.textContent = formatearTotal(totalesPorMeta.get(elemento.dataset.distribucionMetaTotal) || 0);
        });
    };
    const actualizarUnidadDistribucion = () => {
        if (!formularioDistribucion || !unidadDistribucion) return;
        const esMunicipios = unidadDistribucion.value === 'municipios';
        const etiqueta = unidadDistribucion.value === 'familias' ? 'Familias atendidas' : 'Personas atendidas';
        formularioDistribucion.querySelectorAll('[data-distribucion-cantidad-wrap]').forEach((elemento) => elemento.classList.toggle('hidden', esMunicipios));
        formularioDistribucion.querySelectorAll('[data-distribucion-municipio-auto]').forEach((elemento) => elemento.classList.toggle('hidden', !esMunicipios));
        formularioDistribucion.querySelectorAll('[data-distribucion-cantidad-label]').forEach((elemento) => { elemento.textContent = etiqueta; });
        actualizarTotalAtendido();
    };
    unidadDistribucion?.addEventListener('change', actualizarUnidadDistribucion);
    formularioDistribucion?.querySelectorAll('[data-distribucion-cantidad]').forEach((elemento) => elemento.addEventListener('input', actualizarTotalAtendido));
    actualizarUnidadDistribucion();
    const distribucionInputs = document.querySelectorAll('[data-distribucion-comprometido]');
    if (distribucionInputs.length) {
        const formatearMoneda = (valor) => new Intl.NumberFormat('es-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(valor || 0));
        const numero = (texto) => Number(String(texto || '').replace(/[^0-9,-]/g, '').replace(/\./g, '').replace(',', '.')) || 0;
        document.querySelectorAll('[data-currency-visible]').forEach((input) => {
            const oculto = input.parentElement.querySelector('[data-currency-hidden]');
            if (!oculto) return;
            input.value = formatearMoneda(oculto.value);
            input.addEventListener('input', () => {
                oculto.value = numero(input.value).toFixed(2);
                actualizarRestantes();
                actualizarTotalAtendido();
            });
            input.addEventListener('blur', () => { input.value = formatearMoneda(oculto.value); });
        });
        const pintarPendiente = (elemento, total, distribuido) => {
            const valor = Number(total || 0) - Number(distribuido || 0);
            elemento.textContent = new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', maximumFractionDigits: 2 }).format(valor);
            elemento.classList.toggle('text-amber-700', Math.abs(valor) > 0.01);
            elemento.classList.toggle('text-emerald-700', Math.abs(valor) <= 0.01);
        };
        const actualizarRestantes = () => {
            if (restante) {
                pintarPendiente(restante, restante.dataset.totalComprometido, Array.from(document.querySelectorAll('[data-currency-hidden]')).reduce((suma, input) => suma + Number(input.value || 0), 0));
            }
            document.querySelectorAll('[data-distribucion-meta-pendiente]').forEach((elemento) => {
                const metaId = elemento.closest('[data-distribucion-meta]')?.dataset.distribucionMeta;
                const distribuido = Array.from(document.querySelectorAll(`[data-distribucion-actividad="${metaId}"]`)).reduce((suma, input) => suma + Number(input.parentElement.querySelector('[data-currency-hidden]')?.value || 0), 0);
                pintarPendiente(elemento, elemento.dataset.totalComprometido, distribuido);
            });
        };
        distribucionInputs.forEach((input) => input.addEventListener('input', actualizarRestantes));
        actualizarRestantes();
    }

    document.querySelectorAll('[data-trazador-fuente-resumen]').forEach((contenedor) => {
        const fuenteId = contenedor.dataset.trazadorFuenteResumen;
        const actualizarTrazadores = () => {
            contenedor.querySelectorAll('[data-trazador-residual]').forEach((salida) => {
                const campo = salida.dataset.trazadorResidual;
                const distribuido = Array.from(document.querySelectorAll(`[data-trazador-fuente-row="${fuenteId}"] [data-trazador-valor="${campo}"]`)).reduce((suma, input) => suma + Number(input.value || 0), 0);
                const residual = Number(salida.dataset.total || 0) - distribuido;
                salida.textContent = new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', minimumFractionDigits: 2 }).format(residual);
                salida.classList.toggle('text-red-700', residual < -0.01);
                salida.classList.toggle('text-emerald-700', residual >= -0.01);
            });
        };
        document.querySelectorAll(`[data-trazador-fuente-row="${fuenteId}"] [data-trazador-valor]`).forEach((input) => input.addEventListener('input', actualizarTrazadores));
        actualizarTrazadores();
    });
</script>

@include('intelligence.catalogs.partials.count-detail-dialog', ['catalog' => new class { public function title(): string { return 'Reporte mensual de metas'; } }])
@endsection
