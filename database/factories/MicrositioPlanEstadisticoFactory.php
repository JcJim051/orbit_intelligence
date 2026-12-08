<?php

namespace Database\Factories;

use App\Models\MicrositioPlanEstadistico;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MicrositioPlanEstadistico> */
class MicrositioPlanEstadisticoFactory extends Factory
{
    protected $model = MicrositioPlanEstadistico::class;

    public function definition(): array
    {
        return [
            'hero_titulo' => 'Plan Estadístico Departamental del Meta',
            'hero_boton' => 'Ver documento',
            'hero_boton_ancla' => 'documento-destacado',
            'documento_etiqueta' => 'Documento destacado',
            'documento_titulo' => 'Documento de formulación del PET — Plan Estadístico Departamental del Meta',
            'documento_aprobacion' => 'Aprobado por el DANE',
            'accesos' => [],
            'fases_titulo' => 'Fases',
            'fases' => [],
            'normas' => [],
            'inventario' => [],
            'icet_visible' => true,
            'icet_titulo' => 'ICET',
            'icet_figuras' => [],
            'glosario' => [],
            'mostrar_pendientes' => true,
        ];
    }
}
