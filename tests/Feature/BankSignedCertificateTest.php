<?php

namespace Tests\Feature;

use App\Enums\BankRequestFileKind;
use App\Enums\BankRequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\BankRequestResource\Pages\ViewBankRequest;
use App\Http\Requests\BankDocumentRules;
use App\Mail\Bancos\EstadoActualizado;
use App\Models\BankRequest;
use App\Models\BankRequestFile;
use App\Models\Dependencia;
use App\Models\User;
use App\Services\Bancos\RadicacionBanco;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BankSignedCertificateTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('management'));
    }

    public function test_manager_replaces_and_emails_signed_pdf_while_preserving_previous_copy(): void
    {
        Mail::fake();
        Storage::fake('local');
        [$record, $previous] = $this->signedRequest();
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        Livewire::actingAs($manager)->test(ViewBankRequest::class, ['record' => $record->id])
            ->assertSee('Reemplazar y reenviar firmado')
            ->callAction('cargarFirmado', data: ['archivo' => UploadedFile::fake()->createWithContent('nuevo-firmado.pdf', "%PDF-1.4\nNuevo firmado\n%%EOF")])
            ->assertHasNoActionErrors();
        $record->refresh();
        $current = $record->archivoActual(BankRequestFileKind::Firmado);
        $this->assertSame(BankRequestStatus::Radicado, $record->status);
        $this->assertSame(2, $current->version);
        $this->assertSame('nuevo-firmado.pdf', $current->original_filename);
        $this->assertSame(2, $record->files()->where('kind', BankRequestFileKind::Firmado)->count());
        Storage::disk('local')->assertExists($previous->file_path);
        Storage::disk('local')->assertExists($current->file_path);
        $this->assertStringContainsString('reemplazó', $record->events()->sole()->observation);
        Mail::assertSent(EstadoActualizado::class, fn (EstadoActualizado $mail): bool => $mail->hasTo($record->email)
            && $mail->hasAttachment(Attachment::fromStorageDisk('local', $current->file_path)->as('nuevo-firmado.pdf')->withMime('application/pdf')));
        Mail::assertSentCount(1);

        $reviewer = User::factory()->create(['role' => UserRole::BankReviewer]);
        $reviewer->dependencias()->attach($record->dependencia_id);
        $this->actingAs($reviewer)->get(route('banks.files.download', $current))->assertDownload('nuevo-firmado.pdf');
        $this->get(route('banks.files.download', $previous))->assertDownload('anterior.pdf');
        auth()->logout();
        $this->flushSession();
        $this->get(route('banks.certificate.download', ['numero' => $record->numero_seguimiento]))->assertNotFound();
        $this->post(route('banks.status'), ['lookup' => $record->numero_seguimiento]);
        $this->get(route('banks.status.create'))->assertOk()->assertSee('Descargar certificado firmado');
        $this->get(route('banks.certificate.download', ['numero' => $record->numero_seguimiento]))->assertDownload('nuevo-firmado.pdf');
    }

    public function test_pending_signature_accepts_twenty_mb_pdf_and_sends_it_to_requester(): void
    {
        Mail::fake();
        Storage::fake('local');
        [$record] = $this->signedRequest(BankRequestStatus::EnFirma);
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $pdf = UploadedFile::fake()->create('firmado-20mb.pdf', 20480, 'application/pdf');
        $this->assertFalse(Validator::make(['files' => [$pdf]], ['files.*' => FileUploadConfiguration::rules()])->fails());
        Livewire::actingAs($manager)->test(ViewBankRequest::class, ['record' => $record->id])
            ->assertSee('Cargar certificado firmado')
            ->callAction('cargarFirmado', data: ['archivo' => $pdf])->assertHasNoActionErrors();
        $record->refresh();
        $this->assertSame(BankRequestStatus::Radicado, $record->status);
        $current = $record->archivoActual(BankRequestFileKind::Firmado);
        $this->assertSame('firmado-20mb.pdf', $current->original_filename);
        Mail::assertSent(EstadoActualizado::class, fn (EstadoActualizado $mail): bool => $mail->hasTo($record->email)
            && $mail->hasAttachment(Attachment::fromStorageDisk('local', $current->file_path)->as('firmado-20mb.pdf')->withMime('application/pdf')));
    }

    #[TestWith(['demasiado.pdf', 20481, 'application/pdf'])]
    #[TestWith(['firmado.doc', 10, 'application/msword'])]
    #[TestWith(['firmado.pdf', 10, 'text/plain'])]
    public function test_invalid_signed_document_does_not_replace_or_notify(string $name, int $size, string $mime): void
    {
        Mail::fake();
        Storage::fake('local');
        [$record, $previous] = $this->signedRequest();
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        Livewire::actingAs($manager)->test(ViewBankRequest::class, ['record' => $record->id])
            ->callAction('cargarFirmado', data: ['archivo' => UploadedFile::fake()->create($name, $size, $mime)])
            ->assertHasActionErrors(['archivo']);
        $this->assertTrue($record->archivoActual(BankRequestFileKind::Firmado)->is($previous));
        $this->assertSame(1, $record->files()->count());
        $this->assertSame(0, $record->events()->count());
        Mail::assertNothingSent();
    }

    #[TestWith(['admin'])]
    #[TestWith(['bank_reviewer'])]
    #[TestWith(['bank_followup'])]
    #[TestWith(['investment_reviewer'])]
    public function test_other_roles_cannot_replace_signed_pdf(string $role): void
    {
        Mail::fake();
        Storage::fake('local');
        [$record, $previous] = $this->signedRequest();
        $user = User::factory()->create(['role' => UserRole::from($role)]);
        $user->dependencias()->attach($record->dependencia_id);
        try {
            app(RadicacionBanco::class)->enviarCertificadoFirmado($record, $user, UploadedFile::fake()->create('firmado.pdf', 10, 'application/pdf'));
        } catch (AuthorizationException) {
            $this->assertTrue($record->archivoActual(BankRequestFileKind::Firmado)->is($previous));
            $this->assertSame(0, $record->events()->count());
            Mail::assertNothingSent();

            return;
        }
        $this->fail('An unauthorized role replaced the signed certificate.');
    }

    public function test_service_rejects_oversized_pdf_even_when_bypassing_the_form(): void
    {
        Mail::fake();
        Storage::fake('local');
        [$record] = $this->signedRequest();
        $manager = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $this->expectException(ValidationException::class);
        app(RadicacionBanco::class)->enviarCertificadoFirmado($record, $manager, UploadedFile::fake()->create('grande.pdf', BankDocumentRules::MAX_FIRMADO_KB + 1, 'application/pdf'));
    }

    public function test_signed_pdf_is_not_attached_when_download_has_been_suspended(): void
    {
        Storage::fake('local');
        [$record] = $this->signedRequest(BankRequestStatus::AnulacionSolicitada);
        $this->assertSame([], (new EstadoActualizado($record))->attachments());
    }

    /** @return array{BankRequest, BankRequestFile} */
    private function signedRequest(BankRequestStatus $status = BankRequestStatus::Radicado): array
    {
        $dependency = Dependencia::factory()->create();
        $record = BankRequest::factory()->create(['dependencia_id' => $dependency->id, 'status' => $status]);
        $file = $record->files()->create([
            'kind' => $status === BankRequestStatus::EnFirma ? BankRequestFileKind::VistoBueno : BankRequestFileKind::Firmado,
            'version' => 1, 'file_path' => 'bank-requests/anterior.pdf', 'original_filename' => 'anterior.pdf',
            'file_mime_type' => 'application/pdf', 'file_size' => 100,
        ]);
        Storage::disk('local')->put($file->file_path, "%PDF-1.4\nAnterior\n%%EOF");

        return [$record, $file];
    }
}
