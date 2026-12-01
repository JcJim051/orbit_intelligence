<?php

namespace App\Enums;

enum BankRequestFileKind: string
{
    case Formato = 'formato';
    case Anexo = 'anexo';
    case VistoBueno = 'visto_bueno';
    case Firmado = 'firmado';

    public function label(): string
    {
        return match ($this) {
            self::Formato => 'Formato',
            self::Anexo => 'Anexo',
            self::VistoBueno => 'Documento con visto bueno',
            self::Firmado => 'Certificado firmado',
        };
    }
}
