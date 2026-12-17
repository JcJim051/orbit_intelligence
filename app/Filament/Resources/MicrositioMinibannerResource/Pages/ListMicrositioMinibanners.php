<?php

namespace App\Filament\Resources\MicrositioMinibannerResource\Pages;

use App\Filament\Micrositio\EncabezadoMicrositio;
use App\Filament\Resources\MicrositioMinibannerResource;
use Filament\Resources\Pages\ListRecords;

class ListMicrositioMinibanners extends ListRecords
{
    use EncabezadoMicrositio;

    protected static string $resource = MicrositioMinibannerResource::class;
}
