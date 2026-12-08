@php
    $ver = $ver ?? null;
    $descarga = $descarga ?? null;
    $nombre = $nombre ?? 'documento';
@endphp
<div class="pet-acciones">
    @if (is_array($ver) && filled($ver['url'] ?? null))
        @if (! empty($ver['previa']))
            <button type="button" class="btn out" data-pdf-preview="{{ $ver['url'] }}" data-document-name="{{ $nombre }}" data-download-url="{{ is_array($descarga) ? ($descarga['url'] ?? $ver['url']) : $ver['url'] }}" aria-label="Ver {{ $nombre }}">Ver</button>
        @else
            <a class="btn out" href="{{ $ver['url'] }}" @if (! empty($ver['externo'])) target="_blank" rel="noopener noreferrer" @endif aria-label="Ver {{ $nombre }}">Ver</a>
        @endif
    @else
        <button type="button" class="btn out" disabled aria-label="Ver {{ $nombre }}, no disponible">Ver</button>
    @endif
    @if (is_array($descarga) && filled($descarga['url'] ?? null))
        <a class="btn" href="{{ $descarga['url'] }}" @if (! empty($descarga['externo'])) target="_blank" rel="noopener noreferrer" @else download @endif aria-label="Descargar {{ $nombre }}">Descargar</a>
    @else
        <button type="button" class="btn" disabled aria-label="Descargar {{ $nombre }}, no disponible">Descargar</button>
    @endif
</div>
