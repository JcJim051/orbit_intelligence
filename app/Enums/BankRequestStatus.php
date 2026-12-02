<?php

namespace App\Enums;

enum BankRequestStatus: string
{
    case Recibido = 'recibido';
    case EnProceso = 'en_proceso';
    case Devuelto = 'devuelto';
    case Aceptado = 'aceptado';
    case EnFirma = 'en_firma';
    case Firmado = 'firmado';
    case Radicado = 'radicado';

    /** @return list<self> */
    public static function estadosVisiblesParaGerencia(): array
    {
        return [self::EnFirma, self::Firmado, self::Radicado];
    }

    public function label(): string
    {
        return match ($this) {
            self::Recibido => 'Recibido',
            self::EnProceso => 'En proceso',
            self::Devuelto => 'Devuelto',
            self::Aceptado => 'Aceptado',
            self::EnFirma => 'Pendiente de firma',
            self::Firmado => 'Firmado, pendiente de radicación',
            self::Radicado => 'Radicado',
        };
    }

    public function permiteDecisionInicial(): bool
    {
        return in_array($this, [self::Recibido, self::EnProceso, self::Devuelto], true);
    }
}
