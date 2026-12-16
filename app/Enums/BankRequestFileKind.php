<?php

namespace App\Enums;

enum BankRequestFileKind: string
{
    case Justificacion = 'justificacion';
    case Carta = 'carta';
    case Soporte = 'soporte';
    case CertificadoPlan = 'certificado_plan';
    case PlanInversion = 'plan_inversion';
    case Presupuesto = 'presupuesto';
    case Cronograma = 'cronograma';
    case Formato = 'formato';
    case Anexo = 'anexo';
    case PersonasCps = 'personas_cps';
    case VistoBueno = 'visto_bueno';
    case Firmado = 'firmado';

    /** @return list<self> */
    public static function documentosProyecto(): array
    {
        return [self::Justificacion, self::Carta, self::Soporte, self::CertificadoPlan, self::PlanInversion, self::Presupuesto, self::Cronograma];
    }

    public function label(): string
    {
        return match ($this) {
            self::Justificacion => 'Justificación técnica',
            self::Carta => 'Carta de presentación',
            self::Soporte => 'Soporte técnico',
            self::CertificadoPlan => 'Certificado de Plan de Desarrollo',
            self::PlanInversion => 'Plan de inversión',
            self::Presupuesto => 'Presupuesto resumen',
            self::Cronograma => 'Cronograma',
            self::Formato => 'Formato',
            self::Anexo => 'Anexo',
            self::PersonasCps => 'Plantilla de personas CPS',
            self::VistoBueno => 'Documento con visto bueno',
            self::Firmado => 'Certificado firmado',
        };
    }
}
