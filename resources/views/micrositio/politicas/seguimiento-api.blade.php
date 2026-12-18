@if (isset($api['approved_progress']))
    @include('micrositio.politicas.seguimiento-aprobado', ['api' => $api])
@else
@php
    $anios = collect($api['indicators'])->flatMap(fn ($indicador) => collect($indicador['targets'])->flatMap(fn ($meta) => collect($meta['goalsByYear'])->pluck('year')))
        ->merge(collect($api['financial_summary']['years'])->pluck('year'))
        ->merge(collect($api['technical_progress'])->flatMap(fn ($avance) => collect($avance['periods'])->pluck('year')))
        ->map(fn ($anio) => (int) $anio)->unique()->sortDesc()->values();
    $anioInicial = $anios->contains(now()->year) ? now()->year : $anios->first();
    $accionesApi = collect($api['framework']['actions'])->keyBy('id');
    $numeroApi = static fn ($valor) => is_numeric($valor) ? number_format((float) $valor, 2, ',', '.') : 'Sin información';
@endphp
<div class="policy-followup-toolbar">
    <h2>Seguimiento de la política</h2>
    <div class="policy-report-filters" role="group" aria-label="Filtrar seguimiento por período">
    <label for="policy-report-year">Año<select id="policy-report-year" data-policy-report-year aria-describedby="policy-report-help">@forelse ($anios as $anio)<option value="{{ $anio }}" @selected($anio === $anioInicial)>{{ $anio }}</option>@empty<option value="">Sin años registrados</option>@endforelse</select></label>
    </div>
</div>
<p class="policy-time-note" id="policy-report-help">Se muestran las metas y mediciones aprobadas publicadas por Tesseracore. La vigencia transcurrida y la ejecución financiera son medidas distintas del cumplimiento técnico.</p>
<section class="policy-api-section">
    <h2>Ejecución financiera</h2>
    @forelse ($anios as $anio)
        @php
            $finanza = collect($api['financial_summary']['years'])->firstWhere('year', $anio);
        @endphp
        <div data-policy-year-section="{{ $anio }}" @if ($anio !== $anioInicial) hidden @endif>
            @if ($finanza)
                <dl class="policy-finance-metrics">
                    <div><dt>Programado</dt><dd>${{ $numeroApi($finanza['totals']['programmed'] ?? null) }}</dd></div>
                    <div><dt>Ejecutado</dt><dd>${{ $numeroApi($finanza['totals']['executed'] ?? null) }}</dd></div>
                    <div><dt>Ejecución financiera</dt><dd>{{ $numeroApi($finanza['totals']['executionPct'] ?? null) }} %</dd></div>
                </dl>
                <p class="policy-time-note">Valores en pesos colombianos.</p>
                <details><summary>Ver fuentes de financiación</summary><div class="policy-api-table"><table role="table"><caption class="policy-visually-hidden">Fuentes de financiación</caption><thead><tr role="row"><th role="columnheader" scope="col">Fuente</th><th role="columnheader" scope="col">Programado</th><th role="columnheader" scope="col">Ejecutado</th></tr></thead><tbody>@foreach ($finanza['bySource'] as $fuente)<tr role="row"><td role="cell" data-label="Fuente"><span class="policy-table-label" aria-hidden="true">Fuente</span><span class="policy-table-value">{{ $fuente['fundingSource']['name'] }}</span></td><td role="cell" data-label="Programado"><span class="policy-table-label" aria-hidden="true">Programado</span><span class="policy-table-value">{{ $numeroApi($fuente['programmed'] ?? null) }}</span></td><td role="cell" data-label="Ejecutado"><span class="policy-table-label" aria-hidden="true">Ejecutado</span><span class="policy-table-value">{{ ($fuente['underReview'] ?? false) ? 'En revisión' : $numeroApi($fuente['executed'] ?? null) }}</span></td></tr>@endforeach</tbody></table></div></details>
                @if (($finanza['amountsUnderReview'] ?? 0) > 0)<p class="policy-time-note">Hay {{ $finanza['amountsUnderReview'] }} valores en revisión, excluidos del total publicado.</p>@endif
            @else
                <p>No hay información financiera aprobada para {{ $anio }}.</p>
            @endif
        </div>
    @empty
        <p>No hay información financiera aprobada.</p>
    @endforelse
