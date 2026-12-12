<?php

namespace App\Filament\Clusters\Contabilidad\Resources\CuentaResource\Pages;

use App\Filament\Clusters\Contabilidad\Resources\CuentaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCuentas extends ListRecords
{
    protected static string $resource = CuentaResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Agregar')];
    }
}
