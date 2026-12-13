<?php

namespace App\Filament\Pages;

use App\Models\Pagina;
use App\Support\BusinessLedger;
use App\Support\FieldSaleService;
use App\Support\InventoryBoard;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Resumen';

    protected static ?string $navigationLabel = 'Inicio';

    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.dashboard';

    public function registerSale(): void
    {
        $id = app(FieldSaleService::class)->createDraft();

        $this->redirect(StockTarjetas::getUrl(['venta' => $id]));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        try {
            return ['summary' => $this->summary()];
        } catch (\PDOException $exception) {
            report($exception);

            return ['summary' => null];
        }
    }

    /** @return array<string, mixed> */
    private function summary(): array
    {
        $board = app(InventoryBoard::class);
        $finances = app(BusinessLedger::class)->finances(now()->startOfMonth()->toDateString(), now()->toDateString());
        $pages = Pagina::query()->whereNull('papelera_en')->get(['id', 'estado_comercial', 'publicacion_estado']);
        $pending = $board->pending();

        return [
            'todo' => $this->todo($pending, $finances['receivables'], $pages->whereIn('publicacion_estado', ['fallida', 'retirada_fallida'])->count()),
            'revenue' => $finances['revenue'],
            'profit' => $finances['unknownCosts'] ? null : $finances['revenue'] - $finances['knownCost'],
            'cash' => $finances['cash'],
            'low' => $board->shelf()['products']->where('bajo', true)->values(),
            'toSell' => $pages->filter(fn (Pagina $page): bool => ($page->estado_comercial ?? 'por_vender') === 'por_vender')->count(),
            'sold' => $pages->where('estado_comercial', 'vendida')->count(),
        ];
    }

    /**
     * Solo lo que pide una acción; una fila por asunto.
     *
     * @return list<array{label: string, url: ?string}>
     */
    private function todo(array $pending, int $receivables, int $failed): array
    {
        $count = fn (int $n, string $one, string $many): string => $n.' '.($n === 1 ? $one : $many);
        $todo = [];

        if ($n = $pending['orders']->count()) {
            $todo[] = ['label' => $count($n, 'pedido por entregar', 'pedidos por entregar'), 'url' => StockTarjetas::getUrl(['filtro' => 'pedidos'])];
        }
        if ($receivables > 0) {
            $todo[] = ['label' => '$'.number_format($receivables, 0, ',', '.').' por cobrar', 'url' => StockTarjetas::getUrl(['filtro' => 'ventas'])];
        }
        if ($n = $pending['drafts']->count()) {
            $todo[] = ['label' => $count($n, 'venta sin terminar', 'ventas sin terminar'), 'url' => StockTarjetas::getUrl($n === 1 ? ['venta' => $pending['drafts']->first()->id] : [])];
        }
        if ($n = $pending['purchases']->count()) {
            $todo[] = ['label' => $count($n, 'compra por pagar', 'compras por pagar'), 'url' => StockTarjetas::getUrl(['filtro' => 'compras'])];
        }
        if ($failed) {
            $todo[] = ['label' => $count($failed, 'publicación falló', 'publicaciones fallaron'), 'url' => null];
        }

        return $todo;
    }
}
