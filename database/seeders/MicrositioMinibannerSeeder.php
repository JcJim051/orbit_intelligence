<?php

namespace Database\Seeders;

use App\Models\MicrositioMinibanner;
use App\Models\MicrositioSeccion;
use App\Services\Micrositio\PublicadorMicrositio;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class MicrositioMinibannerSeeder extends Seeder
{
    public function run(): void
    {
        $actualizados = [];

        foreach ($this->banners() as $banner) {
            $this->copiarFoto($banner['archivo']);
            unset($banner['archivo']);

            $existente = MicrositioMinibanner::query()->where('url', $banner['url'])->first();

            if ($existente === null) {
                $nuevo = MicrositioMinibanner::query()->create($banner);
                $actualizados[] = (int) $nuevo->getKey();

                continue;
            }

            $cambios = [];

            if (blank($existente->imagen_path)) {
                $cambios['imagen_path'] = $banner['imagen_path'];
            }

            if (blank($existente->credito)) {
                $cambios['credito'] = $banner['credito'];
            }

            if ($cambios === []) {
                continue;
            }

            $existente->update($cambios);
            $actualizados[] = (int) $existente->getKey();
        }

        $this->publicar($actualizados);
    }

    /**
     * @param  list<int>  $ids
     */
    private function publicar(array $ids): void
    {
        $seccion = MicrositioSeccion::query()->where('clave', 'minibanners')->first();

        if ($seccion === null) {
            app(PublicadorMicrositio::class)->publicar('minibanners');

            return;
        }

        if ($ids === []) {
            return;
        }

        $publicado = is_array($seccion->publicado) ? $seccion->publicado : ['registros' => []];
        $registros = is_array($publicado['registros'] ?? null) ? $publicado['registros'] : [];
        $cambio = false;

        foreach ($registros as $indice => $registro) {
            $id = (int) ($registro['id'] ?? 0);

            if (! in_array($id, $ids, true)) {
                continue;
            }

            $modelo = MicrositioMinibanner::query()->find($id);

            if ($modelo === null) {
                continue;
            }

            $atributos = is_array($registro['atributos'] ?? null) ? $registro['atributos'] : [];

            if (blank($atributos['imagen_path'] ?? null)) {
                $atributos['imagen_path'] = $modelo->imagen_path;
                $cambio = true;
            }

            if (blank($atributos['credito'] ?? null)) {
                $atributos['credito'] = $modelo->credito;
                $cambio = true;
            }

            $registros[$indice]['atributos'] = $atributos;
        }

        if (! $cambio) {
            return;
        }

        $publicado['registros'] = $registros;
        $seccion->update(['publicado' => $publicado, 'publicado_en' => now()]);
    }

    private function copiarFoto(string $archivo): void
    {
        $destino = 'micrositio/minibanners/'.$archivo;

        if (Storage::disk('public')->exists($destino)) {
            return;
        }

        $origen = database_path('seeders/files/minibanners/'.$archivo);

        if (! is_file($origen)) {
            return;
        }

        Storage::disk('public')->put($destino, (string) file_get_contents($origen));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function banners(): array
    {
        return [
            [
                'titulo' => 'Plan Estadístico',
                'url' => '/micrositio/plan-estadistico',
                'icono' => 'plan',
                'orden' => 1,
                'archivo' => 'banner_foto_1.jpg',
                'imagen_path' => 'micrositio/minibanners/banner_foto_1.jpg',
                'credito' => '«Atardecer llanero río Meta 01», Jairo Alexis Torres Daza 22, CC BY-SA 4.0, Wikimedia Commons',
            ],
            [
                'titulo' => 'Indicadores',
                'url' => '/micrositio/indicadores',
                'icono' => 'indicadores',
                'orden' => 2,
                'archivo' => 'banner_foto_2.jpg',
                'imagen_path' => 'micrositio/minibanners/banner_foto_2.jpg',
                'credito' => 'Sierra de La Macarena, Adrianava.yviene, CC BY-SA 4.0, Wikimedia Commons',
            ],
            [
                'titulo' => 'Publicaciones',
                'url' => '/micrositio/publicaciones',
                'icono' => 'publicaciones',
                'orden' => 3,
                'archivo' => 'banner_foto_3.jpg',
                'imagen_path' => 'micrositio/minibanners/banner_foto_3.jpg',
                'credito' => '«Paisaje desde una montaña en Villavicencio», María de los ángeles Medina Martínez, CC BY-SA 4.0, Wikimedia Commons',
            ],
            [
                'titulo' => 'Políticas públicas',
                'url' => '/micrositio/politicas-publicas',
                'icono' => 'politicas',
                'orden' => 4,
                'archivo' => 'banner_foto_4.jpg',
                'imagen_path' => 'micrositio/minibanners/banner_foto_4.jpg',
                'credito' => '«Puerto Gaitán, desde el río Manacacías», CarlosE Duarte, CC BY 3.0, Wikimedia Commons',
            ],
        ];
    }
}
