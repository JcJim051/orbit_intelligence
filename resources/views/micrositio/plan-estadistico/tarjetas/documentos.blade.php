@if ($contenido['items'])
    <div class="pe-docs">
        @foreach ($contenido['items'] as $documento)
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
        @endforeach
    </div>
@else
    <p>{{ $mensaje ?? 'Todavía no hay documentos publicados en este plan.' }}</p>
@endif
