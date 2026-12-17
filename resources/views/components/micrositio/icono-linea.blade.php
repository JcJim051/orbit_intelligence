@props(['nombre'])
@switch($nombre)
    @case('indicadores')
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V5M4 19h16M8 16v-5M12 16V8M16 16v-3"/></svg>
        @break
    @case('publicaciones')
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3.5h7.5L19 8v12.5H7zM14.5 3.5V8H19M9.5 12.5h5M9.5 16h5"/></svg>
        @break
    @case('politicas')
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20.5h16M6 20.5V9.5L12 4l6 5.5v11M10 20.5v-4h4v4"/></svg>
        @break
    @case('plan')
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3.5h8v3H8zM8 5.2H6.5A1.5 1.5 0 0 0 5 6.7v12.8A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V6.7a1.5 1.5 0 0 0-1.5-1.5H16M8.5 12l1.6 1.6L13.8 10M8.5 16.5h6"/></svg>
        @break
@endswitch
