@php
    $anios = collect($api['approved_progress'])->pluck('year')
        ->map(fn ($anio) => (int) $anio)->unique()->sortDesc()->values();
    $anioInicial = $anios->contains(now()->year) ? now()->year : $anios->first();
    $semestreInicial = now()->month <= 6 ? 1 : 2;
    $metadatos = collect($api['indicators'])->keyBy('id');
    $accionesApi = collect($api['framework']['actions'])->keyBy('id');
    $numeroApi = static fn ($valor) => is_numeric($valor) ? number_format((float) $valor, 2, ',', '.') : 'Sin información';
@endphp
<div class="policy-followup-toolbar">
    <h2>Seguimiento aprobado</h2>
    <div class="policy-report-filters" role="group" aria-label="Filtrar seguimiento por período">
    <label for="policy-report-year">Año<select id="policy-report-year" data-policy-report-year aria-describedby="policy-report-help">@foreach ($anios as $anio)<option value="{{ $anio }}" @selected($anio === $anioInicial)>{{ $anio }}</option>@endforeach</select></label>
    <label for="policy-report-semester">Semestre<select id="policy-report-semester" data-policy-report-semester aria-describedby="policy-report-help"><option value="1" @selected($semestreInicial === 1)>I (enero a junio)</option><option value="2" @selected($semestreInicial === 2)>II (julio a diciembre)</option></select></label>
    </div>
</div>
<p class="policy-time-note" id="policy-report-help">Seguimientos aprobados por Planeación. Los indicadores anuales se incluyen únicamente en el segundo semestre.</p>
@foreach ($anios as $anio)
    @foreach ([1, 2] as $semestre)
        @php
            $periodo = $anio.'-'.$semestre;
            $etiquetaPeriodo = $anio.($semestre === 1 ? '-I' : '-II');
            $reporte = $api['approved_progress'][$periodo] ?? null;
            $indicadores = $reporte['policies'][0]['indicators'] ?? [];
            $inicial = $anio === $anioInicial && $semestre === $semestreInicial;
        @endphp
        <section class="policy-api-section" data-policy-year-section="{{ $anio }}" data-policy-semester-section="{{ $semestre }}" @if (! $inicial) hidden @endif>
            @if ($indicadores !== [])
                <dl class="policy-finance-metrics">
                    <div><dt>Indicadores con aprobaciones</dt><dd>{{ $reporte['totals']['indicators'] }}</dd></div>
                    <div><dt>Períodos aprobados</dt><dd>{{ $reporte['totals']['approvedPeriods'] }}</dd></div>
                    <div><dt>Ejecutado en {{ $etiquetaPeriodo }}</dt><dd>${{ $numeroApi($reporte['totals']['executed'] ?? null) }}</dd></div>
                </dl>
                <p class="policy-time-note">Valores en pesos colombianos. El ejecutado corresponde al semestre seleccionado; el presupuesto programado de cada indicador es anual.</p>
                @if (($reporte['totals']['amountsUnderReview'] ?? 0) > 0)<p class="policy-time-note">Hay {{ $reporte['totals']['amountsUnderReview'] }} valores financieros en revisión, excluidos del total.</p>@endif
            @else
                <p>No hay seguimientos aprobados para {{ $etiquetaPeriodo }}.</p>
            @endif
        </section>
    @endforeach
