<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Lecturas de Inventario: productos con métricas, pendientes, movimientos e historial por producto.
 *
 * Todas pasan por {@see InventoryReadCache}, que se invalida tras cada operación del ledger.
 */
class InventoryBoard
{
    public const FILTERS = ['todo', 'ventas', 'pedidos', 'compras', 'fabricacion', 'ajustes'];

    public const PER_PAGE = 10;

    /** Ventana de las métricas y mínimo de unidades usadas para proyectar sin inventar. */
    public const WINDOW_DAYS = 30;

    public const MIN_SAMPLE = 3;

    public function __construct(private BusinessLedger $ledger) {}

    private function db(): Connection
    {
        return $this->ledger->connection();
    }

    /**
     * Cada producto trae sus métricas de 30 días: para cuántos días alcanza, cuánto comprar para cubrir
     * un mes y cuánto se ganó (nulo si alguna venta no tiene costo).
     *
     * @return array{products: Collection, capacity: int, readAt: string}
     */
    public function shelf(): array
    {
        return app(InventoryReadCache::class)->remember($this->db(), 'board:shelf', function (): array {
            $products = $this->db()->table('inventario_productos')->where('activo', true)->orderBy('nombre')->get()
                ->map(function (object $product): object {
                    $product->libre = max(0, $product->existencia - $product->reservado_pedidos - $product->reservado_produccion);
                    $product->bajo = $product->minimo > 0 && $product->libre <= $product->minimo;

                    return $product;
                });
            $this->addMetrics($products);
            $bySku = $products->keyBy('sku');
            $base = $bySku->get('ACR-BASE');
            $chip = $bySku->get('NFC-CHIP');
            $capacity = $base && $chip ? min($base->libre, $chip->reservado_produccion + $chip->libre) : 0;

            return [
                'products' => $products->sortBy(fn (object $p): string => ($p->tipo === 'insumo' ? '1' : '0').$p->nombre)->values(),
                'capacity' => $capacity,
                'readAt' => now()->toIso8601String(),
            ];
        });
    }

    private function addMetrics(Collection $products): void
    {
        $since = now()->subDays(self::WINDOW_DAYS);
        $used = $this->db()->table('inventario_movimientos')
            ->whereIn('tipo', ['venta_entregada', 'consumo_produccion'])->where('created_at', '>=', $since)
            ->selectRaw('producto_id, -SUM(cambio_existencia) AS usados')->groupBy('producto_id')->pluck('usados', 'producto_id');
        $sales = $this->db()->table('inventario_pedidos')->where('estado', 'entregado')->where('entregado_en', '>=', $since)
            ->selectRaw('producto_id, SUM(cantidad) AS unidades, SUM(cantidad * precio_unitario_clp) AS ingresos, SUM(costo_vendido_clp) AS costo, SUM(CASE WHEN costo_vendido_clp IS NULL THEN 1 ELSE 0 END) AS sin_costo')
            ->groupBy('producto_id')->get()->keyBy('producto_id');

        $products->each(function (object $product) use ($used, $sales): void {
            $product->foto = match ($product->sku) {
                'TAR-GOOGLE', 'TAR-GOOGLE-QR' => 'tarjeta-google.png',
                'NFC-CHIP' => 'chip-nfc.jpg',
                'ACR-BASE', 'ACR-PERSONALIZADO' => 'acrilico.png',
                default => null,
            };
            // Un insumo apartado sigue disponible para fabricar, así que también cubre días.
            $cover = $product->tipo === 'insumo' ? $product->libre + $product->reservado_produccion : $product->libre;
            $product->usados = (int) ($used[$product->id] ?? 0);
            $enough = $product->usados >= self::MIN_SAMPLE;
            $product->dias = $enough ? intdiv($cover * self::WINDOW_DAYS, $product->usados) : null;
            $product->sugerido = $enough ? max(0, $product->usados - $cover) : null;

            $sale = $sales->get($product->id);
            $known = $sale && (int) $sale->sin_costo === 0;
            $product->vendidos = (int) ($sale->unidades ?? 0);
            $product->ganancia = $known ? (int) $sale->ingresos - (int) $sale->costo : null;
            $product->ganancia_unidad = $known && $product->vendidos > 0 ? intdiv($product->ganancia, $product->vendidos) : null;
        });
    }

