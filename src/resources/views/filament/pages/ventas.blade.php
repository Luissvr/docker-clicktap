<x-filament-panels::page>
    @if ($sale)
        @php
            $isDraft = $sale->estado === 'borrador';
        @endphp
        <section class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-ct-line bg-white p-4 sm:p-6">
                <div>
                    <p class="text-sm text-ct-muted">{{ match ($sale->estado) { 'borrador' => 'Venta en preparación', 'confirmada' => 'Venta confirmada', 'rechazada' => 'Cliente no continúa', 'cancelacion_pendiente' => 'Cancelación comercial pendiente', default => ucfirst($sale->estado) } }}</p>
                    <h2 class="mt-1 text-xl font-semibold text-ct-ink">{{ $sale->cliente_nombre ?: 'Cliente pendiente' }}</h2>
                    <p class="mt-1 text-sm text-ct-muted">Creada {{ \Illuminate\Support\Carbon::parse($sale->created_at)->timezone('America/Santiago')->format('d/m/Y H:i') }}</p>
                </div>
                <a href="{{ \App\Filament\Pages\Ventas::getUrl() }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-ct-line bg-white px-4 text-sm font-medium text-ct-ink hover:bg-ct-mist">
                    <x-heroicon-o-arrow-left class="h-4 w-4" aria-hidden="true" /> Volver a ventas
                </a>
            </div>

            <section class="rounded-xl border border-ct-line bg-white p-4 sm:p-6">
                <h3 class="font-semibold text-ct-ink">Página del cliente</h3>
                @if ($pageId)
                    <p class="mt-2 text-sm text-ct-muted">{{ $pageName }}</p>
                    <a href="{{ \App\Filament\Resources\PaginaResource::getUrl('edit', ['record' => $pageId, 'venta_id' => $sale->id]) }}" wire:navigate class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-lg border border-ct-line px-4 text-sm font-medium text-ct-ink hover:bg-ct-mist">
                        <x-heroicon-o-pencil-square class="h-4 w-4" aria-hidden="true" /> Editar página
                    </a>
                @elseif ($isDraft)
                    <p class="mt-2 text-sm text-ct-muted">Comienza la visita creando la página. Al guardarla volverás a esta misma venta.</p>
                    <a href="{{ \App\Filament\Resources\PaginaResource::getUrl('create', ['venta_id' => $sale->id]) }}" wire:navigate class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-lg bg-ct-blue px-4 text-sm font-semibold text-white hover:bg-ct-blue-hover">
                        <x-heroicon-o-plus class="h-4 w-4" aria-hidden="true" /> Crear página
                    </a>
                @else
                    <p class="mt-2 text-sm text-ct-muted">Esta venta se confirmó sin una página asociada.</p>
                @endif
            </section>

            <div @if ($isDraft) x-data="{
                google: $wire.entangle('data.tarjeta_google'),
                modo: $wire.entangle('data.forma_cobro'),
                cantidad: $wire.entangle('data.cantidad_personalizada'),
                totalPersonalizado: $wire.entangle('data.precio_recibido_clp'),
                get unidades() { return !this.google ? 0 : this.modo === 'una' ? 1 : this.modo === 'dos' ? 2 : (Number(this.cantidad) || 0) },
                get total() { return !this.google ? 0 : this.modo === 'una' ? 15000 : this.modo === 'dos' ? 20000 : (Number(this.totalPersonalizado) || 0) },
                format(value) { return new Intl.NumberFormat('es-CL').format(value) }
            }" @endif class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(16rem,0.7fr)]">
                <div class="rounded-xl border border-ct-line bg-white p-4 sm:p-6">
                    <h3 class="mb-4 text-base font-semibold text-ct-ink">Datos de la venta</h3>
                    @if ($isDraft)
                        {{ $this->form }}
                    @else
                        <p class="text-sm text-ct-muted">{{ $sale->estado === 'confirmada' || $sale->estado === 'cancelacion_pendiente' ? 'El stock de esta venta ya fue descontado. Una devolución física y un reembolso requieren registros separados.' : 'El cliente no continuó con esta venta. Se conserva su historial.' }}</p>
                        <p class="mt-2 text-sm text-ct-muted">Cliente: {{ $sale->cliente_nombre ?: 'Sin nombre' }}</p>
                        @if ($sale->local_nombre)
                            <p class="mt-1 text-sm text-ct-muted">Local: {{ $sale->local_nombre }}</p>
                        @endif
                    @endif
                </div>

                <aside class="space-y-4">
                    <section class="rounded-xl border border-ct-line bg-white p-4 sm:p-6">
                        <h3 class="font-semibold text-ct-ink">Resumen</h3>
                        @if ($isDraft)
                            <p class="mt-2 text-sm text-ct-muted">Tarjeta Google · <span x-text="unidades"></span> <span x-text="unidades === 1 ? 'unidad' : 'unidades'"></span></p>
                            <p class="mt-1 text-xl font-semibold text-ct-ink">$<span x-text="format(total)"></span> CLP</p>
                        @else
                            <p class="mt-2 text-sm text-ct-muted">Tarjeta Google · {{ (int) $sale->cantidad_tarjetas }} {{ (int) $sale->cantidad_tarjetas === 1 ? 'unidad' : 'unidades' }}</p>
                            <p class="mt-1 text-xl font-semibold text-ct-ink">${{ number_format($sale->total_clp, 0, ',', '.') }} CLP</p>
                        @endif
                        <p class="mt-2 text-xs text-ct-muted">Total recibido por la cantidad seleccionada.</p>
                    </section>
                </aside>
            </div>

            @if ($sale->estado === 'confirmada' && \App\Support\Contabilidad\TablasContables::disponibles())
                @php
                    $documento = $documents[$sale->id] ?? null;
                @endphp
                <section class="rounded-xl border border-ct-line bg-white p-4 sm:p-6">
                    <h3 class="font-semibold text-ct-ink">Documento tributario</h3>
                    @if ($documento)
                        <p class="mt-2 text-sm text-ct-muted">{{ $documento->etiqueta() }} del {{ $documento->fecha_emision->format('d-m-Y') }} por ${{ number_format($documento->total, 0, ',', '.') }}. Ya cuenta en el IVA de {{ $documento->periodo_iva }}.</p>
                    @else
                        <p class="mt-2 text-sm text-ct-muted">Esta venta todavía no tiene boleta o factura registrada en Contabilidad, así que no aparece en el IVA del mes.</p>
                        <a href="{{ \App\Filament\Clusters\Contabilidad\Resources\DocumentoResource::getUrl('create', ['venta' => $sale->id]) }}" wire:navigate class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-lg bg-ct-blue px-4 text-sm font-semibold text-white hover:bg-ct-blue-hover">
                            <x-heroicon-o-document-plus class="h-4 w-4" aria-hidden="true" /> Registrar boleta
                        </a>
                    @endif
                </section>
            @endif

            @if ($isDraft)
                <div class="space-y-3">
                    <x-filament::button wire:click="saveDraft" color="gray" icon="heroicon-o-bookmark" class="w-full">Guardar borrador</x-filament::button>
                    <x-filament::button wire:click="confirmSale" icon="heroicon-o-check" class="w-full">Confirmar venta</x-filament::button>
                    <x-filament::button wire:confirm="¿Eliminar este borrador de venta? La página se conservará." wire:click="deleteDraft" color="danger" icon="heroicon-o-trash" class="w-full">Eliminar borrador</x-filament::button>
                </div>
            @endif
            @if (in_array($sale->estado, ['borrador', 'confirmada'], true))
                <section class="rounded-xl border border-ct-line bg-white p-4 sm:p-6">
                    <h3 class="font-semibold text-ct-ink">Si el cliente no continúa</h3>
                    <p class="mt-1 text-sm text-ct-muted">La página se desactivará y se solicitará retirar su acceso público. El sitio puede seguir visible hasta confirmar el despliegue. Los pagos y las tarjetas entregadas se resuelven por separado.</p>
                    <label for="sale-rejection-reason" class="mt-4 block text-sm font-medium text-ct-ink">Motivo</label>
                    <textarea id="sale-rejection-reason" wire:model="rejectionReason" rows="3" maxlength="500" placeholder="Describe por qué no se concretó la venta" class="mt-1 block w-full rounded-lg border-ct-line" aria-describedby="sale-rejection-help"></textarea>
                    <p id="sale-rejection-help" class="mt-1 text-xs text-ct-muted">El motivo queda en el historial interno.</p>
                    @error('rejectionReason') <p class="mt-1 text-sm text-[#B70000]" role="alert">{{ $message }}</p> @enderror
                    <x-filament::button wire:click="rejectSale" wire:confirm="¿Marcar que el cliente no continúa y solicitar la retirada de su página?" wire:loading.attr="disabled" wire:target="rejectSale" color="danger" class="mt-4 min-h-11 w-full sm:w-auto">Cliente no continúa · retirar acceso</x-filament::button>
                </section>
            @elseif ($sale->estado === 'cancelacion_pendiente')
                <p class="rounded-xl border border-ct-line bg-white p-4 text-sm text-ct-muted">La página está desactivada. Revisa la retirada en Publicaciones y registra aparte cualquier devolución de tarjetas o dinero.</p>
            @endif
        </section>
    @else
        @php
            $estadoVenta = fn (string $estado): string => match ($estado) { 'borrador' => 'Borrador', 'confirmada' => 'Confirmada', 'rechazada' => 'No concretada', 'cancelacion_pendiente' => 'Cancelación pendiente', default => ucfirst($estado) };
            $grupos = [
                'En preparación' => $sales->where('estado', 'borrador'),
                'Cerradas' => $sales->where('estado', '!=', 'borrador'),
            ];
            $contabilidad = \App\Support\Contabilidad\TablasContables::disponibles();
        @endphp
        <section class="ct-sales">
            <header class="ct-sales-head">
                <div>
                    <h2 class="ct-sheet-title">Ventas de terreno</h2>
                    <p class="ct-books-lead">Prepara la página en la visita, guarda la oportunidad y retómala cuando el cliente decida.</p>
                </div>
                <x-filament::button wire:click="createSale" icon="heroicon-o-plus" class="min-h-11">Crear venta</x-filament::button>
            </header>

            @if ($sales->isEmpty())
                <div class="ct-sheet ct-sales-empty">
                    <h3 class="ct-sheet-title">Aún no hay ventas</h3>
                    <p class="ct-books-lead">Crea un borrador antes de comenzar la visita.</p>
                </div>
            @else
                @foreach ($grupos as $titulo => $filas)
                    @continue($filas->isEmpty())
                    <section class="ct-sheet ct-sales-book" aria-labelledby="ventas-{{ \Illuminate\Support\Str::slug($titulo) }}">
                        <h3 id="ventas-{{ \Illuminate\Support\Str::slug($titulo) }}" class="ct-sales-group">{{ $titulo }} <span>{{ $filas->count() }}</span></h3>
                        <ol class="ct-sales-rows">
                            @foreach ($filas as $saleRow)
                                @php
                                    $documento = $documents[$saleRow->id] ?? null;
                                    $cerrada = $saleRow->estado === 'confirmada';
                                @endphp
                                <li wire:key="venta-{{ $saleRow->id }}" @class(['ct-sale', 'is-'.$saleRow->estado, 'has-doc' => $contabilidad && $saleRow->estado !== 'borrador'])>
                                    <a href="{{ \App\Filament\Pages\Ventas::getUrl(['venta' => $saleRow->id]) }}" wire:navigate class="ct-sale-main">
                                        <span class="ct-sale-state">{{ $estadoVenta($saleRow->estado) }}</span>
                                        <span class="ct-sale-who">
                                            <strong>{{ $saleRow->cliente_nombre ?: 'Cliente pendiente' }}</strong>
                                            <span>{{ $saleRow->local_nombre ?: 'Local pendiente' }} · {{ $saleRow->pagina_nombre ?: 'Página pendiente' }}</span>
                                        </span>
                                        <time class="ct-sale-date" datetime="{{ $saleRow->created_at }}">{{ \Illuminate\Support\Carbon::parse($saleRow->created_at)->timezone('America/Santiago')->format('d-m-Y H:i') }}</time>
                                        <span class="ct-sale-total">{{ $saleRow->total_clp > 0 ? '$'.number_format($saleRow->total_clp, 0, ',', '.') : 'Sin monto' }}</span>
                                        <span class="ct-sale-open">{{ $saleRow->estado === 'borrador' ? 'Continuar venta' : 'Ver venta' }}</span>
                                    </a>
                                    @if ($contabilidad && $saleRow->estado !== 'borrador')
                                        <div class="ct-sale-doc">
                                            @if ($documento)
                                                <span class="ct-chip is-ok">{{ $documento->etiqueta() }}</span>
                                            @elseif ($cerrada)
                                                <a href="{{ \App\Filament\Clusters\Contabilidad\Resources\DocumentoResource::getUrl('create', ['venta' => $saleRow->id]) }}" wire:navigate class="ct-todo-link">Registrar boleta</a>
                                            @endif
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endforeach
            @endif
        </section>
    @endif
</x-filament-panels::page>
