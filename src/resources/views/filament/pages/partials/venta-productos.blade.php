{{--
    Productos de una venta en terreno: una fila por producto con sus combos y «Otra»
    para cantidad y total libres. $catalog viene de FieldSaleService::catalog() y
    $model es la propiedad Livewire que guarda las líneas.
--}}
@php
    $money = fn (int $value): string => '$'.number_format($value, 0, ',', '.');
@endphp
<div
    class="ct-sale-lines"
    x-data="{
        lines: $wire.entangle('{{ $model }}'),
        combos: @js(collect($catalog)->map(fn (array $product): array => $product['combos'])),
        stock: @js(collect($catalog)->map(fn (array $product): ?int => $product['disponible'])),
        modes: { una: 1, dos: 2 },
        pick(sku, mode) { this.lines[sku].modo = this.lines[sku].modo === mode ? '' : mode },
        units(sku) {
            const line = this.lines[sku] ?? {};
            return this.modes[line.modo] ?? (line.modo === 'otra' ? (Number(line.cantidad) || 0) : 0);
        },
        amount(sku) {
            const line = this.lines[sku] ?? {};
            return this.modes[line.modo] ? this.combos[sku][this.modes[line.modo]] : (line.modo === 'otra' ? (Number(line.total) || 0) : 0);
        },
        short(sku) { return this.stock[sku] !== null && this.units(sku) > this.stock[sku] },
        get total() { return Object.keys(this.combos).reduce((sum, sku) => sum + this.amount(sku), 0) },
        get count() { return Object.keys(this.combos).reduce((sum, sku) => sum + this.units(sku), 0) },
        money(value) { return '$' + new Intl.NumberFormat('es-CL').format(value) },
    }"
>
    @foreach ($catalog as $sku => $product)
        <fieldset class="ct-sale-line" x-bind:class="lines['{{ $sku }}']?.modo && 'is-on'" wire:key="sale-line-{{ $sku }}">
            <legend class="sr-only">{{ $product['nombre'] }}</legend>
            <div class="ct-sale-line-head">
                <span class="ct-sale-line-name" aria-hidden="true">{{ $product['nombre'] }}</span>
                @if ($product['disponible'] === null)
                    <span class="ct-sale-stock is-out">No configurado</span>
                @else
                    <span class="ct-sale-stock" x-bind:class="short('{{ $sku }}') && 'is-out'">{{ $product['disponible'] === 0 ? 'Sin stock' : 'Quedan '.$product['disponible'] }}</span>
                @endif
            </div>
            <div class="ct-sale-seg">
                @foreach ($product['combos'] as $quantity => $total)
                    @php $mode = $quantity === 1 ? 'una' : 'dos'; @endphp
                    <button type="button" class="ct-sale-opt" x-on:click="pick('{{ $sku }}', '{{ $mode }}')" x-bind:aria-pressed="lines['{{ $sku }}']?.modo === '{{ $mode }}'" aria-label="{{ $product['nombre'] }}: {{ $quantity }} por {{ $money($total) }}">
                        {{ $quantity }} × {{ $money($total) }}
                    </button>
                @endforeach
                <button type="button" class="ct-sale-opt" x-on:click="pick('{{ $sku }}', 'otra')" x-bind:aria-pressed="lines['{{ $sku }}']?.modo === 'otra'" aria-label="{{ $product['nombre'] }}: otra cantidad">Otra</button>
            </div>
            <div class="ct-sale-custom" x-show="lines['{{ $sku }}']?.modo === 'otra'" x-cloak>
                <label>
                    <span>Cantidad</span>
                    <input type="number" min="1" max="1000" step="1" inputmode="numeric" x-model.number="lines['{{ $sku }}'].cantidad">
                </label>
                <label>
                    <span>Total recibido</span>
                    <input type="number" min="0" step="1" inputmode="numeric" placeholder="0" x-model.number="lines['{{ $sku }}'].total">
                </label>
            </div>
            @error($model.'.'.$sku) <p class="ct-sale-error" role="alert">{{ $message }}</p> @enderror
        </fieldset>
    @endforeach
    @error($model) <p class="ct-sale-error" role="alert">{{ $message }}</p> @enderror
    <p class="ct-sale-total" aria-live="polite">
        <span x-text="count === 0 ? 'Sin productos' : count + (count === 1 ? ' producto' : ' productos')"></span>
        <strong x-text="money(total)">$0</strong>
    </p>
</div>