    /**
     * Historial de un producto, de 10 en 10: ventas entregadas, compras o movimientos de stock.
     *
     * @return array{rows: Collection, hasMore: bool}
     */
    public function history(string $productId, string $kind, int $page = 1): array
    {
        return app(InventoryReadCache::class)->remember($this->db(), 'board:history:'.json_encode([$productId, $kind, $page]), function () use ($productId, $kind, $page): array {
            $query = match ($kind) {
                'ventas' => $this->db()->table('inventario_pedidos')->where('estado', 'entregado')->orderByDesc('entregado_en'),
                'compras' => $this->db()->table('inventario_compras')->orderByDesc('created_at'),
                // La venta en terreno reserva y entrega a la vez: esa reserva solo duplica la venta.
                default => $this->db()->table('inventario_movimientos')->orderByDesc('created_at')
                    ->where(fn (Builder $query) => $query->where('tipo', '!=', 'reserva_pedido')->orWhere('clave_operacion', 'not like', 'venta-calle:%')),
            };
            $rows = $query->where('producto_id', $productId)->orderBy('id')
                ->offset((max(1, $page) - 1) * self::PER_PAGE)->limit(self::PER_PAGE + 1)->get();

            return ['rows' => $rows->take(self::PER_PAGE)->values(), 'hasMore' => $rows->count() > self::PER_PAGE];
        });
    }

    /**
     * Lo que pide acción: ventas en preparación, pedidos por entregar, compras por pagar y productos sin stock.
     *
     * @return array{drafts: Collection, orders: Collection, purchases: Collection}
     */
    public function pending(): array
    {
        return app(InventoryReadCache::class)->remember($this->db(), 'board:pending', function (): array {
            $db = $this->db();
            $itemTotals = $db->table('venta_items')->selectRaw('venta_id, SUM(cantidad) AS unidades, SUM(cantidad * precio_unitario_clp) AS total_clp')->groupBy('venta_id');
            $drafts = $db->table('ventas as v')->leftJoinSub($itemTotals, 'it', 'it.venta_id', '=', 'v.id')
                ->leftJoin('paginas as pg', 'pg.id', '=', 'v.pagina_id')
                ->where('v.estado', 'borrador')
                ->selectRaw('v.id, v.cliente_nombre, v.local_nombre, v.created_at, pg.nombre_publico AS pagina_nombre, COALESCE(it.unidades, 0) AS unidades, COALESCE(it.total_clp, 0) AS total_clp')
                ->orderByDesc('v.created_at')->limit(20)->get();

            $orders = $this->ordersQuery()->where('p.estado', 'reservado')->orderBy('p.created_at')->limit(20)->get()
                ->map(fn (object $order): object => $this->withBalance($order));

            $purchases = $db->table('inventario_compras as c')->join('inventario_productos as i', 'i.id', '=', 'c.producto_id')
                ->whereNotNull('c.costo_total_clp')->whereColumn('c.pagado_clp', '<', 'c.costo_total_clp')
                ->select('c.id', 'c.cantidad', 'c.costo_total_clp', 'c.pagado_clp', 'c.proveedor', 'c.fecha', 'i.nombre as producto_nombre')
                ->orderBy('c.fecha')->limit(20)->get();

            return ['drafts' => $drafts, 'orders' => $orders, 'purchases' => $purchases];
        });
    }

    /**
     * Registro único de ventas, pedidos, compras, fabricación y ajustes, del más reciente al más antiguo.
     *
     * @return array{rows: Collection, hasMore: bool}
     */
    public function feed(string $filter = 'todo', string $search = '', int $page = 1): array
    {
        $filter = in_array($filter, self::FILTERS, true) ? $filter : 'todo';

        return app(InventoryReadCache::class)->remember($this->db(), 'board:feed:'.json_encode([$filter, $search, $page]), function () use ($filter, $search, $page): array {
            $parts = array_filter([
                in_array($filter, ['todo', 'ventas'], true) ? $this->salesFeed() : null,
                in_array($filter, ['todo', 'pedidos'], true) ? $this->ordersFeed() : null,
                in_array($filter, ['todo', 'compras'], true) ? $this->purchasesFeed() : null,
                in_array($filter, ['todo', 'fabricacion'], true) ? $this->movementsFeed('fabricacion', ['produccion', 'apartado_produccion', 'liberacion_produccion']) : null,
                in_array($filter, ['todo', 'ajustes'], true) ? $this->movementsFeed('ajuste', ['ajuste_merma', 'ajuste_positivo']) : null,
            ]);
            $union = array_shift($parts);
            foreach ($parts as $part) {
                $union->unionAll($part);
            }

            $query = $this->db()->query()->fromSub($union, 'f');
            $term = mb_strtolower(trim($search));
            if ($term !== '') {
                $query->where(function (Builder $query) use ($term): void {
                    $query->whereRaw("LOWER(COALESCE(f.titulo, '')) LIKE ?", ['%'.$term.'%'])
                        ->orWhereRaw("LOWER(COALESCE(f.detalle, '')) LIKE ?", ['%'.$term.'%']);
                });
            }
            $rows = $query->orderByDesc('f.ocurrido_en')->orderBy('f.ref_id')
                ->offset((max(1, $page) - 1) * self::PER_PAGE)->limit(self::PER_PAGE + 1)->get();

            return ['rows' => $rows->take(self::PER_PAGE)->values(), 'hasMore' => $rows->count() > self::PER_PAGE];
        });
    }

