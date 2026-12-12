<?php

namespace App\Filament\Clusters\Contabilidad\Resources\PagoResource\Pages;

use App\Filament\Clusters\Contabilidad\Resources\PagoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPagos extends ListRecords
{
    protected static string $resource = PagoResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Registrar cobro o pago')];
    }
}
