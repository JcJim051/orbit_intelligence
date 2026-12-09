<form class="pe-doc-buscar" method="get" action="{{ $contenido['accion'] }}">
    @if ($contenido['preview'])
        <input type="hidden" name="preview" value="1">
    @endif
    <label class="pe-sr-only" for="doc_q">Buscar documento</label>
    <input id="doc_q" name="doc_q" type="search" value="{{ $contenido['busqueda'] }}" placeholder="Buscar documento…" autocomplete="off">
    <button class="btn" type="submit">Buscar</button>
</form>
<div class="pe-docs" style="--pe-docs-alto: {{ $contenido['por_pagina'] * 3.6 }}rem">
    @forelse ($contenido['items'] as $documento)
        @if ($documento['url'])
            <a href="{{ $documento['url'] }}" @if ($documento['externo']) target="_blank" rel="noopener noreferrer" @endif>
                <span class="pe-file" aria-hidden="true"><svg viewBox="0 0 32 40"><path d="M3 0h18l11 11v26a3 3 0 0 1-3 3H3a3 3 0 0 1-3-3V3a3 3 0 0 1 3-3Z" fill="#b8322a"/><path d="M21 0v11h11" fill="#fff" opacity=".45"/></svg><span>PDF</span></span>
                <span><b>{{ $documento['titulo'] }}</b>@if ($documento['resumen'])<small>{{ $documento['resumen'] }}</small>@endif</span>
            </a>
        @else
            <div>
                <span class="pe-file" aria-hidden="true"><svg viewBox="0 0 32 40"><path d="M3 0h18l11 11v26a3 3 0 0 1-3 3H3a3 3 0 0 1-3-3V3a3 3 0 0 1 3-3Z" fill="#b8322a"/><path d="M21 0v11h11" fill="#fff" opacity=".45"/></svg><span>PDF</span></span>
                <span><b>{{ $documento['titulo'] }}</b>@if ($documento['resumen'])<small>{{ $documento['resumen'] }}</small>@endif</span>
            </div>
        @endif
    @empty
        <p>{{ $contenido['sin_coincidencias'] ? 'No hay documentos que coincidan' : 'Todavía no hay documentos publicados en este plan.' }}</p>
    @endforelse
</div>
@if ($contenido['paginas'] > 1)
    <nav class="pe-pager" aria-label="Páginas de documentos">
        @if ($contenido['pagina'] > 1)
            <a href="{{ $contenido['enlace']($contenido['pagina'] - 1) }}" rel="prev">Anterior</a>
        @else
            <span aria-disabled="true">Anterior</span>
        @endif
        @for ($numero = 1; $numero <= $contenido['paginas']; $numero++)
            <a href="{{ $contenido['enlace']($numero) }}" @if ($numero === $contenido['pagina']) aria-current="page" @endif>{{ $numero }}</a>
        @endfor
        @if ($contenido['pagina'] < $contenido['paginas'])
            <a href="{{ $contenido['enlace']($contenido['pagina'] + 1) }}" rel="next">Siguiente</a>
        @else
            <span aria-disabled="true">Siguiente</span>
        @endif
    </nav>
@endif
