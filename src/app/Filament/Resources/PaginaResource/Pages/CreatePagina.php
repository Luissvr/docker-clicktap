<?php

namespace App\Filament\Resources\PaginaResource\Pages;

use App\Filament\Pages\PublicacionesSitio;
use App\Filament\Pages\StockTarjetas;
use App\Filament\Resources\PaginaResource;
use App\Filament\Resources\PaginaResource\Pages\Concerns\LoadsPagePreview;
use App\Filament\Resources\PaginaResource\Pages\Concerns\OrdersPageLinks;
use App\Filament\Resources\PaginaResource\Pages\Concerns\ResearchesBusiness;
use App\Models\LocalNegocio;
use App\Support\BusinessLedger;
use App\Support\PageSaleSnapshot;
use App\Support\UsesCatalogTransactions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

class CreatePagina extends CreateRecord
{
    use LoadsPagePreview;
    use OrdersPageLinks;
    use ResearchesBusiness;
    use UsesCatalogTransactions;

    public function create(bool $another = false): void
    {
        $this->performCatalogOperation(fn () => parent::create($another));
    }

    protected static string $resource = PaginaResource::class;

    protected ?bool $hasUnsavedDataChangesAlert = true;

    #[Locked]
    public ?string $ventaId = null;

    /** Local existente (sin página) al que se asociará la nueva página. */
    #[Locked]
    public ?string $localId = null;

    public function mount(): void
    {
        parent::mount();
        $localId = request()->query('local_id');
        if (is_string($localId)) {
            $local = LocalNegocio::query()->whereKey($localId)->doesntHave('pagina')->first();
            abort_unless($local, 409, 'Este local ya tiene una página.');
            $this->localId = $local->getKey();
            $this->data['nombre_publico'] = $local->nombre_interno;
        }
        $saleId = request()->query('venta_id');
        if (! is_string($saleId)) {
            return;
        }

        $sale = app(BusinessLedger::class)->connection()->table('ventas')->where('id', $saleId)->where('estado', 'borrador')->first();
        abort_unless($sale, 404);
        abort_if($sale->pagina_id, 409, 'Este borrador ya tiene una página.');
        $this->ventaId = $saleId;
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction()->label('Crear página'),
            $this->getCreateAnotherFormAction()->extraAttributes(['class' => 'ct-op-alt']),
            $this->getCancelFormAction(),
        ];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        unset($data['contenido_extra']['place_id']);
        $data['actualizada_por'] = auth()->id();
        $data['activo'] = false;
        $data['estado_comercial'] = 'por_vender';
        if ($this->ventaId) {
            $data['venta_id'] = $this->ventaId;
        }

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $local = $this->localId
            ? LocalNegocio::query()->whereKey($this->localId)->doesntHave('pagina')->lockForUpdate()->firstOrFail()
            : LocalNegocio::query()->create(['nombre_interno' => $data['nombre_publico']]);
        $data['local_id'] = $local->getKey();

        $page = parent::handleRecordCreation($data);

        if ($this->ventaId) {
            app(BusinessLedger::class)->connection()->table('ventas')->where('id', $this->ventaId)
                ->where('estado', 'borrador')->update([
                    'pagina_id' => $page->getKey(),
                    'updated_at' => now(),
                ]);
            app(PageSaleSnapshot::class)->invalidate(app(BusinessLedger::class)->connection());
        }

        return $page;
    }

    protected function getRedirectUrl(): string
    {
        return $this->ventaId
            ? StockTarjetas::getUrl(['venta' => $this->ventaId])
            : PublicacionesSitio::getUrl();
    }
}
