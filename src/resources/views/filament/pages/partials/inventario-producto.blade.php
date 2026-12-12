{{-- Ficha de un producto: desglose del stock, precio y mínimo editables, herramientas y últimos movimientos. --}}
@php
    $types = [
        'entrada' => 'Compra', 'reserva_pedido' => 'Reservada para pedido', 'venta_entregada' => 'Vendida',
        'cancelacion_reserva' => 'Reserva cancelada', 'apartado_produccion' => 'Apartada para acrílicos',
        'liberacion_produccion' => 'Liberada', 'consumo_produccion' => 'Usada al fabricar', 'produccion' => 'Fabricada',
        'ajuste_merma' => 'Ajuste: merma', 'ajuste_positivo' => 'Ajuste: recuento',
    ];
    $productPhoto = match ($product->sku) { 'TAR-GOOGLE', 'TAR-GOOGLE-QR' => 'tarjeta-google.png', 'NFC-CHIP' => 'chip-nfc.jpg', 'ACR-BASE', 'ACR-PERSONALIZADO' => 'acrilico.png', default => '' };
@endphp
<div
    class="ct-detail-backdrop"
    wire:key="ct-inv-product-{{ $product->id }}"
    x-data="{ show: false }"
    x-cloak
    x-show="show"
    x-transition.opacity.duration.120ms
    x-effect="document.documentElement.classList.toggle('ct-modal-open', show)"
    x-on:inv-product.window="show = $event.detail === @js($product->id); if (show) $nextTick(() => $refs.dialog.focus({ preventScroll: true }))"
    x-on:keydown.escape.window="if (show && ! [...document.querySelectorAll('.fi-modal-window')].some((m) => m.offsetParent)) show = false"
    x-on:click.self="show = false"
>
    <section x-ref="dialog" tabindex="-1" class="ct-detail ct-inv-detail" role="dialog" aria-modal="true" aria-labelledby="ct-inv-product-{{ $product->id }}-title">
        <header class="ct-detail-head">
            <span class="ct-shelf-photo is-large" aria-hidden="true">@if ($productPhoto !== '')<img src="{{ asset('images/inventory/'.$productPhoto) }}" alt="" width="56" height="56" loading="lazy">@endif</span>
            <div class="ct-detail-heading">
                <h2 id="ct-inv-product-{{ $product->id }}-title">{{ $product->nombre }}</h2>
                <p>{{ ($product->tipo === 'insumo' ? 'Insumo' : 'Producto terminado').', código '.$product->sku }}</p>
            </div>
            <div class="ct-detail-nav">
                <button type="button" x-on:click="show = false" class="ct-detail-icon" aria-label="Cerrar" title="Cerrar (Esc)">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m6 6 8 8M14 6l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
        </header>
        <div class="ct-detail-body">
    <dl class="ct-inv-split">
        <div><dt>Libres</dt><dd>{{ $product->libre }}</dd></div>
        <div><dt>Reservadas para pedidos</dt><dd>{{ $product->reservado_pedidos }}</dd></div>
        <div><dt>Apartadas para acrílicos</dt><dd>{{ $product->reservado_produccion }}</dd></div>
        <div class="is-total"><dt>En bodega</dt><dd>{{ $product->existencia }}</dd></div>
    </dl>

    @if ($editingProduct === $product->id)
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
            <div><dt>Precio de venta</dt><dd>{{ $product->precio_clp !== null ? '$'.number_format($product->precio_clp, 0, ',', '.') : 'Sin precio' }}</dd></div>
            <div><dt>Aviso de stock bajo</dt><dd>{{ $product->minimo > 0 ? 'Al quedar '.$product->minimo : 'Sin aviso' }}</dd></div>
        </dl>
        @if (isset(\App\Support\FieldSaleService::PRODUCTS[$product->sku]))
            <p class="ct-inv-note">En las ventas de terreno se cobran los combos fijos de este producto, no este precio.</p>
        @endif
    @endif

    <div class="ct-inv-tools">
        @unless ($editingProduct === $product->id)
            <button type="button" wire:click="editProduct('{{ $product->id }}')" wire:loading.attr="disabled" wire:target="editProduct" class="ct-detail-btn">Editar precio y aviso</button>
        @endunless
        <button type="button" wire:click="mountAction('entrada', { producto: '{{ $product->id }}' })" class="ct-detail-btn">Registrar compra</button>
        <button type="button" wire:click="mountAction('ajuste', { producto: '{{ $product->id }}' })" class="ct-detail-btn">Ajustar conteo</button>
        @if ($product->sku === 'NFC-CHIP')
            <button type="button" wire:click="mountAction('apartarChips')" class="ct-detail-btn">Apartar chips</button>
            @if ($product->reservado_produccion > 0)
                <button type="button" wire:click="mountAction('liberarChips')" class="ct-detail-btn">Liberar chips</button>
            @endif
        @endif
        @if (in_array($product->sku, ['ACR-PERSONALIZADO', 'ACR-BASE'], true))
            <button type="button" wire:click="mountAction('producir')" class="ct-detail-btn">Fabricar acrílicos</button>
        @endif
    </div>

    <section class="ct-client-section" aria-labelledby="ct-inv-product-moves">
        <h3 id="ct-inv-product-moves">Últimos movimientos</h3>
        @forelse ($movements as $move)
            @php $delta = (int) $move->cambio_existencia !== 0 ? (int) $move->cambio_existencia : ((int) $move->cambio_reserva_produccion ?: (int) $move->cambio_reserva_pedido); @endphp
            <div class="ct-inv-move">
                <time datetime="{{ $move->created_at }}">{{ \Illuminate\Support\Carbon::parse($move->created_at)->timezone('America/Santiago')->format('d/m H:i') }}</time>
                <span>{{ $types[$move->tipo] ?? $move->tipo }}@if ($move->motivo)<small>{{ $move->motivo }}</small>@endif</span>
                <strong @class(['is-out' => (int) $move->cambio_existencia < 0, 'is-in' => (int) $move->cambio_existencia > 0])>{{ $delta > 0 ? '+'.$delta : ($delta < 0 ? '−'.abs($delta) : '') }}</strong>
            </div>
        @empty
            <p class="ct-inv-note">Sin movimientos todavía.</p>
        @endforelse
    </section>
        </div>
    </section>
</div>
