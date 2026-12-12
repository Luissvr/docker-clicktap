<?php

namespace App\Filament\Pages;

use App\Actions\RejectSaleAction;
use App\Models\Contabilidad\Documento;
use App\Models\Pagina;
use App\Support\BusinessLedger;
use App\Support\CatalogConnection;
use App\Support\Contabilidad\CacheContable;
use App\Support\Contabilidad\TablasContables;
use App\Support\FieldSaleService;
use App\Support\PageSaleSnapshot;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Str;

class Ventas extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Ventas';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?string $title = 'Ventas';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'filament.pages.ventas';

    protected ?string $maxContentWidth = 'full';

    public ?string $ventaId = null;

    public array $data = [];

    public string $rejectionReason = '';

    /** @var array<string, array{modo: string, cantidad: int, total: int}> */
    public array $saleLines = [];

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('cliente_nombre')
                ->label('Cliente')
                ->placeholder('Escribe el nombre del cliente')
                ->maxLength(255),
            TextInput::make('local_nombre')
                ->label('Local o negocio (opcional)')
                ->placeholder('Escribe el nombre del local o negocio')
                ->maxLength(255),
        ])->statePath('data');
    }

    public function mount(?string $venta = null): void
    {
        $venta ??= request()->query('venta');
        abort_if($venta !== null && ! is_string($venta), 404);

        $this->ventaId = $venta;
        $sale = $venta ? $this->sale($venta) : null;
        abort_if($sale && $sale->estado === 'eliminada', 404);

        $this->data = [
            'cliente_nombre' => $sale->cliente_nombre ?? '',
            'local_nombre' => $sale->local_nombre ?? '',
        ];
        $this->saleLines = app(FieldSaleService::class)->linesFor($sale?->id);

        $this->form->fill($this->data);
    }

    public function getViewData(): array
    {
        if ($this->ventaId) {
            $db = app(BusinessLedger::class)->connection();
            $itemTotals = $db->table('venta_items')
                ->selectRaw('venta_id, SUM(cantidad * precio_unitario_clp) AS total_clp')
                ->groupBy('venta_id');
            $sale = $db->table('ventas as v')
                ->leftJoin('paginas as p', 'p.id', '=', 'v.pagina_id')
                ->leftJoinSub($itemTotals, 'it', 'it.venta_id', '=', 'v.id')
                ->where('v.id', $this->ventaId)
                ->selectRaw('v.*, p.nombre_publico AS pagina_nombre, COALESCE(NULLIF(v.precio_recibido_clp, 0), it.total_clp, 0) AS total_clp')
                ->first();
            abort_unless($sale, 404);

            $sales = app(FieldSaleService::class);

            return [
                'sale' => $sale,
                'saleCatalog' => $sale->estado === 'borrador' ? $sales->catalog() : null,
                'saleSummary' => $sales->summary($sale->id),
                'pageId' => $sale->pagina_id,
                'pageName' => $sale->pagina_nombre,
                'documents' => $this->taxDocuments([$sale->id]),
            ];
        }

        $db = app(BusinessLedger::class)->connection();
        $itemTotals = $db->table('venta_items')
            ->selectRaw('venta_id, SUM(cantidad * precio_unitario_clp) AS total_clp')
            ->groupBy('venta_id');
        $query = $db->table('ventas as v')
            ->leftJoin('paginas as p', 'p.id', '=', 'v.pagina_id')
            ->leftJoinSub($itemTotals, 'it', 'it.venta_id', '=', 'v.id')
            ->selectRaw('v.*, p.nombre_publico AS pagina_nombre, COALESCE(NULLIF(v.precio_recibido_clp, 0), it.total_clp, 0) AS total_clp')
            ->orderByRaw("CASE WHEN v.estado = 'borrador' THEN 0 ELSE 1 END")
            ->orderByDesc('v.created_at');

        $sales = $query->limit(100)->get();

        return ['sale' => null, 'sales' => $sales, 'documents' => $this->taxDocuments($sales->pluck('id')->all())];
    }

    public function createSale(): void
    {
        $id = (string) Str::uuid();
        $db = app(BusinessLedger::class)->connection();
        $db->table('ventas')->insert([
            'id' => $id,
            'estado' => 'borrador',
            'registrado_por' => auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(PageSaleSnapshot::class)->invalidate($db);

        $this->redirect(static::getUrl(['venta' => $id]), navigate: true);
    }

    public function saveDraft(): void
    {
        $data = $this->validatedSaleData();
        app(FieldSaleService::class)->saveDraft($this->draftId(), $this->saleLines, $data['cliente_nombre'] ?? null, $data['local_nombre'] ?? null);

        Notification::make()->success()->title('Borrador guardado')->send();
    }

    public function confirmSale(): void
    {
        $saleId = $this->draftId();
        $data = $this->validatedSaleData();
        app(FieldSaleService::class)->confirm($saleId, $this->saleLines, $data['cliente_nombre'] ?? null, $data['local_nombre'] ?? null, customerKey: 'data.cliente_nombre');

        Notification::make()->success()->title('Venta confirmada y stock descontado')->send();
        $this->redirect(static::getUrl(['venta' => $saleId]), navigate: true);
    }

    public function deleteDraft(): void
    {
        $db = app(BusinessLedger::class)->connection();
        $pageId = $db->transaction(function () use ($db): ?string {
            $sale = $db->table('ventas')->where('id', $this->draftId())->where('estado', 'borrador')->lockForUpdate()->first();
            abort_unless($sale, 403);
            if ($sale->pagina_id) {
                $db->table('paginas')->where('id', $sale->pagina_id)->where('venta_id', $sale->id)->update(['venta_id' => null]);
            }
            $db->table('ventas')->where('id', $sale->id)->delete();

            return $sale->pagina_id;
        });
        app(PageSaleSnapshot::class)->invalidate($db);
        if ($pageId) {
            CatalogConnection::refreshAfterWrite(CatalogConnection::remoteReads(fn (): Pagina => Pagina::findOrFail($pageId)));
        }

        Notification::make()->success()->title('Borrador eliminado')->send();
        $this->redirect(static::getUrl(), navigate: true);
    }

    public function rejectSale(): void
    {
        abort_unless($this->ventaId, 404);
        $page = app(RejectSaleAction::class)->handle(auth()->user(), $this->ventaId, $this->rejectionReason);

        Notification::make()
            ->warning()
            ->title($page ? 'Página desactivada; retirada pública pendiente' : 'Venta marcada como no concretada')
            ->body($page ? 'Consulta Publicaciones para seguir la retirada. No se ajustaron pagos ni tarjetas entregadas.' : 'Se conservó el historial de la venta.')
            ->send();

        $this->redirect($page
            ? PublicacionesSitio::getUrl(['search' => $page->slug])
            : static::getUrl(['venta' => $this->ventaId]), navigate: true);
    }

    /**
     * @return array{cliente_nombre?: ?string, local_nombre?: ?string}
     */
    private function validatedSaleData(): array
    {
        return $this->validate([
            'data.cliente_nombre' => ['nullable', 'string', 'max:255'],
            'data.local_nombre' => ['nullable', 'string', 'max:255'],
        ])['data'];
    }

    /**
     * Documento tributario vigente de cada venta, si el módulo contable ya está instalado.
     *
     * @param  list<string>  $saleIds
     * @return array<string, Documento>
     */
    private function taxDocuments(array $saleIds): array
    {
        if ($saleIds === [] || ! TablasContables::disponibles()) {
            return [];
        }

        sort($saleIds);

        return CacheContable::recordar('ventas:'.md5(implode(',', $saleIds)), fn (): array => Documento::query()->vigentes()->whereIn('venta_id', $saleIds)->get()->keyBy('venta_id')->all());
    }

    private function sale(string $id): object
    {
        $sale = app(BusinessLedger::class)->connection()->table('ventas')->where('id', $id)->first();
        abort_unless($sale, 404);

        return $sale;
    }

    private function draftId(): string
    {
        abort_unless($this->ventaId, 404);

        return $this->ventaId;
    }
}
