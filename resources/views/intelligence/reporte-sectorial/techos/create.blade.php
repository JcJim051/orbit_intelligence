@extends('layouts.app', ['title' => 'Administrar fuentes · '.$proyecto->bpin.' · SIID 2.0'])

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
        <p class="eyebrow mt-2">Seguimiento a metas · Control financiero</p>
        <h1 class="page-title">Administrar fuentes y techos</h1>
        <p class="page-subtitle max-w-3xl">Agregue las fuentes faltantes o retire registros creados por error. Cada cambio queda trazado.</p>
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

    <section class="panel space-y-3">
        <div>
            <h2 class="text-lg font-bold text-slate-950">Fuentes actuales</h2>
            <p class="mt-1 text-sm text-slate-500">El retiro se bloquea si la fuente tiene programación, ejecución, focalización o trazadores con valores positivos.</p>
        </div>
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full min-w-[760px] text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Fuente</th><th class="px-4 py-3">Asignado</th><th class="px-4 py-3">Comprometido</th><th class="px-4 py-3">Obligado</th><th class="px-4 py-3 text-right">Acción</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($techosActuales as $techo)
                        <tr>
                            <td class="px-4 py-3"><strong>{{ $techo->fuente->etiqueta() }}</strong><p class="text-xs text-slate-500">{{ $techo->lineas_count }} línea(s) de pasiva · {{ $techo->base === 'manual' ? 'Registro manual' : 'Pasiva' }}</p></td>
                            <td class="px-4 py-3 font-semibold">${{ number_format($techo->valorReferencia('asignado'), 2, ',', '.') }}</td>
                            <td class="px-4 py-3 font-semibold">${{ number_format($techo->valorReferencia('comprometido'), 2, ',', '.') }}</td>
                            <td class="px-4 py-3 font-semibold">${{ number_format($techo->valorReferencia('obligado'), 2, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right"><button type="button" class="btn-small text-red-700" data-remove-source-target="retirar-fuente-{{ $techo->id }}">Retirar fuente</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">El proyecto no tiene fuentes activas en este corte.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        @if($fuentes->isEmpty())
            <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">No hay otras fuentes oficiales activas disponibles para agregar.</p>
        @else
            <form method="post" action="{{ route('intelligence.reporte-mensual.techos.store-manual', [$seguimiento, $dependencia, $proyecto]) }}" class="space-y-5" data-manual-ceilings-form>
                @csrf
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-lg font-bold text-slate-950">Agregar fuentes</h2>
                            <p class="mt-1 text-sm text-slate-500">Seleccione cada fuente oficial faltante y registre sus valores de control para este corte.</p>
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
                    <button class="btn-primary">Guardar nuevas fuentes</button>
                </div>
            </form>

            <template data-ceiling-template>
                @include('intelligence.reporte-sectorial.techos.partials.row', ['indice' => '__INDEX__', 'fila' => []])
            </template>
        @endif
    </section>
</div>

@foreach($techosActuales as $techo)
    <dialog id="retirar-fuente-{{ $techo->id }}" class="w-full max-w-lg rounded-3xl border border-slate-200 p-0 shadow-2xl backdrop:bg-slate-950/50">
        <form method="post" action="{{ route('intelligence.reporte-mensual.techos.destroy', $techo) }}" class="bg-white">
            @csrf
            @method('DELETE')
            <div class="border-b border-slate-100 px-6 py-4">
                <p class="eyebrow">Corrección de fuente</p>
                <h3 class="text-xl font-bold text-slate-950">Retirar {{ $techo->fuente->etiqueta() }}</h3>
                <p class="mt-1 text-sm text-slate-500">La fuente desaparecerá del reporte, pero conservará su historial. Una nueva pasiva oficial podrá restaurarla.</p>
            </div>
            <div class="space-y-4 px-6 py-5">
                <label class="field"><span>Motivo del retiro</span><textarea name="motivo" rows="3" minlength="10" maxlength="2000" required></textarea></label>
                <div class="flex justify-end gap-2"><button type="button" class="btn-secondary" data-remove-source-close>Cancelar</button><button class="btn-danger">Confirmar retiro</button></div>
            </div>
        </form>
    </dialog>
@endforeach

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
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-remove-source-target]').forEach((button) => button.addEventListener('click', () => document.getElementById(button.dataset.removeSourceTarget)?.showModal()));
    document.querySelectorAll('[data-remove-source-close]').forEach((button) => button.addEventListener('click', () => button.closest('dialog')?.close()));
});
</script>
@endsection
