<x-filament-panels::page>
    @php
        $initials = fn (string $name): string => mb_strtoupper(collect(preg_split('/\s+/', trim($name)) ?: [])->filter()->take(2)->map(fn (string $word): string => mb_substr($word, 0, 1))->implode('')) ?: '?';
        $money = fn (int $value): string => '$'.number_format($value, 0, ',', '.');
        $list = $orphans ?? $clients;
        $filters = [
            'all' => ['Todos', ''],
            'incomplete' => ['Incompletos', 'ct-chip-sale'],
            'for_sale' => ['Por vender', 'ct-chip-sold'],
            'no_locals' => ['Sin locales', 'ct-chip-trash'],
            'orphans' => ['Locales sin cliente', 'ct-chip-trash'],
        ];
    @endphp
    <div class="ct-pages-workspace ct-clients space-y-4">
        <section class="ct-cmd" aria-label="Filtros de clientes">
            <div class="ct-cmd-top">
                <div class="ct-cmd-chips" role="group" aria-label="Filtrar clientes">
                    @foreach ($filters as $key => [$label, $tone])
                        <button type="button" wire:click="toggleFilter('{{ $key }}')" title="{{ ['incomplete' => 'Clientes sin contacto o sin teléfono', 'for_sale' => 'Clientes con alguna página por vender', 'no_locals' => 'Clientes sin locales', 'orphans' => 'Locales que no tienen cliente', 'all' => 'Todos los clientes'][$key] }}" aria-pressed="{{ $filter === $key ? 'true' : 'false' }}" @class(['ct-chip', $tone, 'is-active' => $filter === $key])>
                            @if ($tone !== '')<span class="ct-chip-dot" aria-hidden="true"></span>@endif{{ $label }}<strong>{{ $counts[$key] }}</strong>
                        </button>
                    @endforeach
                    @if ($search !== '' || $filter !== 'all' || $sort !== 'recent')
                        <button type="button" wire:click="clearFilters" class="ct-chip ct-chip-clear">
                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m6 6 8 8M14 6l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                            Limpiar filtros
                        </button>
                    @endif
                </div>
                <div class="ct-cmd-actions">
                    @if ($canCreate)
                        <button type="button" wire:click="newClient" class="ct-cmd-btn ct-cmd-btn-primary" title="Crear cliente">
                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M10 4.5v11M4.5 10h11" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                            <span class="ct-cmd-label">Crear cliente</span>
                        </button>
                    @endif
                </div>
            </div>

            <div class="ct-cmd-filters" x-data="{ moreOpen: false }">
                <div class="ct-cmd-field">
                    <div class="ct-cmd-search">
                        <label for="client-search" class="sr-only">Buscar cliente, contacto, teléfono, local o dirección</label>
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><circle cx="9" cy="9" r="5.5" stroke="currentColor" stroke-width="1.7"/><path d="m13.2 13.2 3.3 3.3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                        <input id="client-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Buscar clientes o locales" class="ct-field-input" autocomplete="off" />
                    </div>
                    <div id="ct-cmd-more" class="ct-cmd-more" x-bind:class="{ 'is-open': moreOpen }">
                        <div class="ct-cmd-select ct-cmd-select-sort">
                            <x-filter-select model="sort" label="Ordenar por" variant="bare" align="end" :options="['recent' => 'Actividad reciente', 'name' => 'Nombre A–Z', 'oldest' => 'Más antiguos']" />
                        </div>
                    </div>
                </div>
                <button type="button" class="ct-cmd-more-toggle" x-on:click="moreOpen = ! moreOpen" x-bind:aria-expanded="moreOpen.toString()" aria-controls="ct-cmd-more" aria-label="Orden">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M4 6h12M6.5 10h7M9 14h2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
                <span class="sr-only" role="status">{{ $list->total() }} {{ $orphans ? ($list->total() === 1 ? 'local sin cliente' : 'locales sin cliente') : ($list->total() === 1 ? 'cliente encontrado' : 'clientes encontrados') }}</span>
            </div>
        </section>

        @if ($list->isEmpty())
            <div class="ct-client-empty">
                @if ($orphans)
                    <p><strong>Todos los locales tienen cliente.</strong></p>
                @elseif ($search !== '' || $filter !== 'all')
                    <p><strong>Ningún cliente coincide.</strong> Prueba con otra búsqueda o limpia los filtros.</p>
                @else
                    <p><strong>Registra tu primer cliente.</strong> Después podrás agregarle locales y páginas.</p>
                    @if ($canCreate)<button type="button" wire:click="newClient" class="ct-detail-btn ct-detail-btn-primary">Crear cliente</button>@endif
                @endif
            </div>
        @elseif ($orphans)
            <p class="ct-client-hint">Estos locales no tienen cliente. Elige uno existente o escribe un nombre para crearlo.</p>
            <ul class="ct-client-grid">
                @foreach ($orphans as $local)
                    @php $state = \App\Filament\Resources\ClienteResource\Pages\ListClientes::pageState($local); @endphp
                    <li wire:key="orphan-{{ $local->id }}" class="ct-client-card is-orphan">
                        <div class="ct-client-head">
                            <span class="ct-client-avatar is-local" aria-hidden="true">
                                <svg viewBox="0 0 20 20" fill="none"><path d="M3.5 8.5 5 4.5h10l1.5 4M3.5 8.5v7h13v-7M3.5 8.5h13M8 15.5v-4h4v4" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
                            </span>
                            <div class="min-w-0">
                                <h3 class="ct-client-name">{{ $local->nombre_interno }}</h3>
                                <p class="ct-client-meta">{{ $local->direccion_operativa ?: 'Sin dirección' }}</p>
                            </div>
                        </div>
                        <p><span class="ct-local-chip is-{{ $state['tone'] }}">{{ $state['label'] }}</span></p>
                        <x-ct-select :model="'assignments.'.$local->id" label="Asignar a cliente" placeholder="Asignar a cliente…" :options="$clientOptions" create-action="createClientFromSelector" create-label="cliente" :searchable="true" />
                    </li>
                @endforeach
            </ul>
        @else
            <ul class="ct-client-grid">
                @foreach ($clients as $client)
                    @php
                        $missing = array_filter([blank($client->nombre_contacto) ? 'contacto' : null, blank($client->telefono_contacto) ? 'teléfono' : null]);
                        $total = $totals[$client->id] ?? 0;
                    @endphp
                    <li wire:key="client-{{ $client->id }}" @class(['ct-client-card', 'is-open' => $detail?->id === $client->id])>
                        <div class="ct-client-head">
                            <span class="ct-client-avatar" aria-hidden="true">{{ $initials($client->nombre) }}</span>
                            <div class="min-w-0">
                                <h3 class="ct-client-name"><button type="button" wire:click="openClient('{{ $client->id }}')" class="ct-card-open">{{ $client->nombre }}</button></h3>
                                @if ($missing)
                                    <p class="ct-client-warn">Falta {{ implode(' y ', $missing) }}</p>
                                @else
                                    <p class="ct-client-meta">{{ $client->nombre_contacto }} · {{ $client->telefono_contacto }}</p>
                                @endif
                            </div>
                        </div>
                        @if ($client->locales->isNotEmpty())
                            <ul class="ct-client-locals" aria-label="Locales">
                                @foreach ($client->locales->take(3) as $local)
                                    @php $state = \App\Filament\Resources\ClienteResource\Pages\ListClientes::pageState($local); @endphp
                                    <li class="ct-local-chip is-{{ $state['tone'] }}" title="{{ $local->nombre_interno }}: {{ $state['label'] }}"><span class="sr-only">{{ $state['label'] }}: </span>{{ $local->nombre_interno }}</li>
                                @endforeach
                                @if ($client->locales->count() > 3)
                                    <li class="ct-local-chip is-none">+{{ $client->locales->count() - 3 }}</li>
                                @endif
                            </ul>
                        @endif
                        <p class="ct-client-foot">{{ $client->locales_count }} {{ $client->locales_count === 1 ? 'local' : 'locales' }} · {{ $total > 0 ? $money($total).' comprado' : 'sin compras' }}</p>
                        <span wire:loading.flex wire:target="openClient('{{ $client->id }}')" class="ct-card-loading" aria-hidden="true"><span></span></span>
                    </li>
                @endforeach
            </ul>
            @if ($filter === 'all' && $search === '' && $counts['orphans'] > 0)
                <button type="button" wire:click="toggleFilter('orphans')" class="ct-client-orphans">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M3.5 8.5 5 4.5h10l1.5 4M3.5 8.5v7h13v-7M3.5 8.5h13" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
                    {{ $counts['orphans'] }} {{ $counts['orphans'] === 1 ? 'local sin cliente' : 'locales sin cliente' }}<span>Asignar</span>
                </button>
            @endif
        @endif

        @if ($list->hasPages())
            <div>{{ $list->links() }}</div>
        @endif
    </div>

    @if ($detail || $creating)
        @teleport('body')
            @include('filament.resources.cliente-resource.pages.partials.cliente-detalle')
        @endteleport
    @endif
</x-filament-panels::page>
