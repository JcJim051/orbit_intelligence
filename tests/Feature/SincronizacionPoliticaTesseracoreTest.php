<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\MicrositioPoliticaResource\Pages\ListMicrositioPoliticas;
use App\Models\MicrositioPolitica;
use App\Models\User;
use App\Services\Micrositio\PublicadorMicrositio;
use App\Services\Micrositio\SincronizarPoliticaTesseracore;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SincronizacionPoliticaTesseracoreTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('management'));
    }

    public function test_sync_preserves_local_identity_documents_and_publication_and_renders_real_reports(): void
    {
        $this->api();
        $politica = $this->politica();
        $otro = MicrositioPolitica::factory()->create(['nombre' => 'Otra política']);
        app(PublicadorMicrositio::class)->publicar('politicas');
        app(SincronizarPoliticaTesseracore::class)->sincronizar($politica, idApi: 30);
        $politica->refresh();
        $this->assertSame('primera-infancia-prueba', $politica->slug);
        $this->assertSame(['micrositio/politicas/informe.pdf'], $politica->documentos);
        $this->assertSame(['micrositio/politicas/informe.pdf' => 'Informe 2024.pdf'], $politica->nombres_documentos);
        $this->assertSame('2018 a 2028', $politica->vigencia);
        $this->assertSame('Ordenanza 992 de 2018', $politica->ordenanza);
        $this->assertSame(30, $politica->tesseracore['policy_id']);
        $this->assertSame(0, $politica->tesseracore['technical_progress'][757]['periods'][0]['measuredValue']);
        $this->assertSame('Otra política', $otro->refresh()->nombre);
        $url = route('micrositio.politicas', ['politica' => $politica->slug]);
        $this->get($url)->assertSee('Primera Infancia local')->assertDontSee('Acueductos optimizados');
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)->get($url.'&preview=1')->assertOk()
            ->assertSee('05/09/2018')->assertSee('Acueductos optimizados')->assertSee('0,00 %')
            ->assertSee('No hay seguimientos aprobados para 2026-I.')->assertSee('87,92 %')->assertSee('Informe 2024.pdf')
            ->assertSee('data-policy-tab="seguimiento"', false)->assertDontSee('Tesseracore');
        app(PublicadorMicrositio::class)->publicar('politicas');
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn () => Http::response([], 503));
        auth()->logout();
        $this->get($url)->assertOk()->assertSee('Acueductos optimizados')->assertSee('87,92 %');
        $this->assertSame(2, MicrositioPolitica::count());
    }

    public function test_framework_and_mobile_tables_render_from_api_without_executing_its_text(): void
    {
        $this->api();
        $politica = $this->politica();
        app(SincronizarPoliticaTesseracore::class)->sincronizar($politica, idApi: 30);
        $datos = $politica->fresh()->tesseracore;
        $datos['framework']['strategicObjectives'] = [['objective' => 'OBJETO ESTRATEGICO 01: Atención integral']];
        $datos['framework']['strategicAxes'] = [['name' => 'EJE 01: Educación']];
        $datos['framework']['guidelines'] = [['guideline' => 'L01: Calidad de vida']];
        $datos['framework']['actions'] = [[
            'id' => 1264, 'description' => '<script>alert("api")</script>',
            'startDate' => '2019-01-01', 'finishDate' => '2028-12-31',
            'departments' => [['name' => 'Social']],
        ]];
        $politica->update(['tesseracore' => $datos]);
        app(PublicadorMicrositio::class)->publicar('politicas');
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn () => Http::response([], 503));

        $response = $this->get(route('micrositio.politicas', ['politica' => $politica->slug]));

        $response->assertOk()->assertSee('Atención integral')->assertDontSee('OBJETO ESTRATEGICO 01:')
            ->assertSee('framework-panel-acciones')->assertSee('Buscar acción')->assertSee('Detalle de la acción')
            ->assertSee('2019-01-01')->assertSee('2028-12-31')
            ->assertSee('<script>alert("api")</script>')->assertDontSee('<script>alert("api")</script>', false)
            ->assertSee('Metas y cumplimiento por acción')->assertSee('Mediciones aprobadas')
            ->assertSee('data-label="Acumulado del año"', false)->assertSee('scope="col"', false)->assertSee('aria-label="Páginas de indicadores"', false)
            ->assertSee('aria-label="Listado de indicadores del período"', false);
    }

    public function test_opening_a_linked_public_policy_queries_the_api_on_every_entry(): void
    {
        $this->api();
        $politica = $this->politica();
        $politica->update(['tesseracore' => ['policy_id' => 30]]);
        app(PublicadorMicrositio::class)->publicar('politicas');
        $url = route('micrositio.politicas', ['politica' => $politica->slug]);

        $this->get($url)->assertOk()->assertSee('Acueductos optimizados')->assertSee('05/09/2018');
        Http::assertSentCount(6);
        $this->get($url)->assertOk()->assertSee('Acueductos optimizados');
        Http::assertSentCount(12);
        $this->assertSame(30, $politica->fresh()->tesseracore['policy_id']);
        $this->assertSame('Política pública de primera infancia', app(PublicadorMicrositio::class)->atributosPublicados('politicas', $politica->id)['nombre']);
    }

    public function test_opening_unlinked_or_unpublished_policy_does_not_query_api_or_expose_drafts(): void
    {
        $politica = $this->politica();
        app(PublicadorMicrositio::class)->publicar('politicas');
        $privada = MicrositioPolitica::factory()->create(['tesseracore' => ['policy_id' => 30], 'slug' => 'privada']);

        $this->get(route('micrositio.politicas', ['politica' => $politica->slug]))->assertOk()->assertSee('Primera Infancia local');
        $this->get(route('micrositio.politicas', ['politica' => $privada->slug, 'preview' => 1]))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_authorized_preview_refreshes_an_unpublished_link_without_publishing_it(): void
    {
        $this->api();
        $politica = $this->politica();
        $politica->update(['tesseracore' => ['policy_id' => 30]]);

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->get(route('micrositio.politicas', ['politica' => $politica->slug, 'preview' => 1]))
            ->assertOk()->assertSee('Acueductos optimizados');

        Http::assertSentCount(6);
        $this->assertSame('Política pública de primera infancia', $politica->fresh()->nombre);
        $this->assertNull(app(PublicadorMicrositio::class)->atributosPublicados('politicas', $politica->id));
    }

    public function test_first_visit_keeps_local_card_when_api_is_unavailable_and_no_snapshot_exists(): void
    {
        $politica = $this->politica();
        $politica->update(['tesseracore' => ['policy_id' => 30]]);
        app(PublicadorMicrositio::class)->publicar('politicas');
        Http::fake(fn () => Http::response([], 503));

        $this->get(route('micrositio.politicas', ['politica' => $politica->slug]))
            ->assertOk()->assertSee('Primera Infancia local')->assertSee('Informe 2024.pdf');

        Http::assertSentCount(4);
        $this->assertSame(['policy_id' => 30], $politica->fresh()->tesseracore);
    }

    public function test_repeat_sync_updates_the_same_policy_instead_of_creating_duplicates(): void
    {
        $this->api();
        $politica = $this->politica();
        app(SincronizarPoliticaTesseracore::class)->sincronizar($politica, idApi: 30);
        app(SincronizarPoliticaTesseracore::class)->sincronizar($politica, idApi: 30);
        $this->assertSame(1, MicrositioPolitica::count());
        $this->assertSame(30, $politica->refresh()->tesseracore['policy_id']);
    }

    #[TestWith([429])]
    #[TestWith([503])]
    #[TestWith([500])]
    public function test_upstream_errors_preserve_last_successful_snapshot(int $status): void
    {
        $this->api();
        $politica = $this->politica();
        app(SincronizarPoliticaTesseracore::class)->sincronizar($politica, idApi: 30);
        $antes = $politica->fresh()->getAttributes();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn () => Http::response(['ok' => false], $status));
        try {
            app(SincronizarPoliticaTesseracore::class)->sincronizar($politica, idApi: 30);
        } catch (ValidationException $exception) {
            $this->assertSame($antes, $politica->fresh()->getAttributes());

            return;
        }
        $this->fail('An unsuccessful response replaced local data.');
    }

    #[TestWith(['different_snapshot'])]
    #[TestWith(['wrong_policy'])]
    #[TestWith(['missing_indicators'])]
    #[TestWith(['invalid_progress'])]
    #[TestWith(['invalid_json'])]
    #[TestWith(['timeout'])]
    public function test_partial_or_inconsistent_responses_do_not_modify_the_policy(string $failure): void
    {
        $this->api($failure);
        $politica = $this->politica();
        $antes = $politica->fresh()->getAttributes();
        try {
            app(SincronizarPoliticaTesseracore::class)->sincronizar($politica, idApi: 30);
        } catch (ValidationException $exception) {
            $this->assertSame($antes, $politica->fresh()->getAttributes());

            return;
        }
        $this->fail('Invalid publication replaced local data: '.$failure);
    }

    public function test_other_policies_and_concurrent_sync_are_refused_without_requests(): void
    {
        $this->api();
        $politica = MicrositioPolitica::factory()->create(['nombre' => 'Turismo']);
        try {
            app(SincronizarPoliticaTesseracore::class)->sincronizar($politica);
            $this->fail('Non-pilot policy was accepted.');
        } catch (ValidationException $exception) {
            Http::assertNothingSent();
        }
        $politica = $this->politica();
        $lock = Cache::lock('tesseracore:politica:'.$politica->id, 120);
        $lock->get();
        try {
            app(SincronizarPoliticaTesseracore::class)->sincronizar($politica, idApi: 30);
            $this->fail('Concurrent sync was accepted.');
        } catch (ValidationException $exception) {
            Http::assertNothingSent();
        } finally {
            $lock->release();
        }
    }

    public function test_panel_has_no_manual_sync_action(): void
    {
        Livewire::actingAs(User::factory()->create(['role' => UserRole::Admin]))->test(ListMicrositioPoliticas::class)
            ->assertActionDoesNotExist('sincronizarPrimeraInfancia');
        Http::assertNothingSent();
    }

    public function test_scheduled_sync_updates_public_data_without_publishing_pending_edits(): void
    {
        $this->api();
        $politica = $this->politica();
        $politica->update(['tesseracore' => ['policy_id' => 30], 'descripcion' => 'Descripción publicada']);
        $publicador = app(PublicadorMicrositio::class);
        $publicador->publicar('politicas');
        $publicador->registrosPublicados('politicas');
        $politica->update(['descripcion' => 'Cambio pendiente', 'documentos' => ['micrositio/politicas/pendiente.pdf']]);
        $otra = MicrositioPolitica::factory()->create(['nombre' => 'Otra política en borrador']);

        $this->artisan('micrositio:sincronizar-primera-infancia')->assertSuccessful();

        $publicado = $publicador->atributosPublicados('politicas', $politica->id);
        $this->assertSame('Política pública de primera infancia', $publicado['nombre']);
        $this->assertSame('Descripción publicada', $publicado['descripcion']);
        $this->assertSame(['micrositio/politicas/informe.pdf'], $publicado['documentos']);
        $this->assertSame('Cambio pendiente', $politica->fresh()->descripcion);
        $this->assertSame(30, $publicado['tesseracore']['policy_id']);
        $this->assertNull($publicador->atributosPublicados('politicas', $otra->id));
        $this->get(route('micrositio.politicas', ['politica' => $politica->slug]))
            ->assertSee('Acueductos optimizados')->assertDontSee('Cambio pendiente');
    }

    public function test_scheduled_sync_keeps_unpublished_policy_private(): void
    {
        $this->api();
        $politica = $this->politica();
        $politica->update(['tesseracore' => ['policy_id' => 30]]);

        $this->artisan('micrositio:sincronizar-primera-infancia')->assertSuccessful();

        $this->assertSame('Política pública de primera infancia', $politica->fresh()->nombre);
        $this->assertNull(app(PublicadorMicrositio::class)->atributosPublicados('politicas', $politica->id));
    }

    public function test_scheduled_sync_preserves_draft_and_public_data_when_api_fails(): void
    {
        $politica = $this->politica();
        $politica->update(['tesseracore' => ['policy_id' => 30]]);
        app(PublicadorMicrositio::class)->publicar('politicas');
        $antes = $politica->fresh()->getAttributes();
        $publicado = app(PublicadorMicrositio::class)->registrosPublicados('politicas');
        Http::fake(fn () => Http::response([], 503));

        $this->artisan('micrositio:sincronizar-primera-infancia')->assertFailed();

        $this->assertSame($antes, $politica->fresh()->getAttributes());
        $this->assertSame($publicado, app(PublicadorMicrositio::class)->registrosPublicados('politicas'));
        Http::assertSentCount(4);
    }

    public function test_scheduled_sync_does_not_guess_links_or_request_api_when_unlinked(): void
    {
        $this->politica();

        $this->artisan('micrositio:sincronizar-primera-infancia')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_other_roles_cannot_open_the_sync_panel(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Member]))->get('/gestion/micrositio-politicas')->assertForbidden();
        Http::assertNothingSent();
    }

    #[TestWith([33, 'Política pública de empleo', 'adoptada'])]
    #[TestWith([18, 'Política pública de turismo', 'expirada'])]
    public function test_any_linked_policy_refreshes_by_external_id_and_api_wins(int $idApi, string $nombre, string $estado): void
    {
        $this->api(idApi: $idApi);
        $politica = MicrositioPolitica::factory()->create([
            'nombre' => 'Nombre local diferente', 'slug' => 'politica-local', 'vigencia' => '2014 a 2032',
            'estado_ciclo' => 'adoptada', 'documentos' => ['micrositio/politicas/conservar.pdf'],
            'tesseracore' => ['policy_id' => $idApi], 'es_ejemplo' => false,
        ]);
        app(PublicadorMicrositio::class)->publicar('politicas');

        $this->get(route('micrositio.politicas', ['politica' => $politica->slug]))->assertOk()->assertSee($nombre);

        $this->assertSame($nombre, $politica->refresh()->nombre);
        $this->assertSame($estado, $politica->estado_ciclo);
        $this->assertSame($idApi, $politica->idTesseracore());
        $this->assertSame(['micrositio/politicas/conservar.pdf'], $politica->documentos);
        $this->assertSame('politica-local', $politica->slug);
        Http::assertSentCount(6);
    }

    public function test_reviewed_mapping_uses_slugs_and_updates_draft_without_publishing(): void
    {
        Storage::fake('local');
        $this->api(idApi: 33);
        $politica = MicrositioPolitica::factory()->create(['nombre' => 'Empleo local', 'slug' => 'empleo']);
        app(PublicadorMicrositio::class)->publicar('politicas');
        Storage::disk('local')->put('cruce.json', json_encode(['mapping_candidates' => [
            ['local_id' => 99999, 'local_slug' => 'empleo', 'api_id' => 33],
        ]]));

        $this->artisan('micrositio:sincronizar-politicas', ['--vinculos' => Storage::disk('local')->path('cruce.json'), '--borrador' => true])->assertSuccessful();

        $this->assertSame(33, $politica->refresh()->idTesseracore());
        $this->assertSame('Política pública de empleo', $politica->nombre);
        $this->assertSame('Empleo local', app(PublicadorMicrositio::class)->atributosPublicados('politicas', $politica->id)['nombre']);
    }

    public function test_duplicate_api_ids_in_mapping_are_rejected_before_requests_or_updates(): void
    {
        Storage::fake('local');
        MicrositioPolitica::factory()->create(['slug' => 'una']);
        MicrositioPolitica::factory()->create(['slug' => 'otra']);
        Storage::disk('local')->put('cruce.json', json_encode([
            ['local_slug' => 'una', 'api_id' => 33], ['local_slug' => 'otra', 'api_id' => 33],
        ]));

        $this->artisan('micrositio:sincronizar-politicas', ['--vinculos' => Storage::disk('local')->path('cruce.json')])->assertFailed();

        Http::assertNothingSent();
        $this->assertSame(0, MicrositioPolitica::whereNotNull('tesseracore')->count());
    }

    public function test_retry_after_prevents_requests_until_the_provider_allows_them_again(): void
    {
        $this->freezeTime();
        $politica = $this->politica();
        Http::fake(fn () => Http::response([], 429, ['Retry-After' => '45']));
        try {
            app(SincronizarPoliticaTesseracore::class)->sincronizar($politica, idApi: 30);
        } catch (ValidationException $exception) {
            $this->assertSame(45, app(SincronizarPoliticaTesseracore::class)->segundosDeEspera());
        }
        try {
            app(SincronizarPoliticaTesseracore::class)->sincronizar($politica, idApi: 30);
        } catch (ValidationException $exception) {
            Http::assertSentCount(4);
        }
        $this->travel(46)->seconds();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->api();

        app(SincronizarPoliticaTesseracore::class)->sincronizar($politica, idApi: 30);

        $this->assertSame(30, $politica->fresh()->idTesseracore());
        Http::assertSentCount(6);
    }

    private function politica(): MicrositioPolitica
    {
        return MicrositioPolitica::factory()->create([
            'nombre' => 'Primera Infancia local', 'slug' => 'primera-infancia-prueba', 'es_ejemplo' => false,
            'documentos' => ['micrositio/politicas/informe.pdf'],
            'nombres_documentos' => ['micrositio/politicas/informe.pdf' => 'Informe 2024.pdf'],
        ]);
    }

    private function api(?string $failure = null, int $idApi = 30): void
    {
        $snapshot = '2026-12-17T05:06:41.176Z';
        $policy = [
            'id' => $idApi, 'name' => match ($idApi) {
                33 => 'Política pública de empleo', 18 => 'Política pública de turismo', default => 'Política pública de primera infancia'
            }, 'ordinance' => 'Ordenanza 992 de 2018',
            'generalObjective' => 'Garantizar el desarrollo integral de los niños y niñas.',
            'validityStart' => $idApi === 18 ? 2015 : 2018, 'validityEnd' => $idApi === 18 ? 2025 : 2028, 'adoptionDate' => '2018-09-05',
            'leadEntity' => null, 'leaderDepartments' => [['id' => 5, 'name' => 'Social']],
            'counts' => ['indicators' => 1], 'committee' => 'Mesa técnica', 'ods' => [], 'beneficiaries' => [],
        ];
        $framework = ['policyId' => $idApi, 'strategicObjectives' => [], 'strategicAxes' => [], 'guidelines' => [], 'actions' => [['id' => 1264, 'description' => 'Optimizar acueductos', 'departments' => []]]];
        $indicators = ['policyId' => $idApi, 'indicators' => [[
            'id' => 757, 'name' => 'Acueductos optimizados', 'unit' => 'Número', 'frequency' => 'ANUAL',
            'targets' => [['actionId' => 1264, 'finalGoal' => 9, 'goalsByYear' => [['year' => 2026, 'goal' => 1], ['year' => 2027, 'goal' => 1]]]],
        ]], 'impactIndicators' => []];
        $financial = ['policyId' => $idApi, 'years' => [['year' => 2026, 'bySource' => [], 'totals' => ['programmed' => 209641337791.27, 'executed' => 184321893395.75, 'executionPct' => 87.92]]]];
        $technical = ['indicator' => ['id' => 757], 'periods' => [['year' => 2026, 'periodNumber' => 1, 'measuredValue' => 0, 'yearToDate' => 0]], 'progress' => [['actionId' => 1264, 'year' => 2026, 'periodNumber' => 1, 'annualPct' => 0]]];
        if ($failure === 'wrong_policy') {
            $policy['id'] = 99;
        }
        if ($failure === 'missing_indicators') {
            $indicators['indicators'] = [];
        }
        if ($failure === 'invalid_progress') {
            $technical['periods'] = null;
        }
        $paths = ['/policies/'.$idApi => ['policy' => $policy], '/policies/'.$idApi.'/strategic-framework' => $framework, '/policies/'.$idApi.'/indicators' => $indicators, '/policies/'.$idApi.'/financial-summary' => $financial, '/approved-progress' => $technical];
        Http::fake(function (Request $request) use ($failure, $snapshot, $paths, $idApi) {
            if ($failure === 'timeout') {
                return Http::failedConnection()($request);
            }
            if ($failure === 'invalid_json') {
                return Http::response('<html>Proxy error</html>', 200);
            }
            $path = str_replace('/external/v1/public', '', parse_url($request->url(), PHP_URL_PATH));
            $this->assertArrayHasKey($path, $paths);

            if ($path === '/approved-progress') {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $filtros);
                $this->assertSame((string) $idApi, $filtros['policyId']);
                $tieneDatos = $filtros['semester'] === '2';
                $paths[$path] = [
                    'year' => (int) $filtros['year'], 'semester' => (int) $filtros['semester'],
                    'totals' => ['indicators' => $tieneDatos ? 1 : 0, 'approvedPeriods' => $tieneDatos ? 1 : 0, 'executed' => $tieneDatos ? 184321893395.75 : 0],
                    'policies' => $tieneDatos ? [['id' => $idApi, 'indicators' => [[
                        'id' => 757, 'name' => 'Acueductos optimizados', 'frequency' => 'ANUAL',
                        'periods' => $paths[$path]['periods'], 'progress' => $paths[$path]['progress'],
                        'financial' => ['totals' => ['programmedYear' => 209641337791.27, 'executedSemester' => 184321893395.75, 'executionPctOfYear' => 87.92]],
                    ]]]] : [],
                ];
            }

            return Http::response(['ok' => true, 'data' => ['generatedAt' => $failure === 'different_snapshot' && str_contains($path, 'approved-progress') ? '2026-12-18T00:00:00Z' : $snapshot, ...$paths[$path]]]);
        });
    }
}
