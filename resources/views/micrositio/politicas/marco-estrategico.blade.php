@php
    $gruposMarco = [
        'objetivos' => ['titulo' => 'Objetivos', 'campo' => 'strategicObjectives'],
        'ejes' => ['titulo' => 'Ejes', 'campo' => 'strategicAxes'],
        'lineamientos' => ['titulo' => 'Lineamientos', 'campo' => 'guidelines'],
        'acciones' => ['titulo' => 'Acciones', 'campo' => 'actions'],
    ];
@endphp
<section class="policy-api-section policy-framework" data-policy-framework aria-labelledby="policy-framework-heading">
    <h2 id="policy-framework-heading">Marco estratégico</h2>
    <div class="policy-framework-tabs" role="tablist" aria-label="Componentes del marco estratégico">
        @foreach ($gruposMarco as $clave => $grupo)
            <button type="button" id="framework-tab-{{ $clave }}" role="tab" data-framework-tab="{{ $clave }}" aria-controls="framework-panel-{{ $clave }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}">{{ $grupo['titulo'] }} <span>({{ count($api['framework'][$grupo['campo']]) }})</span></button>
        @endforeach
    </div>
    @foreach ($gruposMarco as $clave => $grupo)
        <div id="framework-panel-{{ $clave }}" role="tabpanel" data-framework-panel="{{ $clave }}" aria-labelledby="framework-tab-{{ $clave }}" @if (! $loop->first) hidden @endif>
            @if ($clave === 'acciones')
                <label class="policy-framework-search" for="framework-action-search">Buscar acción<input id="framework-action-search" type="search" placeholder="Nombre o dependencia responsable" data-framework-search></label>
            @endif
            <div class="policy-framework-list" role="region" aria-label="Listado de {{ strtolower($grupo['titulo']) }}" tabindex="0">
                <ol>
                    @foreach ($api['framework'][$grupo['campo']] as $elemento)
                        @php
                            $textoMarco = $elemento['objective'] ?? $elemento['name'] ?? $elemento['guideline'] ?? $elemento['description'] ?? 'Sin descripción';
                            $textoLimpio = preg_replace('/^(?:OBJETO\s+ESTRATEGICO\s*\d+|EJE\s*\d+|L\d+)\s*:\s*/iu', '', $textoMarco);
                            $dependenciasMarco = collect($elemento['departments'] ?? [])->pluck('name')->implode(', ');
                        @endphp
                        <li @if ($clave === 'acciones') data-framework-action data-framework-search-text="{{ $textoMarco.' '.$dependenciasMarco }}" @endif>
                            <span class="policy-framework-number" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                            <div class="policy-framework-text">
                                <p>{{ $textoLimpio }}</p>
                                @if ($clave === 'acciones')
                                    <small>{{ $dependenciasMarco ?: 'Dependencia pendiente' }}</small>
                                    <template data-framework-action-detail>
                                        <p>{{ $textoMarco }}</p>
                                        <dl>
                                            <div><dt>Dependencia responsable</dt><dd>{{ $dependenciasMarco ?: 'Sin registrar' }}</dd></div>
                                            <div><dt>Fecha inicial</dt><dd>{{ $elemento['startDate'] ?? 'Sin registrar' }}</dd></div>
                                            <div><dt>Fecha final</dt><dd>{{ $elemento['finishDate'] ?? 'Sin registrar' }}</dd></div>
                                        </dl>
                                    </template>
                                @endif
                            </div>
                            @if ($clave === 'acciones')<button class="policy-framework-view" type="button" data-framework-open aria-label="Ver detalle de la acción {{ $loop->iteration }}">Ver</button>@endif
                        </li>
                    @endforeach
                </ol>
                @if (count($api['framework'][$grupo['campo']]) === 0)<p class="policy-framework-empty">No hay {{ strtolower($grupo['titulo']) }} registrados.</p>@endif
                @if ($clave === 'acciones')<p class="policy-framework-empty" data-framework-empty hidden>No hay acciones que coincidan con la búsqueda.</p>@endif
            </div>
            <p class="policy-framework-count" @if ($clave === 'acciones') data-framework-count role="status" aria-live="polite" @endif>{{ count($api['framework'][$grupo['campo']]) }} {{ strtolower($grupo['titulo']) }}</p>
        </div>
    @endforeach
    <dialog class="policy-framework-dialog" data-framework-dialog aria-labelledby="framework-detail-heading">
        <header><h2 id="framework-detail-heading">Detalle de la acción</h2><button type="button" data-framework-close aria-label="Cerrar detalle de la acción">Cerrar</button></header>
        <div data-framework-detail-content></div>
    </dialog>
</section>
