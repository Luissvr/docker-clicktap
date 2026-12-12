<?php

namespace App\Filament\Clusters\Contabilidad\Resources\DocumentoResource\Pages;

use App\Filament\Clusters\Contabilidad\Resources\DocumentoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDocumentos extends ListRecords
{
    protected static string $resource = DocumentoResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Registrar documento')];
    }
}
