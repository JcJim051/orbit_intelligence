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
    case Recursos = 'recursos';
    case JustificacionSector = 'justificacion_sector';
    case JustificacionTramite = 'justificacion_mov';
    case CartaMovimiento = 'carta_movimiento';
    case CertificadoBanco = 'certificado_banco';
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

    /** @return list<self> */
    public static function documentosPorTramite(?string $tramite): array
    {
        return match ($tramite) {
            'technical_opinion' => [self::Recursos, self::JustificacionSector, self::CartaMovimiento, self::CertificadoBanco],
            'project_registration', 'budget_certificate' => self::documentosProyecto(),
            default => [],
        };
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
            self::Recursos => 'Certificado de existencia de recursos',
            self::JustificacionSector => 'Justificación técnica expedida por la secretaría sectorial responsable de la ordenación del gasto',
            self::JustificacionTramite => 'Justificación técnica para la realización del trámite presupuestal',
            self::CartaMovimiento => 'Carta de presentación del movimiento presupuestal que contenga el árbol presupuestal',
            self::CertificadoBanco => 'Certificado del Banco de Programas y Proyectos de Inversión para trámites presupuestales de los proyectos mencionados en el árbol presupuestal',
            self::Formato => 'Formato',
            self::Anexo => 'Anexo',
            self::PersonasCps => 'Plantilla de personas CPS',
            self::VistoBueno => 'Documento con visto bueno',
            self::Firmado => 'Certificado firmado',
        };
    }
}
