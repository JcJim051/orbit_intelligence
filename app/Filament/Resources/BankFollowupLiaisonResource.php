<?php

namespace App\Filament\Resources;

use App\Enums\UserRole;
use App\Filament\Resources\BankFollowupLiaisonResource\Pages\ListBankFollowupLiaisons;

class BankFollowupLiaisonResource extends BankLiaisonResource
{
    protected static UserRole $liaisonRole = UserRole::BankFollowup;

    protected static ?string $navigationLabel = 'Enlaces de seguimiento';

    protected static ?string $modelLabel = 'enlace de seguimiento';

    protected static ?string $pluralModelLabel = 'Enlaces de seguimiento';

    protected static ?string $slug = 'enlaces-seguimiento-banco';

    protected static ?int $navigationSort = 40;

    public static function getPages(): array
    {
        return ['index' => ListBankFollowupLiaisons::route('/')];
    }
}
