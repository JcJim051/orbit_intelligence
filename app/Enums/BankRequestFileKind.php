<?php

namespace App\Enums;

enum BankRequestFileKind: string
{
    case Formato = 'formato';
    case Anexo = 'anexo';
    case PersonasCps = 'personas_cps';
    case VistoBueno = 'visto_bueno';
    case Firmado = 'firmado';

    public function label(): string
    {
        return match ($this) {
            self::Formato => 'Formato',
            self::Anexo => 'Anexo',
            self::PersonasCps => 'Plantilla de personas CPS',
            self::VistoBueno => 'Documento con visto bueno',
            self::Firmado => 'Certificado firmado',
        };
    }
}
