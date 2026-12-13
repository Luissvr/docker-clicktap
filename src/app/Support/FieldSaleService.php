<?php

namespace App\Support;

use App\Models\Pagina;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Venta en terreno: productos que se venden, sus combos de precio y el borrador
 * de cada venta. La usan Ventas y el detalle de una página en Páginas.
 */
class FieldSaleService
{
    /**
     * Productos vendibles en terreno y el total cobrado por cada combo (cantidad => total CLP).
     *
     * @var array<string, array{nombre: string, combos: array<int, int>}>
     */
    public const PRODUCTS = [
        'TAR-GOOGLE' => ['nombre' => 'Tarjeta Google NFC', 'combos' => [1 => 15000, 2 => 20000]],
        'TAR-GOOGLE-QR' => ['nombre' => 'Tarjeta Google NFC + QR', 'combos' => [1 => 15000, 2 => 20000]],
        'ACR-PERSONALIZADO' => ['nombre' => 'Acrílico personalizado', 'combos' => [1 => 20000, 2 => 35000]],
    ];

    /** Modos de cobro de una línea: combo de 1, combo de 2 u otra cantidad con su total. */
    public const MODES = ['una' => 1, 'dos' => 2];

    public function createDraft(): string
    {
        $id = (string) Str::uuid();
        $db = app(BusinessLedger::class)->connection();
        $db->table('ventas')->insert(['id' => $id, 'estado' => 'borrador', 'registrado_por' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        app(PageSaleSnapshot::class)->invalidate($db);
        app(BusinessLedger::class)->invalidateReads();

        return $id;
    }

    public function __construct(private BusinessLedger $ledger) {}

    /**
     * Productos de venta con su id y existencias libres; crea los que falten en el inventario.
     *
     * @return array<string, array{id: ?string, nombre: string, combos: array<int, int>, disponible: ?int}>
     */
    public function catalog(): array
    {
        $db = $this->ledger->connection();
        $rows = $db->table('inventario_productos')->whereIn('sku', array_keys(self::PRODUCTS))->get()->keyBy('sku');
        if ($rows->count() < count(self::PRODUCTS) || $rows->get('TAR-GOOGLE')?->nombre === 'Tarjeta Google') {
            $this->ledger->initializeCatalog();
            $db->table('inventario_productos')->where('sku', 'TAR-GOOGLE')->where('nombre', 'Tarjeta Google')
                ->update(['nombre' => self::PRODUCTS['TAR-GOOGLE']['nombre'], 'updated_at' => now()]);
            $rows = $db->table('inventario_productos')->whereIn('sku', array_keys(self::PRODUCTS))->get()->keyBy('sku');
        }

        $catalog = [];
        foreach (self::PRODUCTS as $sku => $product) {
            $row = $rows->get($sku);
            $catalog[$sku] = $product + [
                'id' => $row?->id,
                'disponible' => $row ? max(0, (int) $row->existencia - (int) $row->reservado_pedidos - (int) $row->reservado_produccion) : null,
            ];
        }

        return $catalog;
    }

    /**
     * Líneas vacías: ningún producto elegido.
     *
     * @return array<string, array{modo: string, cantidad: int, total: int}>
     */
    public function emptyLines(): array
    {
        return array_map(fn (): array => ['modo' => '', 'cantidad' => 1, 'total' => 0], self::PRODUCTS);
    }

    /**
     * Reconstruye las líneas del formulario desde los ítems guardados de una venta.
     *
     * @return array<string, array{modo: string, cantidad: int, total: int}>
     */
    public function linesFor(?string $saleId): array
    {
        $lines = $this->emptyLines();
        if (! $saleId) {
            return $lines;
        }

        $items = $this->ledger->connection()->table('venta_items as vi')
            ->join('inventario_productos as i', 'i.id', '=', 'vi.producto_id')
            ->where('vi.venta_id', $saleId)
            ->groupBy('i.sku')
            ->selectRaw('i.sku, SUM(vi.cantidad) AS cantidad, SUM(vi.cantidad * vi.precio_unitario_clp) AS total')
            ->get();
        foreach ($items as $item) {
            if (! isset($lines[$item->sku])) {
                continue;
            }
            $quantity = (int) $item->cantidad;
            $total = (int) $item->total;
            $combo = self::PRODUCTS[$item->sku]['combos'][$quantity] ?? null;
            $lines[$item->sku] = [
                'modo' => $combo === $total ? array_search($quantity, self::MODES, true) : 'otra',
                'cantidad' => $quantity,
                'total' => $total,
            ];
        }

        return $lines;
    }

    /**
     * Resumen legible de lo vendido: nombre, cantidad y subtotal por producto.
     *
     * @return list<array{nombre: string, cantidad: int, subtotal: int}>
     */
    public function summary(?string $saleId): array
    {
        if (! $saleId) {
            return [];
        }

        return $this->ledger->connection()->table('venta_items as vi')
            ->join('inventario_productos as i', 'i.id', '=', 'vi.producto_id')
            ->where('vi.venta_id', $saleId)
            ->groupBy('i.sku', 'i.nombre')
            ->orderBy('i.sku')
            ->selectRaw('i.sku, i.nombre, SUM(vi.cantidad) AS cantidad, SUM(vi.cantidad * vi.precio_unitario_clp) AS subtotal')
            ->get()
            ->map(fn (object $row): array => [
                'nombre' => self::PRODUCTS[$row->sku]['nombre'] ?? $row->nombre,
                'cantidad' => (int) $row->cantidad,
                'subtotal' => (int) $row->subtotal,
            ])->all();
    }

    /**
     * Cantidad y total de cada producto elegido, validados.
     *
     * @param  array<string, mixed>  $lines
     * @return array<string, array{cantidad: int, total: int, modo: string}>
     */
    public function resolve(array $lines, string $errorKey): array
    {
        $resolved = [];
        foreach (self::PRODUCTS as $sku => $product) {
            $line = is_array($lines[$sku] ?? null) ? $lines[$sku] : [];
            $mode = (string) ($line['modo'] ?? '');
            if ($mode === '') {
                continue;
            }
            if (isset(self::MODES[$mode])) {
                $quantity = self::MODES[$mode];
                $resolved[$sku] = ['cantidad' => $quantity, 'total' => $product['combos'][$quantity], 'modo' => $mode];

                continue;
            }
            if ($mode !== 'otra') {
                throw ValidationException::withMessages(["{$errorKey}.{$sku}" => 'Elige una forma de cobro válida.']);
            }
            $quantity = filter_var($line['cantidad'] ?? null, FILTER_VALIDATE_INT);
            $total = filter_var($line['total'] ?? null, FILTER_VALIDATE_INT);
            if ($quantity === false || $quantity < 1 || $quantity > 1000) {
                throw ValidationException::withMessages(["{$errorKey}.{$sku}" => 'Indica una cantidad de 1 a 1.000 para '.$product['nombre'].'.']);
            }
            if ($total === false || $total < 0 || $total > 100000000) {
                throw ValidationException::withMessages(["{$errorKey}.{$sku}" => 'Indica el total recibido por '.$product['nombre'].'.']);
            }
            $resolved[$sku] = ['cantidad' => $quantity, 'total' => $total, 'modo' => 'personalizada'];
        }

        return $resolved;
    }

    /**
     * Guarda cliente, local y productos de una venta que sigue en borrador.
     *
     * @param  array<string, mixed>  $lines
     */
    public function saveDraft(string $saleId, array $lines, ?string $customer, ?string $local, string $errorKey = 'saleLines'): void
    {
        $resolved = $this->resolve($lines, $errorKey);
        $catalog = $resolved === [] ? [] : $this->catalog();
        $db = $this->ledger->connection();

        $db->transaction(function () use ($db, $saleId, $resolved, $catalog, $customer, $local): void {
            $modes = array_unique(array_column($resolved, 'modo'));
            $updated = $db->table('ventas')->where('id', $saleId)->where('estado', 'borrador')->update([
                'cliente_nombre' => trim((string) $customer) ?: null,
                'local_nombre' => trim((string) $local) ?: null,
                'forma_cobro' => match (true) {
                    $resolved === [] => null,
                    count($resolved) === 1 => reset($modes),
                    default => 'mixta',
                },
                'cantidad_tarjetas' => array_sum(array_column($resolved, 'cantidad')),
                'precio_recibido_clp' => array_sum(array_column($resolved, 'total')),
                'updated_at' => now(),
            ]);
            abort_unless($updated, 409, 'La venta ya no está en borrador.');
            $db->table('venta_items')->where('venta_id', $saleId)->delete();

            $now = now();
            $items = [];
            foreach ($resolved as $sku => ['cantidad' => $quantity, 'total' => $total]) {
                $productId = $catalog[$sku]['id'] ?? null;
                abort_unless($productId, 409, 'El producto no está configurado en el inventario.');
                $unit = intdiv($total, $quantity);
                $remainder = $total % $quantity;
                foreach ([[$quantity - $remainder, $unit], [$remainder, $unit + 1]] as [$units, $price]) {
                    if ($units > 0) {
                        $items[] = [
                            'id' => (string) Str::uuid(), 'venta_id' => $saleId, 'producto_id' => $productId,
                            'cantidad' => $units, 'precio_unitario_clp' => $price,
                            'created_at' => $now, 'updated_at' => $now,
                        ];
                    }
                }
            }
            if ($items !== []) {
                $db->table('venta_items')->insert($items);
            }
        });
    }

    /**
     * Guarda el borrador y lo confirma: descuenta stock y, si tiene página, la marca Vendida.
     *
     * @param  array<string, mixed>  $lines
     */
    public function confirm(string $saleId, array $lines, ?string $customer, ?string $local, string $errorKey = 'saleLines', string $customerKey = 'saleClient'): void
    {
        if (trim((string) $customer) === '') {
            throw ValidationException::withMessages([$customerKey => 'Escribe el nombre del cliente para confirmar la venta.']);
        }
        if ($this->resolve($lines, $errorKey) === []) {
            throw ValidationException::withMessages([$errorKey => 'Elige al menos un producto para confirmar la venta.']);
        }

        $this->saveDraft($saleId, $lines, $customer, $local, $errorKey);
        $this->ledger->confirmFieldSale($saleId);
    }

    /**
     * Venta en borrador enlazada a una página Por vender; reutiliza la que ya exista.
     */
    public function draftForPage(string $pageId): string
    {
        $db = $this->ledger->connection();
        $saleId = $db->transaction(function () use ($db, $pageId): string {
            $page = $db->table('paginas')->where('id', $pageId)->lockForUpdate()->first();
            abort_unless($page && $page->estado_comercial === 'por_vender' && $page->papelera_en === null, 409);
            $existing = $db->table('ventas')->where('pagina_id', $pageId)->first();
            if ($existing) {
                abort_unless($existing->estado === 'borrador', 409);
                if ($page->venta_id !== $existing->id) {
                    $db->table('paginas')->where('id', $pageId)->update(['venta_id' => $existing->id]);
                }

                return $existing->id;
            }
            $id = (string) Str::uuid();
            $db->table('ventas')->insert([
                'id' => $id, 'estado' => 'borrador', 'pagina_id' => $pageId,
                'registrado_por' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('paginas')->where('id', $pageId)->update(['venta_id' => $id]);

            return $id;
        }, 3);
        app(PageSaleSnapshot::class)->invalidate($db);
        CatalogConnection::refreshAfterWrite(CatalogConnection::remoteReads(fn (): Pagina => Pagina::findOrFail($pageId)));

        return $saleId;
    }
}