@endforeach
<section class="policy-api-section policy-indicators-section">
    <h2>Indicadores del período</h2>
    <label for="policy-indicator-query">Buscar indicador<input id="policy-indicator-query" type="search" placeholder="Nombre del indicador" data-policy-indicator-query></label>
    <p class="policy-time-note" data-policy-indicator-count role="status">{{ count($api['approved_progress'][$anioInicial.'-'.$semestreInicial]['policies'][0]['indicators'] ?? []) }} indicadores</p>
    <div class="policy-indicators-scroll" data-policy-indicators-scroll role="region" aria-label="Listado de indicadores del período" tabindex="0">
    @foreach ($api['approved_progress'] as $periodo => $reporte)
        @foreach ($reporte['policies'][0]['indicators'] ?? [] as $indicador)
            @php
                $metaIndicador = $metadatos->get($indicador['id'], []);
                $ultimo = collect($indicador['periods'])->sortBy('periodNumber')->last();
                $inicial = $periodo === $anioInicial.'-'.$semestreInicial && $loop->iteration <= 10;
            @endphp
            <details class="policy-indicator" data-policy-indicator="{{ $indicador['name'] }}" data-policy-report-period="{{ $periodo }}" @if (! $inicial) hidden @endif>
                <summary>{{ $indicador['name'] }}</summary>
                <p>{{ $metaIndicador['definition'] ?? 'Definición pendiente.' }}</p>
                <dl class="policy-metadata">
                    <div><dt>Unidad</dt><dd>{{ $indicador['unit'] ?? $metaIndicador['unit'] ?? 'Sin registrar' }}</dd></div>
                    <div><dt>Frecuencia</dt><dd>{{ $indicador['frequency'] ?? 'Sin registrar' }}</dd></div>
                    <div><dt>Dependencia responsable</dt><dd>{{ $indicador['department']['name'] ?? $metaIndicador['department']['name'] ?? 'Sin registrar' }}</dd></div>
                    <div><dt>Línea base</dt><dd>{{ $numeroApi($metaIndicador['baselineValue'] ?? null) }}</dd></div>
                    <div class="policy-formula"><dt>Fórmula</dt><dd>{{ $metaIndicador['formula'] ?? 'Sin registrar' }}</dd></div>
                </dl>
                <div class="policy-api-table"><table role="table"><caption class="policy-visually-hidden">Mediciones aprobadas</caption><thead><tr role="row"><th role="columnheader" scope="col">Período aprobado</th><th role="columnheader" scope="col">Valor medido</th><th role="columnheader" scope="col">Acumulado del año</th></tr></thead><tbody>
                    @foreach ($indicador['periods'] as $medicion)<tr role="row"><td role="cell" data-label="Período aprobado"><span class="policy-table-label" aria-hidden="true">Período aprobado</span><span class="policy-table-value">{{ $medicion['periodNumber'] }} de {{ $medicion['year'] }} ({{ $indicador['frequency'] ?? 'Frecuencia sin registrar' }})</span></td><td role="cell" data-label="Valor medido"><span class="policy-table-label" aria-hidden="true">Valor medido</span><span class="policy-table-value">{{ $numeroApi($medicion['measuredValue'] ?? null) }}</span></td><td role="cell" data-label="Acumulado del año"><span class="policy-table-label" aria-hidden="true">Acumulado del año</span><span class="policy-table-value">{{ $numeroApi($medicion['yearToDate'] ?? null) }}</span></td></tr>@endforeach
                </tbody></table></div>
                <div class="policy-api-table"><table role="table"><caption class="policy-visually-hidden">Metas y cumplimiento por acción</caption><thead><tr role="row"><th role="columnheader" scope="col">Acción</th><th role="columnheader" scope="col">Meta anual</th><th role="columnheader" scope="col">Meta final</th><th role="columnheader" scope="col">Cumplimiento anual</th></tr></thead><tbody>
                    @foreach (collect($indicador['progress'])->sortByDesc('periodNumber')->unique('actionId') as $avance)<tr role="row"><td role="cell" data-label="Acción"><span class="policy-table-label" aria-hidden="true">Acción</span><span class="policy-table-value">{{ $accionesApi->get($avance['actionId'])['description'] ?? 'Acción sin descripción publicada' }}</span></td><td role="cell" data-label="Meta anual"><span class="policy-table-label" aria-hidden="true">Meta anual</span><span class="policy-table-value">{{ $numeroApi($avance['yearGoal'] ?? null) }}</span></td><td role="cell" data-label="Meta final"><span class="policy-table-label" aria-hidden="true">Meta final</span><span class="policy-table-value">{{ $numeroApi($avance['finalGoal'] ?? null) }}</span></td><td role="cell" data-label="Cumplimiento anual"><span class="policy-table-label" aria-hidden="true">Cumplimiento anual</span><span class="policy-table-value">{{ is_numeric($avance['annualPct'] ?? null) ? $numeroApi($avance['annualPct']).' %' : 'Sin medición' }}</span></td></tr>@endforeach
                </tbody></table></div>
                <h3>Ejecución financiera del indicador</h3>
                <dl class="policy-metadata">
                    <div><dt>Programado del año</dt><dd>${{ $numeroApi($indicador['financial']['totals']['programmedYear'] ?? null) }}</dd></div>
                    <div><dt>Ejecutado del semestre</dt><dd>${{ $numeroApi($indicador['financial']['totals']['executedSemester'] ?? null) }}</dd></div>
                    <div><dt>Ejecución frente al presupuesto anual</dt><dd>{{ is_numeric($indicador['financial']['totals']['executionPctOfYear'] ?? null) ? $numeroApi($indicador['financial']['totals']['executionPctOfYear']).' %' : 'Sin porcentaje publicado' }}</dd></div>
                </dl>
                @if (($indicador['financial']['amountsUnderReview'] ?? 0) > 0)<p class="policy-time-note">Hay valores en revisión, excluidos de los totales.</p>@endif
            </details>
        @endforeach
    @endforeach
    </div>
    @include('micrositio.politicas.report-pagination', ['api' => $api])
</section>
