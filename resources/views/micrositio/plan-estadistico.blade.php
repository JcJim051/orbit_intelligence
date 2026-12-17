@extends('micrositio.layout')
@section('titulo', $plan['titulo_pagina'].' — GIEE')
@section('contenido')
<div class="pe-pagina">
    <header class="pe-hero">
        @if ($plan['hero']['imagen'])
            <img class="pe-hero-foto" src="{{ $plan['hero']['imagen'] }}" alt="{{ $plan['hero']['alt'] }}" fetchpriority="high">
        @endif
        <div class="pe-hero-velo" aria-hidden="true"></div>
        <div class="wrap pe-hero-cuerpo">
            <div>
                @if ($plan['hero']['eyebrow'])
                    <p class="pe-tag pe-tag-clara">{{ $plan['hero']['eyebrow'] }}</p>
                @endif
                <h1>{!! $plan['hero']['titulo_html'] !!}</h1>
                @if ($plan['hero']['subtitulo'])
                    <p class="pe-lead">{{ $plan['hero']['subtitulo'] }}</p>
                @endif
            </div>
            @if ($plan['hero']['mapa'])
                @include('micrositio.plan-estadistico.mapa')
            @endif
        </div>
        @if ($plan['hero']['credito'])
            <p class="pe-credito">{{ $plan['hero']['credito'] }}</p>
        @endif
    </header>

    <aside class="pe-banda" aria-label="Documento destacado">
        <span class="pe-file" aria-hidden="true"><svg viewBox="0 0 32 40"><path d="M3 0h18l11 11v26a3 3 0 0 1-3 3H3a3 3 0 0 1-3-3V3a3 3 0 0 1 3-3Z" fill="#b8322a"/><path d="M21 0v11h11" fill="#fff" opacity=".45"/></svg><span>PDF</span></span>
        <div>
            @if ($plan['documento']['etiqueta'])
                <p class="pe-tag">{{ $plan['documento']['etiqueta'] }}</p>
            @endif
            @if ($plan['documento']['titulo'])
                <h2>{{ $plan['documento']['titulo'] }}</h2>
            @endif
            @if ($plan['documento']['detalle'])
                <p>{{ $plan['documento']['detalle'] }}</p>
            @endif
            <p>
                @if ($plan['documento']['fecha'])
                    Fecha: <span @class(['pe-pending' => $plan['documento']['fecha'] === '[PENDIENTE]'])>{{ $plan['documento']['fecha'] }}</span>
                @endif
                @if ($plan['documento']['enlace'])
                    · Enlace: <span class="pe-pending">{{ $plan['documento']['enlace'] }}</span>
                @endif
            </p>
        </div>
        @include('micrositio.plan-estadistico.acciones', ['ver' => $plan['documento']['acciones']['ver'], 'descarga' => $plan['documento']['acciones']['descarga'], 'nombre' => $plan['documento']['titulo'] ?: 'documento destacado'])
    </aside>

    <section class="pe-fases" id="fases" @if ($plan['fases']['titulo']) aria-labelledby="pe-fases-titulo" @endif>
        @if ($plan['fases']['titulo'])
            <p id="pe-fases-titulo" class="pe-fases-titulo">{{ $plan['fases']['titulo'] }}</p>
        @endif
        <div class="pe-rio">
            <svg viewBox="0 0 1440 190" preserveAspectRatio="none" aria-hidden="true"><path d="M0 95.0 L20 100.2 L40 105.3 L60 110.0 L80 114.3 L100 118.0 L120 121.0 L140 123.2 L160 124.5 L180 125.0 L200 124.5 L220 123.2 L240 121.0 L260 118.0 L280 114.3 L300 110.0 L320 105.3 L340 100.2 L360 95.0 L380 89.8 L400 84.7 L420 80.0 L440 75.7 L460 72.0 L480 69.0 L500 66.8 L520 65.5 L540 65.0 L560 65.5 L580 66.8 L600 69.0 L620 72.0 L640 75.7 L660 80.0 L680 84.7 L700 89.8 L720 95.0 L740 100.2 L760 105.3 L780 110.0 L800 114.3 L820 118.0 L840 121.0 L860 123.2 L880 124.5 L900 125.0 L920 124.5 L940 123.2 L960 121.0 L980 118.0 L1000 114.3 L1020 110.0 L1040 105.3 L1060 100.2 L1080 95.0 L1100 89.8 L1120 84.7 L1140 80.0 L1160 75.7 L1180 72.0 L1200 69.0 L1220 66.8 L1240 65.5 L1260 65.0 L1280 65.5 L1300 66.8 L1320 69.0 L1340 72.0 L1360 75.7 L1380 80.0 L1400 84.7 L1420 89.8 L1440 95.0"/></svg>
            @foreach ($plan['fases']['items'] as $indice => $fase)
                <div class="pe-estacion pe-estacion-{{ $indice }} {{ $indice % 2 === 0 ? 'abajo' : 'arriba' }}">
                    <span class="pe-estacion-num">{{ $indice + 1 }}</span>
                    <span class="pe-estacion-nombre">{{ $fase['titulo'] }}@if ($fase['descripcion'])<small>{{ $fase['descripcion'] }}</small>@endif</span>
                </div>
            @endforeach
        </div>
        @if ($plan['fases']['fuente'])
            <p class="pe-src">{{ $plan['fases']['fuente'] }}</p>
        @endif
    </section>

    @if ($plan['video'])
        <section class="pe-video" id="video" @if ($plan['video']['titulo']) aria-labelledby="pe-video-titulo" @endif>
            <div class="pe-video-caja">
                @if ($plan['video']['titulo'])
                    <h2 id="pe-video-titulo">{{ $plan['video']['titulo'] }}</h2>
                @endif
                @if ($plan['video']['descripcion'])
                    <p>{{ $plan['video']['descripcion'] }}</p>
                @endif
                <div class="pe-video-marco">
                    @if ($plan['video']['embed'])
                        <iframe src="{{ $plan['video']['embed'] }}" title="{{ $plan['video']['titulo'] ?: 'Video' }}" loading="lazy" allow="accelerometer; encrypted-media; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    @else
                        <video controls preload="metadata" @if ($plan['video']['poster']) poster="{{ $plan['video']['poster'] }}" @endif @if ($plan['video']['titulo']) aria-label="{{ $plan['video']['titulo'] }}" @endif>
                            <source src="{{ $plan['video']['archivo'] }}" type="video/mp4">
                        </video>
                    @endif
                </div>
                @if ($plan['video']['pie'])
                    <p class="pe-src">{{ $plan['video']['pie'] }}</p>
                @endif
            </div>
        </section>
    @endif

    <div class="pe-bento wrap">
        @foreach ($plan['tarjetas'] as $tarjeta)
            <section id="{{ $tarjeta['clave'] }}" class="pe-tile pe-c{{ $tarjeta['ancho'] }} {{ $tarjeta['oscura'] ? 'oscura' : '' }}" @if ($tarjeta['titulo']) aria-labelledby="pe-{{ $tarjeta['clave'] }}-titulo" @endif>
                @if ($tarjeta['numero'] !== '')
                    <span class="pe-idx">{{ $tarjeta['numero'] }}</span>
                @endif
                @if ($tarjeta['titulo'])
                    <h2 id="pe-{{ $tarjeta['clave'] }}-titulo">{{ $tarjeta['titulo'] }}</h2>
                @endif
                @include('micrositio.plan-estadistico.tarjetas.'.$tarjeta['clave'], ['contenido' => $tarjeta['contenido'], 'mostrar' => $plan['mostrar_pendientes']])
            </section>
        @endforeach
    </div>

    @if ($plan['enlaces']['items'])
        <section class="pe-enlaces wrap" aria-labelledby="pe-enlaces-titulo">
            @if ($plan['enlaces']['titulo'])
                <h2 id="pe-enlaces-titulo">{{ $plan['enlaces']['titulo'] }}</h2>
            @else
                <h2 id="pe-enlaces-titulo" class="pe-sr-only">Enlaces de interés</h2>
            @endif
            @if ($plan['enlaces']['subtitulo'])
                <p>{{ $plan['enlaces']['subtitulo'] }}</p>
            @endif
            <ul>
                @foreach ($plan['enlaces']['items'] as $enlace)
                    <li>
                        <a href="{{ $enlace['url'] }}" target="_blank" rel="noopener noreferrer">
                            @if ($enlace['logo'])
                                <img src="{{ $enlace['logo'] }}" alt="{{ $enlace['nombre'] }}">
                            @endif
                            <span>{{ $enlace['nombre'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="modal-bg" id="modal-micrositio" hidden>
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modal-titulo">
            <button type="button" class="x" data-cerrar-modal aria-label="Cerrar">✕</button>
            <div id="modal-cuerpo"></div>
        </div>
    </div>
    @if ($plan['hay_visor'])
        @include('micrositio.pdf-viewer')
    @endif
</div>
@endsection
