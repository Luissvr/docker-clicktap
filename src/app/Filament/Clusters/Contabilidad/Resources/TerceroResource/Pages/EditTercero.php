<?php

namespace App\Filament\Clusters\Contabilidad\Resources\TerceroResource\Pages;

use App\Filament\Clusters\Contabilidad\Resources\TerceroResource;
use Filament\Resources\Pages\EditRecord;

class EditTercero extends EditRecord
{
    protected static string $resource = TerceroResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
