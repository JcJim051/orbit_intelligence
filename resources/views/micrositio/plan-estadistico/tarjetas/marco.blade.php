<div class="pe-normas">
    @foreach ($contenido['grupos'] as $grupo)
        <div>
            <h3>{{ $grupo['grupo'] }}</h3>
            @foreach ($grupo['filas'] as $norma)
                <div>
                    @if ($norma['enlace'] && $norma['norma'])
                        <a href="{{ $norma['enlace'] }}" @if (! str_starts_with($norma['enlace'], '/')) target="_blank" rel="noopener noreferrer" @endif><b>{{ $norma['norma'] }}</b></a>
                    @elseif ($norma['norma'])
                        <b>{{ $norma['norma'] }}</b>
                    @endif
                    @if ($norma['descripcion'])
                        <span @class(['pe-pending' => $norma['descripcion'] === '[PENDIENTE]'])>{{ $norma['descripcion'] }}</span>
                    @endif
                </div>
            @endforeach
        </div>
    @endforeach
</div>
@if ($contenido['fuente'])
    <p class="pe-src">{{ $contenido['fuente'] }}</p>
@endif
