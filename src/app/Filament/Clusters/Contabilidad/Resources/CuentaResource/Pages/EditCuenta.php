<?php

namespace App\Filament\Clusters\Contabilidad\Resources\CuentaResource\Pages;

use App\Filament\Clusters\Contabilidad\Resources\CuentaResource;
use Filament\Resources\Pages\EditRecord;

class EditCuenta extends EditRecord
{
    protected static string $resource = CuentaResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
