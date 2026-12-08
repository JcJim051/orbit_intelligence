@props(['nombre' => ''])
<svg class="pet-icono" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
    @switch($nombre)
        @case('juridico')
            <path d="M12 3v18M8 21h8M4 8h6l-3 6a3 3 0 0 1-6 0L4 8Zm10 0h6l-3 6a3 3 0 0 1-6 0l3-6Z"/>
            @break
        @case('documentos')
            <path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>
            @break
        @case('inventario')
            <path d="M8 6h12M8 12h12M8 18h12"/><path d="M4 6h.01M4 12h.01M4 18h.01"/>
            @break
        @case('glosario')
            <path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 0-3 3V4Z"/><path d="M5 4a3 3 0 0 0-3 3v13"/><path d="M9 8h6"/>
            @break
        @default
            <path d="M8 4h8v4H8zM6 10h12v10H6z"/><path d="M9 14h6M9 17h4"/>
    @endswitch
</svg>
