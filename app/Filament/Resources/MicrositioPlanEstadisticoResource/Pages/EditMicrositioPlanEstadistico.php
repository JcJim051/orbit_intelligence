<?php

namespace App\Filament\Resources\MicrositioPlanEstadisticoResource\Pages;

use App\Filament\Resources\MicrositioPlanEstadisticoResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditMicrositioPlanEstadistico extends EditRecord
{
    protected static string $resource = MicrositioPlanEstadisticoResource::class;

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_values(array_filter(
            MicrositioPlanEstadisticoResource::accionesDePagina(),
            fn (Action $accion): bool => in_array($accion->getName(), ['vistaPrevia', 'publicar'], true),
        ));
    }
}