</section>
<section class="policy-api-section policy-indicators-section">
    <h2>Indicadores y avance técnico</h2>
    <label for="policy-indicator-query">Buscar indicador<input id="policy-indicator-query" type="search" placeholder="Nombre del indicador" data-policy-indicator-query></label>
    <p class="policy-time-note" data-policy-indicator-count role="status">{{ count($api['indicators']) }} indicadores</p>
    <div class="policy-indicators-scroll" data-policy-indicators-scroll role="region" aria-label="Listado de indicadores del período" tabindex="0">
    @foreach ($api['indicators'] as $indicador)
        @php
            $avance = $api['technical_progress'][$indicador['id']] ?? ['periods' => [], 'progress' => []];
        @endphp
        <details class="policy-indicator" data-policy-indicator="{{ $indicador['name'] }}" @if ($loop->iteration > 10) hidden @endif>
            <summary>{{ $indicador['name'] }}</summary>
            <p>{{ $indicador['definition'] ?? 'Definición pendiente.' }}</p>
            <dl class="policy-metadata">
                <div><dt>Unidad</dt><dd>{{ $indicador['unit'] ?? 'Sin registrar' }}</dd></div>
                <div><dt>Frecuencia</dt><dd>{{ $indicador['frequency'] ?? 'Sin registrar' }}</dd></div>
                <div><dt>Línea base</dt><dd>{{ $numeroApi($indicador['baselineValue'] ?? null) }}@if (isset($indicador['baselineYear'])) ({{ $indicador['baselineYear'] }})@endif</dd></div>
                <div><dt>Dependencia responsable</dt><dd>{{ $indicador['department']['name'] ?? 'Sin registrar' }}</dd></div>
                <div class="policy-formula"><dt>Fórmula</dt><dd>{{ $indicador['formula'] ?? 'Sin registrar' }}</dd></div>
            </dl>
            @foreach ($anios as $anio)
                @php
                    $periodos = collect($avance['periods'])->where('year', $anio)->sortBy('periodNumber');
                    $ultimo = $periodos->last();
                @endphp
                <div data-policy-year-section="{{ $anio }}" @if ($anio !== $anioInicial) hidden @endif>
                    @if ($ultimo)
                        <p>Último período aprobado: {{ $ultimo['periodNumber'] }} de {{ $anio }}. Valor medido: {{ $numeroApi($ultimo['measuredValue'] ?? null) }}. Acumulado del año: {{ $numeroApi($ultimo['yearToDate'] ?? null) }}.</p>
                    @else
                        <p>No hay mediciones aprobadas para {{ $anio }}.</p>
                    @endif
                    <div class="policy-api-table"><table role="table"><caption class="policy-visually-hidden">Metas y cumplimiento por acción</caption><thead><tr role="row"><th role="columnheader" scope="col">Acción</th><th role="columnheader" scope="col">Meta {{ $anio }}</th><th role="columnheader" scope="col">Meta final</th><th role="columnheader" scope="col">Cumplimiento anual</th></tr></thead><tbody>
                    @foreach ($indicador['targets'] as $meta)
                        @php
                            $metaAnual = collect($meta['goalsByYear'])->firstWhere('year', $anio);
                            $cumplimiento = collect($avance['progress'])->where('actionId', $meta['actionId'])->where('year', $anio)->sortBy('periodNumber')->last();
                        @endphp
                        <tr role="row"><td role="cell" data-label="Acción"><span class="policy-table-label" aria-hidden="true">Acción</span><span class="policy-table-value">{{ $accionesApi->get($meta['actionId'])['description'] ?? 'Acción sin descripción publicada' }}</span></td><td role="cell" data-label="Meta {{ $anio }}"><span class="policy-table-label" aria-hidden="true">Meta {{ $anio }}</span><span class="policy-table-value">{{ $numeroApi($metaAnual['goal'] ?? null) }}</span></td><td role="cell" data-label="Meta final"><span class="policy-table-label" aria-hidden="true">Meta final</span><span class="policy-table-value">{{ $numeroApi($meta['finalGoal'] ?? null) }}</span></td><td role="cell" data-label="Cumplimiento anual"><span class="policy-table-label" aria-hidden="true">Cumplimiento anual</span><span class="policy-table-value">{{ $cumplimiento && is_numeric($cumplimiento['annualPct'] ?? null) ? $numeroApi($cumplimiento['annualPct']).' %' : 'Sin medición' }}</span></td></tr>
                    @endforeach
                    </tbody></table></div>
                </div>
            @endforeach
        </details>
    @endforeach
    </div>
    @include('micrositio.politicas.report-pagination', ['api' => $api])
</section>
@if (count($api['impact_indicators']) > 0)
<section class="policy-api-section"><h2>Indicadores de impacto</h2><ul>@foreach ($api['impact_indicators'] as $impacto)<li>{{ $impacto['name'] ?? 'Sin nombre publicado' }}</li>@endforeach</ul></section>
@else
<p class="policy-time-note">La API no publica indicadores de impacto para esta política.</p>
@endif

@endif
