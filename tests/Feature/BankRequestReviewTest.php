<?php

namespace Tests\Feature;

use App\Enums\BankRequestFileKind;
use App\Enums\BankRequestStatus;
use App\Enums\UserRole;
use App\Filament\Pages\Workspace;
use App\Filament\Resources\BankRequestResource;
use App\Filament\Resources\BankRequestResource\Pages\ListBankRequests;
use App\Filament\Resources\BankRequestResource\Pages\ViewBankRequest;
use App\Filament\Resources\CodigoRadicacionResource\Pages\ListCodigosRadicacion;
use App\Mail\Bancos\EstadoActualizado;
use App\Models\BankRequest;
use App\Models\BankRequestFile;
use App\Models\Dependencia;
use App\Models\User;
use App\Services\Bancos\RadicacionBanco;
use Database\Seeders\DependenciaSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BankRequestReviewTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-07 10:00:00', 'America/Bogota'));
        Filament::setCurrentPanel(Filament::getPanel('management'));
    }

    public function test_reviewer_home_opens_the_assigned_inbox_without_module_cards(): void
    {
        $dependencia = Dependencia::factory()->create();
        $revisor = $this->revisor($dependencia);
        $this->solicitud($dependencia, 'BP-2026-BANDEJA');

        $this->actingAs($revisor)->get('/gestion')
            ->assertRedirect(BankRequestResource::getUrl());

        $this->actingAs($revisor)->get('/gestion/solicitudes-banco')
            ->assertOk()
            ->assertSee($dependencia->nombre)
            ->assertSee('1 solicitud')
            ->assertDontSee('BP-2026-BANDEJA')
            ->assertDontSee('Módulos disponibles')
            ->assertDontSee('Abrir módulo')
            ->assertDontSee('Consultar actas');
    }

    public function test_reviewer_only_sees_requests_from_assigned_dependencies(): void
    {
        [$propia, $ajena] = $this->dependencias();
        $revisor = $this->revisor($propia);
        $visible = $this->solicitud($propia, 'BP-2026-PROPIA');
        $oculta = $this->solicitud($ajena, 'BP-2026-AJENA');

        $this->actingAs($revisor)->get('/gestion/solicitudes-banco')->assertOk()
            ->assertSee($propia->nombre)
            ->assertDontSee($ajena->nombre);
        $this->get('/gestion/solicitudes-banco?dependencia='.$propia->id)->assertOk()
            ->assertSee('BP-2026-PROPIA')
            ->assertDontSee('BP-2026-AJENA')
            ->assertSee('Volver a dependencias');
        $this->get('/gestion/solicitudes-banco?dependencia='.$ajena->id)->assertNotFound();
        $this->get('/gestion/solicitudes-banco?dependencia=sin-dependencia')->assertNotFound();
        $this->actingAs($revisor)->get('/gestion/solicitudes-banco/'.$visible->id)->assertOk();
        $this->actingAs($revisor)->get('/gestion/solicitudes-banco/'.$oculta->id)->assertNotFound();
    }

    public function test_investment_manager_sees_unassigned_requests_and_a_member_cannot_open_the_inbox(): void
    {
        $dependencia = Dependencia::factory()->create();
        $vacia = Dependencia::factory()->create();
        $this->solicitud($dependencia, 'BP-2026-ASIGNADA')->update(['status' => BankRequestStatus::EnFirma]);
        $huerfana = BankRequest::factory()->create([
            'numero_seguimiento' => 'BP-2026-HUERFANA',
            'dependencia_id' => null,
            'status' => BankRequestStatus::EnFirma,
        ]);
        $gerente = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $miembro = User::factory()->create(['role' => UserRole::Member]);

        $this->actingAs($gerente)->get('/gestion/solicitudes-banco')->assertOk()
            ->assertSee($dependencia->nombre)->assertSee($vacia->nombre)
            ->assertSee('0 solicitudes')->assertSee('Sin dependencia activa')
            ->assertSee('Enlaces de formulación')->assertSee('Enlaces de seguimiento');
        $this->get('/gestion/solicitudes-banco?dependencia='.$dependencia->id)->assertOk()
            ->assertSee('BP-2026-ASIGNADA')
            ->assertDontSee('BP-2026-HUERFANA');
        $this->get('/gestion/solicitudes-banco?dependencia=sin-dependencia')->assertOk()
            ->assertSee('BP-2026-HUERFANA');
        $this->actingAs($gerente)->get('/gestion/solicitudes-banco/'.$huerfana->id)->assertOk();
        $this->actingAs($miembro)->get('/gestion/solicitudes-banco')->assertForbidden();
    }

    public function test_dependency_table_switches_columns_and_requests_by_procedure_tab(): void
    {
        $dependencia = Dependencia::factory()->create();
        $gerente = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $certificados = collect(['process', 'cps_add', 'cps_new'])->mapWithKeys(
            fn (string $tipo): array => [$tipo => BankRequest::factory()->create([
                'dependencia_id' => $dependencia->id,
                'procedure_type' => 'bank_certificate',
                'status' => BankRequestStatus::EnFirma,
                'contract_type' => $tipo,
                'contract_reference' => '0012345678',
                'subject' => '25000000',
            ])],
        );
        $otro = BankRequest::factory()->create([
            'dependencia_id' => $dependencia->id,
            'procedure_type' => 'project_registration',
            'status' => BankRequestStatus::EnFirma,
            'subject' => '2026000000123',
        ]);

        $page = Livewire::actingAs($gerente)->withQueryParams(['dependencia' => (string) $dependencia->id])
            ->test(ListBankRequests::class)
            ->assertCanSeeTableRecords([...$certificados->values(), $otro]);

        foreach ($certificados as $tipo => $certificado) {
            $page->set('activeTab', $tipo)
                ->assertCanSeeTableRecords([$certificado])
                ->assertCanNotSeeTableRecords([...$certificados->except($tipo)->values(), $otro]);
            $response = $this->actingAs($gerente)->get('/gestion/solicitudes-banco?'.http_build_query(['dependencia' => $dependencia->id, 'tab' => $tipo]))
                ->assertOk()
                ->assertSeeInOrder(['Dependencia', 'Tipo de solicitud', 'Valor', 'Nombre', 'Estado', 'Radicado', 'Número de seguimiento'])
                ->assertSee('Abrir');
            if ($tipo === 'process') {
                $response->assertDontSee('0012345678');
            } else {
                $response->assertSee('Cédula')->assertSee('0012345678');
            }
        }

        foreach (['with_budget', 'without_budget'] as $modo) {
            $proyectos[$modo] = BankRequest::factory()->create([
                'dependencia_id' => $dependencia->id, 'status' => BankRequestStatus::EnFirma,
                'procedure_type' => 'project_registration', 'budget_mode' => $modo,
            ]);
        }
        foreach ($proyectos as $modo => $proyecto) {
            $page->set('activeTab', $modo)->assertCanSeeTableRecords([$proyecto])
                ->assertCanNotSeeTableRecords([$otro, ...array_values(array_diff_key($proyectos, [$modo => true]))])
                ->assertSee('BPIN');
        }

        $page->set('activeTab', 'otros')
            ->assertCanSeeTableRecords([$otro])
            ->assertCanNotSeeTableRecords($certificados->values())
            ->assertSee('BPIN')
            ->assertDontSee('0012345678');
    }

    public function test_public_cancellation_requires_the_matching_lookup_and_creates_a_pending_review(): void
    {
        $dependencia = Dependencia::factory()->create();
        $solicitud = $this->solicitud($dependencia, 'BP-2026-ANULAR');
        $revisor = $this->revisor($dependencia);
        $datos = ['numero_seguimiento' => $solicitud->numero_seguimiento, 'accion' => 'anulacion', 'motivo' => 'La solicitud se registró por duplicado.'];

        $this->get(route('banks.status.create'))->assertDontSee('Anulación de solicitud')->assertDontSee('Corrección de Banco');
        $this->post(route('banks.status.revision'), $datos)->assertNotFound();
        $this->post(route('banks.status'), ['lookup' => $solicitud->numero_seguimiento]);
        $this->get(route('banks.status.create'))->assertSee('Anulación de solicitud')->assertSee('Corrección de Banco')
            ->assertSee('data-open-bank-dialog="revision-anulacion"', false)
            ->assertSee('data-open-bank-dialog="revision-correccion"', false)
            ->assertSee('<dialog', false);
        $this->post(route('banks.status.revision'), [...$datos, 'motivo' => ''])->assertSessionHasErrorsIn('revision', 'motivo');
        $this->get(route('banks.status.create'))->assertSee('data-reopen-bank-dialog', false);
        $this->post(route('banks.status.revision'), $datos)->assertRedirectToRoute('banks.status.create');
        $this->assertSame(BankRequestStatus::AnulacionSolicitada, $solicitud->refresh()->status);
        $this->post(route('banks.status.revision'), $datos)->assertConflict();

        $this->actingAs($revisor)->get('/gestion/solicitudes-banco?dependencia=revision')
            ->assertOk()->assertSee($solicitud->numero_seguimiento);
        $this->get(BankRequestResource::getUrl('view', ['record' => $solicitud]))
            ->assertOk()->assertSee($datos['motivo']);
    }

    public function test_correction_round_trips_keep_only_the_current_document_visible_to_management(): void
    {
        Storage::fake('local');
        Mail::fake();
        $dependencia = Dependencia::factory()->create();
        $solicitud = $this->solicitud($dependencia, 'BP-2026-CORREGIR');
        $revisor = $this->revisor($dependencia);
        $gerente = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $detalle = BankRequestResource::getUrl('view', ['record' => $solicitud]);
        $campoPdf = fn (string $nombre): array => [
            'archivo' => UploadedFile::fake()->createWithContent($nombre, "%PDF-1.4\nDocumento de prueba\n%%EOF"),
        ];

        $this->post(route('banks.status'), ['lookup' => $solicitud->numero_seguimiento]);
        $this->post(route('banks.status.revision'), [
            'numero_seguimiento' => $solicitud->numero_seguimiento, 'accion' => 'correccion',
            'motivo' => 'El nombre de la persona debe corregirse.',
        ])->assertRedirectToRoute('banks.status.create');
        $this->assertSame(BankRequestStatus::CorreccionSolicitada, $solicitud->refresh()->status);

        Livewire::actingAs($revisor)->test(ViewBankRequest::class, ['record' => $solicitud->id])
            ->assertSee('El nombre de la persona debe corregirse.')
            ->callAction('iniciarCorreccion')->assertHasNoActionErrors()
            ->assertDontSee('Ir a Geryco')->assertDontSee('Ir a FirmaSegura')
            ->callAction('enviarAFirma', data: $campoPdf('primera-revision.pdf'))->assertHasNoActionErrors();
        $anterior = $solicitud->archivoActual(BankRequestFileKind::VistoBueno);
        $this->assertSame(BankRequestStatus::EnFirma, $solicitud->refresh()->status);

        Livewire::actingAs($gerente)->test(ViewBankRequest::class, ['record' => $solicitud->id])
            ->callAction('solicitarCorreccion', data: ['motivo' => 'Falta ajustar la descripción del trámite.'])
            ->assertHasNoActionErrors()
            ->assertRedirect(BankRequestResource::getUrl(parameters: ['dependencia' => 'firma']));
        $this->assertSame(BankRequestStatus::CorreccionSolicitada, $solicitud->refresh()->status);

        Livewire::actingAs($revisor)->test(ViewBankRequest::class, ['record' => $solicitud->id])
            ->assertSee('Falta ajustar la descripción del trámite.')
            ->callAction('iniciarCorreccion')->assertHasNoActionErrors()
            ->assertDontSee('Ir a Geryco')->assertDontSee('Ir a FirmaSegura')
            ->callAction('enviarAFirma', data: $campoPdf('segunda-revision.pdf'))->assertHasNoActionErrors();
        $this->assertSame(2, $solicitud->archivoActual(BankRequestFileKind::VistoBueno)->version);
        $this->actingAs($revisor)->get($detalle)->assertSee('primera-revision.pdf')->assertSee('segunda-revision.pdf');
        $this->actingAs($gerente)->get($detalle)->assertSee('segunda-revision.pdf')->assertDontSee('primera-revision.pdf');
        $this->get(route('banks.files.download', $anterior))->assertNotFound();
        Livewire::actingAs($gerente)->test(ViewBankRequest::class, ['record' => $solicitud->id])
            ->callAction('cargarFirmado', data: $campoPdf('firmado.pdf'))->assertHasNoActionErrors();
        $this->assertSame(BankRequestStatus::Radicado, $solicitud->refresh()->status);
        $this->post(route('banks.status'), ['lookup' => $solicitud->numero_seguimiento])->assertRedirectToRoute('banks.status.create');
        $this->get(route('banks.status.create'))->assertSee('Anulación de solicitud')->assertSee('Corrección de Banco')
            ->assertSee('Descargar certificado firmado');
    }

    #[TestWith(['anulacion', BankRequestStatus::AnulacionSolicitada])]
    #[TestWith(['correccion', BankRequestStatus::CorreccionSolicitada])]
    public function test_public_revision_of_filed_certificate_suspends_its_download(string $accion, BankRequestStatus $estado): void
    {
        Storage::fake('local');
        $dependencia = Dependencia::factory()->create();
        $revisor = $this->revisor($dependencia);
        $solicitud = BankRequest::factory()->create(['dependencia_id' => $dependencia->id, 'status' => BankRequestStatus::Radicado]);
        $solicitud->events()->create(['from_status' => BankRequestStatus::EnFirma, 'to_status' => BankRequestStatus::Radicado]);
        $archivo = $solicitud->files()->create([
            'kind' => BankRequestFileKind::Firmado,
            'version' => 1,
            'file_path' => 'bank-requests/certificado-anterior.pdf',
            'original_filename' => 'certificado-anterior.pdf',
            'file_mime_type' => 'application/pdf',
            'file_size' => 32,
        ]);
        Storage::disk('local')->put($archivo->file_path, "%PDF-1.4\nCertificado\n%%EOF");
        $consulta = route('banks.status.create');
        $descarga = route('banks.certificate.download', ['numero' => $solicitud->numero_seguimiento]);

        $this->post(route('banks.status'), ['lookup' => $solicitud->numero_seguimiento]);
        $this->get($consulta)->assertSee('Anulación de solicitud')->assertSee('Corrección de Banco')
            ->assertSee('Descargar certificado firmado');
        $this->get($descarga)->assertDownload('certificado-anterior.pdf');
        $this->post(route('banks.status.revision'), [
            'numero_seguimiento' => $solicitud->numero_seguimiento, 'accion' => $accion,
            'motivo' => 'Se encontró un error después de la radicación.',
        ])->assertRedirectToRoute('banks.status.create');
        $this->assertSame($estado, $solicitud->refresh()->status);
        $this->get($consulta)->assertSee('La descarga está suspendida')->assertDontSee('Descargar certificado firmado');
        $this->get($descarga)->assertNotFound();
        $this->actingAs($revisor)->get(route('banks.files.download', $archivo))->assertDownload('certificado-anterior.pdf');
    }

    public function test_certificate_is_available_only_after_management_signs_and_files_it(): void
    {
        Mail::fake();
        Storage::fake('local');
        $dependencia = Dependencia::factory()->create();
        $revisor = $this->revisor($dependencia);
        $gerente = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $solicitud = $this->solicitud($dependencia, 'BP-2026-FIRMA');
        foreach ([
            [BankRequestFileKind::Formato, 1, 'formato-original.pdf'],
            [BankRequestFileKind::Anexo, 1, 'anexo-original.pdf'],
            [BankRequestFileKind::Formato, 2, 'formato-corregido.pdf'],
        ] as [$kind, $version, $nombre]) {
            $solicitud->files()->create([
                'kind' => $kind,
                'version' => $version,
                'file_path' => 'bank-requests/'.$nombre,
                'original_filename' => $nombre,
                'file_mime_type' => 'application/pdf',
                'file_size' => 10,
            ]);
        }
        $download = route('banks.certificate.download', ['numero' => $solicitud->numero_seguimiento]);

        $this->get($download)->assertNotFound();
        $this->post(route('banks.status'), ['lookup' => $solicitud->numero_seguimiento]);
        $this->get($download)->assertNotFound();

        $listaDependencia = '/gestion/solicitudes-banco?dependencia='.$dependencia->id;
        $detalle = '/gestion/solicitudes-banco/'.$solicitud->id;
        $this->actingAs($gerente)->get($listaDependencia)->assertOk()->assertDontSee($solicitud->numero_seguimiento);
        $this->get($detalle)->assertNotFound();

        Livewire::actingAs($revisor)->test(ViewBankRequest::class, ['record' => $solicitud->id])
            ->assertDontSee('Ir a Geryco')->assertDontSee('Ir a FirmaSegura')
            ->callAction('aceptar')->assertHasNoActionErrors()
            ->assertSeeInOrder(['Dar visto bueno y enviar a firma', 'Ir a Geryco', 'Ir a FirmaSegura'])
            ->assertSee('href="https://firmasegura.meta.gov.co/" target="_blank" rel="noopener noreferrer"', false)
            ->assertSee('href="https://geryco.meta.gov.co/geryco/index.php" target="_blank" rel="noopener noreferrer"', false);

        $this->actingAs($gerente)->get($listaDependencia)->assertOk()->assertDontSee($solicitud->numero_seguimiento);
        $this->get($detalle)->assertNotFound();

        Livewire::actingAs($revisor)->test(ViewBankRequest::class, ['record' => $solicitud->id])
            ->assertSee('formato-original.pdf')
            ->assertSee('anexo-original.pdf')
            ->assertSee('Dar visto bueno y enviar a firma')
            ->callAction('enviarAFirma', data: [
                'archivo' => UploadedFile::fake()->createWithContent('visto-bueno.pdf', "%PDF-1.4\nDocumento revisado\n%%EOF"),
            ])->assertHasNoActionErrors();

        $this->assertSame(BankRequestStatus::EnFirma, $solicitud->refresh()->status);
        $this->get($detalle)->assertOk()->assertDontSee('Ir a Geryco')->assertDontSee('Ir a FirmaSegura');
        $borrador = $solicitud->archivoActual(BankRequestFileKind::VistoBueno);
        Storage::disk('local')->assertExists($borrador->file_path);
        $this->assertFalse(Gate::forUser($revisor)->allows('gestionarFirma', $solicitud));
        $this->get('/gestion/solicitudes-banco?dependencia=firma')->assertNotFound();
        $this->actingAs($gerente)->get('/gestion/solicitudes-banco?dependencia=firma')
            ->assertOk()->assertSee($solicitud->numero_seguimiento);
        $this->get($listaDependencia)->assertOk()->assertSee($solicitud->numero_seguimiento);

        $this->get($download)->assertNotFound();
        Livewire::actingAs($gerente)->test(ViewBankRequest::class, ['record' => $solicitud->id])
            ->assertDontSee('Ir a Geryco')
            ->assertSeeInOrder(['Cargar certificado firmado', 'Ir a FirmaSegura'])
            ->assertSee('href="https://firmasegura.meta.gov.co/" target="_blank" rel="noopener noreferrer"', false)
            ->assertSee('visto-bueno.pdf')
            ->assertSee('formato-corregido.pdf')
            ->assertSee('Sin anexo')
            ->assertDontSee('formato-original.pdf')
            ->assertDontSee('anexo-original.pdf')
            ->callAction('cargarFirmado', data: [
                'archivo' => UploadedFile::fake()->createWithContent('certificado-firmado.pdf', "%PDF-1.4\nCertificado firmado\n%%EOF"),
            ])->assertHasNoActionErrors()
            ->assertDontSee('Ir a FirmaSegura')
            ->assertDontSee("mountAction('radicar')", false);

        $this->assertSame(BankRequestStatus::Radicado, $solicitud->refresh()->status);
        $firmado = $solicitud->archivoActual(BankRequestFileKind::Firmado);
        $this->assertSame($revisor->id, $solicitud->events()->where('to_status', BankRequestStatus::EnFirma)->sole()->user_id);
        $this->assertSame($gerente->id, $solicitud->events()->where('to_status', BankRequestStatus::Radicado)->sole()->user_id);
        $this->assertCount(1, Mail::sent(EstadoActualizado::class, fn (EstadoActualizado $mail): bool => $mail->solicitud->status === BankRequestStatus::Radicado));

        $this->actingAs($revisor)->get(route('banks.files.download', $firmado))->assertDownload('certificado-firmado.pdf');
        auth()->logout();
        $this->flushSession();
        $this->get($download)->assertNotFound();
        $this->post(route('banks.status'), ['lookup' => $solicitud->numero_seguimiento]);
        $this->get(route('banks.status.create'))->assertSee('Descargar certificado firmado')->assertDontSee('visto-bueno.pdf');
        $this->get($download)->assertDownload('certificado-firmado.pdf');
    }

    public function test_management_can_send_a_previously_saved_signed_certificate_without_uploading_it_again(): void
    {
        Mail::fake();
        Storage::fake('local');
        $gerente = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $solicitud = BankRequest::factory()->create(['status' => BankRequestStatus::Firmado]);
        $archivo = $solicitud->files()->create([
            'kind' => BankRequestFileKind::Firmado,
            'version' => 1,
            'file_path' => 'bank-requests/firmado.pdf',
            'original_filename' => 'firmado.pdf',
            'file_mime_type' => 'application/pdf',
            'file_size' => 10,
        ]);
        Storage::disk('local')->put($archivo->file_path, "%PDF-1.4\n%%EOF");

        Livewire::actingAs($gerente)->test(ViewBankRequest::class, ['record' => $solicitud->id])
            ->assertSee('Enviar certificado guardado')
            ->callAction('cargarFirmado')->assertHasNoActionErrors();

        $this->assertSame(BankRequestStatus::Radicado, $solicitud->refresh()->status);
        $this->assertTrue($archivo->is($solicitud->files()->sole()));
        Mail::assertSent(EstadoActualizado::class, 1);
    }

    public function test_reviewer_can_return_a_request_and_the_secretariat_is_notified(): void
    {
        Mail::fake();
        $dependencia = Dependencia::factory()->create();
        $revisor = $this->revisor($dependencia);
        $solicitud = $this->solicitud($dependencia, 'BP-2026-DEVUELTA');

        Livewire::actingAs($revisor)
            ->test(ViewBankRequest::class, ['record' => $solicitud->getKey()])
            ->assertSee('Documento recibido')
            ->assertSee('Decisión')
            ->assertSee('Trazabilidad')
            ->callAction('devolver', data: [
                'observacion' => 'Falta la firma del secretario.',
            ]);

        $solicitud->refresh();
        $this->assertSame(BankRequestStatus::Devuelto, $solicitud->status);
        $this->assertSame('Falta la firma del secretario.', $solicitud->events()->latest('id')->first()?->observation);
        Mail::assertSent(EstadoActualizado::class, fn (EstadoActualizado $mail): bool => $mail->hasTo('funcionario@example.com')
            && $mail->observacion === 'Falta la firma del secretario.');
    }

    public function test_a_return_without_a_useful_observation_is_rejected(): void
    {
        $dependencia = Dependencia::factory()->create();
        $revisor = $this->revisor($dependencia);
        $solicitud = $this->solicitud($dependencia, 'BP-2026-CORTA');

        $this->expectException(ValidationException::class);
        try {
            app(RadicacionBanco::class)->cambiarEstado($solicitud, BankRequestStatus::Devuelto, $revisor, 'corta');
        } finally {
            $this->assertSame(BankRequestStatus::Recibido, $solicitud->refresh()->status);
        }
    }

    public function test_only_the_assigned_reviewer_can_download_the_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('bank-requests/privado.pdf', 'formato');
        [$propia, $ajena] = $this->dependencias();
        $revisor = $this->revisor($propia);
        $ajeno = $this->revisor($ajena);
        $solicitud = $this->solicitud($propia, 'BP-2026-ARCHIVO');
        $archivo = BankRequestFile::query()->create([
            'bank_request_id' => $solicitud->id,
            'version' => 1,
            'kind' => 'formato',
            'file_path' => 'bank-requests/privado.pdf',
            'original_filename' => 'banco.pdf',
            'file_mime_type' => 'application/pdf',
            'file_size' => 7,
        ]);

        $this->actingAs($revisor)->get(route('banks.files.download', $archivo))->assertOk();
        $this->actingAs($ajeno)->get(route('banks.files.download', $archivo))->assertNotFound();
    }

    public function test_a_guest_cannot_download_a_bank_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('bank-requests/privado.pdf', 'formato');
        $dependencia = Dependencia::factory()->create();
        $solicitud = $this->solicitud($dependencia, 'BP-2026-INVITADO');
        $archivo = BankRequestFile::query()->create([
            'bank_request_id' => $solicitud->id,
            'version' => 1,
            'kind' => 'formato',
            'file_path' => 'bank-requests/privado.pdf',
            'original_filename' => 'banco.pdf',
            'file_mime_type' => 'application/pdf',
            'file_size' => 7,
        ]);

        $this->get(route('banks.files.download', $archivo))
            ->assertRedirect(route('login'));
        $this->get(route('banks.files.download', ['archivo' => $archivo, 'inline' => 1]))
            ->assertRedirect(route('login'));
    }

    public function test_reviewer_previews_a_pdf_without_replacing_the_download(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('bank-requests/formato.pdf', "%PDF-1.4\n");
        $dependencia = Dependencia::factory()->create();
        $revisor = $this->revisor($dependencia);
        $solicitud = $this->solicitud($dependencia, 'BP-2026-VISTA');
        $archivo = BankRequestFile::query()->create([
            'bank_request_id' => $solicitud->id,
            'version' => 1,
            'kind' => 'formato',
            'file_path' => 'bank-requests/formato.pdf',
            'original_filename' => 'banco.pdf',
            'file_mime_type' => 'application/pdf',
            'file_size' => 9,
        ]);

        $vista = $this->actingAs($revisor)->get(route('banks.files.download', ['archivo' => $archivo, 'inline' => 1]));
        $vista->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', (string) $vista->headers->get('Content-Disposition'));
        $this->get(route('banks.files.download', $archivo))->assertDownload('banco.pdf');
        $this->get('/gestion/solicitudes-banco/'.$solicitud->id)
            ->assertOk()
            ->assertSee('Vista previa')
            ->assertSee('Descargar')
            ->assertSee('data-pdf-preview="'.route('banks.files.download', ['archivo' => $archivo, 'inline' => 1], false).'"', false);

        Storage::disk('local')->put('bank-requests/formato.pdf', '<html></html>');
        $this->get(route('banks.files.download', ['archivo' => $archivo, 'inline' => 1]))->assertStatus(415);

        $archivo->update([
            'original_filename' => 'banco.docx',
            'file_mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
        $this->get(route('banks.files.download', ['archivo' => $archivo, 'inline' => 1]))->assertStatus(415);
        $this->get('/gestion/solicitudes-banco/'.$solicitud->id)
            ->assertOk()
            ->assertDontSee('data-pdf-preview', false)
            ->assertSee('Descargar');
    }

    public function test_only_management_can_assign_filing_codes(): void
    {
        $dependencia = Dependencia::factory()->create(['nombre' => 'Secretaría de Hacienda']);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $revisor = $this->revisor($dependencia);

        $this->actingAs($admin)->get('/gestion/codigos-radicacion')->assertOk()
            ->assertSee('Secretaría de Hacienda');
        $this->actingAs($revisor)->get('/gestion/codigos-radicacion')->assertForbidden();

        app(RadicacionBanco::class)->guardarCodigo($dependencia, 'hda-2026');
        $this->assertSame('HDA-2026', $dependencia->refresh()->codigo_radicacion);

        $otra = Dependencia::factory()->create();
        $this->expectException(ValidationException::class);
        app(RadicacionBanco::class)->guardarCodigo($otra, 'HDA-2026');
    }

    public function test_assigned_reviewer_sees_the_private_cps_reference(): void
    {
        $dependencia = Dependencia::factory()->create();
        $revisor = $this->revisor($dependencia);
        $solicitud = $this->solicitud($dependencia, 'BP-2026-CPS');
        $solicitud->update([
            'procedure_type' => 'bank_certificate', 'contract_type' => 'cps',
            'contract_reference' => 'CPS-PRIVADO-2026',
        ]);
        $this->actingAs($revisor)->get('/gestion/solicitudes-banco/'.$solicitud->id)
            ->assertOk()->assertSee('CPS-PRIVADO-2026')->assertSee('Referencia');
    }

    #[TestWith(['admin', true])]
    #[TestWith(['investment_manager', true])]
    #[TestWith(['bank_reviewer', false])]
    #[TestWith(['member', false])]
    #[TestWith(['reviewer', false])]
    #[TestWith(['manager', false])]
    #[TestWith(['management_support', false])]
    #[TestWith(['siid_manager', false])]
    #[TestWith(['ods_reviewer', false])]
    #[TestWith(['ods_validator', false])]
    #[TestWith(['investment_reviewer', false])]
    #[TestWith(['goal_tracking', false])]
    #[TestWith(['information_reviewer', false])]
    #[TestWith(['webmaster', false])]
    public function test_only_technical_admin_and_investment_manager_are_authorized_to_delete_bank_requests(string $role, bool $allowed): void
    {
        $dependencia = Dependencia::factory()->create();
        $user = User::factory()->create(['role' => UserRole::from($role)]);
        $user->dependencias()->attach($dependencia);
        $solicitud = $this->solicitud($dependencia, 'BP-2026-PERMISOS');
        $solicitud->update(['status' => BankRequestStatus::EnFirma]);

        $this->assertSame($allowed, Gate::forUser($user)->allows('delete', $solicitud));
        $this->assertSame($allowed, Gate::forUser($user)->allows('deleteAny', BankRequest::class));
    }

    #[TestWith(['admin'])]
    #[TestWith(['investment_manager'])]
    public function test_inactive_privileged_users_cannot_delete_bank_requests(string $role): void
    {
        $user = User::factory()->create(['role' => UserRole::from($role), 'active' => false]);
        $solicitud = BankRequest::factory()->create();

        $this->assertFalse(Gate::forUser($user)->allows('delete', $solicitud));
        $this->assertFalse(Gate::forUser($user)->allows('deleteAny', BankRequest::class));
    }

    public function test_investment_manager_keeps_investment_access_and_bank_management(): void
    {
        $gerente = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $this->actingAs($gerente)->get('/gestion')->assertOk()->assertSee('Seguimiento a metas');
        $this->get('/gestion/solicitudes-banco')->assertOk()
            ->assertSee('Dependencias y códigos')->assertSee('Enlaces de seguimiento')
            ->assertSee('Estructura plan PDD')->assertSee('Seguimiento a metas');
        $this->get(Workspace::getUrl(['workspace' => 'pilares']))->assertOk();
        $this->get('/gestion/metas')->assertOk();
        $this->get('/gestion/codigos-radicacion')->assertOk();
        $this->get('/gestion/enlaces-banco')->assertOk();
        $this->get('/gestion/usuarios')->assertForbidden();
    }

    #[TestWith(['investment_manager'])]
    #[TestWith(['admin'])]
    public function test_manager_registers_a_code_for_an_existing_dependency_without_creating_another(string $role): void
    {
        $dependencia = Dependencia::factory()->create(['codigo_radicacion' => null]);
        $gerente = User::factory()->create(['role' => UserRole::from($role)]);
        Livewire::actingAs($gerente)->test(ListCodigosRadicacion::class)
            ->callAction('registrarCodigo', data: ['dependencia_id' => $dependencia->id, 'codigo_radicacion' => 'dep-2026'])
            ->assertHasNoActionErrors();
        $this->assertSame('DEP-2026', $dependencia->refresh()->codigo_radicacion);
        $this->assertDatabaseCount('dependencias', 1);
        $this->post(route('banks.identify'), ['codigo' => 'DEP-2026'])
            ->assertRedirectToRoute('banks.create')->assertSessionHas('bank_codigo', 'DEP-2026');
    }

    public function test_manager_can_replace_the_code_of_the_selected_dependency(): void
    {
        $dependencia = Dependencia::factory()->create(['codigo_radicacion' => 'ANTERIOR']);
        $gerente = User::factory()->create(['role' => UserRole::InvestmentManager]);
        Livewire::actingAs($gerente)->test(ListCodigosRadicacion::class)
            ->callAction('registrarCodigo', data: ['dependencia_id' => $dependencia->id, 'codigo_radicacion' => 'NUEVO-2026'])
            ->assertHasNoActionErrors();
        $this->assertSame('NUEVO-2026', $dependencia->refresh()->codigo_radicacion);
        $this->assertDatabaseCount('dependencias', 1);
    }

    #[TestWith([null, 'required'])]
    #[TestWith(['abc', 'min'])]
    #[TestWith(['CODIGO CON ESPACIOS', 'regex'])]
    public function test_register_code_validates_the_code_before_saving(?string $code, string $rule): void
    {
        $dependencia = Dependencia::factory()->create(['codigo_radicacion' => null]);
        $gerente = User::factory()->create(['role' => UserRole::InvestmentManager]);
        Livewire::actingAs($gerente)->test(ListCodigosRadicacion::class)
            ->callAction('registrarCodigo', data: ['dependencia_id' => $dependencia->id, 'codigo_radicacion' => $code])
            ->assertHasActionErrors(['codigo_radicacion' => $rule]);
        $this->assertNull($dependencia->refresh()->codigo_radicacion);
    }

    public function test_register_code_does_not_accept_inactive_dependencies(): void
    {
        $dependencia = Dependencia::factory()->create(['activo' => false, 'codigo_radicacion' => null]);
        $gerente = User::factory()->create(['role' => UserRole::InvestmentManager]);
        Livewire::actingAs($gerente)->test(ListCodigosRadicacion::class)
            ->callAction('registrarCodigo', data: ['dependencia_id' => $dependencia->id, 'codigo_radicacion' => 'PRUEBA-2026'])
            ->assertHasActionErrors(['dependencia_id']);
        $this->assertNull($dependencia->refresh()->codigo_radicacion);
    }

    public function test_institutional_dependencies_are_available_to_register_codes_without_losing_existing_codes(): void
    {
        $this->seed(DependenciaSeeder::class);
        $educacion = Dependencia::where('codigo', 'SEC. EDUCACION')->firstOrFail();
        $educacion->update(['codigo_radicacion' => 'EDU-CONSERVAR']);
        $this->seed(DependenciaSeeder::class);
        $this->assertDatabaseCount('dependencias', 27);
        $this->assertSame('EDU-CONSERVAR', $educacion->refresh()->codigo_radicacion);
        $gerente = User::factory()->create(['role' => UserRole::InvestmentManager]);
        Livewire::actingAs($gerente)->test(ListCodigosRadicacion::class)
            ->mountAction('registrarCodigo')
            ->assertSchemaComponentExists('dependencia_id', checkComponentUsing: function (Select $component): bool {
                $options = $component->getOptions();

                return count($options) === 27
                    && in_array('SECRETARIA DE EDUCACION', $options, true)
                    && in_array('DEPARTAMENTO ADMINISTRATIVO DE PLANEACION DEPARTAMENTAL', $options, true)
                    && in_array('SECRETARIA DE SALUD', $options, true);
            });
    }

    #[TestWith(['investment_manager'])]
    #[TestWith(['admin'])]
    public function test_manager_creates_edits_and_removes_dependencies_without_deleting_requests(string $role): void
    {
        $manager = User::factory()->create(['role' => UserRole::from($role)]);
        $page = Livewire::actingAs($manager)->test(ListCodigosRadicacion::class)
            ->callAction('create', data: [
                'codigo' => 'DEP-NUEVA', 'nombre' => 'Dependencia nueva', 'sigla' => 'DN', 'tipo' => 'central', 'activo' => true,
            ])->assertHasNoActionErrors();
        $dependencia = Dependencia::where('codigo', 'DEP-NUEVA')->sole();
        $solicitud = $this->solicitud($dependencia, 'BP-2026-HISTORICO');
        $solicitud->update(['status' => BankRequestStatus::Radicado]);
        $page->callAction(TestAction::make('edit')->table($dependencia), data: [
            'codigo' => 'DEP-NUEVA', 'nombre' => 'Dependencia editada', 'sigla' => 'DE', 'tipo' => 'central', 'activo' => true,
        ])->assertHasNoActionErrors();
        $this->assertSame('Dependencia editada', $dependencia->refresh()->nombre);
        $page->callAction(TestAction::make('delete')->table($dependencia))->assertHasNoActionErrors();
        $this->assertSoftDeleted($dependencia);
        $this->assertModelExists($solicitud);
        $this->assertSame('Dependencia editada', $solicitud->fresh()->dependencia->nombre);
        $this->get('/gestion/solicitudes-banco/'.$solicitud->id)->assertOk()->assertSee('Dependencia editada');
    }

    public function test_dependency_creation_rejects_duplicate_institutional_codes(): void
    {
        Dependencia::factory()->create(['codigo' => 'DEP-EXISTE']);
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        Livewire::actingAs($manager)->test(ListCodigosRadicacion::class)
            ->callAction('create', data: [
                'codigo' => 'DEP-EXISTE', 'nombre' => 'Otra dependencia', 'tipo' => 'central', 'activo' => true,
            ])->assertHasActionErrors(['codigo' => 'unique']);
        $this->assertDatabaseCount('dependencias', 1);
    }

    public function test_seed_does_not_recreate_a_dependency_removed_by_management(): void
    {
        $this->seed(DependenciaSeeder::class);
        $dependencia = Dependencia::where('codigo', 'DAPD')->sole();
        $dependencia->delete();
        $this->seed(DependenciaSeeder::class);
        $this->assertSoftDeleted($dependencia);
        $this->assertDatabaseCount('dependencias', 27);
    }

    #[TestWith(['admin'])]
    #[TestWith(['investment_manager'])]
    #[TestWith(['bank_reviewer'])]
    public function test_refresh_loads_new_requests_and_keeps_dependency_access_scope(string $role): void
    {
        [$propia, $ajena] = $this->dependencias();
        $user = User::factory()->create(['role' => UserRole::from($role)]);
        $user->dependencias()->attach($propia);
        $anterior = $this->solicitud($propia, 'BP-2026-ANTERIOR');
        $anterior->update(['status' => BankRequestStatus::EnFirma]);
        $page = Livewire::actingAs($user)->withQueryParams(['dependencia' => (string) $propia->id])
            ->test(ListBankRequests::class)->assertCanSeeTableRecords([$anterior]);
        $nueva = $this->solicitud($propia, 'BP-2026-NUEVA');
        $nueva->update(['status' => BankRequestStatus::EnFirma]);
        $otra = $this->solicitud($ajena, 'BP-2026-OTRA');
        $page->callAction('actualizar')->assertHasNoActionErrors()->assertCanSeeTableRecords([$nueva]);
        $page->assertCanNotSeeTableRecords([$otra]);
    }

    #[TestWith([null])]
    #[TestWith(['/gestion/codigos-radicacion'])]
    #[TestWith(['/gestion/enlaces-banco'])]
    public function test_bank_tables_include_the_scoped_pagination_loading_overlay(?string $url): void
    {
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $dependencia = Dependencia::factory()->create();
        $this->actingAs($manager)->get($url ?? '/gestion/solicitudes-banco?dependencia='.$dependencia->id)->assertOk()
            ->assertSee('data-bank-table-loading', false)
            ->assertSee('data-bank-screen-loading', false)
            ->assertSee('wire:loading.delay.flex', false)
            ->assertSee('Cargando contenido…');
        $this->get('/gestion')->assertOk()->assertDontSee('data-bank-table-loading', false);
    }

    #[TestWith(['investment_manager'])]
    #[TestWith(['admin'])]
    public function test_management_only_sees_requests_after_the_liaison_approval(string $role): void
    {
        $dependency = Dependencia::factory()->create();
        $user = User::factory()->create(['role' => UserRole::from($role)]);
        $requests = collect(BankRequestStatus::cases())->map(fn (BankRequestStatus $status): BankRequest => BankRequest::factory()->create([
            'dependencia_id' => $dependency->id, 'status' => $status,
        ]));
        $visible = $requests->filter(fn (BankRequest $request): bool => in_array($request->status, [BankRequestStatus::EnFirma, BankRequestStatus::Firmado, BankRequestStatus::Radicado], true));
        $hidden = $requests->diff($visible);

        $this->actingAs($user)->get('/gestion/solicitudes-banco')->assertOk()->assertSee('3 solicitudes');
        Livewire::actingAs($user)->test(ListBankRequests::class, ['dependenciaSeleccionada' => (string) $dependency->id])
            ->assertCanSeeTableRecords($visible)->assertCanNotSeeTableRecords($hidden);
        foreach ($requests as $request) {
            $allowed = $visible->contains('id', $request->id);
            $this->assertSame($allowed, Gate::forUser($user)->allows('view', $request));
            $this->assertSame($allowed, Gate::forUser($user)->allows('delete', $request));
            $response = $this->get('/gestion/solicitudes-banco/'.$request->id);
            if ($allowed) {
                $response->assertOk();
            } else {
                $response->assertNotFound();
            }
        }
        $this->get('/gestion/solicitudes-banco?search='.urlencode($hidden->first()->numero_seguimiento))
            ->assertOk()->assertSee('No se encontraron solicitudes con ese criterio.');
    }

    #[TestWith(['investment_manager'])]
    #[TestWith(['admin'])]
    public function test_management_cannot_download_request_files_before_the_liaison_approval(string $role): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => UserRole::from($role)]);
        $dependency = Dependencia::factory()->create();
        $request = BankRequest::factory()->create(['dependencia_id' => $dependency->id]);
        $file = $request->files()->create([
            'kind' => BankRequestFileKind::Formato, 'version' => 1,
            'file_path' => 'bank-requests/formato-privado.pdf',
            'original_filename' => 'formato-privado.pdf',
            'file_mime_type' => 'application/pdf', 'file_size' => 20,
        ]);
        Storage::disk('local')->put($file->file_path, "%PDF-1.4\nDocumento\n%%EOF");
        $url = route('banks.files.download', $file);
        $this->actingAs($user)->get($url)->assertNotFound();
        $request->update(['status' => BankRequestStatus::Aceptado]);
        $this->get($url)->assertNotFound();
        $request->update(['status' => BankRequestStatus::EnFirma]);
        $this->get($url)->assertDownload('formato-privado.pdf');
    }

    private function revisor(Dependencia $dependencia): User
    {
        $revisor = User::factory()->create(['role' => UserRole::BankReviewer]);
        $revisor->dependencias()->attach($dependencia);

        return $revisor;
    }

    private function solicitud(Dependencia $dependencia, string $numero): BankRequest
    {
        return BankRequest::factory()->create([
            'dependencia_id' => $dependencia->id,
            'numero_seguimiento' => $numero,
            'secretariat' => $dependencia->nombre,
            'email' => 'funcionario@example.com',
        ]);
    }

    /**
     * @return array{0: Dependencia, 1: Dependencia}
     */
    private function dependencias(): array
    {
        return [
            Dependencia::factory()->create(['nombre' => 'Secretaría de Educación']),
            Dependencia::factory()->create(['nombre' => 'Secretaría de Salud']),
        ];
    }
}
