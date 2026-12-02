<?php

namespace Tests\Feature;

use App\Enums\BankRequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\BankRequestResource\Pages\ListBankRequests;
use App\Models\BankRequest;
use App\Models\Dependencia;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BankRequestSearchTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('management'));
    }

    #[TestWith(['BP-2026-ENCONTRAR'])]
    #[TestWith(['Persona Encontrada'])]
    #[TestWith(['00123456'])]
    #[TestWith(['9876543210'])]
    public function test_search_filters_dependency_cards_and_the_requests_table(string $search): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $propia = Dependencia::factory()->create(['nombre' => 'Dependencia visible']);
        $otra = Dependencia::factory()->create(['nombre' => 'Dependencia sin coincidencias']);
        $match = BankRequest::factory()->create([
            'dependencia_id' => $propia->id, 'numero_seguimiento' => 'BP-2026-ENCONTRAR',
            'status' => BankRequestStatus::EnFirma,
            'official_name' => 'Persona Encontrada', 'contract_reference' => '00123456',
            'subject' => '9876543210', 'procedure_type' => 'bank_certificate', 'contract_type' => 'cps_new',
        ]);
        $noMatch = BankRequest::factory()->create(['dependencia_id' => $propia->id, 'subject' => '222222', 'status' => BankRequestStatus::EnFirma]);
        BankRequest::factory()->create(['dependencia_id' => $otra->id, 'subject' => '333333', 'status' => BankRequestStatus::EnFirma]);

        Livewire::actingAs($manager)->test(ListBankRequests::class)
            ->assertSee('Buscar solicitudes')
            ->set('tableSearch', $search)
            ->assertSee('Dependencia visible')->assertSee('1 solicitud')
            ->assertDontSee('Dependencia sin coincidencias');
        Livewire::actingAs($manager)->test(ListBankRequests::class, ['dependenciaSeleccionada' => (string) $propia->id, 'tableSearch' => $search])
            ->assertCanSeeTableRecords([$match])->assertCanNotSeeTableRecords([$noMatch]);
        $this->get('/gestion/solicitudes-banco?dependencia='.$propia->id.'&search='.urlencode($search))
            ->assertOk()->assertSee('BP-2026-ENCONTRAR')->assertDontSee($noMatch->numero_seguimiento);
    }

    #[TestWith(['Secretaría Alfa'])]
    #[TestWith(['CODIGO-ALFA'])]
    public function test_search_finds_requests_by_dependency_name_or_institutional_code(string $search): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $a = Dependencia::factory()->create(['nombre' => 'Secretaría Alfa', 'codigo' => 'CODIGO-ALFA']);
        $b = Dependencia::factory()->create(['nombre' => 'Secretaría Beta', 'codigo' => 'CODIGO-BETA']);
        BankRequest::factory()->create(['dependencia_id' => $a->id, 'status' => BankRequestStatus::EnFirma]);
        BankRequest::factory()->create(['dependencia_id' => $b->id, 'status' => BankRequestStatus::EnFirma]);
        Livewire::actingAs($manager)->test(ListBankRequests::class)
            ->set('tableSearch', $search)->assertSee('Secretaría Alfa')->assertDontSee('Secretaría Beta');
    }

    public function test_search_does_not_reveal_requests_outside_the_reviewers_dependencies(): void
    {
        $a = Dependencia::factory()->create(['nombre' => 'Dependencia asignada']);
        $b = Dependencia::factory()->create(['nombre' => 'Dependencia restringida']);
        $reviewer = User::factory()->create(['role' => UserRole::BankReviewer]);
        $reviewer->dependencias()->attach($a);
        BankRequest::factory()->create(['dependencia_id' => $a->id, 'official_name' => 'Coincidencia compartida']);
        BankRequest::factory()->create(['dependencia_id' => $b->id, 'official_name' => 'Coincidencia compartida']);
        Livewire::actingAs($reviewer)->test(ListBankRequests::class)
            ->set('tableSearch', 'Coincidencia compartida')->assertSee('Dependencia asignada')
            ->assertDontSee('Dependencia restringida');
        $this->get('/gestion/solicitudes-banco?dependencia='.$b->id.'&search=Coincidencia')->assertNotFound();
    }

    public function test_empty_search_results_and_clearing_the_search_restore_the_dependency_cards(): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $dependencia = Dependencia::factory()->create(['nombre' => 'Dependencia original']);
        BankRequest::factory()->create(['dependencia_id' => $dependencia->id]);
        Livewire::actingAs($manager)->test(ListBankRequests::class)
            ->set('tableSearch', "' OR 1=1 --")
            ->assertSee('No se encontraron solicitudes con ese criterio.')
            ->assertDontSee('Dependencia original')
            ->set('tableSearch', '')->assertSee('Dependencia original');
    }

    public function test_refresh_updates_dependency_counts_without_clearing_the_search(): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $dep = Dependencia::factory()->create(['nombre' => 'Dependencia actualizada']);
        $page = Livewire::actingAs($manager)->test(ListBankRequests::class)
            ->assertActionVisible('actualizar')
            ->assertSee('0 solicitudes')
            ->set('tableSearch', 'Persona nueva');
        BankRequest::factory()->create(['dependencia_id' => $dep->id, 'official_name' => 'Persona nueva', 'status' => BankRequestStatus::EnFirma]);
        $page->callAction('actualizar')->assertHasNoActionErrors()
            ->assertSet('tableSearch', 'Persona nueva')
            ->assertSee('Dependencia actualizada')->assertSee('1 solicitud');
        BankRequest::factory()->create(['dependencia_id' => $dep->id, 'official_name' => 'Persona nueva', 'status' => BankRequestStatus::EnFirma]);
        $page->call('refrescarSolicitudes')->assertSet('tableSearch', 'Persona nueva')->assertSee('2 solicitudes');
        $this->get('/gestion/solicitudes-banco')->assertOk()
            ->assertSee('wire:poll.15s=', false)
            ->assertSee('data-bank-screen-loading', false);
    }

    public function test_background_refresh_preserves_the_reviewers_tab_and_dependency_scope(): void
    {
        $dep = Dependencia::factory()->create();
        $other = Dependencia::factory()->create();
        $reviewer = User::factory()->create(['role' => UserRole::BankReviewer]);
        $reviewer->dependencias()->attach($dep);
        $page = Livewire::actingAs($reviewer)->test(ListBankRequests::class, ['dependenciaSeleccionada' => (string) $dep->id])
            ->set('activeTab', 'process')->set('tableSearch', 'Coincidencia');
        $visible = BankRequest::factory()->create(['dependencia_id' => $dep->id, 'official_name' => 'Coincidencia', 'procedure_type' => 'bank_certificate', 'contract_type' => 'process']);
        $hidden = BankRequest::factory()->create(['dependencia_id' => $other->id, 'official_name' => 'Coincidencia', 'procedure_type' => 'bank_certificate', 'contract_type' => 'process']);
        $page->call('refrescarSolicitudes')->assertSet('activeTab', 'process')->assertSet('tableSearch', 'Coincidencia')
            ->assertCanSeeTableRecords([$visible])->assertCanNotSeeTableRecords([$hidden]);
    }
}