    /**
     * @return array{order: ?object, payments: Collection}
     */
    public function order(string $id): array
    {
        return app(InventoryReadCache::class)->remember($this->db(), 'board:order:'.$id, function () use ($id): array {
            $order = $this->ordersQuery()->where('p.id', $id)->first();

            return [
                'order' => $order ? $this->withBalance($order) : null,
                'payments' => $order ? $this->db()->table('caja_movimientos')->where('pedido_id', $id)->orderBy('created_at')->get(['monto_clp', 'fecha', 'tipo']) : collect(),
            ];
        });
    }

    private function ordersQuery(): Builder
    {
        $payments = $this->db()->table('caja_movimientos')->whereNotNull('pedido_id')
            ->selectRaw('pedido_id, SUM(monto_clp) AS pagado')->groupBy('pedido_id');

        return $this->db()->table('inventario_pedidos as p')->join('inventario_productos as i', 'i.id', '=', 'p.producto_id')
            ->leftJoinSub($payments, 'pay', 'pay.pedido_id', '=', 'p.id')
            ->where('p.clave_operacion', 'not like', 'venta-calle:%')
            ->select('p.*', 'i.nombre as producto_nombre')
            ->selectRaw('COALESCE(pay.pagado, 0) AS pagado_clp');
    }

    private function withBalance(object $order): object
    {
        $order->pagado_clp = (int) $order->pagado_clp;
        $order->total_clp = (int) $order->cantidad * (int) $order->precio_unitario_clp;
        $order->saldo_clp = max(0, $order->total_clp - $order->pagado_clp);

        return $order;
    }

    private function salesFeed(): Builder
    {
        return $this->db()->table('ventas as v')->whereNotIn('v.estado', ['borrador', 'eliminada'])
            ->selectRaw("'venta' AS tipo, CAST(v.id AS TEXT) AS ref_id, COALESCE(v.confirmada_en, v.created_at) AS ocurrido_en, COALESCE(v.cliente_nombre, 'Cliente pendiente') AS titulo, v.local_nombre AS detalle, CASE WHEN v.estado = 'confirmada' THEN -v.cantidad_tarjetas ELSE 0 END AS unidades, v.precio_recibido_clp AS monto_clp, v.estado AS estado");
    }

    private function ordersFeed(): Builder
    {
        return $this->db()->table('inventario_pedidos as p')->join('inventario_productos as i', 'i.id', '=', 'p.producto_id')
            ->where('p.clave_operacion', 'not like', 'venta-calle:%')
            ->selectRaw("'pedido' AS tipo, CAST(p.id AS TEXT) AS ref_id, p.created_at AS ocurrido_en, COALESCE(p.cliente, 'Sin cliente') AS titulo, CAST(p.cantidad AS TEXT) || ' × ' || i.nombre || ', ' || p.canal AS detalle, CASE WHEN p.estado = 'entregado' THEN -p.cantidad ELSE 0 END AS unidades, p.cantidad * p.precio_unitario_clp AS monto_clp, p.estado AS estado");
    }

    private function purchasesFeed(): Builder
    {
        return $this->db()->table('inventario_compras as c')->join('inventario_productos as i', 'i.id', '=', 'c.producto_id')
            ->selectRaw("'compra' AS tipo, CAST(c.producto_id AS TEXT) AS ref_id, c.created_at AS ocurrido_en, i.nombre AS titulo, c.proveedor AS detalle, c.cantidad AS unidades, c.costo_total_clp AS monto_clp, CASE WHEN c.costo_total_clp IS NULL THEN 'sin_costo' WHEN c.pagado_clp >= c.costo_total_clp THEN 'pagada' ELSE 'por_pagar' END AS estado");
    }

    /**
     * @param  list<string>  $types
     */
    private function movementsFeed(string $kind, array $types): Builder
    {
        return $this->db()->table('inventario_movimientos as m')->join('inventario_productos as i', 'i.id', '=', 'm.producto_id')
            ->whereIn('m.tipo', $types)
            ->selectRaw("'{$kind}' AS tipo, CAST(m.producto_id AS TEXT) AS ref_id, m.created_at AS ocurrido_en, i.nombre AS titulo, m.motivo AS detalle, CASE WHEN m.cambio_existencia <> 0 THEN m.cambio_existencia ELSE m.cambio_reserva_produccion END AS unidades, CAST(NULL AS INTEGER) AS monto_clp, m.tipo AS estado");
    }
}
