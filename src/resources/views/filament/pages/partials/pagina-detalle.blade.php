@php
    $page = $detail;
    $inTrash = $page->papelera_en !== null;
    $isRejected = $page->estado_comercial === 'rechazada';
    $isSold = $page->estado_comercial === 'vendida';
    $isForSale = $page->estado_comercial === 'por_vender';
    $hasError = in_array($page->publicacion_estado, ['fallida', 'retirada_fallida'], true);
    $withdrawal = in_array($page->publicacion_estado, ['retirada_pendiente', 'retirando', 'retirada_enviada', 'retirada_fallida'], true);
    $task = $pageStatuses[$page->id] ?? null;
    $taskBusy = in_array($task['state'] ?? null, ['pendiente', 'procesando', 'comprobando_cloudflare'], true);
    $techTone = match (true) {
        $hasError => 'error',
        in_array($page->publicacion_estado, ['publicada', 'enviada', 'legado'], true) => 'ok',
        in_array($page->publicacion_estado, ['publicando', 'retirando', 'retirada_pendiente', 'retirada_enviada'], true) => 'busy',
        default => 'idle',
    };
    $stage = match (true) {
        $isRejected => 'rejected',
        $isSold => 'sold',
        $isForSale && $detailIsDraft => 'draft',
        $isForSale => 'for_sale',
        default => 'review',
    };
    $saleState = $page->venta_id ? match ($page->estado_comercial) {
        'vendida' => 'Confirmada',
        'rechazada' => 'No concretada',
        null => 'Cancelación pendiente',
        default => 'Borrador',
    } : null;
    $publicUrl = $page->activo && in_array($page->publicacion_estado, ['publicada', 'enviada', 'legado'], true)
        ? rtrim((string) config('services.cloudflare.public_url', 'https://clicktap.app'), '/').'/'.rawurlencode($page->slug)
        : null;
    $coverColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $page->color_fondo) ? $page->color_fondo : '#E9F1E1';
    $name = $page->nombre_publico ?: 'Página sin nombre';
@endphp

