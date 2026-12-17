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
            'documento_titulo' => 'Documento de formulación del PET — Plan Estadístico Departamental del Meta',
            'fases' => [],
            'tarjetas' => [],
            'diagnostico_items' => [],
            'normas' => [],
            'inventario' => [],
            'icet_figuras' => [],
            'enlaces' => [],
            'mostrar_mapa' => true,
            'icet_visible' => true,
            'mostrar_pendientes' => true,
        ];
    }
}
