<?php

namespace App\Filament\Resources\BankRequestResource\Pages;

use App\Enums\BankRequestStatus;
use App\Filament\Resources\BankRequestResource;
use App\Http\Requests\BankDocumentRules;
use App\Models\BankRequest;
use App\Models\User;
use App\Services\Bancos\RadicacionBanco;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Http\UploadedFile;

class ViewBankRequest extends ViewRecord
{
    protected static string $resource = BankRequestResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->getRecord()->load(['dependencia', 'files', 'events.user']);
    }

    public function enProcesoAction(): Action
    {
        return $this->accionEstado('enProceso', 'En proceso', BankRequestStatus::EnProceso, 'La secretaría recibe el aviso de que el expediente está en revisión.');
    }

    public function aceptarAction(): Action
    {
        return $this->accionEstado('aceptar', 'Aceptar', BankRequestStatus::Aceptado, 'La secretaría recibe el aviso de que el expediente fue aceptado.');
    }

    public function devolverAction(): Action
    {
        return Action::make('devolver')
            ->label('Devolver')
            ->color('danger')
            ->modalHeading('Devolver a la secretaría')
            ->modalDescription('Escriba por qué se devuelve. La secretaría verá este motivo, corregirá el archivo y lo reenviará con el mismo número de seguimiento.')
            ->modalSubmitActionLabel('Devolver')
            ->visible($this->puedeDecidir(...))
            ->authorize($this->puedeDecidir(...))
            ->schema([
                Textarea::make('observacion')
                    ->label('Por qué se devuelve')
                    ->helperText('Mínimo 10 caracteres. Este texto queda en la trazabilidad.')
                    ->required()
                    ->minLength(10)
                    ->maxLength(2000)
                    ->validationMessages([
                        'required' => 'Escriba por qué se devuelve el expediente.',
                        'min' => 'El motivo debe tener al menos 10 caracteres.',
                        'min.string' => 'El motivo debe tener al menos 10 caracteres.',
                        'max' => 'El motivo no puede pasar de 2000 caracteres.',
                    ])
                    ->rows(5),
            ])
            ->action(function (array $data): void {
                $this->cambiar(BankRequestStatus::Devuelto, $data['observacion']);
            });
    }

    public function enviarAFirmaAction(): Action
    {
        return Action::make('enviarAFirma')->label('Dar visto bueno y enviar a firma')
            ->modalDescription('Adjunte el documento generado para que Gerencia lo revise y lo firme.')
            ->modalSubmitActionLabel('Enviar a firma')
            ->authorize(fn (): bool => $this->getRecord()->status->permiteEnviarAFirma()
                && (auth()->user()?->can('enviarAFirma', $this->getRecord()) ?? false))
            ->schema([FileUpload::make('archivo')->label('Documento con visto bueno')->required()->storeFiles(false)->maxSize(10240)
                ->acceptedFileTypes([
                    'application/pdf', 'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                ])])
            ->action(function (array $data): void {
                $archivo = $data['archivo'] ?? null;
                abort_unless($archivo instanceof UploadedFile, 422);
                app(RadicacionBanco::class)->enviarAFirma($this->getRecord(), $this->actor(), $archivo);
                $this->actualizarExpediente('Documento enviado a firma');
            });
    }

    public function iniciarCorreccionAction(): Action
    {
        return Action::make('iniciarCorreccion')->label('Poner corrección en proceso')
            ->authorize(fn (): bool => $this->puedeAvanzar('enviarAFirma', BankRequestStatus::CorreccionSolicitada))
            ->requiresConfirmation()
            ->action(function (): void {
                app(RadicacionBanco::class)->iniciarCorreccion($this->getRecord(), $this->actor());
                $this->actualizarExpediente('Corrección en proceso');
            });
    }

    public function solicitarCorreccionAction(): Action
    {
        return Action::make('solicitarCorreccion')->label('Solicitar corrección')
            ->authorize(fn (): bool => $this->puedeAvanzar('gestionarFirma', BankRequestStatus::EnFirma)
                || $this->puedeAvanzar('gestionarFirma', BankRequestStatus::Firmado))
            ->schema([Textarea::make('motivo')->label('Motivo de la corrección')->required()->minLength(10)->maxLength(2000)->rows(5)])
            ->action(function (array $data): void {
                app(RadicacionBanco::class)->devolverParaCorreccion($this->getRecord(), $this->actor(), trim($data['motivo']));
                Notification::make()->title('Corrección enviada a Planeación')->success()->send();
                $this->redirect(BankRequestResource::getUrl(parameters: ['dependencia' => 'firma']));
            });
    }

    public function cargarFirmadoAction(): Action
    {
        $action = Action::make('cargarFirmado')->label('Cargar certificado firmado')
            ->authorize(fn (): bool => $this->puedeAvanzar('gestionarFirma', BankRequestStatus::EnFirma)
                || $this->puedeAvanzar('gestionarFirma', BankRequestStatus::Firmado)
                || $this->puedeAvanzar('gestionarFirma', BankRequestStatus::Radicado))
            ->action(function (array $data): void {
                $archivo = $data['archivo'] ?? null;
                if ($this->getRecord()->status === BankRequestStatus::Firmado) {
                    $archivo = null;
                } else {
                    abort_unless($archivo instanceof UploadedFile, 422);
                }
                app(RadicacionBanco::class)->enviarCertificadoFirmado($this->getRecord(), $this->actor(), $archivo);
                $this->actualizarExpediente('Certificado radicado y disponible para descarga');
            });

        if ($this->getRecord()->status === BankRequestStatus::Firmado) {
            return $action->label('Enviar certificado guardado');
        }

        $reemplazo = $this->getRecord()->status === BankRequestStatus::Radicado;

        return $action
            ->label($reemplazo ? 'Reemplazar y reenviar firmado' : 'Cargar certificado firmado')
            ->modalHeading($reemplazo ? 'Reemplazar certificado firmado' : 'Cargar certificado firmado')
            ->modalDescription($reemplazo
                ? 'Suba el nuevo PDF firmado. Se conservará la versión anterior y se enviará la nueva al solicitante.'
                : 'Suba el PDF firmado manualmente. Al enviarlo se radicará, se enviará al solicitante y quedará disponible para descarga.')
            ->modalSubmitActionLabel('Enviar')
            ->schema([FileUpload::make('archivo')->label('Certificado firmado en PDF')->required()->storeFiles(false)->maxSize(BankDocumentRules::MAX_FIRMADO_KB)
                ->acceptedFileTypes(['application/pdf'])->rules(['extensions:pdf'])->helperText('Solo PDF. Máximo 20 MB.')]);
    }

    private function puedeDecidir(): bool
    {
        return $this->getRecord()->status->permiteDecisionInicial()
            && (auth()->user()?->can('update', $this->getRecord()) ?? false);
    }

    private function puedeAvanzar(string $ability, BankRequestStatus $estado): bool
    {
        return $this->getRecord()->status === $estado
            && (auth()->user()?->can($ability, $this->getRecord()) ?? false);
    }

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function accionEstado(string $nombre, string $etiqueta, BankRequestStatus $estado, string $explicacion): Action
    {
        return Action::make($nombre)
            ->label($etiqueta)
            ->modalHeading($etiqueta)
            ->modalDescription($explicacion)
            ->modalSubmitActionLabel('Confirmar')
            ->visible($this->puedeDecidir(...))
            ->authorize($this->puedeDecidir(...))
            ->requiresConfirmation()
            ->action(function () use ($estado): void {
                $this->cambiar($estado, null);
            });
    }

    private function cambiar(BankRequestStatus $estado, ?string $observacion): void
    {
        $solicitud = $this->getRecord();
        if (! $solicitud instanceof BankRequest) {
            return;
        }

        app(RadicacionBanco::class)->cambiarEstado($solicitud, $estado, $this->actor(), $observacion);
        $this->actualizarExpediente('Estado actualizado');
    }

    private function actualizarExpediente(string $mensaje): void
    {
        $this->getRecord()->refresh()->load(['dependencia', 'files', 'events.user']);
        Notification::make()->title($mensaje)->success()->send();
    }
}
