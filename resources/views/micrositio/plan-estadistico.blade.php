@extends('micrositio.layout')
@section('titulo', $plan['titulo_pagina'].' — GIEE')
@section('contenido')
<div class="pet-page">
    <header class="pet-hero">
        @if ($plan['hero']['imagen'])
            <img class="pet-hero-foto" src="{{ $plan['hero']['imagen'] }}" alt="{{ $plan['hero']['alt'] }}" fetchpriority="high">
        @endif
        <div class="pet-hero-velo" aria-hidden="true"></div>
        <div class="wrap pet-hero-cuerpo">
            <div class="pet-hero-contenido">
                @if ($plan['hero']['titulo'])
                    <h1>{{ $plan['hero']['titulo'] }}</h1>
                @endif
                @if ($plan['hero']['definicion'])
                    <p>{{ $plan['hero']['definicion'] }}</p>
                @endif
                @if ($plan['hero']['boton'])
                    <a class="btn" href="#{{ $plan['hero']['ancla'] }}">{{ $plan['hero']['boton'] }}</a>
                @endif
            </div>
            @if ($plan['hero']['credito'])
                <p class="pet-credito">{{ $plan['hero']['credito'] }}</p>
            @endif
        </div>
    </header>

    <section id="documento-destacado" class="pet-bloque" aria-labelledby="pet-documento-titulo">
        <div class="wrap">
            @if ($plan['documento']['etiqueta'])
                <p class="pet-kicker">{{ $plan['documento']['etiqueta'] }}</p>
            @endif
            @if ($plan['documento']['titulo'])
                <h2 id="pet-documento-titulo">{{ $plan['documento']['titulo'] }}</h2>
            @endif
            @if ($plan['documento']['aprobacion'])
                <p>{{ $plan['documento']['aprobacion'] }}</p>
            @endif
            @if ($plan['documento']['fecha'])
                <p>{{ $plan['documento']['fecha'] }}</p>
            @endif
            @if ($plan['documento']['archivo'])
                <p class="pet-pendiente">{{ $plan['documento']['archivo'] }}</p>
            @endif
            @include('micrositio.plan-estadistico.acciones', ['ver' => $plan['documento']['acciones']['ver'], 'descarga' => $plan['documento']['acciones']['descarga'], 'nombre' => $plan['documento']['titulo'] ?: 'documento destacado'])
        </div>
    </section>

    @if ($plan['accesos'])
        <nav class="pet-bloque" aria-label="Accesos del plan">
            <div class="wrap pet-accesos">
                @foreach ($plan['accesos'] as $acceso)
                    <a class="pet-card" href="#{{ $acceso['ancla'] }}">
                        <x-micrositio.icono-plan :nombre="$acceso['icono']" />
                        <span>{{ $acceso['etiqueta'] }}</span>
                    </a>
                @endforeach
            </div>
        </nav>
    @endif

    <section id="fases" class="pet-bloque" @if ($plan['fases']['titulo']) aria-labelledby="pet-fases-titulo" @endif>
        <div class="wrap">
            @if ($plan['fases']['titulo'])
                <h2 id="pet-fases-titulo">{{ $plan['fases']['titulo'] }}</h2>
            @endif
            <ol class="pet-fases">
                @foreach ($plan['fases']['items'] as $fase)
                    <li class="pet-card">
                        @if ($fase['titulo'] !== '')
                            <h3>{{ $fase['titulo'] }}</h3>
                        @endif
                        @if ($fase['descripcion'])
                            <p>{{ $fase['descripcion'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section id="{{ $plan['bloques']['diagnostico']['ancla'] }}" class="pet-bloque" @if ($plan['bloques']['diagnostico']['titulo']) aria-labelledby="pet-diagnostico-titulo" @endif>
        <div class="wrap">
            @if ($plan['bloques']['diagnostico']['titulo'])
                <h2 id="pet-diagnostico-titulo">{{ $plan['bloques']['diagnostico']['titulo'] }}</h2>
            @endif
            @if ($plan['diagnostico']['texto'])
                <p>{{ $plan['diagnostico']['texto'] }}</p>
            @endif
            @if ($plan['diagnostico']['archivo'])
                <p class="pet-pendiente">{{ $plan['diagnostico']['archivo'] }}</p>
            @endif
            @include('micrositio.plan-estadistico.acciones', ['ver' => $plan['diagnostico']['acciones']['ver'], 'descarga' => $plan['diagnostico']['acciones']['descarga'], 'nombre' => $plan['bloques']['diagnostico']['titulo'] ?: 'diagnóstico'])
        </div>
    </section>

    <section id="{{ $plan['bloques']['marco-juridico']['ancla'] }}" class="pet-bloque" @if ($plan['bloques']['marco-juridico']['titulo']) aria-labelledby="pet-juridico-titulo" @endif>
        <div class="wrap">
            @if ($plan['bloques']['marco-juridico']['titulo'])
                <h2 id="pet-juridico-titulo">{{ $plan['bloques']['marco-juridico']['titulo'] }}</h2>
            @endif
            @foreach ($plan['normas'] as $grupo)
                <div class="pet-tabla-wrap">
                    <table class="pet-tabla">
                        <caption>{{ $grupo['grupo'] }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">Norma</th>
                                <th scope="col">Año</th>
                                <th scope="col">Descripción</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($grupo['filas'] as $norma)
                                <tr>
                                    <td>
                                        @if ($norma['enlace'] && $norma['norma'])
                                            <a href="{{ $norma['enlace'] }}" @if (! str_starts_with($norma['enlace'], '/')) target="_blank" rel="noopener noreferrer" @endif>{{ $norma['norma'] }}</a>
                                        @else
                                            {{ $norma['norma'] }}
                                        @endif
                                    </td>
                                    <td>{{ $norma['anio'] }}</td>
                                    <td>{{ $norma['descripcion'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>
    </section>

    <section id="{{ $plan['bloques']['documentos']['ancla'] }}" class="pet-bloque" @if ($plan['bloques']['documentos']['titulo']) aria-labelledby="pet-documentos-titulo" @endif>
        <div class="wrap">
            @if ($plan['bloques']['documentos']['titulo'])
                <h2 id="pet-documentos-titulo">{{ $plan['bloques']['documentos']['titulo'] }}</h2>
            @endif
            @forelse ($plan['grupos_documentos'] as $grupo)
                @if ($grupo['nombre'])
                    <h3>{{ $grupo['nombre'] }}</h3>
                @endif
                <div class="pet-docs">
                    @foreach ($grupo['documentos'] as $documento)
                        <article class="pet-card pet-doc">
                            <h4>{{ $documento['titulo'] }}</h4>
                            @if ($documento['resumen'])
                                <p>{{ $documento['resumen'] }}</p>
                            @elseif ($documento['anio'])
                                <p>{{ $documento['anio'] }}</p>
                            @endif
                            @include('micrositio.plan-estadistico.acciones', ['ver' => $documento['acciones']['ver'], 'descarga' => $documento['acciones']['descarga'], 'nombre' => $documento['titulo']])
                        </article>
                    @endforeach
                </div>
            @empty
                <p>{{ $plan['mensaje_documentos'] }}</p>
            @endforelse
        </div>
    </section>

    <section id="{{ $plan['bloques']['inventario']['ancla'] }}" class="pet-bloque" @if ($plan['bloques']['inventario']['titulo']) aria-labelledby="pet-inventario-titulo" @endif>
        <div class="wrap">
            @if ($plan['bloques']['inventario']['titulo'])
                <h2 id="pet-inventario-titulo">{{ $plan['bloques']['inventario']['titulo'] }}</h2>
            @endif
            <div class="pet-inventario">
                @foreach ($plan['inventario'] as $item)
                    <article class="pet-card">
                        <h3>{{ $item['titulo'] }}</h3>
                        @if ($item['es_enlace'])
                            <div class="pet-conteo">
                                <button type="button" class="pet-conteo-boton" data-inventario data-titulo="{{ $item['titulo'] }}">
                                    {{ $item['conteo'] }}
                                    <span class="pet-sr-only">{{ $item['titulo'] }}. Ver detalle.</span>
                                </button>
                                <script type="application/json" data-inventario-detalle>@json($item['detalle'])</script>
                            </div>
                        @elseif ($item['conteo'] === 0)
                            <p class="pet-conteo-cero">0</p>
                        @elseif ($item['pendiente'])
                            <p class="pet-pendiente">{{ $item['pendiente'] }}</p>
                        @endif
                    </article>
                @endforeach
            </div>
            @if ($plan['sicode'])
                <a class="pet-banner" href="{{ $plan['sicode']['url'] }}" @if ($plan['sicode']['externo']) target="_blank" rel="noopener noreferrer" @endif>{{ $plan['sicode']['texto'] }}</a>
            @endif
        </div>
    </section>

    <section id="gobernanza" class="pet-bloque" @if ($plan['gobernanza']['titulo']) aria-labelledby="pet-gobernanza-titulo" @endif>
        <div class="wrap">
            @if ($plan['gobernanza']['titulo'])
                <h2 id="pet-gobernanza-titulo">{{ $plan['gobernanza']['titulo'] }}</h2>
            @endif
            @if ($plan['gobernanza']['acto'] || $plan['gobernanza']['miembros'])
                <dl class="pet-definiciones">
                    @if ($plan['gobernanza']['acto'])
                        <dt>Acto</dt>
                        <dd>{{ $plan['gobernanza']['acto'] }}</dd>
                    @endif
                    @if ($plan['gobernanza']['miembros'])
                        <dt>Integrantes</dt>
                        <dd>{{ $plan['gobernanza']['miembros'] }}</dd>
                    @endif
                </dl>
            @endif
        </div>
    </section>

    @if ($plan['icet'])
        <section id="icet" class="pet-bloque" @if ($plan['icet']['titulo']) aria-labelledby="pet-icet-titulo" @endif>
            <div class="wrap">
                @if ($plan['icet']['titulo'])
                    <h2 id="pet-icet-titulo">{{ $plan['icet']['titulo'] }}</h2>
                @endif
                @if ($plan['icet']['texto'])
                    <p>{{ $plan['icet']['texto'] }}</p>
                @endif
                @if ($plan['icet']['figuras'])
                    <div class="pet-tabla-wrap">
                        <table class="pet-tabla">
                            @if ($plan['icet']['fuente'])
                                <caption>{{ $plan['icet']['fuente'] }}</caption>
                            @endif
                            <thead>
                                <tr>
                                    <th scope="col">Componente</th>
                                    <th scope="col">{{ $plan['icet']['anio_base'] }}</th>
                                    <th scope="col">{{ $plan['icet']['anio_comparado'] }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($plan['icet']['figuras'] as $figura)
                                    <tr>
                                        <th scope="row">{{ $figura['indicador'] }}</th>
                                        <td>{{ $figura['base'] }}</td>
                                        <td>{{ $figura['comparado'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <div class="pet-enlaces">
                    @if ($plan['icet']['visor'])
                        <a class="btn" href="{{ $plan['icet']['visor']['url'] }}" @if ($plan['icet']['visor']['externo']) target="_blank" rel="noopener noreferrer" @endif>{{ $plan['icet']['visor']['texto'] }}</a>
                    @endif
                    @if ($plan['icet']['boletin'])
                        <a class="btn out" href="{{ $plan['icet']['boletin']['url'] }}" @if ($plan['icet']['boletin']['externo']) target="_blank" rel="noopener noreferrer" @endif>{{ $plan['icet']['boletin']['texto'] }}</a>
                    @endif
                </div>
            </div>
        </section>
    @endif

    <section id="{{ $plan['bloques']['glosario']['ancla'] }}" class="pet-bloque" @if ($plan['bloques']['glosario']['titulo']) aria-labelledby="pet-glosario-titulo" @endif>
        <div class="wrap">
            @if ($plan['bloques']['glosario']['titulo'])
                <h2 id="pet-glosario-titulo">{{ $plan['bloques']['glosario']['titulo'] }}</h2>
            @endif
            @if ($plan['glosario'])
                <dl class="pet-definiciones">
                    @foreach ($plan['glosario'] as $termino)
                        <dt>{{ $termino['termino'] }}</dt>
                        <dd>{{ $termino['definicion'] }}</dd>
                    @endforeach
                </dl>
            @endif
        </div>
    </section>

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
