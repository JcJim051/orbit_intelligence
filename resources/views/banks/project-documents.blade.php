@foreach (\App\Enums\BankRequestFileKind::documentosPorTramite($tramite) as $tipo)
    <div class="field full" data-project-document="{{ $tramite }}" @if (!$visible) hidden @endif>
        <label for="document-{{ $tipo->value }}">{{ $tipo->label() }} <span aria-hidden="true">*</span></label>
        <div class="bank-upload bank-upload-area">
            <input type="file" id="document-{{ $tipo->value }}" name="documents[{{ $tipo->value }}]" accept=".pdf,application/pdf" required @disabled(!$visible)>
            <p>PDF. Máximo 10 MB.</p>
        </div>
        @error('documents.'.$tipo->value)<p class="field-error">{{ $message }}</p>@enderror
    </div>
@endforeach
