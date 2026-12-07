<?php

namespace Tests\Feature;

use App\Enums\BankRequestStatus;
use App\Enums\UserRole;
use App\Livewire\Bancos\HorarioRecepcion;
use App\Models\BankReceivingSetting;
use App\Models\BankRequest;
use App\Models\Dependencia;
use App\Models\User;
use App\Services\Bancos\HorarioRecepcionBanco;
use App\Services\Bancos\RadicacionBanco;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BankReceivingHoursTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        Storage::fake('local');
    }

    #[TestWith(['2026-12-07 07:59:59', false])]
    #[TestWith(['2026-12-07 08:00:00', true])]
    #[TestWith(['2026-12-07 14:59:59', true])]
    #[TestWith(['2026-12-07 15:00:00', false])]
    #[TestWith(['2026-12-11 15:00:00', false])]
    #[TestWith(['2026-12-12 10:00:00', false])]
    #[TestWith(['2026-12-13 10:00:00', false])]
    public function test_default_hours_apply_in_colombia_without_a_settings_row(string $time, bool $open): void
    {
        $this->travelTo(Carbon::parse($time, 'America/Bogota')->utc());
        $this->assertDatabaseCount('bank_receiving_settings', 0);
        $this->assertSame($open, app(HorarioRecepcionBanco::class)->estado()['abierta']);
    }

    public function test_closed_page_explains_next_opening_and_does_not_hide_consultation(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 15:00', 'America/Bogota'));
        $this->get(route('banks.create'))->assertOk()->assertSee('Fuera del horario de recepción')
            ->assertSee('lunes 14 de diciembre')->assertDontSee('bank-hours-icon')->assertDontSee('name="codigo"', false)
            ->assertDontSee('name="bank_file"', false);
        $this->get(route('banks.status.create'))->assertOk()->assertSee('Consultar');
        $this->post(route('banks.identify'), ['codigo' => 'EDU-2027'])
            ->assertRedirectToRoute('banks.create')->assertSessionHasErrors('horario');
    }

    public function test_form_opened_before_closing_cannot_submit_after_closing(): void
    {
        $this->dependency();
        $this->travelTo(Carbon::parse('2026-12-07 14:59', 'America/Bogota'));
        $this->post(route('banks.identify'), ['codigo' => 'EDU-2027'])->assertSessionHasNoErrors();
        $this->travelTo(Carbon::parse('2026-12-07 15:00', 'America/Bogota'));
        $this->post(route('banks.store'), $this->payload())->assertRedirectToRoute('banks.create')
            ->assertSessionHasErrors('horario');
        $this->assertDatabaseCount('bank_requests', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        Mail::assertNothingSent();
    }

    #[TestWith(['2026-12-07 14:59:59', '2026-12-07'])]
    #[TestWith(['2026-12-07 15:00:00', '2026-12-08'])]
    #[TestWith(['2026-12-11 15:00:00', '2026-12-12'])]
    #[TestWith(['2026-12-12 10:00:00', '2026-12-12'])]
    #[TestWith(['2026-12-12 15:00:00', '2026-12-14'])]
    #[TestWith(['2026-12-13 10:00:00', '2026-12-14'])]
    #[TestWith(['2026-12-13 18:00:00', '2026-12-14'])]
    #[TestWith(['2026-12-31 18:00:00', '2027-01-01'])]
    public function test_unrestricted_submissions_keep_receipt_time_and_assign_calendar_date_except_sunday(string $time, string $filingDate): void
    {
        BankReceivingSetting::factory()->create(['restriction_enabled' => false]);
        $this->dependency();
        $instant = Carbon::parse($time, 'America/Bogota');
        $this->travelTo($instant->copy()->utc());
        $payload = $this->payload();
        $payload['fecha_radicacion'] = '1999-01-01';
        $this->post(route('banks.store'), $payload)->assertRedirectToRoute('banks.create')
            ->assertSessionHasNoErrors()->assertSessionHas('bank_filing_date', Carbon::parse($filingDate)->format('d/m/Y'));
        $record = BankRequest::sole();
        $this->assertSame($filingDate, $record->fechaRadicacionEfectiva()->toDateString());
        $this->assertTrue($record->created_at->equalTo($instant));
        $this->get(route('banks.create'))->assertSee(Carbon::parse($filingDate)->format('d/m/Y'));
    }

    public function test_admin_switch_is_immediate_and_does_not_save_unsaved_hours(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->travelTo(Carbon::parse('2026-12-12 16:00', 'America/Bogota'));
        Livewire::actingAs($admin)->test(HorarioRecepcion::class)
            ->set('apertura', '09:00')->set('cierre', '16:00')->call('save')->assertHasNoErrors()
            ->set('cierre', '17:00')->set('restriccionActiva', false)->assertHasNoErrors();
        $this->assertDatabaseHas('bank_receiving_settings', [
            'id' => 1, 'restriction_enabled' => false, 'opens_at' => '09:00', 'closes_at' => '16:00', 'updated_by' => $admin->id,
        ]);
        $this->assertTrue(app(HorarioRecepcionBanco::class)->estado()['abierta']);
        $this->assertSame('2026-12-14', app(HorarioRecepcionBanco::class)->fechaRadicacion()->toDateString());
        $this->travelTo(Carbon::parse('2026-12-07 15:30', 'America/Bogota'));
        app(HorarioRecepcionBanco::class)->cambiarRestriccion(true, $admin);
        $this->assertTrue(app(HorarioRecepcionBanco::class)->estado()['abierta']);
        $this->travelTo(Carbon::parse('2026-12-07 16:00', 'America/Bogota'));
        $this->assertFalse(app(HorarioRecepcionBanco::class)->estado()['abierta']);
    }

    #[TestWith(['08:00', '08:00'])]
    #[TestWith(['15:00', '08:00'])]
    #[TestWith(['25:00', '15:00'])]
    public function test_invalid_hours_are_not_saved(string $open, string $close): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Livewire::actingAs($admin)->test(HorarioRecepcion::class)
            ->set('apertura', $open)->set('cierre', $close)->call('save')->assertHasErrors();
        $this->assertDatabaseCount('bank_receiving_settings', 0);
    }

    #[TestWith(['investment_manager'])]
    #[TestWith(['manager'])]
    #[TestWith(['bank_reviewer'])]
    #[TestWith(['bank_followup'])]
    #[TestWith(['member'])]
    public function test_other_roles_cannot_access_schedule_controls(string $role): void
    {
        $user = User::factory()->create(['role' => UserRole::from($role)]);
        Livewire::actingAs($user)->test(HorarioRecepcion::class)->assertForbidden();
        $this->assertDatabaseCount('bank_receiving_settings', 0);
    }

    public function test_inactive_admin_cannot_change_hours(): void
    {
        $user = User::factory()->create(['role' => UserRole::Admin, 'active' => false]);
        Livewire::actingAs($user)->test(HorarioRecepcion::class)->assertForbidden();
    }

    public function test_correction_outside_hours_preserves_original_filing_date(): void
    {
        $dependency = $this->dependency();
        $record = BankRequest::factory()->create([
            'dependencia_id' => $dependency->id, 'status' => BankRequestStatus::Devuelto,
            'fecha_radicacion' => '2026-12-04',
        ]);
        $this->travelTo(Carbon::parse('2026-12-13 18:00', 'America/Bogota'));
        $updated = app(RadicacionBanco::class)->corregir($record, $this->payload()['bank_file'], null);
        $this->assertSame('2026-12-04', $updated->fechaRadicacionEfectiva()->toDateString());
        $this->assertSame(BankRequestStatus::Recibido, $updated->status);
    }

    public function test_legacy_requests_retain_receipt_date_instead_of_recalculating(): void
    {
        $record = BankRequest::factory()->create(['created_at' => Carbon::parse('2026-12-04 18:00', 'America/Bogota')->utc()]);
        BankReceivingSetting::factory()->create(['closes_at' => '14:00']);
        $this->assertSame('2026-12-04', $record->fechaRadicacionEfectiva()->toDateString());
    }

    public function test_admin_can_enable_saturday_and_next_opening_uses_selected_days(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->travelTo(Carbon::parse('2026-12-11 16:00', 'America/Bogota'));
        Livewire::actingAs($admin)->test(HorarioRecepcion::class)
            ->assertDontSee('Solo el administrador')
            ->set('dias', ['1', '2', '3', '4', '5', '6'])->call('save')->assertHasNoErrors();
        $this->assertSame([1, 2, 3, 4, 5, 6], BankReceivingSetting::findOrFail(1)->receiving_days);
        $estado = app(HorarioRecepcionBanco::class)->estado();
        $this->assertStringContainsString('sábado 12 de diciembre', $estado['proxima_apertura']);
        $this->assertStringContainsString('Lunes a sábado', $estado['descripcion']);
        $this->dependency();
        $this->travelTo(Carbon::parse('2026-12-12 10:00', 'America/Bogota'));
        $this->post(route('banks.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bank_requests', 1);
        $this->travelTo(Carbon::parse('2026-12-13 10:00', 'America/Bogota'));
        $this->assertFalse(app(HorarioRecepcionBanco::class)->estado()['abierta']);
    }

    public function test_custom_days_and_disabled_switch_do_not_change_filing_cutoff(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->travelTo(Carbon::parse('2026-12-07 10:00', 'America/Bogota'));
        $component = Livewire::actingAs($admin)->test(HorarioRecepcion::class)
            ->set('dias', ['6'])->call('save')->assertHasNoErrors();
        $this->assertFalse(app(HorarioRecepcionBanco::class)->estado()['abierta']);
        $component->set('restriccionActiva', false)->assertHasNoErrors();
        $this->dependency();
        $this->travelTo(Carbon::parse('2026-12-07 18:00', 'America/Bogota'));
        $this->post(route('banks.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame('2026-12-08', BankRequest::sole()->fechaRadicacionEfectiva()->toDateString());
        $this->assertSame([6], BankReceivingSetting::findOrFail(1)->receiving_days);
        $this->assertTrue(app(HorarioRecepcionBanco::class)->estado()['abierta']);
    }

    public function test_schedule_requires_at_least_one_valid_day(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Livewire::actingAs($admin)->test(HorarioRecepcion::class)
            ->set('dias', [])->call('save')->assertHasErrors('dias')
            ->set('dias', ['8'])->call('save')->assertHasErrors('dias.0');
        $this->assertDatabaseCount('bank_receiving_settings', 0);
    }

    public function test_schedule_text_follows_unsaved_hours_in_a_consistent_format(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $component = Livewire::actingAs($admin)->test(HorarioRecepcion::class)
            ->assertSee('Después de las 3:00 p. m.')
            ->assertDontSee('hora de Colombia')->assertDontSee('Hora de Colombia')
            ->set('apertura', '09:30')->set('cierre', '16:04')->set('dias', [1, 2, 3, 4, 5, 6])
            ->assertSee('Lunes a sábado, de 9:30 a. m. a 4:04 p. m.')
            ->assertSee('Después de las 4:04 p. m.')->assertDontSee('Después de las 16:04');
        $this->assertDatabaseCount('bank_receiving_settings', 0);
        $component->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('bank_receiving_settings', ['opens_at' => '09:30', 'closes_at' => '16:04']);
        $component->set('cierre', '')->assertSee('Después de las —')
            ->call('save')->assertHasErrors('cierre');
        $this->assertSame('16:04', BankReceivingSetting::findOrFail(1)->closes_at);
    }

    private function dependency(): Dependencia
    {
        return Dependencia::factory()->create(['codigo_radicacion' => 'EDU-2027']);
    }

    private function payload(): array
    {
        return [
            'codigo' => 'EDU-2027', 'procedure_type' => 'technical_opinion', 'subject' => '00123456789',
            'official_name' => 'Enlace de prueba', 'email' => 'enlace@example.test',
            'bank_file' => UploadedFile::fake()->createWithContent('banco.pdf', "%PDF-1.4\nPrueba\n%%EOF"),
        ];
    }
}
