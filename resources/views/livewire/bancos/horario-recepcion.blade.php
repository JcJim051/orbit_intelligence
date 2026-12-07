<section class="mb-4 rounded-xl border border-gray-200 bg-white p-4" aria-labelledby="bank-hours-title" data-bank-hours-settings>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="bank-hours-title" class="text-base font-semibold">Horario de solicitudes</h2>
        <label class="flex items-center gap-2 text-sm" for="bank-hours-toggle">
            <input id="bank-hours-toggle" type="checkbox" role="switch" wire:model.live="restriccionActiva" wire:loading.attr="disabled" class="h-4 w-4 rounded border-gray-300 text-primary-600">
            Bloquear fuera de horario
        </label>
    </div>
    <p class="mt-2 text-sm text-gray-600" role="status">{{ $estado['restriccion'] ? $descripcionHorario : 'Sin bloqueo: se reciben solicitudes todos los días, a cualquier hora.' }}</p>
    <p class="mt-1 text-sm text-gray-600">Después de las {{ $cierreLegible }}, se radican al día siguiente; si cae domingo, al lunes.</p>
    <details class="mt-3" wire:ignore.self>
        <summary class="cursor-pointer text-sm font-medium text-primary-600">Editar días y horas</summary>
        <form wire:submit="save" class="mt-3">
            <fieldset>
                <legend class="mb-2 text-sm font-medium">Días de recepción</legend>
                <div class="flex flex-wrap gap-3">
                    @foreach ([1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'] as $numero => $nombre)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="dias" value="{{ $numero }}" class="h-4 w-4 rounded border-gray-300 text-primary-600">{{ $nombre }}</label>
                    @endforeach
                </div>
                @error('dias')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                @error('dias.*')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </fieldset>
            <div class="mt-3 flex flex-wrap items-end gap-3">
                <div>
                    <label for="bank-hours-open" class="mb-1 block text-sm">Apertura</label>
                    <input id="bank-hours-open" type="time" wire:model.live.debounce.250ms="apertura" required class="rounded-lg border border-gray-300 px-3 py-2 text-sm" @error('apertura') aria-invalid="true" aria-describedby="bank-hours-open-error" @enderror>
                    @error('apertura')<p id="bank-hours-open-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="bank-hours-close" class="mb-1 block text-sm">Cierre y corte de radicación</label>
                    <input id="bank-hours-close" type="time" wire:model.live.debounce.250ms="cierre" required class="rounded-lg border border-gray-300 px-3 py-2 text-sm" @error('cierre') aria-invalid="true" aria-describedby="bank-hours-close-error" @enderror>
                    @error('cierre')<p id="bank-hours-close-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <x-filament::button type="submit" wire:loading.attr="disabled">Guardar</x-filament::button>
            </div>
        </form>
    </details>
</section>