<div
    class="ct-detail-backdrop"
    wire:key="ct-detail"
    x-data="{
        rejecting: false,
        selling: false,
        closing: false,
        close() { this.closing = true; document.documentElement.classList.remove('ct-modal-open'); this.$wire.closePage(); },
        init() { document.documentElement.classList.add('ct-modal-open'); this.$nextTick(() => this.$refs.dialog.focus({ preventScroll: true })); },
        destroy() { document.documentElement.classList.remove('ct-modal-open'); },
        typing(event) { return ['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target.tagName) || event.target.isContentEditable; },
        go(id) { if (id) { this.rejecting = false; this.selling = false; this.$wire.openPage(id); } },
    }"
    x-show="! closing"
    x-on:keydown.escape.window="rejecting ? rejecting = false : (selling ? selling = false : close())"
    x-on:keydown.arrow-left.window="typing($event) || go(@js($detailPrevId))"
    x-on:keydown.arrow-right.window="typing($event) || go(@js($detailNextId))"
    x-on:click.self="close()"
>
    <section x-ref="dialog" tabindex="-1" class="ct-detail" role="dialog" aria-modal="true" aria-labelledby="ct-detail-title" wire:loading.class="is-busy" wire:target="openPage">
        <header class="ct-detail-head">
            <div class="ct-detail-logo" style="background-color: {{ $coverColor }}">
                @if ($detailCover)
                    <img src="{{ $detailCover }}" alt="" class="h-full w-full object-contain p-1.5">
                @else
                    <span aria-hidden="true">{{ mb_strtoupper(mb_substr($page->nombre_publico ?: $page->slug, 0, 1)) }}</span>
                @endif
            </div>
            <div class="ct-detail-heading">
                <h2 id="ct-detail-title">{{ $name }}</h2>
                <p>/{{ $page->slug }} · {{ $page->local?->nombre_interno ?: 'Sin local' }}</p>
            </div>
            <div class="ct-detail-nav">
                <button type="button" x-on:click="go(@js($detailPrevId))" @disabled(! $detailPrevId) class="ct-detail-icon" aria-label="Página anterior" title="Página anterior (←)">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m12 5-5 5 5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <button type="button" x-on:click="go(@js($detailNextId))" @disabled(! $detailNextId) class="ct-detail-icon" aria-label="Página siguiente" title="Página siguiente (→)">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m8 5 5 5-5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <button type="button" x-on:click="close()" class="ct-detail-icon" aria-label="Cerrar" title="Cerrar (Esc)">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m6 6 8 8M14 6l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
        </header>

        <div class="ct-detail-body">
            @if ($inTrash)
                <p class="ct-detail-banner">
                    <strong>En papelera hasta el {{ $page->papelera_en->copy()->addDays(30)->format('d/m/Y') }}.</strong>
                    {{ $withdrawal ? 'El acceso puede seguir visible hasta verificar la retirada.' : 'Sin acceso público comprobado o nunca publicada.' }}
                </p>
            @else
                <ol class="ct-track" aria-label="Estado comercial">
                    <li @class(['is-done' => in_array($stage, ['for_sale', 'sold'], true) || ($stage === 'rejected' && ! $detailIsDraft), 'is-current' => $stage === 'draft'])><span class="ct-track-dot" aria-hidden="true"></span>Borrador</li>
                    <li @class(['is-done' => $stage === 'sold' || $stage === 'rejected', 'is-current' => $stage === 'for_sale'])><span class="ct-track-dot" aria-hidden="true"></span>Por vender</li>
                    <li @class(['is-current' => in_array($stage, ['sold', 'rejected'], true), 'is-rejected' => $stage === 'rejected'])><span class="ct-track-dot" aria-hidden="true"></span>{{ $stage === 'rejected' ? 'Rechazada' : 'Vendida' }}</li>
                </ol>
                @if ($stage === 'review')
                    <p class="ct-detail-note">Sin estado comercial: revisa la venta asociada.</p>
                @endif
            @endif

            <p class="ct-detail-tech">
                <span class="ct-tech-dot is-{{ $techTone }}" aria-hidden="true"></span>
                <span>{{ $technicalStatus($page->publicacion_estado) }}</span>
                <span class="ct-detail-tech-meta">{{ $page->publicada_en ? 'Último envío '.$page->publicada_en->format('d/m/Y H:i') : 'Aún no enviada' }} · {{ $page->activo ? 'Activa' : 'Inactiva' }}</span>
                @if ($task && in_array($task['state'] ?? null, ['pendiente', 'procesando', 'comprobando_cloudflare', 'fallida', 'retirada_fallida'], true))
                    <button type="button" x-on:click="$dispatch('open-connection-panel', { pageId: @js($page->id) })" class="ct-detail-link">Ver actividad ({{ str_replace('_', ' ', $task['state']) }})</button>
                @endif
            </p>

            <dl class="ct-detail-facts">
                <div><dt>Local</dt><dd>{{ $page->local?->nombre_interno ?: 'Sin local' }}</dd></div>
                <div><dt>Venta</dt><dd>
                    @if ($page->venta_id)
                        <a href="{{ \App\Filament\Pages\StockTarjetas::getUrl(['venta' => $page->venta_id]) }}" wire:navigate class="ct-detail-link">{{ $saleState }}</a>
                    @else
                        Sin venta
                    @endif
                </dd></div>
                <div><dt>Creada</dt><dd>{{ $page->created_at?->format('d/m/Y') ?? '—' }}</dd></div>
                <div><dt>Actualizada</dt><dd>{{ $page->updated_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
            </dl>

            @if ($saleSummary !== [] && ! $isForSale)
                <div class="ct-detail-sold">
                    <ul>
                        @foreach ($saleSummary as $line)
                            <li><span>{{ $line['cantidad'] }} × {{ $line['nombre'] }}</span><span>${{ number_format($line['subtotal'], 0, ',', '.') }}</span></li>
                        @endforeach
                    </ul>
                    <p><span>Total</span><strong>${{ number_format(array_sum(array_column($saleSummary, 'subtotal')), 0, ',', '.') }}</strong></p>
                </div>
            @endif

            @if ($albumsAvailable)
                <div class="ct-detail-albums">
                    <span class="ct-detail-albums-label">Álbumes</span>
                    @forelse ($page->albumes as $album)
                        <span class="ct-detail-album">
                            {{ $album->nombre }}
                            <button type="button" wire:click="removePageFromAlbum('{{ $page->id }}', '{{ $album->id }}')" aria-label="Quitar del álbum {{ $album->nombre }}" title="Quitar del álbum">
                                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m6 6 8 8M14 6l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                            </button>
                        </span>
                    @empty
                        <span class="ct-detail-muted">Sin álbum</span>
                    @endforelse
                </div>
            @endif

            <div class="ct-detail-cta" x-show="! selling">
                @if ($inTrash)
                    <button type="button" wire:click="downloadBackup('{{ $page->id }}')" class="ct-detail-btn">Descargar respaldo</button>
                    @if ($detailCanLeaveTrash)
                        <button type="button" wire:click="restoreFromTrash('{{ $page->id }}')" class="ct-detail-btn ct-detail-btn-primary">Restaurar</button>
                        <button type="button" wire:click="deleteFromTrash('{{ $page->id }}')" wire:confirm="¿Eliminar definitivamente esta página y sus enlaces? Descarga primero el respaldo si lo necesitas." class="ct-detail-btn ct-detail-btn-danger">Eliminar definitivamente</button>
                    @elseif (! $taskBusy)
                        <button type="button" wire:click="retryWithdrawal('{{ $page->id }}')" class="ct-detail-btn">Reintentar retirada</button>
                    @endif
                @else
                    @if ($stage === 'draft')
                        <button type="button" wire:click="publishDraft('{{ $page->id }}')" wire:confirm="¿Activar esta página y solicitar su publicación en Cloudflare?" wire:loading.attr="disabled" wire:target="publishDraft" class="ct-detail-btn ct-detail-btn-primary">Poner a la venta</button>
                    @endif
                    @if ($isForSale)
                        @if ($saleCatalog)
                            <button type="button" x-on:click="selling = true; rejecting = false; $nextTick(() => $refs.sale.scrollIntoView({ block: 'nearest', behavior: 'smooth' }))" aria-controls="ct-detail-sale" @class(['ct-detail-btn', 'ct-detail-btn-primary' => $stage === 'for_sale'])>{{ $page->venta_id && $saleState === 'Borrador' ? 'Continuar venta' : 'Registrar venta' }}</button>
                        @endif
                        <button type="button" x-on:click="rejecting = ! rejecting" x-bind:aria-expanded="rejecting.toString()" class="ct-detail-btn">Rechazar</button>
                    @endif
                    @if (! $isRejected && $hasError && $page->activo)
                        <button type="button" wire:click="publishPage('{{ $page->id }}')" wire:loading.attr="disabled" wire:target="publishPage" class="ct-detail-btn">Reintentar publicación</button>
                    @elseif (! $page->activo && $page->publicacion_estado === 'retirada_fallida' && ! $taskBusy)
                        <button type="button" wire:click="retryWithdrawal('{{ $page->id }}')" wire:loading.attr="disabled" wire:target="retryWithdrawal" class="ct-detail-btn">Reintentar retirada</button>
                    @endif
                @endif
            </div>

            @if ($isForSale && ! $inTrash && $saleCatalog)
                <section id="ct-detail-sale" x-ref="sale" x-cloak x-show="selling" class="ct-detail-sale" aria-labelledby="ct-detail-sale-title">
                    <header class="ct-detail-sale-head">
                        <h3 id="ct-detail-sale-title">Registrar venta</h3>
                        <p>El stock se descuenta al confirmar.</p>
                    </header>
                    @include('filament.pages.partials.venta-productos', ['catalog' => $saleCatalog, 'model' => 'saleLines'])
                    <div class="ct-detail-sale-fields">
                        <label>
                            <span>Cliente</span>
                            <input type="text" wire:model="saleClient" maxlength="255" autocomplete="off" placeholder="Nombre de quien compra">
                            @error('saleClient') <em class="ct-sale-error" role="alert">{{ $message }}</em> @enderror
                        </label>
                        <label>
                            <span>Local o negocio</span>
                            <input type="text" wire:model="saleLocal" maxlength="255" autocomplete="off">
                        </label>
                    </div>
                    <div class="ct-detail-sale-actions">
                        <button type="button" wire:click="confirmPageSale" wire:confirm="¿Confirmar la venta? Se descontará el stock y la página quedará Vendida." wire:loading.attr="disabled" wire:target="confirmPageSale,saveSaleDraft" class="ct-detail-btn ct-detail-btn-primary">Confirmar venta</button>
                        <button type="button" wire:click="saveSaleDraft" wire:loading.attr="disabled" wire:target="confirmPageSale,saveSaleDraft" class="ct-detail-btn">Guardar borrador</button>
                        <button type="button" x-on:click="selling = false" class="ct-detail-btn ct-detail-btn-quiet">Cancelar</button>
                    </div>
                </section>
            @endif

            @if ($isForSale && ! $inTrash)
                <div x-cloak x-show="rejecting" class="ct-detail-reject">
                    <p>Se desactivará la página y se solicitará retirar su acceso. Hasta verificar el despliegue podría seguir visible. Los pagos y tarjetas se resuelven aparte.</p>
                    <label for="detail-withdraw-{{ $page->id }}">Motivo</label>
                    <textarea id="detail-withdraw-{{ $page->id }}" wire:model="withdrawalReasons.{{ $page->id }}" rows="2" maxlength="500"></textarea>
                    @error('withdrawalReasons.'.$page->id) <p class="ct-detail-error" role="alert">{{ $message }}</p> @enderror
                    <div class="ct-detail-reject-actions">
                        <button type="button" wire:click="withdrawPage('{{ $page->id }}')" wire:confirm="¿Rechazar esta página y solicitar la retirada pública?" wire:loading.attr="disabled" wire:target="withdrawPage" class="ct-detail-btn ct-detail-btn-danger-solid">Confirmar rechazo</button>
                        <button type="button" x-on:click="rejecting = false" class="ct-detail-btn">Cancelar</button>
                    </div>
                </div>
            @endif
        </div>

        <footer class="ct-detail-foot">
            <div class="ct-detail-links">
                @unless ($inTrash)
                    <a href="{{ $pageEditUrl($page) }}" wire:navigate class="ct-detail-link">Editar</a>
                    <a href="{{ route('paginas.preview', $page) }}" target="_blank" rel="noopener noreferrer" class="ct-detail-link">Vista previa</a>
                @endunless
                @if ($publicUrl)
                    <a href="{{ $publicUrl }}" target="_blank" rel="noopener noreferrer" class="ct-detail-link">Abrir sitio</a>
                @endif
            </div>
            @if ($trashAvailable && ! $inTrash)
                <button type="button" wire:click="moveToTrash('{{ $page->id }}')" wire:confirm="¿Mover esta página a la papelera por 30 días? Se desactivará y se solicitará retirar su acceso público." class="ct-detail-trash">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M4.5 6h11M8 6V4.5h4V6m-6 0 .7 9.5h6.6L14 6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    Papelera
                </button>
            @endif
        </footer>
    </section>
</div>
