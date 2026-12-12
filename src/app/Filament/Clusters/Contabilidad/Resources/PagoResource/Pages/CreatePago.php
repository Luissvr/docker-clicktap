<?php

namespace App\Filament\Clusters\Contabilidad\Resources\PagoResource\Pages;

use App\Filament\Clusters\Contabilidad\Concerns\MuestraErroresContables;
use App\Filament\Clusters\Contabilidad\Resources\PagoResource;
use App\Support\Contabilidad\LibroContable;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePago extends CreateRecord
{
    use MuestraErroresContables;

    protected static string $resource = PagoResource::class;

    protected static ?string $title = 'Registrar cobro o pago';

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->enFormulario(fn (): Model => app(LibroContable::class)->registrarPago($data, auth()->id()));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Registrado con su asiento';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
