{{-- Detalle de una venta de terreno (reemplaza la vista Ventas): borrador editable, confirmación, boleta y «Cliente no continúa». --}}
@php
    $money = fn (int $value): string => '$'.number_format($value, 0, ',', '.');
    $isDraft = $sale->estado === 'borrador';
    $stateLabel = ['borrador' => 'Venta en preparación', 'confirmada' => 'Venta confirmada', 'rechazada' => 'Cliente no continúa', 'cancelacion_pendiente' => 'Cancelación pendiente'][$sale->estado] ?? $sale->estado;
    $total = array_sum(array_column($summary, 'subtotal'));
@endphp
@include('filament.pages.partials.inventario-modal-open', [
    'modalPhoto' => null,
    'key' => 'ct-inv-sale',
    'title' => $sale->cliente_nombre ?: ($sale->pagina_nombre ?: ($isDraft ? 'Nueva venta' : 'Cliente pendiente')),
    'subtitle' => $stateLabel.', '.\Illuminate\Support\Carbon::parse($sale->confirmada_en ?? $sale->created_at)->timezone('America/Santiago')->format('d/m/Y H:i'),
])
    @if ($isDraft)
        <div class="ct-detail-sale-fields">
            <label>
                <span>Cliente</span>
                <input type="text" wire:model="saleClient" maxlength="255" autocomplete="off" data-autofocus placeholder="Nombre de quien compra">
                @error('saleClient') <em role="alert">{{ $message }}</em> @enderror
            </label>
            <label>
                <span>Local o negocio (opcional)</span>
                <input type="text" wire:model="saleLocal" maxlength="255" autocomplete="off" placeholder="Nombre del local">
            </label>
        </div>
        @include('filament.pages.partials.venta-productos', ['catalog' => $catalog, 'model' => 'saleLines'])
        <div class="ct-detail-sale-actions">
            <button type="button" wire:click="confirmSale" wire:confirm="¿Confirmar la venta? Se descontará el stock{{ $sale->pagina_id ? ' y la página quedará Vendida' : '' }}." wire:loading.attr="disabled" wire:target="confirmSale,saveSale" class="ct-detail-btn ct-detail-btn-primary">Confirmar venta</button>
            <button type="button" wire:click="saveSale" wire:loading.attr="disabled" wire:target="confirmSale,saveSale" class="ct-detail-btn">Guardar borrador</button>
            <button type="button" wire:click="deleteDraft" wire:confirm="¿Eliminar este borrador? {{ $sale->pagina_id ? 'La página se conserva.' : '' }}" class="ct-detail-btn ct-detail-btn-quiet">Eliminar borrador</button>
        </div>
    @else
        <section class="ct-client-section" aria-labelledby="ct-inv-sale-items">
            <h3 id="ct-inv-sale-items">Productos</h3>
            @forelse ($summary as $line)
                <div class="ct-inv-move"><span>{{ $line['cantidad'] }} × {{ $line['nombre'] }}</span><strong>{{ $money($line['subtotal']) }}</strong></div>
            @empty
                <p class="ct-inv-note">Sin productos guardados.</p>
            @endforelse
            <div class="ct-inv-move is-total"><span>Total</span><strong>{{ $money($total) }}</strong></div>
        </section>
        @if ($sale->local_nombre)
            <p class="ct-inv-note">Local: {{ $sale->local_nombre }}</p>
        @endif
    @endif

    <section class="ct-client-section" aria-labelledby="ct-inv-sale-page">
        <h3 id="ct-inv-sale-page">Página del cliente</h3>
        @if ($sale->pagina_id)
            <div class="ct-inv-move">
                <span>{{ $sale->pagina_nombre ?: 'Página vinculada' }}</span>
                <a href="{{ \App\Filament\Pages\PublicacionesSitio::getUrl(['pagina' => $sale->pagina_id]) }}" wire:navigate class="ct-inv-link">Abrir en Páginas</a>
            </div>
        @elseif ($isDraft)
            <p class="ct-inv-note">Puedes crear la página durante la visita; al guardarla vuelves a esta venta.
                <a href="{{ \App\Filament\Resources\PaginaResource::getUrl('create', ['venta_id' => $sale->id]) }}" wire:navigate class="ct-inv-link">Crear página</a>
            </p>
        @else
            <p class="ct-inv-note">Esta venta se confirmó sin página.</p>
        @endif
    </section>

    @if ($sale->estado === 'confirmada' && \App\Support\Contabilidad\TablasContables::disponibles())
        <section class="ct-client-section" aria-labelledby="ct-inv-sale-doc">
            <h3 id="ct-inv-sale-doc">Documento tributario</h3>
            @if ($document)
                <p class="ct-inv-note">{{ $document->etiqueta() }} del {{ $document->fecha_emision->format('d-m-Y') }} por {{ $money((int) $document->total) }}.</p>
            @else
                <p class="ct-inv-note">Sin boleta ni factura; no entra en el IVA del mes.
                    <a href="{{ \App\Filament\Clusters\Contabilidad\Resources\DocumentoResource::getUrl('create', ['venta' => $sale->id]) }}" wire:navigate class="ct-inv-link">Registrar boleta</a>
                </p>
            @endif
        </section>
    @endif

    @if (in_array($sale->estado, ['borrador', 'confirmada'], true))
        <details class="ct-inv-reject">
            <summary>El cliente no continúa</summary>
            <p class="ct-inv-note">{{ $sale->pagina_id ? 'La página se desactivará y se pedirá retirar su acceso público. ' : '' }}No cambia pagos ni unidades entregadas.</p>
            <label>
                <span class="sr-only">Motivo</span>
                <textarea wire:model="rejectionReason" rows="2" maxlength="500" placeholder="Por qué no se concretó"></textarea>
                @error('rejectionReason') <em role="alert">{{ $message }}</em> @enderror
            </label>
            <button type="button" wire:click="rejectSale" wire:confirm="¿Marcar que el cliente no continúa?" class="ct-detail-btn">Marcar como no concretada</button>
        </details>
    @elseif ($sale->estado === 'cancelacion_pendiente')
        <p class="ct-inv-note">La página está desactivada. Resuelve aparte la devolución del dinero y de las unidades.</p>
    @endif
@include('filament.pages.partials.inventario-modal-close')
