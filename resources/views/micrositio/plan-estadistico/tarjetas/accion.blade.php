@if ($contenido['lineas'])
    <ol class="pe-lista">
        @foreach ($contenido['lineas'] as $item)
            <li>
                <span class="pe-n">{{ $item['numero'] }}</span>
                <span><b>{{ $item['titulo'] }}</b>@if ($item['texto'])<small>{{ $item['texto'] }}</small>@endif</span>
            </li>
        @endforeach
    </ol>
@endif
@if ($contenido['resumen'])
    <p class="pe-resumen">{{ $contenido['resumen'] }}</p>
@endif
@if ($contenido['bpin'])
    <p>{{ $contenido['bpin'] }}</p>
@endif
