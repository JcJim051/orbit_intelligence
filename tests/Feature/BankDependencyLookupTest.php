<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\BankRequestResource;
use App\Models\BankRequest;
use App\Models\Dependencia;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BankDependencyLookupTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-13 18:00', 'America/Bogota'));
    }

    public function test_dependency_lookup_lists_only_its_requests_newest_first_and_opens_detail(): void
    {
        $dependency = Dependencia::factory()->create(['codigo_radicacion' => '3-SECRE-AMB']);
        $newest = BankRequest::factory()->create(['dependencia_id' => $dependency->id, 'created_at' => now()]);
        $oldest = BankRequest::factory()->create(['dependencia_id' => $dependency->id, 'created_at' => now()->subDay()]);
        $other = BankRequest::factory()->create(['dependencia_id' => Dependencia::factory(), 'email' => 'oculto@example.test']);
        $this->post(route('banks.status'), ['lookup' => ' 3-secre-amb '])->assertRedirectToRoute('banks.status.create')->assertSessionHasNoErrors();
        $this->get(route('banks.status.create'))->assertOk()->assertSee($dependency->nombre)
            ->assertSeeInOrder([$newest->numero_seguimiento, $oldest->numero_seguimiento])
            ->assertSee('Ver solicitud '.$newest->numero_seguimiento)->assertDontSee($other->numero_seguimiento)
            ->assertDontSee('oculto@example.test')->assertDontSee('Resultados de la consulta');
        $this->post(route('banks.status'), ['lookup' => $newest->numero_seguimiento])->assertRedirectToRoute('banks.status.create');
        $this->get(route('banks.status.create'))->assertOk()->assertSee('Resultados de la consulta')
            ->assertSee($newest->numero_seguimiento)->assertDontSee($oldest->numero_seguimiento);
        Mail::assertNothingSent();
    }

    public function test_separate_lookup_form_keeps_its_selected_method_after_an_error(): void
    {
        $this->post(route('banks.status'), ['lookup' => 'NO-EXISTE', 'lookup_mode' => 'dependencia'])
            ->assertSessionHasErrors('lookup', null, 'lookup')
            ->assertSessionHas('_old_input.lookup_mode', 'dependencia');
        $this->get(route('banks.status.create'))->assertOk()
            ->assertSee('data-lookup-mode="dependencia" aria-pressed="true"', false)
            ->assertSee('Ver solicitudes')->assertSee('Ver trámite')->assertDontSee('Por correo')->assertDontSee('bank-lookup-icon');
    }

    public function test_dependency_results_are_cleared_when_returning_to_consultation(): void
    {
        $dependency = Dependencia::factory()->create(['codigo_radicacion' => 'EDU-2027']);
        $record = BankRequest::factory()->create(['dependencia_id' => $dependency->id]);
        $this->post(route('banks.status'), ['lookup' => 'EDU-2027']);
        $this->get(route('banks.status.create'))->assertSee($record->numero_seguimiento);
        $this->get(route('banks.status.create'))->assertDontSee($record->numero_seguimiento)->assertDontSee('Solicitudes de '.$dependency->nombre);
    }

    public function test_empty_dependency_is_shown_without_stale_request_detail(): void
    {
        $record = BankRequest::factory()->create();
        $dependency = Dependencia::factory()->create(['codigo_radicacion' => 'EDU-2027']);
        $this->post(route('banks.status'), ['lookup' => $record->numero_seguimiento]);
        $this->get(route('banks.status.create'))->assertSee($record->numero_seguimiento);
        $this->post(route('banks.status'), ['lookup' => $dependency->codigo_radicacion]);
        $this->get(route('banks.status.create'))->assertOk()->assertSee('Esta dependencia aún no tiene solicitudes registradas.')
            ->assertDontSee($record->numero_seguimiento)->assertSessionMissing('bank_consulta_numero');
    }

    public function test_inactive_dependency_code_does_not_list_requests(): void
    {
        $dependency = Dependencia::factory()->create(['codigo_radicacion' => 'EDU-2027', 'activo' => false]);
        BankRequest::factory()->create(['dependencia_id' => $dependency->id]);
        $this->post(route('banks.status'), ['lookup' => 'EDU-2027'])->assertSessionHasErrors('lookup', null, 'lookup');
    }

    public function test_dependency_requests_are_paginated_and_ties_use_newest_id(): void
    {
        $dependency = Dependencia::factory()->create(['codigo_radicacion' => 'EDU-2027']);
        $records = BankRequest::factory()->count(16)->create(['dependencia_id' => $dependency->id]);
        $this->post(route('banks.status'), ['lookup' => 'EDU-2027']);
        $this->get(route('banks.status.create'))->assertOk()->assertSee('Página 1 de 2')
            ->assertSee($records->last()->numero_seguimiento)->assertDontSee($records->first()->numero_seguimiento);
        $this->post(route('banks.status'), ['lookup' => 'EDU-2027', 'page' => 2]);
        $this->get(route('banks.status.create'))->assertOk()->assertSee('Página 2 de 2')
            ->assertSee($records->first()->numero_seguimiento)->assertDontSee($records->last()->numero_seguimiento);
    }

    #[TestWith(['admin', true])]
    #[TestWith(['investment_manager', false])]
    #[TestWith(['bank_followup', false])]
    public function test_only_admin_sees_the_receiving_settings_card_in_bank_requests(string $role, bool $visible): void
    {
        Filament::setCurrentPanel(Filament::getPanel('management'));
        $user = User::factory()->create(['role' => UserRole::from($role)]);
        $response = $this->actingAs($user)->get(BankRequestResource::getUrl('index'))->assertOk();
        if ($visible) {
            $response->assertSee('data-bank-hours-settings', false);
        } else {
            $response->assertDontSee('data-bank-hours-settings', false);
        }
    }
}
