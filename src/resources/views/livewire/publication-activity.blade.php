<div class="ct-activity-content" wire:poll.visible.3s>
    @php
        $syncActive = ! empty($sync['running_since']);
        $syncError = ! empty($sync['error']);
        $publishActive = ! empty($publicationStatus['running']) || ! empty($publicationStatus['pending']);
        $cloudflareActive = ! empty($publicationStatus['tracking']);
        $latestState = $latestOperation['state'] ?? null;
    @endphp
    <div class="ct-swipe-view">
    <section class="ct-connection-map" aria-label="Comunicación entre servicios">
        <div class="ct-connection-heading">
            <h3>Comunicación entre servicios</h3>
            <p>Las líneas se mueven mientras hay una operación registrada. El envío y el despliegue son etapas distintas.</p>
        </div>
        <div class="ct-connection-flow">
            @if ($syncEnabled)
                <div class="ct-connection-node">
                    <span class="ct-connection-icon ct-connection-icon-supabase" aria-hidden="true"><img src="{{ asset('images/supabase-icon.svg') }}" alt="" width="23" height="24"></span>
                    <div><strong>Supabase</strong><p>{{ $syncError ? 'Error al actualizar la copia local' : ($syncActive ? 'Sincronizando catálogo' : (! empty($sync['completed_at']) ? 'Última copia local disponible' : 'Sin sincronización confirmada')) }}</p>
                        @if (! empty($sync['completed_at']))<small>Última copia: {{ \Carbon\Carbon::createFromTimestamp($sync['completed_at'])->timezone('America/Santiago')->format('d/m/Y H:i') }}</small>@endif
                    </div>
                    @if ($supabaseUrl)<a href="{{ $supabaseUrl }}" target="_blank" rel="noopener noreferrer">Abrir servicio</a>@else<small>Enlace no configurado</small>@endif
                </div>
                <div @class(['ct-connection-link', 'is-active' => $syncActive && ! $syncError, 'is-error' => $syncError])><span>{{ $syncActive ? 'Guardando y replicando' : ($syncError ? 'Sincronización con error' : 'Guardado y réplica') }}</span></div>
            @else
                <div class="ct-connection-node">
                    <span class="ct-connection-icon ct-connection-icon-database" aria-hidden="true"><x-heroicon-o-circle-stack class="h-6 w-6" /></span>
                    <div><strong>Base de datos</strong><p>PostgreSQL del servidor, sin copias intermedias</p></div>
                </div>
                <div class="ct-connection-link"><span>Guardado directo</span></div>
            @endif
            <div class="ct-connection-node ct-connection-node-server">
                <span class="ct-connection-icon ct-connection-icon-server" aria-hidden="true"><x-heroicon-o-server-stack class="h-6 w-6" /></span>
                <div><strong>Servidor ClickTap</strong><p>{{ $publishActive ? 'Procesando solicitud de publicación' : (! empty($publicationStatus['workerAvailable']) ? 'Publicador con señal reciente' : 'Publicador sin señal reciente') }}</p></div>
            </div>
            <div @class(['ct-connection-link', 'is-active' => $publishActive])><span>{{ $publishActive ? 'Enviando al repositorio' : 'Publicación' }}</span></div>
            <div class="ct-connection-node">
                <span class="ct-connection-icon ct-connection-icon-repo" aria-hidden="true">⌘</span>
                <div><strong>Repositorio y compilación</strong><p>{{ $publishActive ? 'Operación en curso; consulta el detalle' : (! empty($latestOperation['commit']) ? 'Commit enviado; despliegue por verificar' : 'Sin envío activo') }}</p></div>
            </div>
            <div @class(['ct-connection-link', 'is-active' => $cloudflareActive, 'is-error' => in_array($latestState, ['fallida', 'retirada_fallida'], true)])><span>{{ $cloudflareActive ? 'Comprobando despliegue' : 'Despliegue' }}</span></div>
            <div class="ct-connection-node">
                <span class="ct-connection-icon ct-connection-icon-cloudflare" aria-hidden="true"><x-heroicon-o-cloud class="h-6 w-6" /></span>
                <div><strong>Cloudflare</strong><p>{{ $cloudflareActive ? 'Esperando confirmación del despliegue' : (in_array($latestState, ['publicada', 'retirada'], true) ? 'Resultado verificado' : 'Sin despliegue verificado') }}</p></div>
                @if ($cloudflareUrl)<a href="{{ $cloudflareUrl }}" target="_blank" rel="noopener noreferrer">Abrir servicio</a>@else<small>Enlace no configurado</small>@endif
            </div>
        </div>
    </section>
    </div>

    <div class="ct-swipe-view">
    <h3 class="ct-activity-list-title">{{ $pageId ? 'Historial de la página' : 'Operaciones registradas' }}</h3>
    @forelse ($activity as $operation)
        @php
            $state = $operation['state'] ?? 'pending';
            [$stateLabel, $tone] = match ($state) {
                'running' => ['Publicando', 'busy'],
                'pending' => ['En espera', 'busy'],
                'trackingTask', 'enviada' => ['Enviada', 'busy'],
                'publicada' => ['Publicada', 'ok'],
                'retirada' => ['Retirada', 'ok'],
                'fallida', 'retirada_fallida' => ['Falló', 'error'],
                default => [ucfirst(str_replace('_', ' ', $state)), 'idle'],
            };
            $requested = ! empty($operation['requested_at']) ? \Carbon\Carbon::parse($operation['requested_at'])->timezone('America/Santiago') : null;
            $events = $operation['events'] ?? [];
            $key = ($operation['id'] ?? $loop->index).'-'.$state;
        @endphp
        <article class="ct-op is-{{ $tone }}" wire:key="activity-{{ $key }}" x-data="{ expanded: false }" x-bind:class="{ 'is-open': expanded }">
            <button type="button" class="ct-op-head" x-on:click="expanded = ! expanded" x-bind:aria-expanded="expanded.toString()">
                <span class="ct-op-mark" aria-hidden="true">
                    <x-filament::icon :icon="['ok' => 'heroicon-m-check', 'error' => 'heroicon-m-exclamation-triangle', 'busy' => 'heroicon-m-arrow-path', 'idle' => 'heroicon-m-minus'][$tone]" />
                </span>
                <span class="ct-op-title">
                    <strong>{{ $operation['name'] ?? 'Página' }}</strong>
                    <small>{{ ($operation['type'] ?? 'publish') === 'withdraw' ? 'Retirada del sitio' : 'Publicación' }}, {{ $requested?->format('d/m H:i') ?? 'sin fecha' }}</small>
                </span>
                <span class="ct-op-state">{{ $stateLabel }}</span>
                <x-filament::icon icon="heroicon-m-chevron-down" class="ct-op-chevron" />
            </button>

            <div class="ct-op-body" x-show="expanded" x-cloak>
                @if (! empty($operation['message']))<p>{{ $operation['message'] }}</p>@endif
                @if (! empty($operation['diagnostic']))<p class="ct-activity-diagnostic"><strong>Detalle del error:</strong> {{ $operation['diagnostic'] }}</p>@endif
                <dl>
                    @if ($requested)<div><dt>Solicitada</dt><dd>{{ $requested->format('d/m/Y H:i:s') }}</dd></div>@endif
                    @if (! empty($operation['commit']))<div><dt>Commit</dt><dd><code>{{ $operation['commit'] }}</code></dd></div>@endif
                    @if (isset($operation['revision']))<div><dt>Revisión</dt><dd>{{ $operation['revision'] }}</dd></div>@endif
                    @if (! empty($operation['deployment_id']))<div><dt>Despliegue</dt><dd><code>{{ $operation['deployment_id'] }}</code> {{ $operation['deployment_status'] ?? 'estado pendiente' }}</dd></div>@endif
                    @if (! empty($operation['public_url']))<div><dt>URL verificada</dt><dd><a href="{{ $operation['public_url'] }}" target="_blank" rel="noopener noreferrer">{{ $operation['public_url'] }}</a> @if (isset($operation['http_status']))(HTTP {{ $operation['http_status'] }})@endif</dd></div>@endif
                </dl>
                @if ($events)
                    <ol class="ct-op-log">
                        @foreach ($events as $event)
                            <li><time>{{ ! empty($event['at']) ? \Carbon\Carbon::parse($event['at'])->timezone('America/Santiago')->format('H:i:s') : '—' }}</time><span>{{ $event['message'] ?? 'Evento registrado' }}</span></li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </article>
    @empty
        <p class="ct-status-muted">{{ $pageId ? 'Aún no hay operaciones registradas para esta página.' : 'Aún no hay operaciones registradas.' }}</p>
    @endforelse

    @if ($pages > 1)
        <nav class="ct-activity-pager" aria-label="Páginas del historial">
            <button type="button" wire:click="goToPage({{ $historyPage - 1 }})" @disabled($historyPage === 1)>Anterior</button>
            <span>{{ $historyPage }} de {{ $pages }} <small>({{ $total }} operaciones)</small></span>
            <button type="button" wire:click="goToPage({{ $historyPage + 1 }})" @disabled($historyPage === $pages)>Siguiente</button>
        </nav>
    @endif
    </div>
</div>
