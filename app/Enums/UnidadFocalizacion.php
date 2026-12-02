<?php

namespace App\Enums;

enum UnidadFocalizacion: string
{
    case Personas = 'personas';
    case Familias = 'familias';
    case Municipios = 'municipios';

    public function label(): string
    {
        return match ($this) {
            self::Personas => 'Personas',
            self::Familias => 'Familias',
            self::Municipios => 'Municipios',
        };
    }

    public function labelAtendidos(): string
    {
        return $this->label().' atendidos';
    }
}
