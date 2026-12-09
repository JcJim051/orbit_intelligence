<div class="pe-kpis">
    @foreach ($contenido['items'] as $item)
        <article class="pe-kpi">
            @if ($item['es_enlace'])
                <div class="pe-conteo">
                    <button type="button" class="pe-conteo-boton" data-inventario data-titulo="{{ $item['titulo'] }}">{{ $item['conteo'] }}<span class="pe-sr-only"> {{ $item['titulo'] }}. Ver detalle.</span></button>
                    <script type="application/json" data-inventario-detalle>@json($item['detalle'])</script>
                </div>
            @elseif ($item['conteo'] !== null)
                <b>{{ $item['conteo'] }}</b>
            @else
                <b>—</b>
            @endif
            <span>{{ $item['titulo'] }}</span>
            @if ($item['fuente'])
                <small>{{ $item['fuente'] }}</small>
            @endif
            @if ($item['pendiente'])
                <small class="pe-pending">{{ $item['pendiente'] }}</small>
            @endif
        </article>
    @endforeach
</div>
@if ($contenido['sicode'])
    <p class="pe-sicode"><a class="btn out" href="{{ $contenido['sicode']['url'] }}" target="_blank" rel="noopener noreferrer">{{ $contenido['sicode']['texto'] }} ↗</a></p>
@endif
