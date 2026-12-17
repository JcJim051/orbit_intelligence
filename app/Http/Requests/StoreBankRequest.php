<?php

namespace App\Http\Requests;

use App\Services\Bancos\PlantillaCpsMasivo;
use App\Services\Bancos\RadicacionBanco;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreBankRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'max:20'],
            'procedure_type' => ['required', 'string', Rule::in(array_keys(config('bank_requests.procedure_types')))],
            'contract_type' => ['exclude_unless:procedure_type,bank_certificate', 'required', 'string', Rule::in(array_keys(config('bank_requests.certificate_options')))],
            'contract_reference' => ['exclude_unless:procedure_type,bank_certificate', 'exclude_unless:contract_type,cps_new,cps_add', 'required', 'string', 'max:150', 'regex:/\A[0-9]+\z/'],
            'mass_file' => [
                'exclude_unless:procedure_type,bank_certificate',
                'exclude_unless:contract_type,'.implode(',', config('bank_requests.mass_certificate_options')),
                ...PlantillaCpsMasivo::REGLAS,
            ],
            'subject' => [
                'required',
                'string',
                'max:200',
                ...match (true) {
                    $this->isBankCertificate() => ['regex:/\A'.config('bank_requests.cop_pattern').'\z/'],
                    $this->requiresBpin() => ['regex:/\A[0-9]+\z/'],
                    default => [],
                },
            ],
            'official_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254'],
            'budget_mode' => ['exclude_unless:procedure_type,project_registration', 'required', 'string', Rule::in(array_keys(config('bank_requests.budget_modes')))],
            ...BankDocumentRules::documentos(is_string($this->input('procedure_type')) ? $this->input('procedure_type') : null),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $dependencia = app(RadicacionBanco::class)->identificar((string) $this->input('codigo'));
            if ($dependencia === null) {
                $validator->errors()->add('codigo', 'No encontramos una dependencia activa con ese código. Verifique e intente de nuevo.');
            }

            $archivo = $validator->validated()['mass_file'] ?? null;
            if ($archivo) {
                foreach (app(PlantillaCpsMasivo::class)->revisar($archivo)['errores'] as $error) {
                    $validator->errors()->add('mass_file', $error);
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'codigo.required' => 'Ingrese el código de la dependencia.',
            'codigo.max' => 'El código no puede superar los 20 caracteres.',
            'budget_mode.required' => 'Seleccione con o sin trámite presupuestal.',
            'budget_mode.in' => 'Seleccione una modalidad presupuestal válida.',
            'procedure_type.required' => 'Seleccione el tipo de trámite.',
            'procedure_type.in' => 'Seleccione uno de los tipos de trámite del listado.',
            'contract_type.required' => 'Seleccione el tipo de solicitud.',
            'contract_type.in' => 'Seleccione un tipo de solicitud del listado.',
            'mass_file.required' => 'Adjunte la plantilla Excel de personas.',
            'mass_file.extensions' => 'La plantilla debe ser un archivo .xlsx.',
            'mass_file.max' => 'La plantilla no puede superar los 2 MB.',
            'contract_reference.required' => 'Ingrese la cédula.',
            'contract_reference.string' => 'Ingrese la cédula como texto numérico.',
            'contract_reference.max' => 'La cédula no puede superar los 150 dígitos.',
            'contract_reference.regex' => 'La cédula debe contener únicamente dígitos.',
            'subject.required' => match (true) {
                $this->isBankCertificate() => 'Ingrese el valor de la solicitud.',
                $this->requiresBpin() => 'Ingrese el BPIN.',
                default => 'Ingrese el asunto de la solicitud.',
            },
            'subject.max' => match (true) {
                $this->isBankCertificate() => 'El valor no puede superar los 200 caracteres.',
                $this->requiresBpin() => 'El BPIN no puede superar los 200 dígitos.',
                default => 'El asunto no puede superar los 200 caracteres.',
            },
            'subject.regex' => $this->isBankCertificate() ? 'Ingrese un valor en pesos como 1.250.000,50.' : 'El BPIN debe contener únicamente dígitos.',
            'official_name.required' => 'Ingrese el nombre del enlace.',
            'official_name.max' => 'El nombre del enlace no puede superar los 150 caracteres.',
            'email.required' => 'Ingrese el correo del enlace.',
            'email.email' => 'Ingrese un correo electrónico válido.',
            'email.max' => 'El correo electrónico no puede superar los 254 caracteres.',
            ...BankDocumentRules::messages('bank_file', 'el formato'),
            ...BankDocumentRules::mensajesProyecto(),
            ...BankDocumentRules::messages('annex_file', 'el anexo'),
        ];
    }

    private function isBankCertificate(): bool
    {
        return $this->input('procedure_type') === 'bank_certificate';
    }

    private function requiresBpin(): bool
    {
        return in_array($this->input('procedure_type'), config('bank_requests.bpin_procedure_types'), true);
    }
}
