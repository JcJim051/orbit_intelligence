<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\CodigoRadicacionResource\Pages\ListCodigosRadicacion;
use App\Models\Dependencia;
use App\Models\User;
use App\Services\Bancos\IntercambioDependenciasBanco;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BankDependencyTransferTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('management'));
    }

    #[TestWith(['Secretaría de Educación'])]
    #[TestWith(['=1+1'])]
    #[TestWith(["'=Texto literal"])]
    public function test_exported_catalog_can_be_imported_with_names_and_filing_codes_preserved(string $nombre): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $original = Dependencia::factory()->create([
            'codigo' => 'SEC. EDUCACION', 'nombre' => $nombre, 'sigla' => 'EDU',
            'tipo' => 'central', 'hoja_matriz' => 'SEC. EDUCACION', 'activo' => true, 'codigo_radicacion' => 'EDU-2026',
        ]);
        $csv = app(IntercambioDependenciasBanco::class)->exportar($manager);
        if (str_starts_with($nombre, '=')) {
            $this->assertStringContainsString("'=1+1", $csv);
        }
        $original->forceDelete();
        $this->assertSame(['creadas' => 1, 'actualizadas' => 0], $this->importar($manager, $csv));
        $importada = Dependencia::sole();
        $this->assertSame($nombre, $importada->nombre);
        $this->assertSame('EDU-2026', $importada->codigo_radicacion);
        $this->assertSame('SEC. EDUCACION', $importada->codigo);
        $this->assertSame('EDU', $importada->sigla);
        $this->assertSame('central', $importada->tipo->value);
        $this->assertTrue($importada->activo);
    }

    public function test_reimport_updates_without_duplicates_or_losing_assignments_and_empty_filing_codes(): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $dependencia = Dependencia::factory()->create(['codigo' => 'EDU', 'codigo_radicacion' => 'CONSERVAR-2026']);
        $enlace = User::factory()->create(['role' => UserRole::BankReviewer]);
        $enlace->dependencias()->attach($dependencia);
        $csv = "codigo;nombre;activo;codigo_radicacion\nEDU;Secretaría actualizada;0;\n";
        $this->assertSame(['creadas' => 0, 'actualizadas' => 1], $this->importar($manager, $csv));
        $this->importar($manager, $csv);
        $this->assertDatabaseCount('dependencias', 1);
        $this->assertSame('Secretaría actualizada', $dependencia->refresh()->nombre);
        $this->assertSame('CONSERVAR-2026', $dependencia->codigo_radicacion);
        $this->assertFalse($dependencia->activo);
        $this->assertTrue($enlace->dependencias()->whereKey($dependencia->id)->exists());
    }

    public function test_a_bad_row_rolls_back_all_updates_and_creations(): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $dependencia = Dependencia::factory()->create(['codigo' => 'EDU', 'nombre' => 'Nombre original']);
        try {
            $this->importar($manager, "codigo,nombre,activo\nEDU,Nombre modificado,1\nNUEVA,Dependencia nueva,1\nINVALIDA,,1\n");
            $this->fail('No debe importar un archivo con una fila inválida.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Fila 4', $exception->errors()['archivo'][0]);
        }
        $this->assertDatabaseCount('dependencias', 1);
        $this->assertSame('Nombre original', $dependencia->refresh()->nombre);
    }

    #[TestWith(["codigo,nombre\nREPETIDO,Primera\nREPETIDO,Segunda\n", 'repetido'])]
    #[TestWith(["codigo,nombre,codigo_radicacion\nUNO,Primera,IGUAL-2026\nDOS,Segunda,IGUAL-2026\n", 'asignado'])]
    #[TestWith(["nombre\nSin código\n", 'columnas'])]
    #[TestWith(["codigo,nombre\n", 'no contiene'])]
    public function test_invalid_catalogs_do_not_save_partial_data(string $csv, string $message): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        try {
            $this->importar($manager, $csv);
            $this->fail('El archivo inválido no debe importarse.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($message, $exception->errors()['archivo'][0]);
        }
        $this->assertDatabaseCount('dependencias', 0);
    }

    public function test_import_does_not_restore_a_deleted_dependency(): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $dependencia = Dependencia::factory()->create(['codigo' => 'EDU']);
        $dependencia->delete();
        try {
            $this->importar($manager, "codigo,nombre\nEDU,Educación\n");
            $this->fail('La dependencia eliminada no debe restaurarse.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('eliminada', $exception->errors()['archivo'][0]);
        }
        $this->assertSoftDeleted($dependencia);
    }

    #[TestWith(['bank_reviewer', true])]
    #[TestWith(['member', true])]
    #[TestWith(['manager', true])]
    #[TestWith(['investment_manager', false])]
    public function test_unauthorized_users_cannot_export_or_import(string $role, bool $active): void
    {
        $user = User::factory()->create(['role' => UserRole::from($role), 'active' => $active]);
        foreach (['exportar', 'importar'] as $operation) {
            try {
                if ($operation === 'exportar') {
                    app(IntercambioDependenciasBanco::class)->exportar($user);
                } else {
                    $this->importar($user, "codigo,nombre\nEDU,Educación\n");
                }
                $this->fail('El usuario no debe tener acceso a esta operación.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->assertDatabaseCount('dependencias', 0);
    }

    #[TestWith(['investment_manager'])]
    #[TestWith(['admin'])]
    public function test_authorized_users_transfer_catalog_from_the_banks_page(string $role): void
    {
        Storage::fake('local');
        $manager = User::factory()->create(['role' => UserRole::from($role)]);
        $page = Livewire::actingAs($manager)->test(ListCodigosRadicacion::class);
        $page->callAction('exportarDependencias')->assertFileDownloaded('dependencias-bancos.csv');
        $file = UploadedFile::fake()->createWithContent('dependencias.csv', "codigo,nombre,codigo_radicacion\nEDU,Educación,EDU-2026\n");
        $page->callAction('importarDependencias', data: ['archivo' => $file])->assertHasNoActionErrors();
        $this->assertDatabaseHas('dependencias', ['codigo' => 'EDU', 'codigo_radicacion' => 'EDU-2026']);
        $this->assertSame([], Storage::disk('local')->allFiles('bank-dependencies-imports'));
    }

    #[TestWith([',', true])]
    #[TestWith([';', true])]
    #[TestWith([',', false])]
    #[TestWith([';', false])]
    public function test_quoted_headers_are_parsed_with_or_without_a_utf8_bom(string $separator, bool $withBom): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $original = Dependencia::factory()->create(['codigo' => 'SEC. AMBIENTE', 'nombre' => 'Ambiente anterior']);
        $csv = ($withBom ? "\xEF\xBB\xBF" : '')
            .implode($separator, ['"codigo"', '"nombre"', '"codigo_radicacion"'])."\r\n"
            .implode($separator, ['"SEC. AMBIENTE"', '"Secretaría de Ambiente"', '"3-SECRE-AMB"'])."\r\n";

        $this->assertSame(['creadas' => 0, 'actualizadas' => 1], $this->importar($manager, $csv));
        $this->assertDatabaseCount('dependencias', 1);
        $original->refresh();
        $this->assertSame('Secretaría de Ambiente', $original->nombre);
        $this->assertSame('3-SECRE-AMB', $original->codigo_radicacion);
    }

    private function importar(User $actor, string $csv): array
    {
        $file = UploadedFile::fake()->createWithContent('dependencias.csv', $csv);

        return app(IntercambioDependenciasBanco::class)->importar($actor, $file->getRealPath());
    }
}
