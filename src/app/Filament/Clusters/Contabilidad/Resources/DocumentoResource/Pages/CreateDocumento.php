<?php

namespace App\Filament\Clusters\Contabilidad\Resources\DocumentoResource\Pages;

use App\Filament\Clusters\Contabilidad\Concerns\MuestraErroresContables;
use App\Filament\Clusters\Contabilidad\Resources\DocumentoResource;
use App\Filament\Clusters\Contabilidad\Resources\FormularioContable;
use App\Models\Contabilidad\Cuenta;
use App\Support\Contabilidad\LibroContable;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateDocumento extends CreateRecord
{
    use MuestraErroresContables;

    protected static string $resource = DocumentoResource::class;

    protected static ?string $title = 'Registrar documento';

    protected static bool $canCreateAnother = true;

    /**
     * Con «?venta=» precarga una boleta desde una venta del panel.
     */
    protected function fillForm(): void
    {
        $this->callHook('beforeFill');
        $this->form->fill();
        $ventaId = request()->query('venta');
        $venta = is_string($ventaId) ? app(LibroContable::class)->connection()->table('ventas')->where('id', $ventaId)->first() : null;

        if ($venta) {
            $this->data = [
                ...$this->data,
                'direccion' => 'emitido',
                'tipo' => 'boleta',
                'fecha_emision' => substr((string) ($venta->confirmada_en ?? $venta->created_at), 0, 10),
                'cuenta_resultado_id' => FormularioContable::idCuenta(Cuenta::VENTAS_PRODUCTOS),
                'total' => (int) $venta->precio_recibido_clp,
                'detalle' => trim('Venta '.($venta->cliente_nombre ?? '').' '.($venta->local_nombre ?? '')),
                'venta_id' => $venta->id,
            ];
        }

        $this->callHook('afterFill');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->enFormulario(fn (): Model => app(LibroContable::class)->registrarDocumento($data, auth()->id()));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Documento registrado con su asiento';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
