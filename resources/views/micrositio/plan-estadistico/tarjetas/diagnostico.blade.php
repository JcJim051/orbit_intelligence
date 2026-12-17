@if ($contenido['texto'])
    <p>{{ $contenido['texto'] }}</p>
@endif
@if ($contenido['items'])
    <ol class="pe-lista">
        @foreach ($contenido['items'] as $item)
            <li>
                <span class="pe-n">{{ $item['numero'] }}</span>
                <span><b>{{ $item['titulo'] }}</b>@if ($item['texto'])<small>{{ $item['texto'] }}</small>@endif</span>
            </li>
        @endforeach
    </ol>
@endif
@if ($contenido['acciones']['ver'] || $contenido['acciones']['descarga'])
    @include('micrositio.plan-estadistico.acciones', ['ver' => $contenido['acciones']['ver'], 'descarga' => $contenido['acciones']['descarga'], 'nombre' => $contenido['caja_titulo'] ?: 'diagnóstico'])
@elseif ($contenido['caja_titulo'] || $contenido['caja_texto'] || $contenido['archivo'])
    <div class="pe-pendiente-caja">
        @if ($contenido['archivo'])
            <span class="pe-pending">{{ $contenido['archivo'] }}</span>
        @endif
        @if ($contenido['caja_titulo'])
            <h3>{{ $contenido['caja_titulo'] }}</h3>
        @endif
        @if ($contenido['caja_texto'])
            <p>{{ $contenido['caja_texto'] }}</p>
        @endif
    </div>
@endif
@if ($contenido['fuente'])
    <p class="pe-src">{{ $contenido['fuente'] }}</p>
@endif
