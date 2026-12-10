@extends('micrositio.layout')

@section('contenido')
    <x-micrositio.hero :hero="$contenido['hero']" :contadores="$contenido['contadores']" :mapa="$contenido['mapa']" :preview="$contenido['preview']" />
    @if (count($contenido['minibanners']) > 0)
        @php($columnas = in_array(count($contenido['minibanners']), [4, 8], true) ? 4 : 2)
        <div class="wrap minibanners-zona">
            <ul class="minibanners" data-columnas="{{ $columnas }}">
                @foreach ($contenido['minibanners'] as $banner)
                    <li>
                        <a class="minibanner {{ $banner['imagen'] ? 'con-foto' : 'sin-foto' }}" href="{{ $banner['url'] }}" style="--bn-color: {{ $banner['color'] }}" @if ($banner['nueva_pestana']) target="_blank" rel="noopener noreferrer" @endif>
                            @if ($banner['imagen'])
                                <img class="minibanner-foto" src="{{ $banner['imagen'] }}" alt="">
                                <span class="minibanner-velo" aria-hidden="true"></span>
                            @endif
                            <span class="minibanner-cuerpo">
                                <span class="minibanner-circulo">
                                    @if ($banner['icono_url'])
                                        <img src="{{ $banner['icono_url'] }}" alt="">
                                    @elseif ($banner['icono'])
                                        <x-micrositio.icono-linea :nombre="$banner['icono']" />
                                    @endif
                                </span>
                                <span class="minibanner-titulo">{{ $banner['titulo'] }}</span>
                            </span>
                        </a>
                        @if ($banner['credito'])
                            <p class="minibanner-credito">{{ $banner['credito'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
    @if (count($contenido['cifras']) > 0)
        <div class="wrap cifras">
            @foreach ($contenido['cifras'] as $cifra)
                <article class="card cifra">
                    <b>{{ $cifra['valor'] }}</b>
                    <p>{{ $cifra['descripcion'] }}</p>
                    <small>Fuente: {{ $cifra['fuente'] }}</small>
                    <small>Fecha de corte: {{ $cifra['corte'] }}</small>
                    @if ($cifra['es_ejemplo'])
                        <span class="badge-ej">dato de ejemplo</span>
                    @else
                        <span class="badge-real">dato real</span>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
    <section>
        <div class="wrap">

            <h2>Indicadores destacados por área temática</h2>
            <p style="color:var(--muted)">Una selección de los indicadores más relevantes del SIID.</p>
            @if($indicadoresDestacadosPorEje->isNotEmpty())
                <div class="indicator-axis-tabs" role="tablist" aria-label="Ejes de indicadores destacados">
                    @foreach ($indicadoresDestacadosPorEje as $eje => $areas)
                        <button type="button" role="tab" id="eje-tab-{{ $loop->index }}" aria-controls="eje-panel-{{ $loop->index }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-indicator-axis-button="{{ $loop->index }}" class="{{ $loop->first ? 'is-active' : '' }}">{{ $eje }}</button>
                    @endforeach
                </div>
                @foreach ($indicadoresDestacadosPorEje as $eje => $areas)
                    <div role="tabpanel" id="eje-panel-{{ $loop->index }}" aria-labelledby="eje-tab-{{ $loop->index }}" data-indicator-axis-panel="{{ $loop->index }}" @if(!$loop->first) hidden @endif>
                        @foreach ($areas as $area => $publicaciones)
                            <div style="margin-top:30px">
                                <p class="tipo">Área temática</p>
                                <h3 style="margin:5px 0 16px">{{ $area }}</h3>
                                <div class="grid">
                                    @foreach ($publicaciones as $publicacion)
                                        @php($indicador = $publicacion->publicable)
                                        <article class="card ind">
                                            @if($publicacion->imageUrl())<img src="{{ $publicacion->imageUrl() }}" alt="Imagen alusiva de {{ str_replace([' — ', ' – '], ': ', $publicacion->etiqueta ?: $indicador->etiqueta()) }}" loading="lazy" style="width:100%;height:180px;object-fit:cover;border-radius:12px;margin-bottom:18px">@endif
                                            <span class="badge-real">Destacado</span>
                                            <h3>{{ str_replace([' — ', ' – '], ': ', $publicacion->etiqueta ?: $indicador->etiqueta()) }}</h3>
                                            <p>{{ $publicacion->descripcion_publica ?: ($indicador->descripcion ?? $indicador->definicion ?? 'Consulte la ficha institucional del indicador.') }}</p>
                                            <a class="btn out" href="{{ route('micrositio.siid.show', $publicacion) }}">Consultar indicador</a>
                                        </article>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            @else
                <p style="margin-top:24px">Todavía no hay indicadores destacados para mostrar.</p>
            @endif
            <p style="margin-top:24px"><a class="btn out" href="{{ route('micrositio.indicadores') }}">Ver catálogo de indicadores</a></p>

        </div>
    </section>
  
@endsection
