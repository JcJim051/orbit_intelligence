<?php

namespace Database\Seeders;

use App\Models\MicrositioMinibanner;
use App\Models\MicrositioSeccion;
use App\Services\Micrositio\PublicadorMicrositio;
use Illuminate\Database\Seeder;

class MicrositioMinibannerSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->banners() as $banner) {
            $existente = MicrositioMinibanner::query()->where('url', $banner['url'])->first();

            if ($existente !== null) {
                continue;
            }

            MicrositioMinibanner::query()->create($banner);
        }

        $seccion = MicrositioSeccion::query()->where('clave', 'minibanners')->first();

        if ($seccion === null) {
            app(PublicadorMicrositio::class)->publicar('minibanners');
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function banners(): array
    {
        return [
            ['titulo' => 'Plan Estadístico', 'url' => '/micrositio/plan-estadistico', 'icono' => 'plan', 'orden' => 1],
            ['titulo' => 'Indicadores', 'url' => '/micrositio/indicadores', 'icono' => 'indicadores', 'orden' => 2],
            ['titulo' => 'Publicaciones', 'url' => '/micrositio/publicaciones', 'icono' => 'publicaciones', 'orden' => 3],
            ['titulo' => 'Políticas públicas', 'url' => '/micrositio/politicas-publicas', 'icono' => 'politicas', 'orden' => 4],
        ];
    }
}
