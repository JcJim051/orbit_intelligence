<?php

use App\Enums\UserRole;
use App\Filament\Resources\MicrositioMinibannerResource;
use App\Filament\Resources\MicrositioMinibannerResource\Pages\ListMicrositioMinibanners;
use App\Models\MicrositioMenu;
use App\Models\MicrositioMinibanner;
use App\Models\User;
use App\Services\Micrositio\PublicadorMicrositio;
use Database\Seeders\MicrositioMinibannerSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

test('los mini banners muestran las fotos de ejemplo y desaparecen si no hay un par válido', function () {
    $this->seed(MicrositioMinibannerSeeder::class);
    $this->seed(MicrositioMinibannerSeeder::class);

    expect(MicrositioMinibanner::query()->count())->toBe(4)
        ->and(MicrositioMinibanner::query()->whereNotNull('imagen_path')->count())->toBe(4);

    $this->get(route('micrositio.inicio'))
        ->assertOk()
        ->assertSee('data-columnas="4"', false)
        ->assertSee('class="minibanner con-foto"', false)
        ->assertSee('minibanner-foto', false)
        ->assertSee('minibanner-velo', false)
        ->assertSee('banner_foto_1.jpg', false)
        ->assertSee('banner_foto_4.jpg', false)
        ->assertSee('CC BY-SA 4.0', false)
        ->assertSee('CC BY 3.0', false)
        ->assertSee('href="/micrositio/plan-estadistico"', false)
        ->assertSee('href="/micrositio/indicadores"', false)
        ->assertSee('href="/micrositio/publicaciones"', false)
        ->assertSee('href="/micrositio/politicas-publicas"', false)
        ->assertSee('Plan Estadístico')
        ->assertSee('--bn-color: #008C3A', false)
        ->assertSee('minibanner-circulo', false)
        ->assertDontSee('Esta sección aún no se publica')
        ->assertDontSee('banner_foto_5.jpg', false)
        ->assertDontSee('banner_foto_6.jpg', false);

    $propio = MicrositioMinibanner::query()->where('url', '/micrositio/indicadores')->firstOrFail();
    $propio->update([
        'titulo' => 'Indicadores editados',
        'imagen_path' => 'micrositio/minibanners/subida-filament.jpg',
        'credito' => 'Crédito cargado en Filament',
    ]);
    $this->seed(MicrositioMinibannerSeeder::class);
    expect($propio->fresh()->titulo)->toBe('Indicadores editados')
        ->and($propio->fresh()->imagen_path)->toBe('micrositio/minibanners/subida-filament.jpg')
        ->and($propio->fresh()->credito)->toBe('Crédito cargado en Filament');

    $vacio = MicrositioMinibanner::query()->where('url', '/micrositio/publicaciones')->firstOrFail();
    $vacio->update(['imagen_path' => null, 'credito' => null]);
    app(PublicadorMicrositio::class)->publicar('minibanners');
    $this->seed(MicrositioMinibannerSeeder::class);
    expect($vacio->fresh()->imagen_path)->toBe('micrositio/minibanners/banner_foto_3.jpg')
        ->and($vacio->fresh()->credito)->toContain('Villavicencio');
    $this->get(route('micrositio.inicio'))->assertSee('banner_foto_3.jpg', false);

    MicrositioMinibanner::query()->update(['activo' => false]);
    app(PublicadorMicrositio::class)->publicar('minibanners');

    $this->get(route('micrositio.inicio'))
        ->assertOk()
        ->assertDontSee('class="minibanner', false)
        ->assertDontSee('Esta sección aún no se publica');

    MicrositioMinibanner::query()->limit(3)->update(['activo' => true]);

    expect(fn () => app(PublicadorMicrositio::class)->publicar('minibanners'))
        ->toThrow(ValidationException::class);
});

