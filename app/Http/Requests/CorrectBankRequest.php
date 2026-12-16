<?php

namespace App\Http\Requests;

use App\Models\BankRequest;
use Illuminate\Foundation\Http\FormRequest;

class CorrectBankRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $numero = $this->input('numero_seguimiento');
        $proyecto = is_string($numero) && BankRequest::query()
            ->where('numero_seguimiento', strtoupper(trim($numero)))
            ->whereNotNull('budget_mode')->exists();

        return [
            'numero_seguimiento' => ['required', 'string', 'max:20'],
            ...BankDocumentRules::documentos($proyecto),
        ];
    }

    public function messages(): array
    {
        return [
            'numero_seguimiento.required' => 'Ingrese el número de seguimiento.',
            'numero_seguimiento.max' => 'El número de seguimiento no puede superar los 20 caracteres.',
            ...BankDocumentRules::messages('bank_file', 'el formato corregido'),
            ...BankDocumentRules::mensajesProyecto(),
            ...BankDocumentRules::messages('annex_file', 'el anexo'),
        ];
    }
}
