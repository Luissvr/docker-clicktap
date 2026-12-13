@php
    $types = [
        'entrada' => 'Compra', 'reserva_pedido' => 'Reservada para pedido', 'venta_entregada' => 'Vendida',
        'cancelacion_reserva' => 'Reserva cancelada', 'apartado_produccion' => 'Apartada para acrílicos',
        'liberacion_produccion' => 'Liberada', 'consumo_produccion' => 'Usada al fabricar', 'produccion' => 'Fabricada',
        'ajuste_merma' => 'Ajuste: merma', 'ajuste_positivo' => 'Ajuste: recuento',
    ];
    $money = fn (?int $value): string => $value === null ? 'Por confirmar' : ($value < 0 ? '−$' : '$').number_format(abs($value), 0, ',', '.');
    $local = fn (?string $date) => $date ? \Illuminate\Support\Carbon::parse($date)->timezone('America/Santiago')->format('d/m/y H:i') : '';
    $tabs = ['resumen' => 'Resumen', 'ventas' => 'Ventas', 'compras' => 'Compras', 'movimientos' => 'Movimientos'];
@endphp
<div class="ct-item" wire:key="item-page-{{ $item->id }}">
    <button type="button" wire:click="show('{{ $item->tipo === 'insumo' ? 'insumos' : 'productos' }}')" class="ct-inv-btn is-quiet ct-item-back">‹ {{ $item->tipo === 'insumo' ? 'Insumos' : 'Productos' }}</button>
    <header class="ct-item-head">
        <span class="ct-shelf-photo is-large">@if ($item->foto)<img src="{{ asset('images/inventory/'.$item->foto) }}" alt="" width="56" height="56">@endif</span>
        <div>
            <h2>{{ $item->nombre }}</h2>
            <p>{{ ($item->tipo === 'insumo' ? 'Insumo' : 'Producto terminado').', código '.$item->sku }}</p>
        </div>
    </header>
    <dl class="ct-item-stats">
        <div @class(['is-bad' => $item->libre === 0])><dt>Libres</dt><dd>{{ number_format($item->libre, 0, ',', '.') }}</dd></div>
        <div>
            <dt>Alcanza para</dt>
            <dd>{{ $item->dias !== null ? $item->dias.' días' : 'Pocos datos' }}</dd>
            <dd class="ct-item-sub">{{ $item->sugerido ? 'Pide '.$item->sugerido.' para cubrir un mes' : $item->usados.($item->usados === 1 ? ' unidad usada' : ' unidades usadas').' en 30 días' }}</dd>
        </div>
        @if ($item->vendible)
            <div>
                <dt>Ganancia por unidad</dt>
                <dd>{{ $item->ganancia_unidad !== null ? $money($item->ganancia_unidad) : ($item->vendidos > 0 ? 'Sin costo' : 'Sin ventas') }}</dd>
                <dd class="ct-item-sub">{{ $item->ganancia !== null ? $money($item->ganancia).' en 30 días' : ($item->vendidos > 0 ? 'Registra el costo de las compras' : 'En los últimos 30 días') }}</dd>
            </div>
        @endif
    </dl>
    <div class="ct-inv-nav" role="group" aria-label="Secciones del producto">
        @foreach ($tabs as $key => $label)
            <button type="button" wire:click="showTab('{{ $key }}')" @class(['ct-feed-chip', 'is-on' => $tab === $key]) aria-pressed="{{ $tab === $key ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </div>
    <section class="ct-inv-card ct-item-panel">
        @if ($tab === 'resumen')
            <div class="ct-item-summary">
    <dl class="ct-inv-split">
        <div><dt>Reservadas para pedidos</dt><dd>{{ $item->reservado_pedidos }}</dd></div>
        <div><dt>Apartadas para acrílicos</dt><dd>{{ $item->reservado_produccion }}</dd></div>
        <div class="is-total"><dt>En bodega</dt><dd>{{ $item->existencia }}</dd></div>
    </dl>

    @if ($editingProduct === $item->id)
        <form wire:submit="saveProductSettings" class="ct-client-form" aria-label="Editar precio y mínimo">
            <label>
                <span>Precio de venta CLP</span>
                <input type="number" min="0" step="1" inputmode="numeric" wire:model="productSettings.precio" placeholder="Sin precio">
                @error('productSettings.precio') <em role="alert">{{ $message }}</em> @enderror
            </label>
            <label>
                <span>Avisar cuando queden</span>
                <input type="number" min="0" step="1" inputmode="numeric" wire:model="productSettings.minimo" required>
                @error('productSettings.minimo') <em role="alert">{{ $message }}</em> @enderror
            </label>
            <div class="ct-client-form-actions">
                <button type="submit" wire:loading.attr="disabled" wire:target="saveProductSettings" class="ct-detail-btn ct-detail-btn-primary">Guardar</button>
                <button type="button" wire:click="$set('editingProduct', '')" class="ct-detail-btn ct-detail-btn-quiet">Cancelar</button>
            </div>
        </form>
    @else
        <dl class="ct-detail-facts">
            <div><dt>Precio de venta</dt><dd>{{ $item->precio_clp !== null ? '$'.number_format($item->precio_clp, 0, ',', '.') : 'Sin precio' }}</dd></div>
            <div><dt>Aviso de stock bajo</dt><dd>{{ $item->minimo > 0 ? 'Al quedar '.$item->minimo : 'Sin aviso' }}</dd></div>
        </dl>
        @if (isset(\App\Support\FieldSaleService::PRODUCTS[$item->sku]))
            <p class="ct-inv-note">En las ventas de terreno se cobran los combos fijos de este producto, no este precio.</p>
        @endif
    @endif

    <div class="ct-inv-tools">
        @unless ($editingProduct === $item->id)
            <button type="button" wire:click="editProduct('{{ $item->id }}')" wire:loading.attr="disabled" wire:target="editProduct" class="ct-detail-btn">Editar precio y aviso</button>
        @endunless
        <button type="button" wire:click="mountAction('entrada', { producto: '{{ $item->id }}' })" class="ct-detail-btn">Registrar compra</button>
        <button type="button" wire:click="mountAction('ajuste', { producto: '{{ $item->id }}' })" class="ct-detail-btn">Ajustar conteo</button>
        @if ($item->sku === 'NFC-CHIP')
            <button type="button" wire:click="mountAction('apartarChips')" class="ct-detail-btn">Apartar chips</button>
            @if ($item->reservado_produccion > 0)
                <button type="button" wire:click="mountAction('liberarChips')" class="ct-detail-btn">Liberar chips</button>
            @endif
        @endif
        @if (in_array($item->sku, ['ACR-PERSONALIZADO', 'ACR-BASE'], true))
            <button type="button" wire:click="mountAction('producir')" class="ct-detail-btn">Fabricar acrílicos</button>
        @endif
    </div>

            </div>
        @else
            @forelse ($history['rows'] as $row)
                @if ($tab === 'ventas')
                    @php $sale = str_starts_with($row->clave_operacion, 'venta-calle:') ? explode(':', $row->clave_operacion)[1] : null; @endphp
                    <button type="button" wire:key="h-{{ $row->id }}" wire:click="{{ $sale ? "openSale('{$sale}')" : "openOrder('{$row->id}')" }}" class="ct-item-row">
                        <span><strong>{{ $row->cliente ?: 'Sin cliente' }}</strong><small>{{ $local($row->entregado_en) }}</small></span>
                        <span><strong>{{ $money($row->cantidad * $row->precio_unitario_clp) }}</strong><small>{{ $row->cantidad }} {{ $row->cantidad == 1 ? 'unidad' : 'unidades' }}</small></span>
                    </button>
                @elseif ($tab === 'compras')
                    <div wire:key="h-{{ $row->id }}" class="ct-item-row">
                        <span><strong>{{ $row->proveedor ?: 'Sin proveedor' }}</strong><small>{{ $local($row->created_at) }}</small></span>
                        <span><strong>{{ $money($row->costo_total_clp) }}</strong><small>+{{ $row->cantidad }}</small></span>
                    </div>
                @else
                    @php $delta = (int) $row->cambio_existencia ?: ((int) $row->cambio_reserva_produccion ?: (int) $row->cambio_reserva_pedido); @endphp
                    <div wire:key="h-{{ $row->id }}" class="ct-item-row">
                        <span><strong>{{ $types[$row->tipo] ?? $row->tipo }}</strong><small>{{ $local($row->created_at) }}{{ $row->motivo ? ', '.$row->motivo : '' }}</small></span>
                        <span><strong>{{ $delta > 0 ? '+'.$delta : ($delta < 0 ? '−'.abs($delta) : '') }}</strong></span>
                    </div>
                @endif
            @empty
                <p class="ct-todo-empty">Todavía no hay {{ mb_strtolower($tabs[$tab]) }} de este producto.</p>
            @endforelse
            @if ($hoja > 1 || $history['hasMore'])
                <nav class="ct-feed-pages" aria-label="Paginación del historial">
                    <button type="button" wire:click="$set('hoja', {{ $hoja - 1 }})" @disabled($hoja <= 1) class="ct-inv-btn">Anterior</button>
                    <span>Página {{ $hoja }}</span>
                    <button type="button" wire:click="$set('hoja', {{ $hoja + 1 }})" @disabled(! $history['hasMore']) class="ct-inv-btn">Siguiente</button>
                </nav>
            @endif
        @endif
    </section>
</div>
