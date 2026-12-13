@php
    $alerts = $products->filter(fn ($p) => ($p->vendible && $p->tipo !== 'insumo' && $p->libre === 0) || $p->bajo || ($p->dias !== null && $p->dias <= 14))
        ->sortBy(fn ($p) => [$p->libre === 0 ? 0 : 1, $p->dias ?? PHP_INT_MAX]);
    $pendingCount = $pending['drafts']->count() + $pending['orders']->count() + $pending['purchases']->count();
@endphp
<div class="ct-inv-cols">
    <section class="ct-inv-card ct-low" aria-labelledby="ct-low-title">
        <h2 id="ct-low-title">Se está acabando</h2>
        @forelse ($alerts->take(5) as $prod)
            <div class="ct-low-row" wire:key="low-{{ $prod->id }}">
                <button type="button" wire:click="openItem('{{ $prod->id }}')" class="ct-low-open">
                    <strong>{{ $prod->nombre }}</strong>
                    <span>{{ $prod->libre === 0 ? 'Sin stock' : $prod->libre.($prod->libre === 1 ? ' libre' : ' libres') }}{{ $prod->libre > 0 && $prod->dias !== null ? ', alcanzan unos '.$prod->dias.' días' : '' }}{{ $prod->bajo && $prod->libre > 0 ? ', bajo el mínimo de '.$prod->minimo : '' }}</span>
                    @if ($prod->sugerido)
                        <span>Pide {{ $prod->sugerido }} para cubrir un mes</span>
                    @endif
                </button>
                @if ($prod->sku === 'ACR-PERSONALIZADO' && $capacity > 0)
                    <button type="button" wire:click="mountAction('producir')" class="ct-inv-btn">Fabricar</button>
                @else
                    <button type="button" wire:click="mountAction('entrada', { producto: '{{ $prod->id }}' })" class="ct-inv-btn">Comprar</button>
                @endif
            </div>
        @empty
            <p class="ct-todo-empty">Hay stock de todo lo que se vende.</p>
        @endforelse
        @if ($alerts->count() > 5)
            <p class="ct-todo-empty"><button type="button" wire:click="show('productos')" class="ct-inv-link">Ver el catálogo completo</button></p>
        @endif
    </section>

            {{-- Por resolver --}}
            <section class="ct-inv-card ct-todo" aria-labelledby="ct-todo-title">
                <h2 id="ct-todo-title">Por resolver @if ($pendingCount)<span class="ct-inv-count">{{ $pendingCount }}</span>@endif</h2>
                @if ($pendingCount === 0)
                    <p class="ct-todo-empty">Nada pendiente. Las ventas sin confirmar, los pedidos por entregar y las compras por pagar aparecerán aquí.</p>
                @else
                    @php $todo = 0; @endphp
                    <div x-data="{ page: 0, pages: {{ (int) ceil($pendingCount / 5) }} }" x-effect="if (page >= pages) page = Math.max(0, pages - 1)">
                    <ul class="ct-todo-list">
                        @foreach ($pending['drafts'] as $draft)
                            <li wire:key="todo-sale-{{ $draft->id }}" x-show="page === {{ intdiv($todo, 5) }}" @if ($todo++ >= 5) x-cloak @endif>
                                <p class="ct-todo-kind">Venta en preparación</p>
                                <p class="ct-todo-what">{{ $draft->cliente_nombre ?: ($draft->pagina_nombre ?: 'Cliente pendiente') }}</p>
                                <p class="ct-todo-meta">{{ $draft->unidades > 0 ? $draft->unidades.' '.($draft->unidades == 1 ? 'unidad' : 'unidades').', '.$money((int) $draft->total_clp) : ($draft->pagina_nombre && ! $draft->cliente_nombre ? 'Página creada, sin productos todavía' : 'Sin productos todavía') }}</p>
                                <div class="ct-todo-acts"><button type="button" wire:click="openSale('{{ $draft->id }}')" class="ct-inv-btn">Continuar</button></div>
                            </li>
                        @endforeach
                        @foreach ($pending['orders'] as $order)
                            <li wire:key="todo-order-{{ $order->id }}" x-show="page === {{ intdiv($todo, 5) }}" @if ($todo++ >= 5) x-cloak @endif>
                                <p class="ct-todo-kind">Pedido por entregar, {{ $order->canal }}</p>
                                <p class="ct-todo-what">{{ $order->cliente ?: 'Sin cliente' }}</p>
                                <p class="ct-todo-meta">{{ $order->cantidad }} × {{ $order->producto_nombre }}, {{ $order->saldo_clp > 0 ? ($order->pagado_clp > 0 ? 'abonó '.$money($order->pagado_clp).' de '.$money($order->total_clp) : 'sin abono, '.$money($order->total_clp)) : 'pagado' }}</p>
                                <div class="ct-todo-acts">
                                    <button type="button" wire:click="deliver('{{ $order->id }}')" wire:confirm="¿Entregar {{ $order->cantidad }} × {{ $order->producto_nombre }}? Se descontará del stock." class="ct-inv-btn">Entregar</button>
                                    <button type="button" wire:click="openOrder('{{ $order->id }}')" class="ct-inv-btn is-quiet">Ver pedido</button>
                                </div>
                            </li>
                        @endforeach
                        @foreach ($pending['purchases'] as $purchase)
                            <li wire:key="todo-purchase-{{ $purchase->id }}" x-show="page === {{ intdiv($todo, 5) }}" @if ($todo++ >= 5) x-cloak @endif>
                                <p class="ct-todo-kind">Compra por pagar</p>
                                <p class="ct-todo-what">{{ $purchase->cantidad }} × {{ $purchase->producto_nombre }}</p>
                                <p class="ct-todo-meta">Faltan {{ $money($purchase->costo_total_clp - $purchase->pagado_clp) }}{{ $purchase->proveedor ? ', '.$purchase->proveedor : '' }}</p>
                                <div class="ct-todo-acts"><button type="button" wire:click="mountAction('pagarCompra', { compra: '{{ $purchase->id }}' })" class="ct-inv-btn">Registrar pago</button></div>
                            </li>
                        @endforeach
                    </ul>
                    @if ($pendingCount > 5)
                        <nav class="ct-feed-pages" aria-label="Paginación de pendientes">
                            <button type="button" x-on:click="page--" x-bind:disabled="page === 0" class="ct-inv-btn">Anterior</button>
                            <span x-text="(page + 1) + ' de ' + pages"></span>
                            <button type="button" x-on:click="page++" x-bind:disabled="page >= pages - 1" class="ct-inv-btn">Siguiente</button>
                        </nav>
                    @endif
                    </div>
                @endif
            </section>

</div>
