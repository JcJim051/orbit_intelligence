<?php

namespace App\Filament\Resources\MicrositioPlanEstadisticoResource\Pages;

use App\Filament\Micrositio\EncabezadoMicrositio;
use App\Filament\Resources\MicrositioPlanEstadisticoResource;
use Filament\Resources\Pages\ListRecords;

class ListMicrositioPlanEstadisticos extends ListRecords
{
    use EncabezadoMicrositio;

    protected static string $resource = MicrositioPlanEstadisticoResource::class;
}
