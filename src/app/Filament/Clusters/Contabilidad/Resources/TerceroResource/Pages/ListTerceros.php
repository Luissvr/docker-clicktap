<?php

namespace App\Filament\Clusters\Contabilidad\Resources\TerceroResource\Pages;

use App\Filament\Clusters\Contabilidad\Resources\TerceroResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTerceros extends ListRecords
{
    protected static string $resource = TerceroResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Agregar')];
    }
}
