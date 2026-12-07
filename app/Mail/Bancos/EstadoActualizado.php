<?php

namespace App\Mail\Bancos;

use App\Enums\BankRequestFileKind;
use App\Enums\BankRequestStatus;
use App\Models\BankRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class EstadoActualizado extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public BankRequest $solicitud, public ?string $observacion = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Su solicitud '.$this->solicitud->numero_seguimiento.' está '.$this->solicitud->status->label());
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        if ($this->solicitud->status !== BankRequestStatus::Radicado) {
            return [];
        }
        $archivo = $this->solicitud->archivoVigente(BankRequestFileKind::Firmado);
        if (! $archivo || ! Storage::disk('local')->exists($archivo->file_path)) {
            return [];
        }

        return [Attachment::fromStorageDisk('local', $archivo->file_path)
            ->as($archivo->original_filename)->withMime('application/pdf')];
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.bancos.estado-actualizado');
    }
}
