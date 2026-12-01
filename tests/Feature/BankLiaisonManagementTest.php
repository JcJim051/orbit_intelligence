<?php

namespace Tests\Feature;

use App\Enums\BankRequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\BankLiaisonResource;
use App\Filament\Resources\BankLiaisonResource\Pages\ListBankLiaisons;
use App\Filament\Resources\BankRequestResource\Pages\ViewBankRequest;
use App\Mail\Bancos\EstadoActualizado;
use App\Models\BankRequest;
use App\Models\Dependencia;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BankLiaisonManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('management'));
    }

    #[TestWith(['investment_manager'])]
    #[TestWith(['admin'])]
    public function test_manager_creates_a_liaison_who_only_reviews_requests_for_the_assigned_dependency(string $role): void
    {
        Mail::fake();
        $dependencia = Dependencia::factory()->create();
        $otra = Dependencia::factory()->create();
        $manager = User::factory()->create(['role' => UserRole::from($role)]);
        Livewire::actingAs($manager)->test(ListBankLiaisons::class)
            ->callAction('create', data: [...$this->datos($dependencia), 'role' => 'admin'])
            ->assertHasNoActionErrors();

        $enlace = User::where('email', 'enlace@example.test')->sole();
        $this->assertSame(UserRole::BankReviewer, $enlace->role);
        $this->assertSame([$dependencia->id], $enlace->dependenciaIdsAsignadas());
        $this->assertTrue(Hash::check('EnlacePrueba2026!', $enlace->password));
        $propia = BankRequest::factory()->create(['dependencia_id' => $dependencia->id, 'numero_seguimiento' => 'BP-2026-PROPIA']);
        $ajena = BankRequest::factory()->create(['dependencia_id' => $otra->id, 'numero_seguimiento' => 'BP-2026-AJENA']);
        $this->flushSession();
        $this->actingAs($enlace)->get('/gestion/solicitudes-banco')->assertOk()
            ->assertSee($dependencia->nombre)->assertDontSee($otra->nombre);
        $this->get('/gestion/solicitudes-banco?dependencia='.$dependencia->id)->assertOk()
            ->assertSee('BP-2026-PROPIA')->assertDontSee('BP-2026-AJENA')->assertDontSee('Enlaces de seguimiento');
        $this->get('/gestion/solicitudes-banco/'.$ajena->id)->assertNotFound();
        $this->assertFalse(Gate::forUser($enlace)->allows('delete', $propia));
        Livewire::actingAs($enlace)->test(ViewBankRequest::class, ['record' => $propia->id])
            ->callAction('enProceso')->assertHasNoActionErrors();
        $this->assertSame(BankRequestStatus::EnProceso, $propia->refresh()->status);
        Mail::assertSent(EstadoActualizado::class);
        $this->flushSession();
        $this->actingAs($manager)->get('/gestion/solicitudes-banco')->assertOk()
            ->assertSee($dependencia->nombre)->assertSee($otra->nombre);
        if ($role === 'investment_manager') {
            $this->get('/gestion/usuarios')->assertForbidden();
        }
    }

    public function test_manager_reassigns_and_deactivates_liaison_without_changing_password_or_role(): void
    {
        $anterior = Dependencia::factory()->create();
        $nueva = Dependencia::factory()->create();
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $enlace = User::factory()->create(['role' => UserRole::BankReviewer, 'password' => 'ConservarClave2026!']);
        $enlace->dependencias()->attach($anterior);
        $assignments = ['name' => 'Enlace actualizado', 'email' => $enlace->email, 'dependencia_ids' => [$nueva->id], 'password' => '', 'role' => 'admin'];
        Livewire::actingAs($manager)->test(ListBankLiaisons::class)
            ->callAction(TestAction::make('edit')->table($enlace), data: [...$assignments, 'active' => true])
            ->assertHasNoActionErrors();
        $this->flushSession();
        $this->actingAs($enlace->fresh())->get('/gestion/solicitudes-banco')->assertOk()
            ->assertSee($nueva->nombre)->assertDontSee($anterior->nombre);
        $this->get('/gestion/solicitudes-banco?dependencia='.$anterior->id)->assertNotFound();
        $this->flushSession();
        Livewire::actingAs($manager)->test(ListBankLiaisons::class)
            ->callAction(TestAction::make('edit')->table($enlace), data: [
                ...$assignments, 'active' => false,
            ])->assertHasNoActionErrors();
        $enlace->refresh();
        $this->assertSame(UserRole::BankReviewer, $enlace->role);
        $this->assertFalse($enlace->active);
        $this->assertSame([$nueva->id], $enlace->dependenciaIdsAsignadas());
        $this->assertTrue(Hash::check('ConservarClave2026!', $enlace->password));
        $this->flushSession();
        $this->actingAs($enlace)->get('/gestion/solicitudes-banco')->assertForbidden();
    }

    #[TestWith(['bank_reviewer'])]
    #[TestWith(['member'])]
    #[TestWith(['manager'])]
    #[TestWith(['investment_reviewer'])]
    public function test_other_roles_cannot_manage_bank_liaisons(string $role): void
    {
        $user = User::factory()->create(['role' => UserRole::from($role)]);
        $this->actingAs($user)->get('/gestion/enlaces-banco')->assertForbidden();
    }

    public function test_guests_cannot_manage_bank_liaisons(): void
    {
        $this->get('/gestion/enlaces-banco')->assertRedirectToRoute('login');
    }

    public function test_manager_cannot_edit_an_administrator_through_liaison_management(): void
    {
        $dependencia = Dependencia::factory()->create();
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($manager);
        Livewire::test(ListBankLiaisons::class)->assertCanNotSeeTableRecords([$admin, $manager]);
        try {
            BankLiaisonResource::guardarEnlace($this->datos($dependencia), $admin);
            $this->fail('El gerente no debe poder modificar una cuenta administradora.');
        } catch (ModelNotFoundException) {
            $this->assertSame(UserRole::Admin, $admin->refresh()->role);
            $this->assertSame([], $admin->dependenciaIdsAsignadas());
        }
    }

    public function test_liaison_creation_requires_identity_password_confirmation_and_dependency(): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        Livewire::actingAs($manager)->test(ListBankLiaisons::class)
            ->callAction('create', data: [])
            ->assertHasActionErrors(['name' => 'required', 'email' => 'required', 'password' => 'required', 'dependencia_ids' => 'required']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_liaison_creation_rejects_duplicate_email_inactive_dependency_and_unconfirmed_password(): void
    {
        $dependencia = Dependencia::factory()->create(['activo' => false]);
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        Livewire::actingAs($manager)->test(ListBankLiaisons::class)
            ->callAction('create', data: [
                ...$this->datos($dependencia), 'email' => $manager->email, 'password_confirmation' => 'DiferenteClave2026!',
            ])->assertHasActionErrors(['email' => 'unique', 'dependencia_ids', 'password' => 'confirmed']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_liaison_with_multiple_dependencies_only_sees_their_combined_requests(): void
    {
        $primera = Dependencia::factory()->create();
        $segunda = Dependencia::factory()->create();
        $otra = Dependencia::factory()->create();
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        Livewire::actingAs($manager)->test(ListBankLiaisons::class)
            ->callAction('create', data: [...$this->datos($primera), 'dependencia_ids' => [$primera->id, $segunda->id]])
            ->assertHasNoActionErrors();
        $enlace = User::where('email', 'enlace@example.test')->sole();
        $this->assertEqualsCanonicalizing([$primera->id, $segunda->id], $enlace->dependenciaIdsAsignadas());
        $a = BankRequest::factory()->create(['dependencia_id' => $primera->id, 'numero_seguimiento' => 'BP-2026-PRIMERA']);
        $b = BankRequest::factory()->create(['dependencia_id' => $segunda->id, 'numero_seguimiento' => 'BP-2026-SEGUNDA']);
        $ajena = BankRequest::factory()->create(['dependencia_id' => $otra->id, 'numero_seguimiento' => 'BP-2026-AJENA']);
        $this->flushSession();
        $this->actingAs($enlace)->get('/gestion/solicitudes-banco')->assertOk()
            ->assertSee($primera->nombre)->assertSee($segunda->nombre)->assertDontSee($otra->nombre);
        $this->get('/gestion/solicitudes-banco?dependencia='.$primera->id)->assertOk()
            ->assertSee('BP-2026-PRIMERA')->assertDontSee('BP-2026-SEGUNDA');
        $this->get('/gestion/solicitudes-banco?dependencia='.$segunda->id)->assertOk()
            ->assertSee('BP-2026-SEGUNDA')->assertDontSee('BP-2026-PRIMERA');
        $this->assertTrue(Gate::forUser($enlace)->allows('update', $a));
        $this->assertTrue(Gate::forUser($enlace)->allows('update', $b));
        $this->get('/gestion/solicitudes-banco/'.$ajena->id)->assertNotFound();
    }

    private function datos(Dependencia $dependencia): array
    {
        return [
            'name' => 'Enlace de prueba', 'email' => 'enlace@example.test', 'dependencia_ids' => [$dependencia->id],
            'password' => 'EnlacePrueba2026!', 'password_confirmation' => 'EnlacePrueba2026!', 'active' => true,
        ];
    }
}
