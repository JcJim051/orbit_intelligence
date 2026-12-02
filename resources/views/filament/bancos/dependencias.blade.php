<section aria-labelledby="bancos-dependencias-titulo">
    <div class="mb-6 max-w-2xl">
        <label for="bancos-buscar-solicitudes" class="mb-2 block text-sm font-medium">Buscar solicitudes</label>
        <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
            <x-filament::input
                id="bancos-buscar-solicitudes"
                type="search"
                wire:model.live.debounce.250ms="tableSearch"
                placeholder="Seguimiento, nombre, cédula, BPIN, valor o dependencia"
                maxlength="200"
                autocomplete="off"
            />
        </x-filament::input.wrapper>
    </div>
    <h2 id="bancos-dependencias-titulo" class="mb-4 text-lg font-semibold">Dependencias</h2>
    @if ($tarjetas->isEmpty())
        <p class="text-sm text-gray-600 dark:text-gray-400">{{ filled($this->getTableSearch()) ? 'No se encontraron solicitudes con ese criterio.' : 'No hay dependencias disponibles para tu cuenta.' }}</p>
    @else
        <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($tarjetas as $tarjeta)
                <li wire:key="dependencia-{{ md5($tarjeta['url']) }}">
                    <a href="{{ $tarjeta['url'] }}" class="flex h-full items-center gap-4 rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/10 hover:ring-primary-500 focus-visible:outline-2 focus-visible:outline-primary-500 dark:bg-gray-900 dark:ring-white/15 dark:hover:ring-primary-400">
                        <x-filament::icon icon="heroicon-o-building-office-2" class="size-6 shrink-0 text-primary-600 dark:text-primary-400" />
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold">{{ $tarjeta['nombre'] }}</span>
                            <span class="mt-1 block text-sm text-gray-600 dark:text-gray-400">
                                {{ $tarjeta['total'] }} {{ $tarjeta['total'] === 1 ? 'solicitud' : 'solicitudes' }}
                            </span>
                        </span>
                        <x-filament::icon icon="heroicon-o-chevron-right" class="size-5 shrink-0 text-gray-500" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
