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
use App\Support\InventoryBoard;
use App\Support\InventoryReadCache;
use App\Support\PageSaleSnapshot;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

class StockTarjetas extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-square-3-stack-3d';

    protected static ?string $navigationLabel = 'Inventario';

    protected static ?string $slug = 'inventario';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?string $title = 'Inventario';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'filament.pages.stock-tarjetas';

    protected ?string $maxContentWidth = 'full';

    #[Url]
    public string $filtro = 'todo';

    #[Url]
    public string $buscar = '';

    #[Url(as: 'pagina')]
    public int $stockPage = 1;

    #[Url(as: 'venta')]
    public string $openSaleId = '';

    #[Url(as: 'pedido')]
    public string $openOrderId = '';

    public const TABS = ['resumen', 'ventas', 'compras', 'movimientos'];

    public const CATALOG_PER_PAGE = 12;

    /** Portada (''), catálogo de productos o insumos, o registro de movimientos ('ventas'). */
    #[Url(history: true)]
    public string $vista = '';

    /** Producto cuya ficha está abierta. */
    #[Url(as: 'item', history: true)]
    public string $itemId = '';

    #[Url]
    public string $tab = 'resumen';

    #[Url]
    public string $q = '';

    #[Url]
    public string $orden = 'dias';

    #[Url]
    public int $hoja = 1;

    /** Id del producto cuyo precio y aviso se están editando en su ficha. */
    public string $editingProduct = '';

    /** @var array{precio: ?string, minimo: ?string} */
    public array $productSettings = ['precio' => null, 'minimo' => null];

    /** @var array<string, array{modo: string, cantidad: int, total: int}> */
    public array $saleLines = [];

    public string $saleClient = '';

    public string $saleLocal = '';

    public string $rejectionReason = '';

    public ?string $abonoMonto = null;

    public function callMountedAction(array $arguments = []): mixed
    {
        try {
            return parent::callMountedAction($arguments);
        } catch (ValidationException $exception) {
            $prefix = 'mountedActionsData.'.max(0, count($this->mountedActions) - 1).'.';
            $messages = [];
            foreach ($exception->errors() as $field => $errors) {
                $messages[str_starts_with($field, 'mountedActionsData.') ? $field : $prefix.$field] = $errors;
            }
            throw ValidationException::withMessages($messages);
        } catch (\PDOException $exception) {
            report($exception);
            Notification::make()->danger()->persistent()->title('No se pudo confirmar la operación')
                ->body('Los datos siguen en el formulario. Revisa Movimientos antes de reintentar para evitar duplicados.')->send();

            return null;
        }
    }

    public function mount(): void
    {
        $saved = session('stock-navigation', []);
        foreach (['filtro' => 'filtro', 'buscar' => 'buscar'] as $property => $query) {
            if (! request()->has($query) && array_key_exists($property, $saved)) {
                $this->{$property} = $saved[$property];
            }
        }
        if ($this->openSaleId !== '') {
            $this->loadSale();
        }
    }

    public function getViewData(): array
    {
        $this->validate(['filtro' => 'in:'.implode(',', InventoryBoard::FILTERS), 'stockPage' => 'integer|min:1|max:100000']);
        $this->validate(['vista' => 'in:,productos,insumos,ventas', 'tab' => 'in:'.implode(',', self::TABS), 'orden' => 'in:dias,nombre', 'hoja' => 'integer|min:1|max:100000']);
        $board = app(InventoryBoard::class);
        $data = $board->shelf();
        $item = $this->itemId !== '' ? $data['products']->firstWhere('id', $this->itemId) : null;

        return $data + [
            'item' => $item,
            'history' => $item && $this->tab !== 'resumen' ? $board->history($item->id, $this->tab, $this->hoja) : null,
            'catalog' => ! $item && in_array($this->vista, ['productos', 'insumos'], true) ? $this->catalog($data['products']) : null,
            'pending' => ! $item && $this->vista === '' ? $board->pending() : null,
            'feed' => ! $item && $this->vista === 'ventas' ? $board->feed($this->filtro, $this->buscar, $this->stockPage) : null,
            'orderDetail' => $this->openOrderId !== '' ? $board->order($this->openOrderId) : null,
            'saleDetail' => $this->openSaleId !== '' ? $this->saleDetail() : null,
        ];
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['q', 'orden'], true)) {
            $this->hoja = 1;
        }
        if (in_array($property, ['filtro', 'buscar'], true)) {
            $this->stockPage = 1;
            session()->put('stock-navigation', ['filtro' => $this->filtro, 'buscar' => $this->buscar]);
        }
    }

    /**
     * @return array{rows: Collection, pages: int}
     */
    private function catalog(Collection $products): array
    {
        $term = mb_strtolower(trim($this->q));
        $rows = $products->filter(fn (object $p): bool => ($p->tipo === 'insumo') === ($this->vista === 'insumos')
            && ($term === '' || str_contains(mb_strtolower($p->nombre.' '.$p->sku), $term)));
        if ($this->orden === 'dias') {
            // Primero lo agotado, después lo que antes se acaba; sin datos al final.
            $rows = $rows->sortBy(fn (object $p): array => [$p->libre === 0 ? 0 : 1, $p->dias ?? PHP_INT_MAX, $p->nombre]);
        }
        $pages = max(1, (int) ceil($rows->count() / self::CATALOG_PER_PAGE));
        $this->hoja = min($this->hoja, $pages);

        return ['rows' => $rows->forPage($this->hoja, self::CATALOG_PER_PAGE)->values(), 'pages' => $pages];
    }

    public function show(string $vista): void
    {
        $this->vista = $vista;
        $this->itemId = $this->q = $this->editingProduct = '';
        $this->hoja = 1;
    }

    public function openItem(string $id): void
    {
        $this->itemId = $id;
        $this->tab = 'resumen';
        $this->hoja = 1;
        $this->editingProduct = '';
    }

    public function showTab(string $tab): void
    {
        $this->tab = $tab;
        $this->hoja = 1;
    }

    public function setFilter(string $filter): void
    {
        abort_unless(in_array($filter, InventoryBoard::FILTERS, true), 404);
        $this->filtro = $filter;
        $this->vista = 'ventas';
        $this->itemId = '';
        $this->updated('filtro');
    }

    public function refreshStock(): void
    {
        app(BusinessLedger::class)->invalidateReads();
    }

    public function openOrder(string $id): void
    {
        $this->closeDetail();
        $this->openOrderId = $id;
    }

    public function openSale(string $id): void
    {
        $this->closeDetail();
        $this->openSaleId = $id;
        $this->loadSale();
    }

    public function closeDetail(): void
    {
        $this->openSaleId = $this->openOrderId = '';
        $this->abonoMonto = null;
        $this->rejectionReason = '';
        $this->resetErrorBag();
    }

    public function editProduct(string $id): void
    {
        $product = app(InventoryBoard::class)->shelf()['products']->firstWhere('id', $id);
        abort_unless($product, 404);
        $this->resetErrorBag();
        $this->productSettings = ['precio' => $product->precio_clp === null ? null : (string) $product->precio_clp, 'minimo' => (string) $product->minimo];
        $this->editingProduct = $id;
    }

    public function saveProductSettings(): void
    {
        $data = $this->validate([
            'productSettings.precio' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'productSettings.minimo' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ], attributes: ['productSettings.precio' => 'precio', 'productSettings.minimo' => 'mínimo'])['productSettings'];
        abort_if($this->editingProduct === '', 404);
        app(BusinessLedger::class)->updateProductSettings($this->editingProduct, $this->nullableInt($data['precio'] ?? null), (int) $data['minimo']);
        $this->editingProduct = '';
        Notification::make()->success()->title('Producto actualizado')->send();
    }

    public function createSale(): void
    {
        $id = (string) Str::uuid();
        $db = app(BusinessLedger::class)->connection();
        $db->table('ventas')->insert(['id' => $id, 'estado' => 'borrador', 'registrado_por' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        app(PageSaleSnapshot::class)->invalidate($db);
        app(BusinessLedger::class)->invalidateReads();
        $this->openSale($id);
    }

    public function saveSale(): void
    {
        $this->validateSaleNames();
        app(FieldSaleService::class)->saveDraft($this->draftId(), $this->saleLines, $this->saleClient, $this->saleLocal);
        app(BusinessLedger::class)->invalidateReads();
        Notification::make()->success()->title('Borrador guardado')->send();
    }

    public function confirmSale(): void
    {
        $this->resetErrorBag();
        $this->validateSaleNames();
        $sales = app(FieldSaleService::class);
        $sales->resolve($this->saleLines, 'saleLines');
        try {
            $sales->confirm($this->draftId(), $this->saleLines, $this->saleClient, $this->saleLocal);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            if (isset($errors['venta']) || isset($errors['cantidad']) || isset($errors['producto_id'])) {
                throw ValidationException::withMessages(['saleLines' => collect($errors)->flatten()->first()]);
            }

            throw $exception;
        }
        app(BusinessLedger::class)->invalidateReads();
        Notification::make()->success()->title('Venta confirmada')->body('Se descontó el stock.')->send();
    }

    public function deleteDraft(): void
    {
        $db = app(BusinessLedger::class)->connection();
        $saleId = $this->draftId();
        $pageId = $db->transaction(function () use ($db, $saleId): ?string {
            $sale = $db->table('ventas')->where('id', $saleId)->where('estado', 'borrador')->lockForUpdate()->first();
            abort_unless($sale, 403);
            if ($sale->pagina_id) {
                $db->table('paginas')->where('id', $sale->pagina_id)->where('venta_id', $sale->id)->update(['venta_id' => null]);
            }
            $db->table('ventas')->where('id', $sale->id)->delete();

            return $sale->pagina_id;
        });
        app(PageSaleSnapshot::class)->invalidate($db);
        app(BusinessLedger::class)->invalidateReads();
        if ($pageId) {
            CatalogConnection::refreshAfterWrite(CatalogConnection::remoteReads(fn (): Pagina => Pagina::findOrFail($pageId)));
        }
        $this->closeDetail();
        Notification::make()->success()->title('Borrador eliminado')->send();
    }

    public function rejectSale(): void
    {
        abort_unless($this->openSaleId !== '', 404);
        $page = app(RejectSaleAction::class)->handle(auth()->user(), $this->openSaleId, $this->rejectionReason);
        app(BusinessLedger::class)->invalidateReads();
        $this->rejectionReason = '';
        Notification::make()->warning()
            ->title($page ? 'Página desactivada; retirada pública pendiente' : 'Venta marcada como no concretada')
            ->body($page ? 'Consulta Páginas para seguir la retirada. No se ajustaron pagos ni tarjetas entregadas.' : 'Se conservó el historial de la venta.')
            ->send();
    }

    public function deliver(string $id): void
    {
        app(BusinessLedger::class)->fulfillOrder($id, 'entrega:'.$id);
        Notification::make()->success()->title('Pedido entregado')->body('Se descontó el stock.')->send();
    }

    public function cancel(string $id): void
    {
        app(BusinessLedger::class)->cancelOrder($id, 'cancelacion:'.$id);
        Notification::make()->success()->title('Pedido cancelado')->body('Las unidades reservadas volvieron a quedar libres.')->send();
    }

    public function registrarAbono(string $orderId): void
    {
        $monto = $this->validate(['abonoMonto' => ['required', 'integer', 'min:1']], attributes: ['abonoMonto' => 'monto'])['abonoMonto'];
        app(BusinessLedger::class)->orderPayment($orderId, (int) $monto, now('America/Santiago')->toDateString(), 'abono:'.$orderId.':'.Str::uuid());
        $this->abonoMonto = null;
        Notification::make()->success()->title('Abono registrado en caja')->send();
    }

    public function refund(string $orderId): void
    {
        $order = app(InventoryBoard::class)->order($orderId)['order'] ?? null;
        abort_unless($order && $order->pagado_clp > 0, 404);
        app(BusinessLedger::class)->orderPayment($orderId, $order->pagado_clp, now('America/Santiago')->toDateString(), 'reembolso:'.$orderId.':'.Str::uuid(), true);
        Notification::make()->success()->title('Devolución registrada en caja')->send();
    }

    private function loadSale(): void
    {
        $this->resetErrorBag();
        $sale = app(BusinessLedger::class)->connection()->table('ventas')->where('id', $this->openSaleId)->first();
        if (! $sale) {
            $this->openSaleId = '';

            return;
        }
        $this->saleLines = app(FieldSaleService::class)->linesFor($sale->estado === 'borrador' ? $sale->id : null);
        $this->saleClient = (string) ($sale->cliente_nombre ?? '');
        $this->saleLocal = (string) ($sale->local_nombre ?? '');
    }

    /**
     * @return array{sale: object, catalog: ?array, summary: array, document: mixed}|null
     */
    private function saleDetail(): ?array
    {
        $db = app(BusinessLedger::class)->connection();
        $sale = $db->table('ventas as v')->leftJoin('paginas as p', 'p.id', '=', 'v.pagina_id')
            ->where('v.id', $this->openSaleId)->select('v.*', 'p.nombre_publico as pagina_nombre')->first();
        if (! $sale) {
            return null;
        }
        $sales = app(FieldSaleService::class);
        $document = null;
        if ($sale->estado === 'confirmada' && TablasContables::disponibles()) {
            $document = CacheContable::recordar('venta-doc:'.$sale->id, fn (): ?Documento => Documento::query()->vigentes()->where('venta_id', $sale->id)->first());
        }

        return [
            'sale' => $sale,
            'catalog' => $sale->estado === 'borrador' ? $sales->catalog() : null,
            'summary' => $sales->summary($sale->id),
            'document' => $document,
        ];
    }

    private function validateSaleNames(): void
    {
        $this->validate([
            'saleClient' => ['nullable', 'string', 'max:255'],
            'saleLocal' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function draftId(): string
    {
        abort_unless($this->openSaleId !== '', 404);

        return $this->openSaleId;
    }

    private function productForm(): array
    {
        return [
            TextInput::make('nombre')->label('Nombre del producto')->required()->maxLength(255),
            TextInput::make('sku')->label('SKU / código único')->required()->maxLength(80)->regex('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/'),
            Select::make('tipo')->label('Tipo')->options(['terminado' => 'Producto terminado', 'insumo' => 'Insumo'])->default('terminado')->native()->required(),
            Toggle::make('vendible')->label('Disponible para vender')->default(true),
            TextInput::make('precio_clp')->label('Precio de venta CLP')->numeric()->integer()->minValue(0)->maxValue(2147483647),
            TextInput::make('minimo')->label('Avisar al llegar a estas unidades')->numeric()->integer()->minValue(0)->maxValue(2147483647)->default(0)->required(),
        ];
    }

    public function productoAction(): Action
    {
        return Action::make('producto')->label('Crear producto')->modalSubmitActionLabel('Crear producto')->modalDescription('Crea el producto y después registra una compra para ingresar sus existencias.')
            ->form($this->productForm())->action(function (array $data): void {
                app(BusinessLedger::class)->createProduct($data);
                Notification::make()->success()->title('Producto creado')->send();
            });
    }

    public function pagarCompraAction(): Action
    {
        return Action::make('pagarCompra')->label('Registrar pago de compra')->form([
            TextInput::make('monto_clp')->label('Importe pagado CLP')->numeric()->integer()->minValue(1)->required(),
            DatePicker::make('fecha')->label('Fecha')->default(now('America/Santiago')->toDateString())->required(),
            Hidden::make('clave_operacion')->default(fn (): string => (string) Str::uuid()),
        ])->action(function (array $data, array $arguments): void {
            app(BusinessLedger::class)->payPurchase($arguments['compra'], (int) $data['monto_clp'], $data['fecha'], $data['clave_operacion']);
            Notification::make()->success()->title('Pago registrado en caja')->send();
        });
    }

    public function entradaAction(): Action
    {
        return Action::make('entrada')->label('Registrar compra')->modalSubmitActionLabel('Registrar compra')->fillForm(fn (array $arguments): array => ['producto_id' => $arguments['producto'] ?? null, 'pagado_clp' => 0, 'fecha' => now('America/Santiago')->toDateString(), 'clave_operacion' => (string) Str::uuid()])->form([
            Select::make('producto_id')->label('Producto')->options(fn (): array => $this->productOptions())->required()->searchable()
                ->createOptionForm($this->productForm())
                ->createOptionUsing(fn (array $data): string => app(BusinessLedger::class)->createProduct($data)),
            TextInput::make('cantidad')->numeric()->integer()->minValue(1)->required(),
            TextInput::make('costo_total_clp')->label('Costo total CLP')->helperText('Déjalo vacío si todavía no conoces el costo.')->numeric()->integer()->minValue(0),
            TextInput::make('pagado_clp')->label('Pagado CLP')->numeric()->integer()->minValue(0)->default(0)->required(),
            TextInput::make('proveedor')->maxLength(255),
            TextInput::make('documento')->label('Comprobante / referencia')->maxLength(255),
            DatePicker::make('fecha')->default(now('America/Santiago')->toDateString())->required(),
            Hidden::make('clave_operacion')->default(fn (): string => (string) Str::uuid()),
        ])->action(function (array $data): void {
            app(BusinessLedger::class)->receive($data['producto_id'], (int) $data['cantidad'], $this->nullableInt($data['costo_total_clp'] ?? null), (int) $data['pagado_clp'], $data['proveedor'] ?? null, $data['documento'] ?? null, $data['fecha'], $data['clave_operacion']);
            Notification::make()->success()->title('Compra registrada')->send();
        });
    }

    public function reservarAction(): Action
    {
        return Action::make('reservar')->label('Registrar pedido o reserva')->modalDescription('Una venta por WhatsApp, Mercado Libre u otro canal que entregarás después. Sus unidades quedan reservadas.')->modalSubmitActionLabel('Registrar pedido')->form([
            Select::make('producto_id')->label('Producto vendible')->options(fn (): array => $this->productOptions(true))->required()->searchable(),
            TextInput::make('cantidad')->numeric()->integer()->minValue(1)->required(),
            TextInput::make('precio_unitario_clp')->label('Precio por unidad CLP')->numeric()->integer()->minValue(0)->required(),
            TextInput::make('cliente')->label('Cliente / referencia')->maxLength(255),
            Select::make('canal')->options([
                'directo' => 'Directo',
                'whatsapp' => 'WhatsApp',
                'mercadolibre' => 'Mercado Libre',
                'marketplace' => 'Marketplace',
            ])->default('directo')->required(),
            TextInput::make('referencia_externa')->label('Referencia externa / folio')->maxLength(255),
            DatePicker::make('reservado_hasta')->label('Revisar reserva el día')->helperText('Fecha informativa de seguimiento comercial.'),
            TextInput::make('abono_inicial_clp')->label('Abono inicial recibido CLP')->numeric()->integer()->minValue(0)->default(0)->helperText('Si el cliente paga un anticipo al reservar, se registra automáticamente en caja.'),
            Hidden::make('clave_operacion')->default(fn (): string => (string) Str::uuid()),
        ])->action(function (array $data): void {
            $ledger = app(BusinessLedger::class);
            $ledger->connection()->transaction(function () use ($ledger, $data): void {
                $orderId = $ledger->reserveOrder($data['producto_id'], (int) $data['cantidad'], (int) $data['precio_unitario_clp'], $data['cliente'] ?? null, $data['canal'], $data['referencia_externa'] ?? null, $data['reservado_hasta'] ?? null, $data['clave_operacion']);
                if (! empty($data['abono_inicial_clp']) && (int) $data['abono_inicial_clp'] > 0) {
                    $ledger->orderPayment($orderId, (int) $data['abono_inicial_clp'], now('America/Santiago')->toDateString(), $data['clave_operacion'].':abono');
                }
            });
            Notification::make()->success()->title('Pedido registrado')->send();
        });
    }

    public function producirAction(): Action
    {
        return Action::make('producir')->label('Fabricar acrílicos')
            ->modalDescription('Cada acrílico personalizado usa un acrílico sin NFC y un chip NFC.')
            ->modalSubmitActionLabel('Fabricar')
            ->form([
                Placeholder::make('receta')->hiddenLabel()->content(function (): HtmlString {
                    $products = app(InventoryBoard::class)->shelf()['products']->keyBy('sku');
                    $base = $products->get('ACR-BASE');
                    $chip = $products->get('NFC-CHIP');

                    return new HtmlString(view('filament.pages.partials.inventario-receta', [
                        'bases' => $base->libre ?? 0,
                        'apartados' => $chip->reservado_produccion ?? 0,
                        'libres' => $chip->libre ?? 0,
                    ])->render());
                }),
                TextInput::make('cantidad')->label('Cantidad')->numeric()->integer()->minValue(1)->default(1)->required()
                    ->helperText(fn (): string => 'Puedes fabricar hasta '.app(InventoryBoard::class)->shelf()['capacity'].'. Si faltan chips apartados, se apartan de los libres en el mismo paso.'),
                TextInput::make('impresion_clp')->label('Costo total de impresión CLP')->helperText('Vacío si aún no lo sabes. Si fue gratis, escribe 0.')->numeric()->integer()->minValue(0),
                Toggle::make('impresion_pagada')->label('Ya pagué la impresión con dinero de caja')->default(false),
                DatePicker::make('fecha')->label('Fecha del pago')->default(now('America/Santiago')->toDateString())->required(),
                Hidden::make('clave_operacion')->default(fn (): string => (string) Str::uuid()),
            ])->action(function (array $data): void {
                $ledger = app(BusinessLedger::class);
                $quantity = (int) $data['cantidad'];
                $ledger->connection()->transaction(function () use ($ledger, $data, $quantity): void {
                    $chip = $ledger->connection()->table('inventario_productos')->where('sku', 'NFC-CHIP')->first();
                    $missing = $quantity - (int) ($chip->reservado_produccion ?? 0);
                    if ($missing > 0) {
                        $ledger->reserveProduction($missing, $data['clave_operacion'].':apartado');
                    }
                    $ledger->produce($quantity, $this->nullableInt($data['impresion_clp'] ?? null), (bool) $data['impresion_pagada'], $data['fecha'], $data['clave_operacion']);
                });
                Notification::make()->success()->title($quantity === 1 ? '1 acrílico fabricado' : $quantity.' acrílicos fabricados')->send();
            });
    }

    public function apartarChipsAction(): Action
    {
        return Action::make('apartarChips')->label('Apartar chips')->color('gray')->form([
            TextInput::make('cantidad')->label('Cantidad de chips a apartar')->numeric()->integer()->minValue(1)->default(20)->helperText('Los aparta para producción de acrílicos sin consumirlos aún.')->required(),
            Hidden::make('clave_operacion')->default(fn (): string => (string) Str::uuid()),
        ])->action(function (array $data): void {
            app(BusinessLedger::class)->reserveProduction((int) $data['cantidad'], $data['clave_operacion']);
            Notification::make()->success()->title('Chips apartados para producción')->send();
        });
    }

    public function liberarChipsAction(): Action
    {
        return Action::make('liberarChips')->label('Liberar chips')->color('gray')->form([
            TextInput::make('cantidad')->label('Cantidad a devolver a venta libre')->numeric()->integer()->minValue(1)->required(),
            Hidden::make('clave_operacion')->default(fn (): string => (string) Str::uuid()),
        ])->action(function (array $data): void {
            app(BusinessLedger::class)->reserveProduction((int) $data['cantidad'], $data['clave_operacion'], true);
            Notification::make()->success()->title('Chips liberados para venta libre')->send();
        });
    }

    public function ajusteAction(): Action
    {
        return Action::make('ajuste')->label('Ajustar conteo')->modalSubmitActionLabel('Ajustar')->fillForm(fn (array $arguments): array => ['producto_id' => $arguments['producto'] ?? null, 'sentido' => 'merma', 'clave_operacion' => (string) Str::uuid()])->color('gray')->form([
            Select::make('producto_id')->label('Producto')->options(fn (): array => $this->productOptions())->required(),
            Radio::make('sentido')->label('Sentido del ajuste')->options([
                'merma' => 'Disminución / Merma (-)',
                'positivo' => 'Incremento / Recuento (+)',
            ])->default('merma')->required(),
            TextInput::make('cantidad')->numeric()->integer()->minValue(1)->required(),
            TextInput::make('motivo')->label('Motivo obligatorio')->helperText('Describe la causa (ej. chip defectuoso, conteo físico, rotura).')->required()->maxLength(255),
            Hidden::make('clave_operacion')->default(fn (): string => (string) Str::uuid()),
        ])->action(function (array $data): void {
            $diff = $data['sentido'] === 'merma' ? -((int) $data['cantidad']) : (int) $data['cantidad'];
            app(BusinessLedger::class)->adjust($data['producto_id'], $diff, $data['motivo'], $data['clave_operacion']);
            Notification::make()->success()->title('Ajuste de stock registrado')->send();
        });
    }

    private function productOptions(bool $saleable = false): array
    {
        $connection = app(BusinessLedger::class)->connection();

        return app(InventoryReadCache::class)->remember($connection, 'product-options:'.(int) $saleable, function () use ($connection, $saleable): array {
            return $connection->table('inventario_productos')->where('activo', true)
                ->when($saleable, fn ($query) => $query->where('vendible', true))
                ->orderBy('nombre')->pluck('nombre', 'id')->all();
        });
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
