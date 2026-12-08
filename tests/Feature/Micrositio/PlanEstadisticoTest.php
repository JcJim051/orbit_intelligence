<?php

use App\Enums\UserRole;
use App\Filament\Resources\MicrositioPlanEstadisticoResource\Pages\EditMicrositioPlanEstadistico;
use App\Filament\Resources\MicrositioPlanEstadisticoResource\Pages\ListMicrositioPlanEstadisticos;
use App\Models\MicrositioPlanEstadistico;
use App\Models\MicrositioPublicacion;
use App\Models\User;
use App\Services\Micrositio\PublicadorMicrositio;
use Database\Seeders\MicrositioPlanEstadisticoSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Http::fake(fn () => Http::response('ok', 200));
    $this->seed(MicrositioPlanEstadisticoSeeder::class);
});

test('la página publica el diseño del plan, el menú y no incluye glosario', function () {
    expect(Schema::hasColumn('micrositio_planes_estadisticos', 'glosario'))->toBeFalse();
    expect(app(PublicadorMicrositio::class)->seccionPublicada('plan_estadistico'))->toBeTrue();

    $this->get(route('micrositio.plan-estadistico'))
        ->assertOk()
        ->assertSee('class="govco"', false)
        ->assertSee('class="foot"', false)
        ->assertSee('family=Nunito+Sans', false)
        ->assertSee('class="wrap breadcrumbs"', false)
        ->assertSee('href="/micrositio/plan-estadistico"', false)
        ->assertSee('Sistema Integral de Información Departamental · SIID')
        ->assertSee('Plan Estadístico Territorial del Meta', false)
        ->assertSee('2026–2028', false)
        ->assertSee('Primer plan estadístico del Meta')
        ->assertSee('Mapa de los 29 municipios del Meta', false)
        ->assertSee('Aprobado por el DANE')
        ->assertSee('plan-estadistico-territorial-meta-pet-2026-2028.pdf', false)
        ->assertSee('31 actores · 16 mesas técnicas')
        ->assertSee('149 indicadores propios')
        ->assertSee('Ordenanza 1277 de 2024')
        ->assertSee('Antecedente —')
        ->assertSee('Ley 2335 de 2023')
        ->assertSee('Resolución 1118 de 2020')
        ->assertSee('Comité interinstitucional de gestión de información')
        ->assertSee('2024005500096')
        ->assertSee('data-inventario', false)
        ->assertSee('hotelera')
        ->assertSeeInOrder(['54', '58'])
        ->assertSee('Página oficial del PET — Gobernación del Meta')
        ->assertSee('[PENDIENTE]')
        ->assertDontSee('Glosario')
        ->assertDontSee('id="video"', false)
        ->assertDontSee('Accesos del plan', false);
});

test('el seeder no pisa un texto ya editado y se puede ejecutar dos veces', function () {
    $conteo = MicrositioPublicacion::query()->where('tipo', 'Plan Estadístico')->count();
    $plan = MicrositioPlanEstadistico::query()->firstOrFail();
    $plan->update(['hero_titulo' => 'Título editado en Filament']);

    $this->seed(MicrositioPlanEstadisticoSeeder::class);

    expect($plan->fresh()->hero_titulo)->toBe('Título editado en Filament')
        ->and(MicrositioPublicacion::query()->where('tipo', 'Plan Estadístico')->count())->toBe($conteo);

    $plan->update(['hero_titulo' => 'Plan Estadístico Departamental del Meta']);
    $this->seed(MicrositioPlanEstadisticoSeeder::class);

    expect($plan->fresh()->hero_titulo)->toBe('Plan Estadístico Territorial del Meta 2026–2028');
});

test('la vista previa muestra el borrador y publicar lo refleja', function () {
    $plan = MicrositioPlanEstadistico::query()->firstOrFail();
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('management'));

    $this->get('/gestion/micrositio-plan-estadistico')->assertOk()->assertDontSee('Glosario');
    Livewire::test(EditMicrositioPlanEstadistico::class, ['record' => $plan->getKey()])
        ->fillForm(['hero_titulo' => 'Título guardado en el panel'])
        ->call('save')
        ->assertHasNoFormErrors();

    $this->get(route('micrositio.plan-estadistico'))->assertDontSee('Título guardado en el panel');
    $this->get(route('micrositio.plan-estadistico', ['preview' => 1]))
        ->assertOk()
        ->assertSee('Título guardado en el panel')
        ->assertSee('VISTA PREVIA DEL BORRADOR');

    Livewire::test(ListMicrositioPlanEstadisticos::class)->callAction('publicar')->assertHasNoActionErrors();
    auth()->logout();
    $this->get(route('micrositio.plan-estadistico'))->assertSee('Título guardado en el panel');
});

