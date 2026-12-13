@php
    $queue = $snapshot['queue'];
    $level = $snapshot['level'];
    $time = fn (?string $value): string => $value ? \Carbon\Carbon::parse($value)->timezone('America/Santiago')->format('d/m H:i:s') : '—';
    $lastSync = ! empty($snapshot['sync']['completed_at'])
        ? \Carbon\Carbon::createFromTimestamp($snapshot['sync']['completed_at'])->locale('es')->diffForHumans()
        : 'Pendiente';
@endphp
<div
    class="ct-status"
    x-bind:class="{ 'is-open': open }"
    x-data="{
        open: false,
        view: 0,
        show(index, smooth = true) {
            this.view = index;
            this.$nextTick(() => this.$refs.swipe?.scrollTo({ left: index * this.$refs.swipe.clientWidth, behavior: smooth ? 'smooth' : 'auto' }));
        },
    }"
    x-on:open-connection-panel.window="setTimeout(() => { open = true; $wire.showActivity($event.detail?.pageId ?? null); show($event.detail?.pageId ? 2 : 0, false) }, 0)"
    x-on:keydown.escape.window="open = false"
    wire:poll.visible.10s="refreshStatus"
>
    <button
        type="button"
        @class(['ct-status-button', 'is-busy' => $level === 'busy', 'is-error' => $level === 'error'])
        x-on:click="open = ! open; if (open) { $wire.showActivity(null); show(0, false) }"
        x-bind:aria-expanded="open.toString()"
        aria-haspopup="dialog"
        aria-controls="ct-status-panel"
        title="Conexión: {{ $snapshot['label'] }}"
    >
        <span @class(['ct-status-dot', 'is-ok' => $level === 'ok', 'is-busy' => $level === 'busy', 'is-error' => $level === 'error']) aria-hidden="true"></span>
        <span class="sr-only">Conexión:</span>
        <span class="ct-status-button-label">{{ $snapshot['label'] }}</span>
        <span class="ct-status-button-short" aria-hidden="true">{{ $level === 'error' ? 'Revisar' : $snapshot['label'] }}</span>
    </button>

    <div class="ct-status-modal" x-cloak x-show="open" x-transition.opacity.duration.200ms style="display:none">
    <div class="ct-status-backdrop" x-on:click="open = false" aria-hidden="true"></div>
    <div
        id="ct-status-panel"
        class="ct-status-panel"
        role="dialog"
        aria-modal="true"
        aria-label="Conexión y despliegues"
        x-trap.noscroll="open"
    >
        <div class="ct-status-bar">
            <div class="ct-status-tabs" role="tablist" aria-label="Vistas de conexión">
                @foreach (['Estado', 'Despliegues', 'Historial'] as $index => $tab)
                    <button type="button" role="tab" x-on:click="show({{ $index }})" x-bind:aria-selected="(view === {{ $index }}).toString()" x-bind:class="{ 'is-active': view === {{ $index }} }">{{ $tab }}</button>
                @endforeach
            </div>
            <button type="button" x-on:click="open = false" aria-label="Cerrar" class="ct-status-close">✕</button>
        </div>

        <div class="ct-swipe" x-ref="swipe" x-on:scroll.debounce.60ms="view = Math.round($el.scrollLeft / $el.clientWidth)">
            <section class="ct-swipe-view" aria-label="Estado de los servicios">
                <ul class="ct-status-list">
                    <li>
                        <span @class(['ct-status-dot', 'is-ok' => $queue['workerAvailable'], 'is-error' => ! $queue['workerAvailable']]) aria-hidden="true"></span>
                        <div>
                            <strong>{{ $queue['workerAvailable'] ? 'Publicador conectado' : 'Publicador sin señal' }}</strong>
                            <p>{{ $queue['workerHeartbeatAt'] ? 'Última señal: '.$time($queue['workerHeartbeatAt']) : 'Aún no hay una señal con hora registrada.' }}</p>
                        </div>
                    </li>
                    <li>
                        <span @class(['ct-status-dot', 'is-ok' => $queue['pendingCount'] === 0 && empty($queue['running']) && ! $queue['tracking'], 'is-busy' => $queue['pendingCount'] > 0 || ! empty($queue['running']) || $queue['tracking']]) aria-hidden="true"></span>
                        <div>
                            <strong>{{ $queue['pendingCount'] > 0 ? $queue['pendingCount'].' en espera' : 'Sin publicaciones en espera' }}</strong>
                            <p>
                                @if (! empty($queue['running']))Procesando: {{ $queue['running']['name'] ?? 'página' }}.
                                @elseif ($queue['tracking'])Comprobando el despliegue en Cloudflare.
                                @else Nada en curso.@endif
                            </p>
                        </div>
                    </li>
                    @if ($snapshot['failedCount'] > 0)
                        <li>
                            <span class="ct-status-dot is-error" aria-hidden="true"></span>
                            <div>
                                <strong>{{ $snapshot['failedCount'] }} {{ $snapshot['failedCount'] === 1 ? 'página con envío fallido' : 'páginas con envío fallido' }}</strong>
                                <p>Revisa la actividad y reintenta desde la tarjeta de la página.</p>
                            </div>
                        </li>
                    @endif
                    @if ($snapshot['syncEnabled'])
                        <li>
                            <span @class(['ct-status-dot', 'is-ok' => ! $snapshot['syncBusy'] && ! $snapshot['syncError'] && ! empty($snapshot['sync']['completed_at']), 'is-busy' => $snapshot['syncBusy'], 'is-error' => $snapshot['syncError']]) aria-hidden="true"></span>
                            <div class="ct-status-sync">
                                <div>
                                    <strong>{{ $snapshot['syncRunning'] ? 'Sincronizando con Supabase…' : ($snapshot['syncBusy'] ? 'Sincronización solicitada…' : ($snapshot['syncError'] ? 'Error de sincronización' : 'Supabase sincronizado')) }}</strong>
                                    <p>{{ $snapshot['syncError'] ? $snapshot['sync']['error'] : 'Última copia local: '.$lastSync.'. Automática cada 20 min.' }}</p>
                                </div>
                                <button type="button" wire:click="synchronize" wire:loading.attr="disabled" wire:target="synchronize" @disabled($snapshot['syncBusy']) class="ct-status-action">{{ $snapshot['syncBusy'] ? 'Sincronizando…' : 'Sincronizar' }}</button>
                            </div>
                        </li>
                    @else
                        <li>
                            <span @class(['ct-status-dot', 'is-ok' => $snapshot['databaseAvailable'], 'is-error' => ! $snapshot['databaseAvailable']]) aria-hidden="true"></span>
                            <div>
                                <strong>{{ $snapshot['databaseAvailable'] ? 'Base de datos conectada' : 'Base de datos sin respuesta' }}</strong>
                                <p>{{ $snapshot['databaseAvailable'] ? 'Los cambios se guardan directo en el servidor.' : 'No se pudo consultar la base del servidor. Reintenta en unos segundos.' }}</p>
                            </div>
                        </li>
                    @endif
                </ul>
            </section>

            @if ($activityLoaded)
                @livewire('publication-activity', ['pageId' => $activityPageId], key('publication-activity-'.($activityPageId ?? 'all')))
            @else
                <p class="ct-swipe-view ct-status-muted">Cargando la actividad…</p>
                <p class="ct-swipe-view ct-status-muted">Cargando el historial…</p>
            @endif
        </div>
    </div>
    </div>
</div>
