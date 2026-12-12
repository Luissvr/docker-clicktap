@php
    $money = fn (?int $value): string => $value === null ? 'Por confirmar' : '$'.number_format($value, 0, ',', '.');
    $photo = fn (string $sku): ?string => match ($sku) {
        'TAR-GOOGLE', 'TAR-GOOGLE-QR' => 'tarjeta-google.png',
        'NFC-CHIP' => 'chip-nfc.jpg',
        'ACR-BASE', 'ACR-PERSONALIZADO' => 'acrilico.png',
        default => null,
    };
    $combos = collect(\App\Support\FieldSaleService::PRODUCTS)->map(fn ($p) => collect($p['combos'])->map(fn ($total, $qty) => ($qty === 1 ? '' : $qty.' × ').'$'.number_format($total, 0, ',', '.'))->implode(', '));
    $finished = $products->where('tipo', '!=', 'insumo');
    $supplies = $products->where('tipo', 'insumo');
    $pendingCount = $pending['drafts']->count() + $pending['orders']->count() + $pending['purchases']->count() + $finished->where('vendible', true)->where('libre', 0)->count();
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

        {{-- Estante: cada unidad física es una barra --}}
        <section class="ct-shelf" aria-labelledby="ct-shelf-title">
            <h2 id="ct-shelf-title" class="sr-only">Productos en stock</h2>
            @foreach (['Productos' => $finished, 'Insumos' => $supplies] as $group => $rows)
                @continue($rows->isEmpty())
                @if ($group === 'Insumos')
                    <p class="ct-shelf-group">Insumos para fabricar acrílicos</p>
                @endif
                <ul class="ct-shelf-list">
                    @foreach ($rows as $prod)
                        @php
                            $reserved = (int) $prod->reservado_pedidos;
                            $apart = (int) $prod->reservado_produccion;
                            $total = (int) $prod->existencia;
                            $isAcrylic = $prod->sku === 'ACR-PERSONALIZADO';
                            $priceText = $combos[$prod->sku] ?? ($prod->precio_clp !== null ? '$'.number_format($prod->precio_clp, 0, ',', '.') : ($prod->tipo === 'insumo' ? 'Insumo' : 'Sin precio'));
                        @endphp
                        <li wire:key="shelf-{{ $prod->id }}" @class(['ct-shelf-row', 'is-empty' => $prod->libre === 0, 'is-low' => $prod->libre > 0 && $prod->bajo])>
                            <button type="button" x-on:click="$dispatch('inv-product', '{{ $prod->id }}')" class="ct-shelf-open" aria-label="Ver {{ $prod->nombre }}: {{ $prod->libre }} libres">
                                <span class="ct-shelf-photo">
                                    @if ($src = $photo($prod->sku))
                                        <img src="{{ asset('images/inventory/'.$src) }}" alt="" width="44" height="44" loading="lazy">
                                    @endif
                                </span>
                                <span class="ct-shelf-name">
                                    <strong>{{ $prod->nombre }}</strong>
                                    <span>{{ $priceText }}</span>
                                </span>
                                <span class="ct-units" aria-hidden="true">
                                    @if ($total === 0)
                                        <span class="ct-units-empty">{{ $isAcrylic && $capacity > 0 ? 'Sin unidades listas' : 'Sin unidades' }}</span>
                                    @elseif ($total <= 60)
                                        @for ($i = 0; $i < $prod->libre; $i++)<i></i>@endfor
                                        @for ($i = 0; $i < $reserved; $i++)<i class="is-reserved"></i>@endfor
                                        @for ($i = 0; $i < $apart; $i++)<i class="is-apart"></i>@endfor
                                    @else
                                        <span class="ct-units-scaled">
                                            <b style="flex: {{ $prod->libre }}"></b>
                                            <b class="is-reserved" style="flex: {{ $reserved }}"></b>
                                            <b class="is-apart" style="flex: {{ $apart }}"></b>
                                        </span>
                                    @endif
                                </span>
                                <span class="ct-shelf-qty">
                                    <strong>{{ number_format($prod->libre, 0, ',', '.') }}</strong>
                                    <span>{{ $total > $prod->libre ? 'libres de '.number_format($total, 0, ',', '.') : ($prod->libre === 1 ? 'libre' : 'libres') }}</span>
                                </span>
                            </button>
                            @if ($isAcrylic && $capacity > 0)
                                <p class="ct-shelf-hint">Con tus insumos puedes fabricar {{ $capacity }}
                                    <button type="button" wire:click="mountAction('producir')" class="ct-inv-btn is-small">Fabricar</button>
                                </p>
                            @elseif ($prod->libre === 0 && $prod->vendible && $prod->tipo !== 'insumo')
                                <p class="ct-shelf-hint">Sin stock para vender
                                    <button type="button" wire:click="mountAction('entrada', { producto: '{{ $prod->id }}' })" class="ct-inv-btn is-small">Registrar compra</button>
                                </p>
                            @elseif ($prod->bajo)
                                <p class="ct-shelf-hint is-low">Bajo el mínimo de {{ $prod->minimo }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endforeach
            @if ($products->isEmpty())
                <div class="ct-inv-empty">
                    <p>Aún no hay productos.</p>
                    <button type="button" wire:click="mountAction('producto')" class="ct-inv-btn is-primary">Crear producto</button>
                </div>
            @endif
            <p class="ct-units-legend" aria-hidden="true">
                <span><i></i>Libre</span>
                <span><i class="is-reserved"></i>Reservada para un pedido</span>
                <span><i class="is-apart"></i>Apartada para acrílicos</span>
            </p>
        </section>

        <div class="ct-inv-cols">
            {{-- Por resolver --}}
            <section class="ct-inv-card ct-todo" aria-labelledby="ct-todo-title">
                <h2 id="ct-todo-title">Por resolver @if ($pendingCount)<span class="ct-inv-count">{{ $pendingCount }}</span>@endif</h2>
                @if ($pendingCount === 0)
                    <p class="ct-todo-empty">Nada pendiente. Las ventas sin confirmar, los pedidos por entregar y las compras por pagar aparecerán aquí.</p>
                @else
                    <ul class="ct-todo-list" x-data="{ all: false }">
                        @foreach ($pending['drafts'] as $draft)
                            <li wire:key="todo-sale-{{ $draft->id }}" @if ($loop->index >= 3) x-show="all" x-cloak @endif>
                                <p class="ct-todo-kind">Venta en preparación</p>
                                <p class="ct-todo-what">{{ $draft->cliente_nombre ?: ($draft->pagina_nombre ?: 'Cliente pendiente') }}</p>
                                <p class="ct-todo-meta">{{ $draft->unidades > 0 ? $draft->unidades.' '.($draft->unidades == 1 ? 'unidad' : 'unidades').', '.$money((int) $draft->total_clp) : ($draft->pagina_nombre && ! $draft->cliente_nombre ? 'Página creada, sin productos todavía' : 'Sin productos todavía') }}</p>
                                <div class="ct-todo-acts"><button type="button" wire:click="openSale('{{ $draft->id }}')" class="ct-inv-btn is-small">Continuar</button></div>
                            </li>
                        @endforeach
                        @if ($pending['drafts']->count() > 3)
                            <li x-show="! all"><button type="button" x-on:click="all = true" class="ct-inv-link">Ver {{ $pending['drafts']->count() - 3 }} ventas en preparación más</button></li>
                        @endif
                        @foreach ($pending['orders'] as $order)
                            <li wire:key="todo-order-{{ $order->id }}">
                                <p class="ct-todo-kind">Pedido por entregar, {{ $order->canal }}</p>
                                <p class="ct-todo-what">{{ $order->cliente ?: 'Sin cliente' }}</p>
                                <p class="ct-todo-meta">{{ $order->cantidad }} × {{ $order->producto_nombre }}, {{ $order->saldo_clp > 0 ? ($order->pagado_clp > 0 ? 'abonó '.$money($order->pagado_clp).' de '.$money($order->total_clp) : 'sin abono, '.$money($order->total_clp)) : 'pagado' }}</p>
                                <div class="ct-todo-acts">
                                    <button type="button" wire:click="deliver('{{ $order->id }}')" wire:confirm="¿Entregar {{ $order->cantidad }} × {{ $order->producto_nombre }}? Se descontará del stock." class="ct-inv-btn is-small">Entregar</button>
                                    <button type="button" wire:click="openOrder('{{ $order->id }}')" class="ct-inv-btn is-small is-quiet">Ver pedido</button>
                                </div>
                            </li>
                        @endforeach
                        @foreach ($pending['purchases'] as $purchase)
                            <li wire:key="todo-purchase-{{ $purchase->id }}">
                                <p class="ct-todo-kind">Compra por pagar</p>
                                <p class="ct-todo-what">{{ $purchase->cantidad }} × {{ $purchase->producto_nombre }}</p>
                                <p class="ct-todo-meta">Faltan {{ $money($purchase->costo_total_clp - $purchase->pagado_clp) }}{{ $purchase->proveedor ? ', '.$purchase->proveedor : '' }}</p>
                                <div class="ct-todo-acts"><button type="button" wire:click="mountAction('pagarCompra', { compra: '{{ $purchase->id }}' })" class="ct-inv-btn is-small">Registrar pago</button></div>
                            </li>
                        @endforeach
                        @foreach ($finished->where('vendible', true)->where('libre', 0) as $out)
                            <li wire:key="todo-out-{{ $out->id }}">
                                <p class="ct-todo-kind">Sin stock</p>
                                <p class="ct-todo-what">{{ $out->nombre }}</p>
                                <div class="ct-todo-acts">
                                    @if ($out->sku === 'ACR-PERSONALIZADO' && $capacity > 0)
                                        <button type="button" wire:click="mountAction('producir')" class="ct-inv-btn is-small">Fabricar</button>
                                    @else
                                        <button type="button" wire:click="mountAction('entrada', { producto: '{{ $out->id }}' })" class="ct-inv-btn is-small">Registrar compra</button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Movimientos --}}
            <section class="ct-inv-card ct-feed" aria-labelledby="ct-feed-title">
                <div class="ct-feed-head">
                    <h2 id="ct-feed-title">Movimientos</h2>
                    <label class="ct-feed-search">
                        <x-heroicon-o-magnifying-glass aria-hidden="true" />
                        <span class="sr-only">Buscar en movimientos</span>
                        <input type="search" wire:model.live.debounce.400ms="buscar" placeholder="Buscar cliente, producto o proveedor">
                    </label>
                </div>
                <div class="ct-feed-filters" role="group" aria-label="Tipo de movimiento">
                    @foreach ($filters as $key => $label)
                        <button type="button" wire:click="setFilter('{{ $key }}')" @class(['ct-feed-chip', 'is-on' => $filtro === $key]) aria-pressed="{{ $filtro === $key ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
                <div wire:loading.class="opacity-60" wire:target="setFilter,buscar,stockPage">
                    @forelse ($feed['rows']->groupBy(fn ($row) => $dayLabel($row->ocurrido_en)) as $day => $rows)
                        <p class="ct-feed-day">{{ $day }}</p>
                        <ul class="ct-feed-list">
                            @foreach ($rows as $row)
                                @php
                                    [$kindLabel, $tone] = $kinds[$row->tipo] ?? ['Movimiento', 'off'];
                                    $kindLabel = match ($row->estado) {
                                        'apartado_produccion' => 'Apartado', 'liberacion_produccion' => 'Liberado',
                                        'rechazada' => 'No concretada', 'cancelacion_pendiente' => 'Por cancelar',
                                        default => $kindLabel,
                                    };
                                    $state = match ($row->tipo.':'.$row->estado) {
                                        'pedido:reservado' => 'por entregar', 'pedido:cancelado' => 'cancelado',
                                        'compra:por_pagar' => 'por pagar', 'compra:sin_costo' => 'costo por confirmar',
                                        default => null,
                                    };
                                    $open = match ($row->tipo) {
                                        'venta' => "openSale('{$row->ref_id}')",
                                        'pedido' => "openOrder('{$row->ref_id}')",
                                        default => null,
                                    };
                                    $units = (int) $row->unidades;
                                @endphp
                                <li wire:key="feed-{{ $row->tipo }}-{{ $row->ref_id }}-{{ $loop->parent->index }}-{{ $loop->index }}">
                                    <button type="button" @if ($open) wire:click="{{ $open }}" @else x-on:click="$dispatch('inv-product', '{{ $row->ref_id }}')" @endif class="ct-feed-row">
                                        <time datetime="{{ $row->ocurrido_en }}">{{ \Illuminate\Support\Carbon::parse($row->ocurrido_en)->timezone('America/Santiago')->format('H:i') }}</time>
                                        <span class="ct-feed-tag is-{{ $tone }}">{{ $kindLabel }}</span>
                                        <span class="ct-feed-what">
                                            <strong>{{ $row->titulo }}</strong>
                                            @if ($row->detalle || $state)
                                                <span>{{ collect([$row->detalle, $state])->filter()->implode(', ') }}</span>
                                            @endif
                                        </span>
                                        <span @class(['ct-feed-units', 'is-out' => $units < 0, 'is-in' => $units > 0])>{{ $units === 0 ? '' : ($units > 0 ? '+' : '−').abs($units) }}</span>
                                        <span class="ct-feed-money">{{ $row->monto_clp !== null && (int) $row->monto_clp > 0 ? $money((int) $row->monto_clp) : '' }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @empty
                        <p class="ct-todo-empty">{{ trim($buscar) !== '' ? 'Nada coincide con «'.$buscar.'». Prueba con otro nombre.' : 'Todavía no hay movimientos de este tipo.' }}</p>
                    @endforelse
                </div>
                @if ($stockPage > 1 || $feed['hasMore'])
                    <nav class="ct-feed-pages" aria-label="Paginación de movimientos">
                        <button type="button" wire:click="$set('stockPage', {{ max(1, $stockPage - 1) }})" @disabled($stockPage <= 1) class="ct-inv-btn is-small">Más recientes</button>
                        <button type="button" wire:click="$set('stockPage', {{ $stockPage + 1 }})" @disabled(! $feed['hasMore']) class="ct-inv-btn is-small">Más antiguos</button>
                    </nav>
                @endif
            </section>
        </div>
    </div>

    @teleport('body')
        <div>
            @foreach ($products as $prod)
                @include('filament.pages.partials.inventario-producto', ['product' => $prod, 'movements' => $prod->recientes])
            @endforeach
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
