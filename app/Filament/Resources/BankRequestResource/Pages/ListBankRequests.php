<?php

namespace App\Filament\Resources\BankRequestResource\Pages;

use App\Filament\Resources\BankRequestResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListBankRequests extends ListRecords
{
    protected static string $resource = BankRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('actualizar')->label('Actualizar')->icon(Heroicon::OutlinedArrowPath)
                ->authorize(fn (): bool => auth()->user()?->puedeRevisarBancos() ?? false)
                ->action(function (): void {
                    $this->flushCachedTableRecords();
                }),
        ];
    }
}
