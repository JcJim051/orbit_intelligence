<?php

namespace App\Filament\Resources\BankLiaisonResource\Pages;

use App\Filament\Resources\BankLiaisonResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBankLiaisons extends ListRecords
{
    protected static string $resource = BankLiaisonResource::class;

    protected function getHeaderActions(): array
    {
        $resource = static::getResource();

        return [
            CreateAction::make()->label('Crear enlace')->createAnother(false)
                ->authorize(fn (): bool => auth()->user()?->puedeAdministrarEnlacesBanco() ?? false)
                ->schema($resource::enlaceForm(true))
                ->using(fn (array $data): User => $resource::guardarEnlace($data)),
        ];
    }
}