test('el video permanece oculto hasta que hay una url y los enlaces vacíos no se muestran', function () {
    $plan = MicrositioPlanEstadistico::query()->firstOrFail();
    $this->get(route('micrositio.plan-estadistico'))->assertDontSee('id="video"', false);

    $plan->update([
        'video_titulo' => 'Video del plan',
        'video_url' => 'https://www.youtube.com/watch?v=abcdefghijk',
        'enlaces' => [],
    ]);
    app(PublicadorMicrositio::class)->publicar('plan_estadistico');

    $this->get(route('micrositio.plan-estadistico'))
        ->assertOk()
        ->assertSee('id="video"', false)
        ->assertSee('https://www.youtube-nocookie.com/embed/abcdefghijk', false)
        ->assertSee('Video del plan')
        ->assertDontSee('Enlaces de interés');
});

test('los documentos se paginan de a cuatro y la búsqueda filtra sin coincidencias', function () {
    $this->get(route('micrositio.plan-estadistico'))
        ->assertOk()
        ->assertSee('doc_page=2#documentos', false)
        ->assertSee('placeholder="Buscar documento…"', false)
        ->assertDontSee('Anexo 4 — Indicadores de otros actores');

    $this->get(route('micrositio.plan-estadistico', ['doc_page' => 2]))
        ->assertOk()
        ->assertSee('Anexo 4 — Indicadores de otros actores')
        ->assertDontSee('Anexo 1 — Inventario de indicadores propios y de uso')
        ->assertSee('aria-current="page"', false);

    $this->get(route('micrositio.plan-estadistico', ['doc_q' => 'estadistico']))
        ->assertOk()
        ->assertSee('Plan Estadístico Territorial del Meta (PET) 2026–2028')
        ->assertDontSee('Anexo 3 — Inventario de registros administrativos');

    $this->get(route('micrositio.plan-estadistico', ['doc_q' => 'zzzz']))
        ->assertOk()
        ->assertSee('No hay documentos que coincidan')
        ->assertDontSee('Anexo 1 — Inventario de indicadores propios y de uso');
});

test('los tres conteos del inventario abren el detalle y el seeder no pisa una fila editada', function () {
    $plan = MicrositioPlanEstadistico::query()->firstOrFail();
    $registros = collect($plan->inventario)->firstWhere('titulo', 'Registros administrativos');
    $demandas = collect($plan->inventario)->firstWhere('titulo', 'Demandas de información insatisfechas');

    expect($registros['registros'])->toHaveCount(72)
        ->and($registros['registros'][0]['codigo'])->toBe('F-CDE-02')
        ->and($registros['registros'][0]['nombre'])->toContain('FICHA TECNICA DE SEMILLERO')
        ->and($registros['registros'][42]['codigo'])->toBe('')
        ->and($demandas['registros'])->toBe([])
        ->and($demandas['nota'])->toBe('Listado detallado pendiente de publicar')
        ->and($demandas['cuellos'])->toHaveCount(6);

    $html = $this->get(route('micrositio.plan-estadistico'))->assertOk()->getContent();
    expect(substr_count($html, 'data-inventario '))->toBe(3);
    expect($html)->toContain('F-CDE-02')
        ->toContain('FICHA TECNICA DE SEMILLERO')
        ->toContain('SECRETARIA DE COMPETITIVIDAD Y DESARROLLO ECON')
        ->toContain('Listado detallado pendiente de publicar')
        ->toContain('52 %')
        ->toContain('Insuficiente desagregaci');

    $items = $plan->inventario;
    $items[1]['registros'][0]['nombre'] = 'Nombre editado en Filament';
    $items[2]['registros'] = [[
        'codigo' => 'D-01',
        'nombre' => 'Demanda cargada despues',
        'area' => 'Social',
        'tema' => 'Salud',
        'entidad' => 'Secretaría de Salud',
        'orden' => 1,
    ]];
    $plan->update(['inventario' => $items]);
    app(PublicadorMicrositio::class)->publicar('plan_estadistico');
    $this->seed(MicrositioPlanEstadisticoSeeder::class);

    $fresco = $plan->fresh();
    expect($fresco->inventario[1]['registros'])->toHaveCount(72)
        ->and($fresco->inventario[1]['registros'][0]['nombre'])->toBe('Nombre editado en Filament')
        ->and($fresco->inventario[2]['registros'][0]['codigo'])->toBe('D-01');

    $this->get(route('micrositio.plan-estadistico'))
        ->assertSee('Nombre editado en Filament')
        ->assertSee('D-01')
        ->assertSee('Demanda cargada despues');
});
