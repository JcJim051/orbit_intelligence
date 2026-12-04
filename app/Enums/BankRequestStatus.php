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
    case AnulacionSolicitada = 'anulacion_solicitada';
    case CorreccionSolicitada = 'correccion_solicitada';
    case EnCorreccion = 'en_correccion';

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
            self::AnulacionSolicitada => 'Anulación solicitada',
            self::CorreccionSolicitada => 'Corrección solicitada',
            self::EnCorreccion => 'En proceso de corrección',
        };
    }

    public function permiteDecisionInicial(): bool
    {
        return in_array($this, [self::Recibido, self::EnProceso, self::Devuelto], true);
    }

    public function permiteSolicitarAnulacion(): bool
    {
        return ! in_array($this, [self::Radicado, self::AnulacionSolicitada], true);
    }

    public function permiteSolicitarCorreccion(): bool
    {
        return $this->permiteSolicitarAnulacion()
            && ! in_array($this, [self::CorreccionSolicitada, self::EnCorreccion], true);
    }

    public function permiteEnviarAFirma(): bool
    {
        return in_array($this, [self::Aceptado, self::EnCorreccion], true);
    }
}
