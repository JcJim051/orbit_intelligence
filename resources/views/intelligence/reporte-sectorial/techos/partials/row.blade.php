<div class="grid gap-3 rounded-2xl border border-slate-200 bg-slate-50/60 p-4 md:grid-cols-5 md:items-end" data-ceiling-row>
    <label class="field">
        <span>Fuente de financiación</span>
        <select name="techos[{{ $indice }}][fuente_financiacion_id]" required>
            <option value="">Seleccione una fuente</option>
            @foreach($fuentes as $fuente)
                <option value="{{ $fuente->id }}" @selected((string) ($fila['fuente_financiacion_id'] ?? '') === (string) $fuente->id)>{{ $fuente->etiqueta() }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Asignado</span>
        <input type="number" name="techos[{{ $indice }}][valor]" value="{{ $fila['valor'] ?? '' }}" min="0.01" step="0.01" inputmode="decimal" placeholder="0,00" required>
    </label>
    @foreach(['comprometido' => 'Comprometido', 'obligado' => 'Obligado'] as $campo => $label)
        <label class="field">
            <span>{{ $label }}</span>
            <input type="number" name="techos[{{ $indice }}][{{ $campo }}]" value="{{ $fila[$campo] ?? 0 }}" min="0" step="0.01" inputmode="decimal" required>
        </label>
    @endforeach
    <button type="button" class="btn-small text-red-700 md:col-start-5" data-remove-ceiling>Quitar</button>
</div>
