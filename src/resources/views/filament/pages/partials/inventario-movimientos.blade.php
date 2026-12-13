            {{-- Movimientos --}}
            <section class="ct-inv-card ct-feed" aria-labelledby="ct-feed-title">
                <div class="ct-feed-head">
                    <h2 id="ct-feed-title">Movimientos</h2>
                    <label class="ct-feed-search">
                        <x-heroicon-o-magnifying-glass aria-hidden="true" />
                        <span class="sr-only">Buscar en movimientos</span>
                        <input type="search" wire:model.live.debounce.400ms="buscar" placeholder="Buscar en movimientos">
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
                                    <button type="button" @if ($open) wire:click="{{ $open }}" @else wire:click="openItem('{{ $row->ref_id }}')" @endif class="ct-feed-row">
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
                        <button type="button" wire:click="$set('stockPage', {{ max(1, $stockPage - 1) }})" @disabled($stockPage <= 1) class="ct-inv-btn">Anterior</button>
                        <span>Página {{ $stockPage }}</span>
                        <button type="button" wire:click="$set('stockPage', {{ $stockPage + 1 }})" @disabled(! $feed['hasMore']) class="ct-inv-btn">Siguiente</button>
                    </nav>
                @endif
            </section>
