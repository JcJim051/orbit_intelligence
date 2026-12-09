@if ($contenido['base'] !== null || $contenido['comparado'] !== null)
    <p class="pe-icet-cifra">
        @if ($contenido['base'] !== null)<b>{{ $contenido['base'] }}</b>@endif
        <span aria-hidden="true">→</span>
        @if ($contenido['comparado'] !== null)<b>{{ $contenido['comparado'] }}</b>@endif
        <small>Meta · {{ $contenido['anio_base'] }} → {{ $contenido['anio_comparado'] }}@if ($contenido['delta']) ({{ $contenido['delta'] }})@endif</small>
    </p>
@endif
@if ($contenido['figuras'])
    <p class="pe-leyenda"><i class="pe-b23"></i> {{ $contenido['anio_base'] }} <i class="pe-b24"></i> {{ $contenido['anio_comparado'] }}</p>
    @foreach ($contenido['figuras'] as $figura)
        <div class="pe-barra">
            <span>{{ $figura['indicador'] }}</span>
            <div>
                @if ($figura['base'] !== null)
                    <i class="pe-b23" style="width: {{ min(100, max(8, $figura['base'])) }}%"><em>{{ $figura['base'] }}</em></i>
                @endif
                @if ($figura['comparado'] !== null)
                    <i class="pe-b24" style="width: {{ min(100, max(8, $figura['comparado'])) }}%"><em>{{ $figura['comparado'] }}</em></i>
                @endif
            </div>
        </div>
    @endforeach
@endif
@if ($contenido['fuente'])
    <p class="pe-src">@if ($contenido['boletin'])<a href="{{ $contenido['boletin'] }}" target="_blank" rel="noopener noreferrer">{{ $contenido['fuente'] }}</a>@else{{ $contenido['fuente'] }}@endif</p>
@endif
@if ($contenido['visor'])
    <p><a class="btn" href="{{ $contenido['visor']['url'] }}" target="_blank" rel="noopener noreferrer">{{ $contenido['visor']['texto'] }}</a></p>
@endif
