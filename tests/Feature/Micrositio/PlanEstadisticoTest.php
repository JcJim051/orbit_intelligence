<?php

use App\Enums\UserRole;
use App\Filament\Resources\MicrositioPlanEstadisticoResource\Pages\EditMicrositioPlanEstadistico;
use App\Filament\Resources\MicrositioPlanEstadisticoResource\Pages\ListMicrositioPlanEstadisticos;
use App\Models\MicrositioPlanEstadistico;
use App\Models\MicrositioPublicacion;
use App\Models\User;
use App\Services\Micrositio\PublicadorMicrositio;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

test('la página del plan estadístico publica el layout, el menú y el contenido sembrado', function () {
    expect(app(PublicadorMicrositio::class)->seccionPublicada('plan_estadistico'))->toBeTrue();
    $this->assertDatabaseHas('micrositio_menus', [
        'texto' => 'Plan Estadístico',
        'url' => '/micrositio/plan-estadistico',
    ]);

    $this->get(route('micrositio.plan-estadistico'))
        ->assertOk()
        ->assertSee('class="govco"', false)
        ->assertSee('class="foot"', false)
        ->assertSee('family=Nunito+Sans', false)
        ->assertSee('class="wrap breadcrumbs"', false)
        ->assertSee('href="/micrositio/plan-estadistico"', false)
        ->assertSee('Plan Estadístico')
        ->assertSee('Documento de formulación del PET — Plan Estadístico Departamental del Meta')
        ->assertSee('Aprobado por el DANE')
        ->assertSee('aria-label="Ver Documento de formulación del PET — Plan Estadístico Departamental del Meta, no disponible"', false)
        ->assertSee('[PENDIENTE]')
        ->assertSee('Ordenanza 652 de 2008')
        ->assertSee('Ordenanza 744 de 2010')
        ->assertSee('http://sen.gov.co/conozca-el-sen/instrumentos/planificacion-articulacion-estadistica/plan-estadistico-nacional-2023-2027', false)
        ->assertSee('I-PE-04 — Instructivo para el desarrollo del Plan Estadístico Departamental')
        ->assertSee('Metodología para el desarrollo de planes estadísticos')
        ->assertSee('https://inventariosen.dane.gov.co/ooee/consulta_ooee', false)
        ->assertSee('Foto: Jairo Alexis Torres Daza 22 · CC BY-SA 4.0 · Wikimedia Commons')
        ->assertSee('alt="Atardecer llanero en el río Meta"', false)
        ->assertSee('atardecer-llanero-rio-meta.jpg', false)
        ->assertSeeInOrder(['Formulación', 'Implementación', 'Seguimiento', 'Evaluación'])
        ->assertSeeInOrder(['Entorno institucional', '76', '69'])
        ->assertDontSee('data-inventario', false);
});

test('la vista previa muestra el borrador y publicar lo refleja en el sitio', function () {
    $plan = MicrositioPlanEstadistico::query()->firstOrFail();
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('management'));

    $this->get('/gestion/micrositio-plan-estadistico')->assertOk();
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
    $this->get(route('micrositio.plan-estadistico', ['preview' => 1]))->assertDontSee('VISTA PREVIA DEL BORRADOR');

    $plan->update(['hero_titulo' => 'Cambio todavía privado']);
    $this->actingAs(User::factory()->create(['role' => UserRole::Member]));
    $this->get(route('micrositio.plan-estadistico', ['preview' => 1]))->assertDontSee('Cambio todavía privado');
    $this->get('/gestion/micrositio-plan-estadistico')->assertForbidden();
});

test('oculta los pendientes y el ICET, y solo enlaza un conteo mayor que cero', function () {
    $plan = MicrositioPlanEstadistico::query()->firstOrFail();
    $inventario = $plan->inventario;
    $inventario[0]['conteo'] = 2;
    $inventario[0]['detalle'] = "Registro de prueba\nOtro registro";
    $inventario[1]['conteo'] = 0;
    $plan->update([
        'mostrar_pendientes' => false,
        'icet_visible' => false,
        'inventario' => $inventario,
    ]);
    app(PublicadorMicrositio::class)->publicar('plan_estadistico');

    $respuesta = $this->get(route('micrositio.plan-estadistico'))
        ->assertOk()
        ->assertDontSee('[PENDIENTE]')
        ->assertDontSee('Visor ICET')
        ->assertDontSee('Entorno institucional')
        ->assertSee('data-inventario', false)
        ->assertSee('Registro de prueba')
        ->assertSee('>0<', false);

    expect(substr_count($respuesta->getContent(), 'data-inventario data-titulo'))->toBe(1);
});

test('sin publicaciones del plan muestra el estado vacío', function () {
    MicrositioPublicacion::query()->where('tipo', 'Plan Estadístico')->delete();
    app(PublicadorMicrositio::class)->publicar('publicaciones');

    $this->get(route('micrositio.plan-estadistico'))
        ->assertOk()
        ->assertSee('Todavía no hay documentos publicados en este plan.')
        ->assertDontSee('I-PE-04 — Instructivo para el desarrollo del Plan Estadístico Departamental');
});
