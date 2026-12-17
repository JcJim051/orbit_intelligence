<?php

namespace Tests\Feature;

use App\Enums\BankRequestFileKind;
use App\Enums\BankRequestStatus;
use App\Enums\UserRole;
use App\Mail\Bancos\EstadoActualizado;
use App\Mail\Bancos\ResumenPorCorreo;
use App\Mail\Bancos\SolicitudRecibida;
use App\Models\BankRequest;
use App\Models\Dependencia;
use App\Models\User;
use App\Services\Bancos\RadicacionBanco;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BankRequestTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-07 10:00:00', 'America/Bogota'));
    }

    public function test_request_page_starts_by_asking_for_the_dependency_code(): void
    {
        $this->get(route('banks.create'))->assertOk()
            ->assertSee('Solicitar banco')
            ->assertSee('Código de la dependencia')
            ->assertSee('name="codigo"', false)
            ->assertDontSee('name="bank_file"', false)->assertDontSee('name="secretariat"', false)->assertDontSee('name="procedure_type"', false)
            ->assertDontSee('name="lookup"', false);
    }

    public function test_a_valid_code_reveals_the_dependency_and_the_form(): void
    {
        $this->dependencia();

        $this->post(route('banks.identify'), ['codigo' => 'edu-2026'])
            ->assertRedirectToRoute('banks.create')
            ->assertSessionHas('bank_codigo', 'EDU-2026');

        $this->get(route('banks.create'))->assertOk()
            ->assertSee('Secretaría de Educación')
            ->assertDontSee('name="secretariat"', false)->assertSee('Tipo de trámite')->assertSee('Asunto')->assertSee('Nombre del enlace')->assertSee('Correo del enlace')
            ->assertSee('Solicitud de certificado del Banco de Programas y Proyectos')
            ->assertSee('name="bank_file"', false)
            ->assertSee('name="annex_file"', false)
            ->assertSee('Actualización y ajuste de proyectos en el Banco de Programas y Proyectos')
            ->assertSee('Con trámite presupuestal')->assertSee('Sin trámite presupuestal')
            ->assertSee('name="documents[cronograma]"', false)
            ->assertSeeInOrder(['Anulación - Liberación', 'Adiciones'])
            ->assertDontSee('Anulaciones')
            ->assertDontSee('Liberaciones');
    }

    public function test_change_dependency_action_returns_to_the_code_entry_without_the_request_fields(): void
    {
        $this->dependencia();
        $this->withSession(['bank_codigo' => 'EDU-2026'])
            ->get(route('banks.create'))->assertOk()
            ->assertSee('Dependencia identificada')->assertSee('Cambiar código')
            ->assertSee(route('banks.create', ['cambiar' => 1]), false)
            ->assertSee('name="bank_file"', false);

        $this->get(route('banks.create', ['cambiar' => 1]))->assertOk()
            ->assertSessionMissing('bank_codigo')
            ->assertSee('Código de la dependencia')
            ->assertDontSee('name="bank_file"', false)
            ->assertDontSee('Dependencia identificada');
    }

    public function test_status_has_a_separate_public_page(): void
    {
        $this->get(route('banks.status.create'))->assertOk()
            ->assertSee('Por radicado')->assertSee('Por dependencia')->assertDontSee('Por correo')->assertDontSee('bank-lookup-icon')
            ->assertDontSee('Volver a solicitar banco');
    }

    /** @return array<string, UploadedFile> */
    private function documentosProyecto(string $prefijo = '', bool $concepto = false): array
    {
        $archivos = [];
        $tipos = $concepto ? ['recursos', 'justificacion_sector', 'carta_movimiento', 'certificado_banco'] : ['justificacion', 'carta', 'soporte', 'certificado_plan', 'plan_inversion', 'presupuesto', 'cronograma'];
        foreach ($tipos as $tipo) {
            $archivos[$tipo] = UploadedFile::fake()->create($prefijo.$tipo.'.pdf', 10240, 'application/pdf');
        }

        return $archivos;
    }

    #[TestWith(['with_budget', 'Con trámite presupuestal'])]
    #[TestWith(['without_budget', 'Sin trámite presupuestal'])]
    #[TestWith([null, 'Certificados para trámites presupuestales'])]
    #[TestWith([null, 'Conceptos técnicos', true])]
    public function test_project_documents_are_versioned_and_visible_to_reviewer_and_manager(?string $modo, string $label, bool $concepto = false): void
    {
        Mail::fake();
        Storage::fake('local');
        $dependencia = $this->dependencia();
        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => $concepto ? 'technical_opinion' : ($modo === null ? 'budget_certificate' : 'project_registration'),
            ...($modo === null ? [] : ['budget_mode' => $modo]),
            'subject' => '0012345', 'official_name' => 'Prueba', 'email' => 'prueba@example.com',
            'documents' => $this->documentosProyecto(concepto: $concepto),
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('banks.create');
        $record = BankRequest::sole();
        $this->assertSame($modo, $record->budget_mode);
        $this->assertCount($concepto ? 4 : 7, $record->files);
        Storage::disk('local')->assertExists($record->files->pluck('file_path')->all());
        Mail::assertSent(SolicitudRecibida::class);
        $revisor = User::factory()->create(['role' => UserRole::BankReviewer]);
        $revisor->dependencias()->attach($dependencia);
        $service = app(RadicacionBanco::class);
        $service->cambiarEstado($record, BankRequestStatus::Devuelto, $revisor, 'Corregir los soportes.');
        $this->post(route('banks.status'), ['lookup' => $record->numero_seguimiento]);
        $this->get(route('banks.status.create'))->assertOk()->assertSee($label)->assertSee($concepto ? 'certificado_banco.pdf' : 'cronograma.pdf')->assertDontSee('name="bank_file"', false);
        $this->post(route('banks.correct'), ['numero_seguimiento' => $record->numero_seguimiento])
            ->assertSessionHasErrors([$concepto ? 'documents.recursos' : 'documents.carta']);
        $this->post(route('banks.correct'), [
            'numero_seguimiento' => $record->numero_seguimiento, 'documents' => $this->documentosProyecto('nuevo-', $concepto),
        ])->assertSessionHasNoErrors();
        $this->assertCount($concepto ? 8 : 14, $record->refresh()->files);
        $this->assertSame(BankRequestStatus::Recibido, $record->status);
        $this->actingAs($revisor)->get('/gestion/solicitudes-banco/'.$record->id)->assertOk()->assertSee($label)->assertSee($concepto ? 'nuevo-certificado_banco.pdf' : 'nuevo-cronograma.pdf');
        $service->cambiarEstado($record, BankRequestStatus::Aceptado, $revisor, null);
        $service->enviarAFirma($record->refresh(), $revisor, UploadedFile::fake()->create('visto.pdf', 20, 'application/pdf'));
        $gerente = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $response = $this->actingAs($gerente)->get('/gestion/solicitudes-banco/'.$record->id)->assertOk()->assertSee('visto.pdf');
        foreach ($record->refresh()->files->where('version', 2) as $archivo) {
            $response->assertSee($archivo->original_filename);
        }
    }

    public function test_projects_require_a_budget_mode_and_seven_pdf_documents(): void
    {
        $this->dependencia();
        $payload = ['codigo' => 'EDU-2026', 'procedure_type' => 'project_registration', 'subject' => '123',
            'official_name' => 'Prueba', 'email' => 'prueba@example.com'];
        $this->post(route('banks.store'), $payload)->assertSessionHasErrors(['budget_mode', 'documents.justificacion', 'documents.carta',
            'documents.soporte', 'documents.certificado_plan', 'documents.plan_inversion', 'documents.presupuesto', 'documents.cronograma']);
        $this->post(route('banks.store'), $payload + ['budget_mode' => 'otro', 'documents' => [
            'carta' => UploadedFile::fake()->create('carta.doc', 20, 'application/msword'),
            'soporte' => UploadedFile::fake()->create('soporte.pdf', 10241, 'application/pdf'),
        ]])->assertSessionHasErrors(['budget_mode', 'documents.carta', 'documents.soporte']);
        $this->assertDatabaseCount('bank_requests', 0);
    }

    public function test_budget_certificate_requires_seven_documents_without_a_budget_mode(): void
    {
        $this->dependencia();
        $this->post(route('banks.identify'), ['codigo' => 'EDU-2026']);
        $this->from(route('banks.create'))->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'budget_certificate',
        ])->assertSessionHasErrors(['documents.justificacion', 'documents.carta', 'documents.soporte',
            'documents.certificado_plan', 'documents.plan_inversion', 'documents.presupuesto', 'documents.cronograma'])
            ->assertSessionDoesntHaveErrors(['budget_mode', 'bank_file']);
        $response = $this->get(route('banks.create'))->assertOk();
        $form = new \DOMDocument;
        $form->loadHTML($response->getContent(), LIBXML_NOERROR);
        $xpath = new \DOMXPath($form);
        $this->assertCount(7, $xpath->query('//*[@data-project-document and not(@hidden)]//input[@required and not(@disabled)]'));
        $this->assertCount(0, $xpath->query('//*[@id="budget-modes" or @data-standard-document]//input[not(@disabled)]'));
    }

    public function test_technical_opinion_requires_four_named_pdf_documents(): void
    {
        $this->dependencia();
        $this->post(route('banks.identify'), ['codigo' => 'EDU-2026']);
        $this->from(route('banks.create'))->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'technical_opinion',
        ])->assertSessionHasErrors(['documents.recursos', 'documents.justificacion_sector', 'documents.carta_movimiento', 'documents.certificado_banco'])
            ->assertSessionDoesntHaveErrors(['bank_file', 'annex_file', 'budget_mode', 'documents.justificacion_mov']);
        $response = $this->get(route('banks.create'))->assertOk();
        $form = new \DOMDocument;
        $form->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR);
        $xpath = new \DOMXPath($form);
        $this->assertCount(4, $xpath->query('//input[@type="file" and @required and not(@disabled) and @accept=".pdf,application/pdf"]'));
        $this->assertCount(0, $xpath->query('//*[@data-standard-document or @id="budget-modes"]//input[not(@disabled)]'));
        $labels = $xpath->query('//*[@data-project-document and not(@hidden)]/label/text()[1]');
        $this->assertSame([
            'Certificado de existencia de recursos',
            'Justificación técnica expedida por la secretaría sectorial responsable de la ordenación del gasto',
            'Carta de presentación del movimiento presupuestal que contenga el árbol presupuestal',
            'Certificado del Banco de Programas y Proyectos de Inversión para trámites presupuestales de los proyectos mencionados en el árbol presupuestal',
        ], array_map(fn (\DOMNode $node): string => trim($node->textContent), iterator_to_array($labels)));
        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'technical_opinion',
            'documents' => [
                'recursos' => UploadedFile::fake()->create('recursos.doc', 20, 'application/msword'),
                'certificado_banco' => UploadedFile::fake()->create('banco.pdf', 10241, 'application/pdf'),
            ],
        ])->assertSessionHasErrors(['documents.recursos' => 'Certificado de existencia de recursos: adjunte un PDF.', 'documents.certificado_banco' => 'El archivo no puede superar los 10 MB.']);
    }

    #[TestWith(['bank_certificate'])]
    #[TestWith(['cancellation_release'])]
    #[TestWith(['cancellation'])]
    #[TestWith(['release'])]
    #[TestWith(['addition'])]
    public function test_guest_can_submit_a_request_with_a_private_file_and_receives_the_tracking_number_by_email(string $procedureType): void
    {
        Mail::fake();
        Storage::fake('local');
        $this->dependencia();
        $subject = '00123456789';

        $response = $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026',
            'procedure_type' => $procedureType,
            'contract_type' => $procedureType === 'bank_certificate' ? 'process' : null,
            'contract_reference' => $procedureType === 'bank_certificate' ? '00123456' : null,
            'subject' => $subject,
            'official_name' => 'Funcionario de prueba',
            'email' => 'Funcionario@example.com',
            'bank_file' => UploadedFile::fake()->createWithContent('banco.pdf', "%PDF-1.4\nBanco de prueba\n%%EOF"),
            'annex_file' => UploadedFile::fake()->create('anexo.pdf', 20, 'application/pdf'),
        ]);

        $response->assertRedirectToRoute('banks.create')->assertSessionHas('bank_request_reference');
        $record = BankRequest::sole();
        $this->assertMatchesRegularExpression('/^BP-\d{4}-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{6}$/', $record->numero_seguimiento);
        $this->assertSame(session('bank_request_reference'), $record->numero_seguimiento);
        $this->assertSame('Secretaría de Educación', $record->secretariat);
        $this->assertSame('Funcionario de prueba', $record->official_name);
        $this->assertSame($subject, $record->subject);
        $this->assertSame($procedureType, $record->procedure_type);
        $this->post(route('banks.status'), ['lookup' => $record->numero_seguimiento]);
        $this->get(route('banks.status.create'))->assertSee(config('bank_requests.procedure_types')[$procedureType]);
        $this->assertSame('funcionario@example.com', $record->email);
        $this->assertSame(BankRequestStatus::Recibido, $record->status);
        $this->assertSame('banco.pdf', $record->original_filename);
        Storage::disk('local')->assertExists($record->file_path);
        $this->assertSame(1, $record->files()->where('kind', BankRequestFileKind::Anexo)->count());
        $this->get('/storage/'.$record->file_path)->assertForbidden();
        Mail::assertSent(SolicitudRecibida::class, fn (SolicitudRecibida $mail): bool => $mail->hasTo('funcionario@example.com'));

        $mail = new SolicitudRecibida($record);
        $mail->assertSeeInHtml($record->numero_seguimiento);
        $mail->assertSeeInHtml(route('banks.status.create'));
    }

    #[TestWith(['xls', 'application/vnd.ms-excel'])]
    #[TestWith(['xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])]
    #[TestWith(['ppt', 'application/vnd.ms-powerpoint'])]
    #[TestWith(['pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'])]
    public function test_excel_and_powerpoint_files_are_rejected(string $extension, string $mime): void
    {
        Storage::fake('local');
        $this->dependencia();
        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'addition', 'subject' => '1234567890', 'official_name' => 'Prueba', 'email' => 'prueba@example.com',
            'bank_file' => UploadedFile::fake()->create('banco.'.$extension, 10, $mime),
        ])->assertSessionHasErrors(['bank_file' => 'El archivo debe ser PDF o Word.']);
        $this->assertDatabaseCount('bank_requests', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    #[TestWith(['doc', 'application/msword'])]
    #[TestWith(['docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])]
    public function test_word_files_are_accepted(string $extension, string $mime): void
    {
        Storage::fake('local');
        $this->dependencia('Secretaría de Salud', 'SALUD-26');
        $this->post(route('banks.store'), [
            'codigo' => 'SALUD-26', 'procedure_type' => 'addition', 'subject' => '1234567890', 'official_name' => 'Prueba', 'email' => 'prueba@example.com',
            'bank_file' => UploadedFile::fake()->create('banco.'.$extension, 10, $mime),
        ])->assertRedirectToRoute('banks.create')->assertSessionHas('bank_request_reference');
        $record = BankRequest::sole();
        $this->assertSame('banco.'.$extension, $record->original_filename);
        Storage::disk('local')->assertExists($record->file_path);
    }

    public function test_certificate_value_cannot_exceed_two_hundred_characters(): void
    {
        $this->dependencia();
        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'bank_certificate', 'contract_type' => 'process', 'contract_reference' => '123456', 'subject' => str_repeat('1', 201),
            'official_name' => 'Prueba', 'email' => 'prueba@example.com',
            'bank_file' => UploadedFile::fake()->create('banco.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors(['subject' => 'El valor no puede superar los 200 caracteres.']);
        $this->assertDatabaseCount('bank_requests', 0);
    }

    #[TestWith(['project_registration'])]
    #[TestWith(['technical_opinion'])]
    #[TestWith(['budget_certificate'])]
    #[TestWith(['cancellation_release'])]
    #[TestWith(['addition'])]
    public function test_procedures_requiring_a_bpin_reject_letters(string $procedureType): void
    {
        $this->dependencia();

        $this->from(route('banks.create'))->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => $procedureType,
            'subject' => '123ABC', 'official_name' => 'Prueba', 'email' => 'prueba@example.com',
            'bank_file' => UploadedFile::fake()->create('banco.pdf', 20, 'application/pdf'),
        ])->assertRedirectToRoute('banks.create')
            ->assertSessionHasErrors(['subject' => 'El BPIN debe contener únicamente dígitos.']);

        $this->get(route('banks.create'))->assertOk()
            ->assertSee('value="'.$procedureType.'" data-requires-bpin', false)
            ->assertSee('id="subject-label">BPIN</span>', false)
            ->assertSee('inputmode="numeric" pattern="[0-9]+"', false);
        $this->assertDatabaseCount('bank_requests', 0);
    }

    public function test_required_fields_are_validated_without_creating_a_request(): void
    {
        $this->from(route('banks.create'))->post(route('banks.store'), [])
            ->assertRedirectToRoute('banks.create')
            ->assertSessionHasErrors(['codigo', 'procedure_type', 'subject', 'official_name', 'email', 'bank_file']);
        $this->assertDatabaseCount('bank_requests', 0);
    }

    public function test_disguised_file_and_invalid_email_are_rejected(): void
    {
        Storage::fake('local');
        $this->dependencia();
        $temporaryFile = tempnam(sys_get_temp_dir(), 'bank-test-');
        file_put_contents($temporaryFile, '<?php echo 1;');
        $file = new UploadedFile($temporaryFile, 'banco.pdf', null, null, true);
        try {
            $this->post(route('banks.store'), [
                'codigo' => 'EDU-2026', 'procedure_type' => 'addition', 'subject' => '1234567890', 'official_name' => 'Prueba', 'email' => 'invalido',
                'bank_file' => $file,
            ])->assertSessionHasErrors(['bank_file', 'email']);
        } finally {
            unlink($temporaryFile);
        }
        $this->assertDatabaseCount('bank_requests', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_files_larger_than_ten_megabytes_are_rejected(): void
    {
        $this->dependencia();
        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'addition', 'subject' => '1234567890', 'official_name' => 'Prueba', 'email' => 'prueba@example.com',
            'bank_file' => UploadedFile::fake()->create('banco.pdf', 10241, 'application/pdf'),
        ])->assertSessionHasErrors(['bank_file' => 'El archivo no puede superar los 10 MB.']);
        $this->assertDatabaseCount('bank_requests', 0);
    }

    public function test_unknown_or_inactive_dependency_code_is_rejected(): void
    {
        $this->dependencia()->update(['activo' => false]);

        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'addition', 'subject' => '1234567890', 'official_name' => 'Prueba', 'email' => 'prueba@example.com',
            'bank_file' => UploadedFile::fake()->create('banco.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors(['codigo' => 'No encontramos una dependencia activa con ese código. Verifique e intente de nuevo.']);

        $this->post(route('banks.identify'), ['codigo' => 'NO-EXISTE'])
            ->assertSessionHasErrors(['codigo' => 'No encontramos una dependencia activa con ese código. Verifique e intente de nuevo.']);
        $this->assertDatabaseCount('bank_requests', 0);
    }

    public function test_status_rejects_an_invalid_lookup(): void
    {
        $this->post(route('banks.status'), ['lookup' => 'incorrecto'])
            ->assertSessionHasErrors(['lookup'], null, 'lookup')
            ->assertSessionMissing('bank_consulta_numero');
    }

    public function test_status_requires_a_lookup(): void
    {
        $this->post(route('banks.status'), [])
            ->assertSessionHasErrors(['lookup'], null, 'lookup')
            ->assertSessionMissing('bank_consulta_numero');
    }

    public function test_status_by_tracking_number_shows_only_that_request(): void
    {
        $solicitud = BankRequest::factory()->create([
            'numero_seguimiento' => 'BP-2026-AB23CD',
            'secretariat' => 'Educación',
            'procedure_type' => 'project_registration',
            'subject' => 'Solicitud de banco',
            'original_filename' => 'banco.pdf',
            'file_path' => 'bank-requests/privado.pdf',
        ]);
        $solicitud->events()->create(['to_status' => BankRequestStatus::Recibido]);

        $this->post(route('banks.status'), ['lookup' => 'bp-2026-ab23cd'])
            ->assertRedirectToRoute('banks.status.create');
        $this->get(route('banks.status.create'))->assertOk()
            ->assertSee('BP-2026-AB23CD')->assertSee('banco.pdf')->assertSee('Educación')->assertSee('Seguimiento')
            ->assertSee('Recibido')
            ->assertDontSee('bank-requests/privado.pdf');
    }

    public function test_email_lookup_sends_the_status_and_does_not_list_documents(): void
    {
        Mail::fake();
        BankRequest::factory()->create([
            'numero_seguimiento' => 'BP-2026-PRIMERO',
            'email' => 'prueba@example.com',
            'procedure_type' => 'project_registration',
            'subject' => 'Banco visible',
        ]);
        BankRequest::factory()->create([
            'numero_seguimiento' => 'BP-2026-SEGUNDO',
            'email' => 'prueba@example.com',
            'procedure_type' => 'project_registration',
            'subject' => 'Banco también',
        ]);
        BankRequest::factory()->create([
            'numero_seguimiento' => 'BP-2026-OTRO',
            'email' => 'otro@example.com',
            'procedure_type' => 'project_registration',
            'subject' => 'Banco ajeno',
        ]);

        $this->post(route('banks.status'), ['lookup' => 'PRUEBA@example.com'])
            ->assertRedirectToRoute('banks.status.create')
            ->assertSessionHas('bank_status_notice');
        $this->get(route('banks.status.create'))->assertOk()
            ->assertSee('Si ese correo tiene solicitudes, le enviamos el estado y el número de seguimiento.')
            ->assertDontSee('Banco visible')
            ->assertDontSee('BP-2026-PRIMERO')
            ->assertDontSee('Banco ajeno');
        Mail::assertSent(ResumenPorCorreo::class, function (ResumenPorCorreo $mail): bool {
            return $mail->hasTo('prueba@example.com')
                && $mail->solicitudes->pluck('numero_seguimiento')->sort()->values()->all() === ['BP-2026-PRIMERO', 'BP-2026-SEGUNDO'];
        });
    }

    public function test_returned_request_can_be_corrected_on_the_same_tracking_number(): void
    {
        Mail::fake();
        Storage::fake('local');
        $dependencia = $this->dependencia();
        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026',
            'procedure_type' => 'addition',
            'subject' => '1234567890',
            'official_name' => 'Funcionario de prueba',
            'email' => 'funcionario@example.com',
            'bank_file' => UploadedFile::fake()->create('banco.pdf', 10, 'application/pdf'),
            'annex_file' => UploadedFile::fake()->create('anexo.pdf', 10, 'application/pdf'),
        ])->assertRedirectToRoute('banks.create');

        $solicitud = BankRequest::sole();
        $solicitud->update(['procedure_type' => 'technical_opinion']);
        $revisor = User::factory()->create(['role' => UserRole::BankReviewer]);
        $revisor->dependencias()->attach($dependencia);
        app(RadicacionBanco::class)->cambiarEstado($solicitud, BankRequestStatus::Devuelto, $revisor, 'Falta la firma del secretario.');

        $this->post(route('banks.status'), ['lookup' => $solicitud->numero_seguimiento]);
        $this->get(route('banks.status.create'))->assertOk()
            ->assertSee('Devuelto')
            ->assertSee('result-status-devuelto', false)
            ->assertSee('Falta la firma del secretario.')
            ->assertSee('Enviar la corrección')
            ->assertSee('bank-correction', false)
            ->assertSee('result-mark-devuelto', false);
        Mail::assertSent(EstadoActualizado::class);

        $this->post(route('banks.correct'), [
            'numero_seguimiento' => $solicitud->numero_seguimiento,
            'bank_file' => UploadedFile::fake()->create('corregido.pdf', 12, 'application/pdf'),
        ])->assertRedirectToRoute('banks.status.create');

        $solicitud->refresh();
        $this->assertSame(BankRequestStatus::Recibido, $solicitud->status);
        $this->assertSame('corregido.pdf', $solicitud->original_filename);
        $this->assertSame('technical_opinion', $solicitud->procedure_type);
        $this->assertSame(2, $solicitud->files()->where('kind', BankRequestFileKind::Formato)->count());
        $this->assertSame('anexo.pdf', $solicitud->archivoActual(BankRequestFileKind::Anexo)?->original_filename);
        $this->get(route('banks.status.create'))->assertSee('Recibido')->assertSee('result-status-recibido', false)->assertSee('corregido.pdf');

        $this->post(route('banks.correct'), [
            'numero_seguimiento' => $solicitud->numero_seguimiento,
            'bank_file' => UploadedFile::fake()->create('otra.pdf', 12, 'application/pdf'),
        ])->assertSessionHasErrors(['numero_seguimiento'], null, 'correction');
        $this->assertSame(2, $solicitud->files()->where('kind', BankRequestFileKind::Formato)->count());
    }

    public function test_invalid_procedure_type_is_rejected_after_identification(): void
    {
        Storage::fake('local');
        $this->dependencia();
        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'otro', 'subject' => 'Solicitud',
            'official_name' => 'Prueba', 'email' => 'prueba@example.com',
            'bank_file' => UploadedFile::fake()->create('banco.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors(['procedure_type' => 'Seleccione uno de los tipos de trámite del listado.']);
        $this->assertDatabaseCount('bank_requests', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_requests_without_procedure_type_remain_consultable(): void
    {
        $request = BankRequest::factory()->create(['procedure_type' => null]);
        $this->post(route('banks.status'), ['lookup' => $request->numero_seguimiento])->assertRedirectToRoute('banks.status.create');
        $this->get(route('banks.status.create'))->assertOk()->assertSee('No registrado');
    }

    #[TestWith(['cps_new'])]
    #[TestWith(['cps_add'])]
    #[TestWith(['process'])]
    public function test_certificate_form_requires_id_only_for_cps_and_value_for_each_option(string $option): void
    {
        $this->dependencia();

        $response = $this->withSession([
            'bank_codigo' => 'EDU-2026',
            '_old_input' => ['procedure_type' => 'bank_certificate', 'contract_type' => $option],
        ])->get(route('banks.create'))->assertOk()
            ->assertSeeInOrder(['CPS Nuevo', 'CPS Adición', 'Proceso'])
            ->assertSee('for="contract_reference">Cédula', false)
            ->assertSee('id="subject-label">Valor</span>', false);
        $referencePattern = $option === 'process'
            ? '/<input id="contract_reference"[^>]*disabled/'
            : '/<input id="contract_reference"[^>]*required/';
        $this->assertMatchesRegularExpression($referencePattern, $response->getContent());
        if ($option === 'process') {
            $this->assertMatchesRegularExpression('/id="contract-reference-field"\s+hidden/', $response->getContent());
        }
        $this->assertMatchesRegularExpression('/<input id="subject"[^>]*inputmode="decimal"/', $response->getContent());
    }

    #[TestWith(['cps_new'])]
    #[TestWith(['cps_add'])]
    #[TestWith(['process'])]
    public function test_bank_certificate_rejects_letters_in_value(string $option): void
    {
        $this->dependencia();

        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'bank_certificate',
            'contract_type' => $option, 'contract_reference' => '123456',
            'subject' => '100ABC', 'official_name' => 'Prueba', 'email' => 'prueba@example.com',
            'bank_file' => UploadedFile::fake()->create('banco.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors(['subject' => 'Ingrese un valor en pesos como 1.250.000,50.']);

        $this->assertDatabaseCount('bank_requests', 0);
    }

    #[TestWith(['cps_new', null, 'contract_reference', 'Ingrese la cédula.'])]
    #[TestWith(['cps_add', null, 'contract_reference', 'Ingrese la cédula.'])]
    #[TestWith([null, '123456', 'contract_type', 'Seleccione el tipo de solicitud.'])]
    #[TestWith(['other', '123456', 'contract_type', 'Seleccione un tipo de solicitud del listado.'])]
    #[TestWith(['cps_new', '123ABC', 'contract_reference', 'La cédula debe contener únicamente dígitos.'])]
    public function test_bank_certificate_rejects_invalid_contract_details(?string $type, ?string $reference, string $field, string $message): void
    {
        Storage::fake('local');
        Mail::fake();
        $this->dependencia();
        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'bank_certificate',
            'contract_type' => $type, 'contract_reference' => $reference,
            'subject' => '100000', 'official_name' => 'Prueba', 'email' => 'prueba@example.com',
            'bank_file' => UploadedFile::fake()->create('banco.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors([$field => $message]);
        $this->assertDatabaseCount('bank_requests', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        Mail::assertNothingSent();
    }

    #[TestWith(['bank_certificate', 'cps_new', '00987654321', 'cps_new', '00987654321'])]
    #[TestWith(['bank_certificate', 'cps_add', '00987654321', 'cps_add', '00987654321'])]
    #[TestWith(['bank_certificate', 'process', null, 'process', null])]
    #[TestWith(['bank_certificate', 'process', 'IGNORAR', 'process', null])]
    #[TestWith(['project_registration', 'cps', 'IGNORAR', null, null])]
    #[TestWith(['technical_opinion', 'cps', 'IGNORAR', null, null])]
    #[TestWith(['budget_certificate', 'cps', 'IGNORAR', null, null])]
    public function test_contract_details_are_saved_only_for_bank_certificates_and_hidden_from_public_lookup(string $procedure, string $type, ?string $reference, ?string $storedType, ?string $storedReference): void
    {
        Storage::fake('local');
        Mail::fake();
        $this->dependencia();
        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => $procedure,
            ...($procedure === 'technical_opinion' ? ['documents' => $this->documentosProyecto(concepto: true)] : []),
            ...(in_array($procedure, ['project_registration', 'budget_certificate'], true) ? ['budget_mode' => 'without_budget', 'documents' => $this->documentosProyecto()] : []),
            'contract_type' => $type, 'contract_reference' => $reference,
            'subject' => '1234567890', 'official_name' => 'Prueba', 'email' => 'prueba@example.com',
            'bank_file' => UploadedFile::fake()->create('banco.pdf', 10, 'application/pdf'),
        ])->assertRedirectToRoute('banks.create')->assertSessionHasNoErrors();
        $record = BankRequest::sole();
        $this->assertSame($storedType, $record->contract_type);
        $this->assertSame($storedReference, $record->contract_reference);
        Storage::disk('local')->assertExists($record->file_path);
        Mail::assertSent(SolicitudRecibida::class);
        $this->post(route('banks.status'), ['lookup' => $record->numero_seguimiento])->assertRedirectToRoute('banks.status.create');
        $response = $this->get(route('banks.status.create'))->assertOk();
        $this->assertArrayNotHasKey('contract_reference', $response->viewData('resultado'));
        if ($reference !== null) {
            $response->assertDontSee($reference);
        }
    }

    private function dependencia(string $nombre = 'Secretaría de Educación', string $codigo = 'EDU-2026'): Dependencia
    {
        return Dependencia::factory()->create([
            'nombre' => $nombre,
            'codigo_radicacion' => $codigo,
            'activo' => true,
        ]);
    }

    public function test_mass_template_can_be_downloaded_as_xlsx(): void
    {
        $response = $this->get(route('banks.mass.template'))->assertDownload('plantilla-cps-masivo.xlsx');

        $this->assertStringStartsWith('PK', $response->streamedContent());
    }

    #[TestWith(['cps_add_m'])]
    #[TestWith(['cps_new_m'])]
    public function test_mass_certificates_accept_one_total_and_keep_the_excel_private(string $option): void
    {
        Storage::fake('local');
        Mail::fake();
        $this->dependencia();
        $this->withSession(['bank_codigo' => 'EDU-2026', '_old_input' => [
            'procedure_type' => 'bank_certificate', 'contract_type' => $option,
        ]])->get(route('banks.create'))->assertOk()
            ->assertSee('Descargar plantilla Excel')
            ->assertSee('CPS Adición en masivo')
            ->assertSee('CPS Nuevo en masivo');

        $filas = [['00123456', 'Ana Pérez']];
        foreach (range(1, 31) as $numero) {
            $filas[] = [(string) (20000000 + $numero), "Persona {$numero}"];
        }
        $this->postJson(route('banks.mass.review'), ['codigo' => 'EDU-2026', 'mass_file' => $this->plantillaPersonas($filas)])
            ->assertOk()->assertExactJson(['personas' => 32, 'errores' => []]);

        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'bank_certificate', 'contract_type' => $option,
            'subject' => '1.250.000,50', 'official_name' => 'Enlace', 'email' => 'enlace@example.test',
            'bank_file' => UploadedFile::fake()->createWithContent('banco.pdf', "%PDF-1.4\nDatos\n%%EOF"),
            'mass_file' => $this->plantillaPersonas($filas),
        ])->assertRedirectToRoute('banks.create')->assertSessionHasNoErrors();

        $solicitud = BankRequest::sole();
        $this->assertSame('1250000.50', $solicitud->subject);
        $this->assertNull($solicitud->contract_reference);
        $archivo = $solicitud->archivoActual(BankRequestFileKind::PersonasCps);
        Storage::disk('local')->assertExists($archivo->file_path);
        $this->get(route('banks.files.download', $archivo))->assertRedirectToRoute('login');
        $this->post(route('banks.status'), ['lookup' => $solicitud->numero_seguimiento]);
        $this->get(route('banks.status.create'))->assertDontSee('personas.xlsx')->assertDontSee('00123456');
    }

    public function test_mass_spreadsheet_reports_row_errors_and_blocks_submission(): void
    {
        $this->dependencia();
        $filas = [['00123456', 'Ana Pérez'], ['00123456', 'Duplicada'], ['ABC', 'Cédula inválida'], ['20000001', '']];
        $this->postJson(route('banks.mass.review'), ['codigo' => 'EDU-2026', 'mass_file' => $this->plantillaPersonas($filas)])
            ->assertOk()->assertExactJson(['personas' => 1, 'errores' => [
                'Fila 3: la cédula está repetida.',
                'Fila 4: ingrese una cédula válida.',
                'Fila 5: ingrese el nombre (máximo 150 caracteres).',
            ]]);

        $this->post(route('banks.store'), [
            'codigo' => 'EDU-2026', 'procedure_type' => 'bank_certificate', 'contract_type' => 'cps_new_m',
            'subject' => '100,50', 'official_name' => 'Enlace', 'email' => 'enlace@example.test',
            'bank_file' => UploadedFile::fake()->createWithContent('banco.pdf', "%PDF-1.4\nDatos\n%%EOF"),
            'mass_file' => $this->plantillaPersonas($filas),
        ])->assertSessionHasErrors(['mass_file' => 'Fila 3: la cédula está repetida.']);
        $this->assertDatabaseCount('bank_requests', 0);
    }

    /** @param list<array{string, string}> $filas */
    private function plantillaPersonas(array $filas): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'bancos-xlsx-');
        try {
            $writer = new Writer;
            $writer->openToFile($ruta);
            $writer->addRow(Row::fromValues(['Cédula', 'Nombre']));
            foreach ($filas as $fila) {
                $writer->addRow(Row::fromValues($fila));
            }
            $writer->close();

            return UploadedFile::fake()->createWithContent('personas.xlsx', file_get_contents($ruta));
        } finally {
            unlink($ruta);
        }
    }

    public function test_returning_to_status_starts_a_new_empty_lookup(): void
    {
        $record = BankRequest::factory()->create();
        $this->post(route('banks.status'), ['lookup' => $record->numero_seguimiento])
            ->assertRedirectToRoute('banks.status.create');
        $this->get(route('banks.status.create'))->assertOk()->assertSee($record->numero_seguimiento);
        $this->get(route('banks.create'))->assertOk();
        $this->get(route('banks.status.create'))->assertOk()
            ->assertViewHas('resultado', null)
            ->assertDontSee($record->numero_seguimiento)
            ->assertSessionMissing('bank_consulta_numero');
    }
}
