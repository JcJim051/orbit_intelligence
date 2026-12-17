<?php

namespace App\Http\Requests;

use App\Enums\BankRequestFileKind;

class BankDocumentRules
{
    /** @return array<string, list<string>> */
    public static function documentos(?string $tramite): array
    {
        $documentos = BankRequestFileKind::documentosPorTramite($tramite);
        if (! $documentos) {
            return [
                'bank_file' => self::archivo(true),
                'annex_file' => self::archivo(false),
            ];
        }

        $rules = [];
        foreach ($documentos as $tipo) {
            $rules['documents.'.$tipo->value] = ['bail', 'required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function mensajesProyecto(): array
    {
        $messages = [];
        foreach ([...BankRequestFileKind::documentosProyecto(), ...BankRequestFileKind::documentosPorTramite('technical_opinion')] as $tipo) {
            $campo = 'documents.'.$tipo->value;
            $messages += self::messages($campo, $tipo->label());
            $messages[$campo.'.mimes'] = $messages[$campo.'.extensions'] = $tipo->label().': adjunte un PDF.';
        }

        return $messages;
    }

    public const MAX_FIRMADO_KB = 20480;

    /** @return array<int, string> */
    public static function firmado(): array
    {
        return ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:'.self::MAX_FIRMADO_KB];
    }

    /**
     * @return array<int, mixed>
     */
    public static function archivo(bool $obligatorio): array
    {
        return [
            'bail',
            $obligatorio ? 'required' : 'nullable',
            'file',
            'mimes:pdf,doc,docx',
            'extensions:pdf,doc,docx',
            'max:10240',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $campo, string $nombre): array
    {
        return [
            $campo.'.required' => 'Adjunte '.$nombre.'.',
            $campo.'.file' => 'Adjunte un archivo válido.',
            $campo.'.uploaded' => 'No se pudo subir el archivo. Verifique que no supere los 10 MB e intente nuevamente.',
            $campo.'.mimes' => 'El archivo debe ser PDF o Word.',
            $campo.'.extensions' => 'Use un archivo PDF o Word con su extensión original.',
            $campo.'.max' => 'El archivo no puede superar los 10 MB.',
        ];
    }
}
