@php
    $money = fn (?int $value): string => $value === null ? 'Por confirmar' : '$'.number_format($value, 0, ',', '.');
    $dayLabel = function (string $date): string {
        $day = \Illuminate\Support\Carbon::parse($date)->timezone('America/Santiago');

        return $day->isToday() ? 'Hoy' : ($day->isYesterday() ? 'Ayer' : ucfirst($day->translatedFormat('l j \d\e F')));
    };
    $kinds = [
        'venta' => ['Venta', 'ok'],
        'pedido' => ['Pedido', 'warn'],
        'compra' => ['Compra', 'info'],
        'fabricacion' => ['Fabricación', 'off'],
        'ajuste' => ['Ajuste', 'bad'],
    ];
    $filters = ['todo' => 'Todo', 'ventas' => 'Ventas', 'pedidos' => 'Pedidos', 'compras' => 'Compras', 'fabricacion' => 'Fabricación', 'ajustes' => 'Ajustes'];
@endphp
<x-filament-panels::page>
    <div class="ct-inv">
        <div class="ct-inv-bar">
            <p class="ct-inv-fresh" aria-live="polite">
                <span wire:loading.remove wire:target="refreshStock">Al día {{ \Illuminate\Support\Carbon::parse($readAt)->timezone('America/Santiago')->format('H:i') }}</span>
                <span wire:loading wire:target="refreshStock">Actualizando…</span>
                <button type="button" wire:click="refreshStock" class="ct-inv-icon" aria-label="Actualizar stock" title="Volver a consultar el stock">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M15.5 8A6 6 0 1 0 16 11.5M15.5 8V4M15.5 8h-4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <span wire:offline class="ct-inv-offline">Sin conexión</span>
            </p>
            <div class="ct-inv-actions">
                <button type="button" wire:click="mountAction('entrada')" class="ct-inv-btn"><span class="ct-inv-full">Registrar compra</span><span class="ct-inv-short">Compra</span></button>
                <button type="button" wire:click="mountAction('producir')" class="ct-inv-btn">Fabricar</button>
                <x-filament::dropdown placement="bottom-end" width="xs">
                    <x-slot name="trigger">
                        <button type="button" class="ct-inv-btn ct-inv-more" aria-label="Más acciones" title="Más acciones">
                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor"><circle cx="4.5" cy="10" r="1.6"/><circle cx="10" cy="10" r="1.6"/><circle cx="15.5" cy="10" r="1.6"/></svg>
                        </button>
                    </x-slot>
                    <div class="ct-inv-menu">
                        <button type="button" wire:click="mountAction('reservar')">Registrar pedido o reserva<small>Venta por WhatsApp u otro canal que entregas después</small></button>
                        <button type="button" wire:click="mountAction('ajuste')">Ajustar conteo<small>Merma, rotura o diferencia al contar</small></button>
                        <button type="button" wire:click="mountAction('apartarChips')">Apartar chips<small>Guardarlos para fabricar acrílicos</small></button>
                        <button type="button" wire:click="mountAction('producto')" class="is-split">Crear producto</button>
                    </div>
                </x-filament::dropdown>
                <button type="button" wire:click="createSale" wire:loading.attr="disabled" wire:target="createSale" class="ct-inv-btn is-primary">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M10 4v12M4 10h12" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>
                    <span class="ct-inv-full">Registrar venta</span><span class="ct-inv-short">Venta</span>
                </button>
            </div>
        </div>

        @if ($item)
            @include('filament.pages.partials.inventario-ficha')
        @else
            <nav class="ct-inv-nav" aria-label="Secciones de inventario">
                @foreach (['' => 'Inicio', 'productos' => 'Productos '.$products->where('tipo', '!=', 'insumo')->count(), 'insumos' => 'Insumos '.$products->where('tipo', 'insumo')->count(), 'ventas' => 'Ventas'] as $key => $label)
                    <button type="button" wire:click="{{ $key === 'ventas' ? "setFilter('ventas')" : "show('{$key}')" }}" @class(['ct-feed-chip', 'is-on' => $vista === $key]) @if ($vista === $key) aria-current="page" @endif>{{ $label }}</button>
                @endforeach
            </nav>
            @if ($products->isEmpty())
                <div class="ct-inv-empty">
                    <p>Aún no hay productos.</p>
                    <button type="button" wire:click="mountAction('producto')" class="ct-inv-btn is-primary">Crear producto</button>
                </div>
            @elseif ($vista === 'ventas')
                @include('filament.pages.partials.inventario-movimientos')
            @elseif ($catalog)
                @include('filament.pages.partials.inventario-catalogo')
            @else
                @include('filament.pages.partials.inventario-inicio')
            @endif
        @endif
    </div>

    @teleport('body')
        <div>
            <div class="ct-detail-backdrop ct-inv-wait" wire:loading.flex wire:target="openSale,openOrder,createSale" role="status">
                <div class="ct-inv-wait-card"><span class="ct-inv-spinner" aria-hidden="true"></span>Abriendo…</div>
            </div>
            @if ($orderDetail && $orderDetail['order'])
                @include('filament.pages.partials.inventario-pedido', ['order' => $orderDetail['order'], 'payments' => $orderDetail['payments']])
            @elseif ($saleDetail)
                @include('filament.pages.partials.inventario-venta', $saleDetail)
            @endif
        </div>
    @endteleport
</x-filament-panels::page>
