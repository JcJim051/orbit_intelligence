<?php

namespace Tests\Feature;

use App\Enums\BankRequestFileKind;
use App\Enums\BankRequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\BankFollowupLiaisonResource;
use App\Filament\Resources\BankFollowupLiaisonResource\Pages\ListBankFollowupLiaisons;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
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
            ->assertSee('Enlaces De Formulación')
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

    #[TestWith(['bank_followup'])]
    #[TestWith(['bank_reviewer'])]
    #[TestWith(['member'])]
    #[TestWith(['manager'])]
    #[TestWith(['investment_reviewer'])]
    public function test_other_roles_cannot_manage_bank_liaisons(string $role): void
    {
        $user = User::factory()->create(['role' => UserRole::from($role)]);
        $this->actingAs($user)->get('/gestion/enlaces-banco')->assertForbidden();
        $this->get('/gestion/enlaces-seguimiento-banco')->assertForbidden();
    }

    public function test_guests_cannot_manage_bank_liaisons(): void
    {
        $this->get('/gestion/enlaces-banco')->assertRedirectToRoute('login');
        $this->get('/gestion/enlaces-seguimiento-banco')->assertRedirectToRoute('login');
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

    #[TestWith(['investment_manager'])]
    #[TestWith(['admin'])]
    public function test_followup_accounts_are_created_in_a_separate_list_without_reclassifying_formulation_accounts(string $role): void
    {
        $manager = User::factory()->create(['role' => UserRole::from($role)]);
        $a = Dependencia::factory()->create();
        $b = Dependencia::factory()->create();
        $formulator = User::factory()->create(['role' => UserRole::BankReviewer]);
        $formulator->dependencias()->attach($a);
        Livewire::actingAs($manager)->test(ListBankFollowupLiaisons::class)
            ->assertCanNotSeeTableRecords([$formulator])
            ->callAction('create', data: [
                ...$this->datos($a), 'dependencia_ids' => [$a->id, $b->id], 'role' => 'admin',
            ])->assertHasNoActionErrors();
        $followup = User::where('email', 'enlace@example.test')->sole();
        $this->assertSame(UserRole::BankFollowup, $followup->role);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $followup->dependenciaIdsAsignadas());
        $this->assertTrue(Hash::check('EnlacePrueba2026!', $followup->password));
        Livewire::test(ListBankFollowupLiaisons::class)->assertCanSeeTableRecords([$followup])->assertCanNotSeeTableRecords([$formulator]);
        Livewire::test(ListBankLiaisons::class)->assertCanSeeTableRecords([$formulator])->assertCanNotSeeTableRecords([$followup]);
        $this->assertSame(UserRole::BankReviewer, $formulator->fresh()->role);
        $this->assertSame([$a->id], $formulator->fresh()->dependenciaIdsAsignadas());
        $this->get('/gestion/enlaces-banco')->assertOk()->assertSee('Enlaces De Formulación')->assertDontSee($followup->email);
        $this->get('/gestion/enlaces-seguimiento-banco')->assertOk()->assertSee('Enlaces De Seguimiento')
            ->assertSee('data-bank-screen-loading', false)->assertSee($followup->email)->assertDontSee($formulator->email);
    }

    #[TestWith(['bank_reviewer'])]
    #[TestWith(['bank_followup'])]
    public function test_bank_liaisons_can_review_only_assigned_dependencies_without_deleting(string $role): void
    {
        $a = Dependencia::factory()->create();
        $b = Dependencia::factory()->create();
        $other = Dependencia::factory()->create();
        $followup = User::factory()->create(['role' => UserRole::from($role)]);
        $followup->dependencias()->attach([$a->id, $b->id]);
        $own = BankRequest::factory()->create(['dependencia_id' => $a->id]);
        $second = BankRequest::factory()->create(['dependencia_id' => $b->id]);
        $hidden = BankRequest::factory()->create(['dependencia_id' => $other->id]);
        $this->actingAs($followup)->get('/gestion/solicitudes-banco')->assertOk()
            ->assertSee($a->nombre)->assertSee($b->nombre)->assertDontSee($other->nombre);
        $this->get('/gestion/solicitudes-banco/'.$own->id)->assertOk()->assertSee($own->numero_seguimiento);
        $this->get('/gestion/solicitudes-banco/'.$hidden->id)->assertNotFound();
        $this->get('/gestion/solicitudes-banco?dependencia='.$other->id)->assertNotFound();
        $this->get('/gestion/usuarios')->assertForbidden();
        $this->get('/gestion/codigos-radicacion')->assertForbidden();
        foreach ([$own, $second] as $record) {
            $this->assertTrue(Gate::forUser($followup)->allows('view', $record));
            $this->assertTrue(Gate::forUser($followup)->allows('update', $record));
            $this->assertTrue(Gate::forUser($followup)->allows('enviarAFirma', $record));
            foreach (['delete', 'gestionarFirma'] as $ability) {
                $this->assertFalse(Gate::forUser($followup)->allows($ability, $record));
            }
        }
        foreach (['view', 'update', 'enviarAFirma', 'delete'] as $ability) {
            $this->assertFalse(Gate::forUser($followup)->allows($ability, $hidden));
        }
        Livewire::test(ViewBankRequest::class, ['record' => $own->id])
            ->assertActionVisible('enProceso')->assertActionVisible('aceptar')->assertActionVisible('devolver');
    }

    public function test_manager_can_reassign_followup_accounts_but_cannot_edit_formulation_through_followup_management(): void
    {
        $a = Dependencia::factory()->create();
        $b = Dependencia::factory()->create();
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $followup = User::factory()->create(['role' => UserRole::BankFollowup, 'password' => 'ConservarClave2026!']);
        $followup->dependencias()->attach($a);
        Livewire::actingAs($manager)->test(ListBankFollowupLiaisons::class)
            ->callAction(TestAction::make('edit')->table($followup), data: [
                ...$this->datos($b), 'email' => $followup->email, 'password' => '', 'active' => false,
            ])->assertHasNoActionErrors();
        $followup->refresh();
        $this->assertSame(UserRole::BankFollowup, $followup->role);
        $this->assertFalse($followup->active);
        $this->assertSame([$b->id], $followup->dependenciaIdsAsignadas());
        $this->assertTrue(Hash::check('ConservarClave2026!', $followup->password));
        $formulator = User::factory()->create(['role' => UserRole::BankReviewer]);
        try {
            BankFollowupLiaisonResource::guardarEnlace($this->datos($a), $formulator);
            $this->fail('No debe editar formulación mediante la sección de seguimiento.');
        } catch (ModelNotFoundException) {
            $this->assertSame(UserRole::BankReviewer, $formulator->fresh()->role);
        }
    }

    #[TestWith(['bank_reviewer'])]
    #[TestWith(['bank_followup'])]
    public function test_bank_liaisons_can_process_return_accept_and_submit_their_approval(string $role): void
    {
        Mail::fake();
        Storage::fake('local');
        $dependency = Dependencia::factory()->create();
        $liaison = User::factory()->create(['role' => UserRole::from($role)]);
        $liaison->dependencias()->attach($dependency);
        $request = BankRequest::factory()->create(['dependencia_id' => $dependency->id]);

        $page = Livewire::actingAs($liaison)->test(ViewBankRequest::class, ['record' => $request->id])
            ->assertActionHidden('enviarAFirma')
            ->callAction('enProceso')->assertHasNoActionErrors();
        $this->assertSame(BankRequestStatus::EnProceso, $request->fresh()->status);
        $page->callAction('devolver', data: ['observacion' => 'Debe corregir la información del documento.'])->assertHasNoActionErrors();
        $this->assertSame(BankRequestStatus::Devuelto, $request->fresh()->status);
        $page->callAction('aceptar')->assertHasNoActionErrors();
        $this->assertSame(BankRequestStatus::Aceptado, $request->fresh()->status);
        $page->assertActionVisible('enviarAFirma')
            ->callAction('enviarAFirma', data: [
                'archivo' => UploadedFile::fake()->createWithContent('visto-bueno.pdf', "%PDF-1.4\nDocumento revisado\n%%EOF"),
            ])->assertHasNoActionErrors();
        $request->refresh();
        $this->assertSame(BankRequestStatus::EnFirma, $request->status);
        $this->assertSame($liaison->id, $request->events()->where('to_status', BankRequestStatus::EnFirma)->sole()->user_id);
        $document = $request->archivoActual(BankRequestFileKind::VistoBueno);
        $this->assertNotNull($document);
        Storage::disk('local')->assertExists($document->file_path);
        $page->assertActionHidden('cargarFirmado');
        $this->assertFalse(Gate::forUser($liaison)->allows('delete', $request));
    }

    private function datos(Dependencia $dependencia): array
    {
        return [
            'name' => 'Enlace de prueba', 'email' => 'enlace@example.test', 'dependencia_ids' => [$dependencia->id],
            'password' => 'EnlacePrueba2026!', 'password_confirmation' => 'EnlacePrueba2026!', 'active' => true,
        ];
    }
}