test('el formulario de mini banners pide foto horizontal e ícono con peso y formato', function () {
    $campos = collect(MicrositioMinibannerResource::campos());
    $imagen = $campos->first(fn ($campo): bool => $campo instanceof FileUpload && $campo->getName() === 'imagen_path');
    $icono = $campos->first(fn ($campo): bool => $campo instanceof FileUpload && $campo->getName() === 'icono_path');

    expect(MicrositioMinibannerResource::contrasteConBlanco('#FFFFFF'))->toBeLessThan(3);
    foreach (MicrositioMinibannerResource::COLORES as $hex) {
        expect(MicrositioMinibannerResource::contrasteConBlanco($hex))->toBeGreaterThan(3);
    }
    expect(MicrositioMinibannerResource::contrasteConBlanco('#008C3A'))->toBeGreaterThan(3)
        ->and($imagen->getMaxSize())->toBe(300)
        ->and($imagen->getAcceptedFileTypes())->toBe(['image/jpeg', 'image/webp'])
        ->and($icono->getMaxSize())->toBe(100)
        ->and($icono->getAcceptedFileTypes())->toBe(['image/svg+xml', 'image/png']);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('management'));

    $ayuda = fn (FileUpload $campo): string => (string) $campo->getChildSchema($campo::BELOW_CONTENT_SCHEMA_KEY)?->toHtmlString();

    Livewire::test(ListMicrositioMinibanners::class)
        ->mountAction('create')
        ->assertSchemaComponentExists('imagen_path', checkComponentUsing: function (FileUpload $campo) use ($ayuda): bool {
            $texto = $ayuda($campo);

            return str_contains($texto, '1200×400')
                && str_contains($texto, '900×300')
                && str_contains($texto, '300 KB')
                && str_contains($texto, 'inferior izquierda')
                && str_contains($texto, 'derechos de uso');
        })
        ->assertSchemaComponentExists('icono_path', checkComponentUsing: function (FileUpload $campo) use ($ayuda): bool {
            $texto = $ayuda($campo);

            return str_contains($texto, '64×64') && str_contains($texto, '100 KB');
        });
});

test('el color del círculo vuelve de la paleta al personalizado y otra vez a la paleta', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('management'));

    $banner = MicrositioMinibanner::query()->create([
        'titulo' => 'Plan Estadístico',
        'url' => '/micrositio/plan-estadistico',
        'color_modo' => 'verde',
        'color_circulo' => '#008C3A',
        'orden' => 1,
        'activo' => true,
    ]);

    Livewire::test(ListMicrositioMinibanners::class)
        ->mountAction(TestAction::make('edit')->table($banner))
        ->assertSchemaStateSet(['color_modo' => 'verde'])
        ->fillForm([
            'color_modo' => 'personalizado',
            'color_circulo' => '#112233',
        ])
        ->assertSchemaStateSet([
            'color_modo' => 'personalizado',
            'color_circulo' => '#112233',
        ])
        ->fillForm(['color_modo' => 'azul'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($banner->fresh()->color_modo)->toBe('azul')
        ->and(strtoupper((string) $banner->fresh()->color_circulo))->toBe('#1F5FA8');

    $ajeno = MicrositioMinibanner::query()->create([
        'titulo' => 'Indicadores',
        'url' => '/micrositio/indicadores',
        'color_modo' => 'personalizado',
        'color_circulo' => '#112233',
        'orden' => 2,
        'activo' => true,
    ]);

    Livewire::test(ListMicrositioMinibanners::class)
        ->mountAction(TestAction::make('edit')->table($ajeno))
        ->assertSchemaStateSet(['color_modo' => 'personalizado', 'color_circulo' => '#112233']);
});

test('el menú público oculta geovisores y análisis geoespacial y conserva las filas', function () {
    expect(MicrositioMenu::query()->where('texto', 'Plan estratégico')->exists())->toBeFalse();

    $this->assertDatabaseHas('micrositio_menus', ['url' => '/micrositio/geovisores', 'activo' => false]);
    $this->assertDatabaseHas('micrositio_menus', ['url' => '/micrositio/analisis-geoespacial', 'activo' => false]);

    $respuesta = $this->get(route('micrositio.inicio'))->assertOk();
    $dom = new DOMDocument;
    @$dom->loadHTML($respuesta->getContent());
    $menu = $dom->saveHTML($dom->getElementById('menu-principal'));

    expect($menu)->not->toContain('Geovisores')
        ->and($menu)->not->toContain('Análisis geoespacial')
        ->and($menu)->toContain('Indicadores');

    $enlace = MicrositioMenu::query()->where('url', '/micrositio/geovisores')->firstOrFail();
    $enlace->update(['activo' => true]);
    app(PublicadorMicrositio::class)->publicar('menu');
    expect($enlace->fresh()->activo)->toBeTrue()
        ->and(MicrositioMenu::query()->where('url', '/micrositio/geovisores')->exists())->toBeTrue();
});
