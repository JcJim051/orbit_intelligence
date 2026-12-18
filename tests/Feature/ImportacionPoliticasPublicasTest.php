<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\MicrositioPoliticaResource\Pages\ListMicrositioPoliticas;
use App\Models\MicrositioPolitica;
use App\Models\User;
use App\Services\Micrositio\ContadoresMicrositio;
use App\Services\Micrositio\HojaMicrositio;
use App\Services\Micrositio\PublicadorMicrositio;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ImportacionPoliticasPublicasTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('management'));
    }

    public function test_public_list_and_home_counter_share_the_same_real_policies(): void
    {
        $one = MicrositioPolitica::factory()->create(['es_ejemplo' => false]);
        $two = MicrositioPolitica::factory()->create(['es_ejemplo' => false]);
        $example = MicrositioPolitica::factory()->create(['nombre' => 'Contenido de demostración', 'es_ejemplo' => true]);
        app(PublicadorMicrositio::class)->publicar('politicas');
        $this->get(route('micrositio.politicas'))->assertOk()->assertSee('2 políticas disponibles')
            ->assertSee($one->nombre)->assertSee($two->nombre)->assertDontSee($example->nombre)->assertDontSee('vista-diseno-empleo');
        $this->assertSame(2, app(ContadoresMicrositio::class)->valor('politicas_publicas', 'activos'));
        $this->get(route('micrositio.politicas', ['politica' => $example->slug]))->assertNotFound();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)->get(route('micrositio.politicas', ['preview' => 1]))->assertSee('3 políticas disponibles')->assertSee($example->nombre);
    }

    public function test_import_updates_by_slug_preserves_documents_and_leaves_publication_unchanged(): void
    {
        Storage::fake('local');
        $path = 'micrositio/politicas/ordenanza.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4');
        $existing = MicrositioPolitica::factory()->create([
            'slug' => 'infancia', 'nombre' => 'Nombre publicado', 'es_ejemplo' => false,
            'documentos' => [$path], 'nombres_documentos' => [$path => 'Ordenanza.pdf'],
        ]);
        $untouched = MicrositioPolitica::factory()->create(['slug' => 'sin-cambios', 'es_ejemplo' => false]);
        app(PublicadorMicrositio::class)->publicar('politicas');
        $file = $this->workbook(['slug', 'nombre', 'descripcion', 'objetivo', 'vigencia'], [
            ['infancia', 'Nombre actualizado', 'Descripción actualizada', 'Nuevo objetivo', '2020 - 2030'],
            ['deporte', 'Deporte', 'Descripción de deporte', 'Objetivo deportivo', '2020 - 2029'],
        ]);
        $this->assertSame(2, app(HojaMicrositio::class)->importar('politicas', $file));
        $this->assertSame(3, MicrositioPolitica::count());
        $existing->refresh();
        $this->assertSame('Nombre actualizado', $existing->nombre);
        $this->assertSame([$path], $existing->documentos);
        $this->assertSame([$path => 'Ordenanza.pdf'], $existing->nombres_documentos);
        $this->assertModelExists($untouched);
        Storage::disk('local')->assertExists($path);
        $this->get(route('micrositio.politicas'))->assertSee('Nombre publicado')->assertDontSee('Nombre actualizado');
        $this->assertSame(2, app(ContadoresMicrositio::class)->valor('politicas_publicas', 'activos'));
        app(PublicadorMicrositio::class)->publicar('politicas');
        $this->get(route('micrositio.politicas'))->assertSee('Nombre actualizado')->assertSee('3 políticas disponibles');
        $this->assertSame(3, app(ContadoresMicrositio::class)->valor('politicas_publicas', 'activos'));
    }

    public function test_reimport_is_idempotent_and_missing_optional_columns_preserve_data(): void
    {
        Storage::fake('local');
        $existing = MicrositioPolitica::factory()->create(['slug' => 'primera-infancia', 'objetivo' => 'Conservar objetivo']);
        $file = $this->workbook(['nombre', 'descripcion'], [['Primera infancia', 'Descripción nueva']]);
        app(HojaMicrositio::class)->importar('politicas', $file);
        app(HojaMicrositio::class)->importar('politicas', $file);
        $this->assertSame(1, MicrositioPolitica::count());
        $this->assertSame('Conservar objetivo', $existing->refresh()->objetivo);
        $this->assertSame('Descripción nueva', $existing->descripcion);
    }

    #[TestWith([['uno', 'Política uno', 'Correcta'], ['dos', '', 'Descripción'], 'Fila 3'])]
    #[TestWith([['repetida', 'Primera', 'Correcta'], ['repetida', 'Segunda', 'Correcta'], 'repetido'])]
    #[TestWith([['uno', 'Primera', 'Correcta'], ['../ruta', 'Segunda', 'Correcta'], 'minúsculas'])]
    public function test_invalid_workbook_does_not_partially_import(array $first, array $second, string $message): void
    {
        Storage::fake('local');
        $original = MicrositioPolitica::factory()->create();
        $file = $this->workbook(['slug', 'nombre', 'descripcion'], [$first, $second]);
        try {
            app(HojaMicrositio::class)->importar('politicas', $file);
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($message, implode(' ', $exception->errors()['archivo']));
            $this->assertSame(1, MicrositioPolitica::count());
            $this->assertModelExists($original);

            return;
        }
        $this->fail('An invalid workbook was imported.');
    }

    public function test_template_can_be_imported_without_creating_its_example_or_deleting_existing_policies(): void
    {
        Storage::fake('local');
        $original = MicrositioPolitica::factory()->create();
        $file = Storage::disk('local')->path('plantilla.xlsx');
        app(HojaMicrositio::class)->plantilla('politicas', $file);
        $this->assertSame(0, app(HojaMicrositio::class)->importar('politicas', $file));
        $this->assertSame(1, MicrositioPolitica::count());
        $this->assertModelExists($original);
    }

    public function test_invalid_headers_are_reported_without_mutation(): void
    {
        Storage::fake('local');
        $file = $this->workbook(['titulo', 'texto'], [['Uno', 'Descripción']]);
        $this->expectException(ValidationException::class);
        app(HojaMicrositio::class)->importar('politicas', $file);
    }

    public function test_admin_import_action_loads_policies_and_cleans_up_the_uploaded_workbook(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $file = $this->workbook(['nombre', 'descripcion'], [['Política deportiva', 'Descripción oficial']]);
        $upload = UploadedFile::fake()->createWithContent('politicas.xlsx', file_get_contents($file));
        Livewire::actingAs($admin)->test(ListMicrositioPoliticas::class)
            ->assertActionVisible('plantilla')->assertActionVisible('exportar')->assertActionVisible('importar')
            ->callAction('importar', data: ['archivo' => $upload])->assertHasNoActionErrors();
        $this->assertDatabaseHas('micrositio_politicas', ['slug' => 'politica-deportiva', 'nombre' => 'Política deportiva']);
        $this->assertSame([], Storage::disk('local')->files('micrositio/importaciones'));
        $this->assertSame([], app(PublicadorMicrositio::class)->politicasPublicas());
    }

    public function test_admin_can_download_template_and_export_existing_policies(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->get(route('micrositio.excel.plantilla', ['seccion' => 'politicas']))->assertOk()->assertDownload('plantilla-micrositio-politicas.xlsx');
        $this->get(route('micrositio.excel.exportar', ['seccion' => 'politicas']))->assertOk()->assertDownload('micrositio-politicas.xlsx');
    }

    #[TestWith(['member'])]
    #[TestWith(['investment_manager'])]
    public function test_other_roles_cannot_import_or_download_the_template(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::from($role)]));
        $this->get('/gestion/micrositio-politicas')->assertForbidden();
        $this->get(route('micrositio.excel.plantilla', ['seccion' => 'politicas']))->assertForbidden();
        $this->post(route('micrositio.excel.importar', ['seccion' => 'politicas']))->assertForbidden();
    }

    public function test_checklist_import_preserves_missing_facts_and_roundtrips_internal_metadata(): void
    {
        Storage::fake('local');
        $existing = MicrositioPolitica::factory()->create([
            'slug' => 'primera-infancia', 'descripcion' => 'Descripción oficial',
            'objetivo' => 'Objetivo oficial', 'ordenanza' => '992 de 2018',
            'documentos' => ['micrositio/politicas/real.pdf'],
        ]);
        $file = $this->workbook(['slug', 'nombre', 'estado_ciclo', 'responsable', 'enlace_responsable', 'documento_tecnico', 'infografia'], [
            ['primera-infancia', 'Primera infancia', 'adoptada', 'Secretaría Social', 'Persona administrativa', 'X', ''],
            ['ambiente', 'Ambiente', 'en_formulacion', '', 'LINA', '', ''],
            ['spa', 'Sustancias psicoactivas', 'expirada', '', '', '', ''],
        ]);
        $this->assertSame(3, app(HojaMicrositio::class)->importar('politicas', $file));
        $existing->refresh();
        $this->assertSame('Descripción oficial', $existing->descripcion);
        $this->assertSame('Objetivo oficial', $existing->objetivo);
        $this->assertSame('992 de 2018', $existing->ordenanza);
        $this->assertSame(['micrositio/politicas/real.pdf'], $existing->documentos);
        $this->assertSame(['documento_tecnico' => true, 'infografia' => null], $existing->inventario_documentos);
        $this->assertSame('', MicrositioPolitica::where('slug', 'ambiente')->firstOrFail()->descripcion);
        $export = Storage::disk('local')->path('export.xlsx');
        app(HojaMicrositio::class)->exportar('politicas', $export);
        $existing->update(['enlace_responsable' => null, 'inventario_documentos' => null]);
        $this->assertSame(3, app(HojaMicrositio::class)->importar('politicas', $export));
        $this->assertSame(3, MicrositioPolitica::count());
        $this->assertSame('Persona administrativa', $existing->refresh()->enlace_responsable);
        $this->assertTrue($existing->inventario_documentos['documento_tecnico']);
        $this->assertNull($existing->inventario_documentos['infografia']);
        $this->assertSame(['micrositio/politicas/real.pdf'], $existing->documentos);
        app(PublicadorMicrositio::class)->publicar('politicas');
        $public = app(PublicadorMicrositio::class)->registrosPublicados('politicas');
        $this->assertStringNotContainsString('Persona administrativa', json_encode($public));
        $this->assertStringNotContainsString('inventario_documentos', json_encode($public));
        $this->get(route('micrositio.politicas', ['politica' => 'ambiente']))->assertOk()->assertSee('En formulación')->assertSee('Descripción pendiente de completar.');
        $this->get(route('micrositio.politicas', ['politica' => 'spa']))->assertOk()->assertSee('Expirada');
    }

    #[TestWith(['estado_ciclo', 'desconocido'])]
    #[TestWith(['documento_tecnico', 'archivo.pdf'])]
    public function test_checklist_rejects_invalid_status_or_document_marks(string $field, string $value): void
    {
        Storage::fake('local');
        $file = $this->workbook(['nombre', $field], [['Nueva política', $value]]);
        try {
            app(HojaMicrositio::class)->importar('politicas', $file);
        } catch (ValidationException $exception) {
            $this->assertSame(0, MicrositioPolitica::count());

            return;
        }
        $this->fail('Invalid checklist metadata was imported.');
    }

    public function test_api_link_roundtrips_between_environments_without_local_ids_or_snapshot(): void
    {
        Storage::fake('local');
        $politica = MicrositioPolitica::factory()->create([
            'slug' => 'empleo', 'tesseracore' => ['policy_id' => 33, 'policy' => ['name' => 'Dato de origen']],
        ]);
        $idLocal = $politica->id;
        $archivo = Storage::disk('local')->path('export.xlsx');
        app(HojaMicrositio::class)->exportar('politicas', $archivo);
        $politica->delete();
        MicrositioPolitica::factory()->create(['slug' => 'otra']);

        $this->assertSame(1, app(HojaMicrositio::class)->importar('politicas', $archivo));

        $importada = MicrositioPolitica::where('slug', 'empleo')->firstOrFail();
        $this->assertNotSame($idLocal, $importada->id);
        $this->assertSame(['policy_id' => 33], $importada->tesseracore);
        $this->assertSame(2, MicrositioPolitica::count());
        $this->assertSame([], app(PublicadorMicrositio::class)->politicasPublicas());
    }

    public function test_unchanged_api_link_preserves_cached_data_and_missing_column_preserves_link(): void
    {
        Storage::fake('local');
        $cache = ['policy_id' => 33, 'approved_progress' => ['2026-2' => ['totals' => ['indicators' => 56]]]];
        $politica = MicrositioPolitica::factory()->create(['slug' => 'empleo', 'tesseracore' => $cache]);
        $archivo = $this->workbook(['slug', 'nombre', 'tesseracore_id'], [['empleo', 'Empleo', 33]]);
        app(HojaMicrositio::class)->importar('politicas', $archivo);
        $this->assertSame($cache, $politica->fresh()->tesseracore);
        $archivo = $this->workbook(['slug', 'nombre'], [['empleo', 'Empleo nuevo']]);
        app(HojaMicrositio::class)->importar('politicas', $archivo);
        $this->assertSame($cache, $politica->fresh()->tesseracore);
    }

    #[TestWith(['0'])]
    #[TestWith(['-1'])]
    #[TestWith(['abc'])]
    public function test_invalid_api_id_prevents_entire_import(string $valor): void
    {
        Storage::fake('local');
        $archivo = $this->workbook(['slug', 'nombre', 'tesseracore_id'], [['empleo', 'Empleo', 33], ['cultura', 'Cultura', $valor]]);
        try {
            app(HojaMicrositio::class)->importar('politicas', $archivo);
        } catch (ValidationException $exception) {
            $this->assertSame(0, MicrositioPolitica::count());

            return;
        }
        $this->fail('Invalid API ID was imported.');
    }

    public function test_duplicate_api_id_does_not_create_two_policies_for_same_source(): void
    {
        Storage::fake('local');
        $archivo = $this->workbook(['slug', 'nombre', 'tesseracore_id'], [['empleo', 'Empleo', 33], ['otra', 'Otra', 33]]);
        $this->expectException(ValidationException::class);
        app(HojaMicrositio::class)->importar('politicas', $archivo);
    }

    public function test_blank_api_id_explicitly_unlinks_policy_without_deleting_documents(): void
    {
        Storage::fake('local');
        $politica = MicrositioPolitica::factory()->create(['slug' => 'empleo', 'tesseracore' => ['policy_id' => 33], 'documentos' => ['micrositio/politicas/real.pdf']]);
        $archivo = $this->workbook(['slug', 'nombre', 'tesseracore_id'], [['empleo', 'Empleo', '']]);

        app(HojaMicrositio::class)->importar('politicas', $archivo);

        $this->assertNull($politica->fresh()->idTesseracore());
        $this->assertSame(['micrositio/politicas/real.pdf'], $politica->documentos);
    }

    /** @param list<string> $headers @param list<list<mixed>> $rows */
    private function workbook(array $headers, array $rows): string
    {
        $file = Storage::disk('local')->path('politicas.xlsx');
        $writer = new Writer;
        $writer->openToFile($file);
        $writer->addRow(Row::fromValues($headers));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return $file;
    }
}
