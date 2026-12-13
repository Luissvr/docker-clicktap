{{-- Detalle de un pedido o reserva: pago, abonos y acciones de entrega o cancelación. --}}
@php
    $money = fn (int $value): string => '$'.number_format($value, 0, ',', '.');
    $stateLabel = ['reservado' => 'Por entregar', 'entregado' => 'Entregado', 'cancelado' => 'Cancelado'][$order->estado] ?? $order->estado;
@endphp
@include('filament.pages.partials.inventario-modal-open', [
    'modalPhoto' => null,
    'key' => 'ct-inv-order',
    'title' => $order->cliente ?: 'Pedido sin cliente',
    'subtitle' => $stateLabel.', '.$order->canal.', '.\Illuminate\Support\Carbon::parse($order->created_at)->timezone('America/Santiago')->format('d/m/Y'),
])
    <dl class="ct-detail-facts">
        <div><dt>Producto</dt><dd>{{ $order->cantidad }} × {{ $order->producto_nombre }}</dd></div>
        <div><dt>Total</dt><dd>{{ $money($order->total_clp) }}</dd></div>
        <div><dt>Pagado</dt><dd>{{ $money($order->pagado_clp) }}</dd></div>
        <div><dt>Saldo</dt><dd>{{ $order->saldo_clp > 0 ? $money($order->saldo_clp) : 'Pagado' }}</dd></div>
        @if ($order->referencia_externa)
            <div class="is-wide"><dt>Folio o referencia</dt><dd>{{ $order->referencia_externa }}</dd></div>
        @endif
        @if ($order->reservado_hasta && $order->estado === 'reservado')
            <div class="is-wide"><dt>Revisar el</dt><dd>{{ \Illuminate\Support\Carbon::parse($order->reservado_hasta)->format('d/m/Y') }}</dd></div>
        @endif
    </dl>

    @if ($payments->isNotEmpty())
        <section class="ct-client-section" aria-labelledby="ct-inv-order-pay">
            <h3 id="ct-inv-order-pay">Pagos</h3>
            @foreach ($payments as $payment)
                <div class="ct-inv-move">
                    <time>{{ \Illuminate\Support\Carbon::parse($payment->fecha)->format('d/m/Y') }}</time>
                    <span>{{ (int) $payment->monto_clp < 0 ? 'Reembolso' : 'Abono' }}</span>
                    <strong>{{ $money(abs((int) $payment->monto_clp)) }}</strong>
                </div>
            @endforeach
        </section>
    @endif

    @if ($order->estado === 'reservado')
        @if ($order->saldo_clp > 0)
            <form wire:submit="registrarAbono('{{ $order->id }}')" class="ct-inv-inline" aria-label="Registrar abono">
                <label>
                    <span>Abono recibido CLP</span>
                    <input type="number" min="1" max="{{ $order->saldo_clp }}" step="1" inputmode="numeric" wire:model="abonoMonto" placeholder="Hasta {{ $money($order->saldo_clp) }}">
                    @error('abonoMonto') <em role="alert">{{ $message }}</em> @enderror
                    @error('monto_clp') <em role="alert">{{ $message }}</em> @enderror
                </label>
                <button type="submit" wire:loading.attr="disabled" wire:target="registrarAbono" class="ct-detail-btn">Registrar abono</button>
            </form>
        @endif
        @error('pedido') <p class="ct-inv-error" role="alert">{{ $message }}</p> @enderror
        <div class="ct-inv-tools">
            <button type="button" wire:click="deliver('{{ $order->id }}')" wire:confirm="¿Entregar {{ $order->cantidad }} × {{ $order->producto_nombre }}? Se descontará del stock." class="ct-detail-btn ct-detail-btn-primary">Entregar</button>
            <button type="button" wire:click="cancel('{{ $order->id }}')" wire:confirm="¿Cancelar el pedido? Las unidades reservadas vuelven a quedar libres." class="ct-detail-btn ct-detail-btn-quiet">Cancelar pedido</button>
        </div>
        @if ($order->pagado_clp > 0)
            <p class="ct-inv-note">Para cancelarlo, primero devuelve lo abonado.
                <button type="button" wire:click="refund('{{ $order->id }}')" wire:confirm="¿Registrar la devolución de {{ $money($order->pagado_clp) }}? Sale de la caja." class="ct-inv-link">Devolver {{ $money($order->pagado_clp) }}</button>
            </p>
        @endif
    @endif
@include('filament.pages.partials.inventario-modal-close')
