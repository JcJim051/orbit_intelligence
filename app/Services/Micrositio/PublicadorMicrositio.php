<?php

namespace App\Services\Micrositio;

use App\Models\MicrositioCifra;
use App\Models\MicrositioHero;
use App\Models\MicrositioIndicador;
use App\Models\MicrositioMapa;
use App\Models\MicrositioMenu;
use App\Models\MicrositioMinibanner;
use App\Models\MicrositioPie;
use App\Models\MicrositioPlanEstadistico;
use App\Models\MicrositioPolitica;
use App\Models\MicrositioPublicacion;
use App\Models\MicrositioSeccion;
use App\Models\MicrositioTema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PublicadorMicrositio
{
    /** @var array<string, array<string, mixed>|null> */
    private array $cache = [];

    /**
     * @return array<string, class-string<Model>>
     */
    public function secciones(): array
    {
        return [
            'hero' => MicrositioHero::class,
            'cifras' => MicrositioCifra::class,
            'temas' => MicrositioTema::class,
            'indicadores' => MicrositioIndicador::class,
            'publicaciones' => MicrositioPublicacion::class,
            'menu' => MicrositioMenu::class,
            'minibanners' => MicrositioMinibanner::class,
            'pie' => MicrositioPie::class,
            'politicas' => MicrositioPolitica::class,
            'mapa' => MicrositioMapa::class,
            'plan_estadistico' => MicrositioPlanEstadistico::class,
        ];
    }

    public function publicar(string $seccion): void
    {
        if ($seccion === 'minibanners') {
            $activos = MicrositioMinibanner::query()->where('activo', true)->count();

            if ($activos !== 0 && ! in_array($activos, [2, 4, 6, 8], true)) {
                throw ValidationException::withMessages([
                    'activo' => 'Los mini banners activos deben ser 2, 4, 6 u 8. Con cero activos la franja no se muestra. Ahora hay '.$activos.'.',
                ]);
            }
        }

        $registros = $this->consulta($seccion)->get()->map(fn (Model $registro): array => [
            'id' => $registro->getKey(),
            'atributos' => $this->atributos($registro),
        ])->values()->all();

        if (in_array($seccion, ['politicas', 'cifras'], true)) {
            ContadoresMicrositio::olvidar();
        }

        MicrositioSeccion::query()->updateOrCreate(
            ['clave' => $seccion],
            [
                'publicado' => ['registros' => $registros],
                'publicado_en' => now(),
            ],
        );

        unset($this->cache[$seccion]);
    }

    public function actualizarPoliticaDesdeApi(MicrositioPolitica $politica): void
    {
        $seccion = MicrositioSeccion::query()->where('clave', 'politicas')->lockForUpdate()->first();
        $payload = $seccion?->publicado;
        if (! is_array($payload['registros'] ?? null)) {
            return;
        }
        foreach ($payload['registros'] as &$registro) {
            if ((int) $registro['id'] !== (int) $politica->getKey()) {
                continue;
            }
            $registro['atributos'] = array_replace($registro['atributos'], $politica->only([
                'nombre', 'objetivo', 'ordenanza', 'vigencia', 'responsable', 'estado_ciclo', 'tesseracore',
            ]));
            $seccion->update(['publicado' => $payload]);
            unset($this->cache['politicas']);
            ContadoresMicrositio::olvidar();

            return;
        }
    }

    public function estadoDe(string $seccion, Model $registro): string
    {
        $publicado = $this->atributosPublicados($seccion, (int) $registro->getKey());

        if ($publicado === null) {
            return 'borrador';
        }

        return $publicado == $this->atributos($registro) ? 'publicado' : 'borrador';
    }

    public function seccionPublicada(string $seccion): bool
    {
        $publicados = $this->registrosPublicados($seccion);
        $borrador = $this->consulta($seccion)->get()->map(fn (Model $registro): array => $this->atributos($registro))->values()->all();
        $vigentes = array_map(fn (array $registro): array => $registro['atributos'], $publicados);

        return $borrador == $vigentes && $publicados !== [];
    }

    /**
     * @return list<array{id: int, atributos: array<string, mixed>}>
     */
    public function registrosPublicados(string $seccion): array
    {
        $publicado = $this->payload($seccion);
        $registros = $publicado['registros'] ?? [];

        if (! is_array($registros)) {
            return [];
        }

        return array_values(array_map(function (mixed $registro) use ($seccion): array {
            $id = (int) (is_array($registro) ? ($registro['id'] ?? 0) : 0);
            $atributos = is_array($registro) && is_array($registro['atributos'] ?? null) ? $registro['atributos'] : [];

            return [
                'id' => $id,
                'atributos' => $this->normalizar($seccion, $atributos),
            ];
        }, $registros));
    }

    /** @return list<array{id: int, atributos: array<string, mixed>}> */
    public function politicasPublicas(): array
    {
        return array_values(array_filter(
            $this->registrosPublicados('politicas'),
            fn (array $registro): bool => ! (bool) ($registro['atributos']['es_ejemplo'] ?? false),
        ));
    }

    /**
     * @return list<array{id: int, atributos: array<string, mixed>}>
     */
    public function registrosBorrador(string $seccion): array
    {
        return $this->consulta($seccion)->get()->map(fn (Model $registro): array => [
            'id' => (int) $registro->getKey(),
            'atributos' => $this->atributos($registro),
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function atributosPublicados(string $seccion, int $id): ?array
    {
        foreach ($this->registrosPublicados($seccion) as $registro) {
            if ($registro['id'] === $id) {
                return $registro['atributos'];
            }
        }

        return null;
    }

    /**
     * @return Builder<Model>
     */
    private function consulta(string $seccion): Builder
    {
        $modelo = $this->modelo($seccion);
        $consulta = $modelo::query();

        if ($seccion === 'plan_estadistico') {
            $consulta->orderBy('id');
        } elseif (! in_array($seccion, ['hero', 'pie', 'mapa'], true)) {
            $consulta->orderBy('orden')->orderBy('id');
        }

        if ($seccion === 'indicadores') {
            $consulta->with(['tema', 'dashboard', 'dataSource']);
        }

        return $consulta;
    }

    /**
     * @return class-string<Model>
     */
    public function modelo(string $seccion): string
    {
        $modelo = $this->secciones()[$seccion] ?? null;

        if ($modelo === null) {
            throw new InvalidArgumentException('Sección de micrositio desconocida.');
        }

        return $modelo;
    }

    /**
     * @return array<string, mixed>
     */
    private function atributos(Model $registro): array
    {
        if (! method_exists($registro, 'atributosPublicables')) {
            return [];
        }

        $seccion = array_search($registro::class, $this->secciones(), true);

        return $this->normalizar(is_string($seccion) ? $seccion : '', $registro->atributosPublicables());
    }

    /**
     * @param  array<string, mixed>  $atributos
     * @return array<string, mixed>
     */
    private function normalizar(string $seccion, array $atributos): array
    {
        $salida = [];

        foreach ($this->claves($seccion) as $clave) {
            $valor = $atributos[$clave] ?? null;
            $salida[$clave] = is_bool($valor) || $valor === null ? $valor : (is_int($valor) ? $valor : $valor);
        }

        return $salida;
    }

    /**
     * @return list<string>
     */
    private function claves(string $seccion): array
    {
        return match ($seccion) {
            'hero' => ['eyebrow', 'titulo', 'subtitulo', 'fuentes_linea', 'pildoras', 'banner_path', 'usar_imagen_fondo'],
            'cifras' => ['valor', 'origen', 'criterio', 'etiqueta', 'descripcion', 'fuente', 'fecha_corte', 'es_ejemplo', 'orden', 'activo'],
            'temas' => ['slug', 'nombre', 'orden'],
            'politicas' => ['slug', 'nombre', 'descripcion', 'objetivo', 'ordenanza', 'vigencia', 'responsable', 'orden', 'es_ejemplo', 'documentos', 'nombres_documentos', 'estado_ciclo', 'tesseracore'],
            'indicadores' => ['codigo', 'nombre', 'tema_slug', 'tema_nombre', 'dashboard_uuid', 'descripcion', 'es_publico', 'es_ejemplo', 'conjunto_datos', 'tabular_data_source_id', 'tabular_data_source_version', 'orden'],
            'publicaciones' => ['tipo', 'titulo', 'fecha', 'resumen', 'archivo_path', 'nombre_archivo', 'es_ejemplo', 'orden', 'grupo', 'enlace'],
            'menu' => ['texto', 'url', 'orden', 'activo'],
            'minibanners' => ['titulo', 'url', 'nueva_pestana', 'imagen_path', 'icono', 'icono_path', 'color_circulo', 'credito', 'orden', 'activo'],
            'plan_estadistico' => MicrositioPlanEstadistico::CLAVES,
            'pie' => ['direccion', 'horario', 'conmutador', 'linea_gratuita', 'anticorrupcion', 'correo', 'judiciales'],
            'mapa' => ['mostrar_bloque', 'capa_principal', 'capas_adicionales', 'periodo_modo', 'periodo_fijo', 'paleta', 'polaridad', 'texto_tarjeta', 'texto_cta', 'url_cta', 'url_ficha_tecnica', 'url_indicadores_municipio'],
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $seccion): array
    {
        if (! array_key_exists($seccion, $this->cache)) {
            $this->cache[$seccion] = MicrositioSeccion::query()->where('clave', $seccion)->first()?->publicado;
        }

        return is_array($this->cache[$seccion]) ? $this->cache[$seccion] : [];
    }
}
