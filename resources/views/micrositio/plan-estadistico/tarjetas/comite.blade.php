@if ($contenido['intro'])
    <p>{{ $contenido['intro'] }}</p>
@endif
@if ($contenido['fuente'])
    <p class="pe-src">{{ $contenido['fuente'] }}</p>
@endif
@if ($contenido['caja_titulo'] || $contenido['caja_texto'] || $contenido['acto'] || $contenido['miembros'])
    <div class="pe-pendiente-caja">
        @if ($contenido['acto'] === '[PENDIENTE]' || $contenido['miembros'] === '[PENDIENTE]')
            <span class="pe-pending">[PENDIENTE]</span>
        @endif
        @if ($contenido['caja_titulo'])
            <h3>{{ $contenido['caja_titulo'] }}</h3>
        @endif
        @if ($contenido['caja_texto'])
            <p>{{ $contenido['caja_texto'] }}</p>
        @endif
        @if ($contenido['acto'] && $contenido['acto'] !== '[PENDIENTE]')
            <p>{{ $contenido['acto'] }}</p>
        @endif
        @if ($contenido['miembros'] && $contenido['miembros'] !== '[PENDIENTE]')
            <p>{{ $contenido['miembros'] }}</p>
        @endif
    </div>
@endif
