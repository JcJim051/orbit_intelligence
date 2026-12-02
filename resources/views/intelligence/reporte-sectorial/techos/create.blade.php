@extends('layouts.app', ['title' => 'Crear techos · '.$proyecto->bpin.' · SIID 2.0'])

@php
    use App\Filament\Pages\Workspace;

    $filas = old('techos', [['fuente_financiacion_id' => '', 'valor' => '']]);
    $volver = Workspace::getUrl([
        'workspace' => 'seguimiento-dependencia-reportar',
        'record' => $dependencia->id,
        'seguimiento' => $seguimiento->id,
    ]);
@endphp

@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <header>
        <a class="text-sm font-semibold text-emerald-700" href="{{ $volver }}">← Volver al reporte de la dependencia</a>
        <p class="eyebrow mt-2">Seguimiento a metas · Techo manual</p>
        <h1 class="page-title">Crear techos por fuente</h1>
        <p class="page-subtitle max-w-3xl">Asigne los recursos que no quedaron incluidos en las pasivas cargadas. Al guardar, el proyecto quedará habilitado para reportar.</p>
    </header>

    <section class="grid gap-3 md:grid-cols-3">
        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:col-span-2">
            <p class="eyebrow">Proyecto</p>
            <p class="mt-1 font-bold text-slate-950">{{ $proyecto->bpin }}</p>
            <p class="mt-1 text-sm text-slate-600">{{ $proyecto->nombre }}</p>
        </article>
        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="eyebrow">Corte y dependencia</p>
            <p class="mt-1 font-bold text-slate-950">{{ $seguimiento->etiqueta() }}</p>
            <p class="mt-1 text-sm text-slate-600">{{ $dependencia->nombre }}</p>
        </article>
    </section>

    <section class="panel">
        @if($fuentes->isEmpty())
            <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">No hay fuentes oficiales activas disponibles para agregar.</p>
        @else
            <form method="post" action="{{ route('intelligence.reporte-mensual.techos.store-manual', [$seguimiento, $dependencia, $proyecto]) }}" class="space-y-5" data-manual-ceilings-form>
                @csrf
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-lg font-bold text-slate-950">Fuentes de financiación</h2>
                            <p class="mt-1 text-sm text-slate-500">Seleccione cada fuente oficial y registre su techo para este corte.</p>
                        </div>
                        <button type="button" class="btn-secondary" data-add-ceiling>Agregar fuente</button>
                    </div>

                    <div class="mt-4 space-y-3" data-ceiling-rows>
                        @foreach($filas as $indice => $fila)
                            @include('intelligence.reporte-sectorial.techos.partials.row', ['indice' => $indice, 'fila' => $fila])
                        @endforeach
                    </div>
                    @error('techos')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    @error('techos.*.fuente_financiacion_id')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    @error('techos.*.valor')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                <label class="field">
                    <span>Motivo del registro manual</span>
                    <textarea name="motivo" rows="3" minlength="10" maxlength="2000" required>{{ old('motivo', 'Fuente o valor no incluido en las pasivas cargadas para el corte.') }}</textarea>
                    <small class="text-slate-500">Quedará registrado en el historial de cada techo.</small>
                    @error('motivo')<small class="text-red-600">{{ $message }}</small>@enderror
                </label>

                <div class="flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-4">
                    <a class="btn-secondary" href="{{ $volver }}">Cancelar</a>
                    <button class="btn-primary">Crear techos y habilitar reporte</button>
                </div>
            </form>

            <template data-ceiling-template>
                @include('intelligence.reporte-sectorial.techos.partials.row', ['indice' => '__INDEX__', 'fila' => []])
            </template>
        @endif
    </section>
</div>

@if($fuentes->isNotEmpty())
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-manual-ceilings-form]');
    if (!form) return;
    const rows = form.querySelector('[data-ceiling-rows]');
    const template = document.querySelector('[data-ceiling-template]');
    let index = rows.querySelectorAll('[data-ceiling-row]').length;
    const refresh = () => rows.querySelectorAll('[data-remove-ceiling]').forEach((button) => button.classList.toggle('invisible', rows.children.length === 1));

    form.querySelector('[data-add-ceiling]').addEventListener('click', () => {
        const fragment = template.content.cloneNode(true);
        fragment.querySelectorAll('[name]').forEach((field) => field.name = field.name.replace('__INDEX__', index));
        rows.appendChild(fragment);
        index += 1;
        refresh();
    });
    rows.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-ceiling]');
        if (!button || rows.children.length === 1) return;
        button.closest('[data-ceiling-row]').remove();
        refresh();
    });
    refresh();
});
</script>
@endif
@endsection
