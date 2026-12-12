<x-filament-panels::page>
    <div class="ct-pages-workspace space-y-4" x-data="{
        albumFormOpen: false,
        albumsOpen: false,
        albumSearch: '',
        lastPicked: null,
        rejectOpen: false,
        bulkRejectLimit: 25,
        get selected() { return this.$wire.selectedPages ?? []; },
        boxes() { return [...this.$root.querySelectorAll('input[data-select-page]')]; },
        boxFor(id) { return this.boxes().find((box) => box.value === id); },
        nameOf(id) { return this.boxFor(id)?.dataset.name ?? id; },
        get canActOnDrafts() { return this.selected.length > 0 && this.selected.every((id) => this.boxFor(id)?.dataset.draft === '1'); },
        get canAct() { return this.selected.length > 0; },
        get canRejectSelected() { return this.selected.length > 0 && this.selected.length <= this.bulkRejectLimit && this.selected.every((id) => this.boxFor(id)?.dataset.rejectable === '1'); },
        selectVisible() { this.$wire.selectedPages = this.boxes().map((box) => box.value); },
        clearSelection() { this.$wire.selectedPages = []; this.rejectOpen = false; },
        rangeClick(event) {
            const input = event.target;
            const id = input.value;
            if (event.shiftKey && this.lastPicked && this.lastPicked !== id) {
                const boxes = [...input.closest('.ct-pages-workspace').querySelectorAll('input[data-select-page]')];
                const from = boxes.findIndex((box) => box.value === this.lastPicked);
                const to = boxes.findIndex((box) => box.value === id);
                if (from > -1 && to > -1) {
                    const next = new Set(this.$wire.selectedPages ?? []);
                    boxes.slice(Math.min(from, to), Math.max(from, to) + 1).forEach((box) => input.checked ? next.add(box.value) : next.delete(box.value));
                    this.$wire.selectedPages = [...next];
                }
            }
            this.lastPicked = id;
        }
    }" x-on:album-created.window="albumFormOpen = false" x-on:keydown.escape.window="albumsOpen = false">
        <section class="ct-cmd" aria-label="Filtros de páginas">
            <div class="ct-cmd-top">
                <div class="ct-cmd-chips" role="group" aria-label="Filtrar por estado">
                    <button type="button" wire:click="toggleFilter('all')" aria-pressed="{{ $filter === 'all' ? 'true' : 'false' }}" @class(['ct-chip', 'is-active' => $filter === 'all'])>Todas<strong>{{ $counts['all'] }}</strong></button>
                    <button type="button" wire:click="toggleFilter('sold')" aria-pressed="{{ $filter === 'sold' ? 'true' : 'false' }}" @class(['ct-chip ct-chip-sold', 'is-active' => $filter === 'sold'])><span class="ct-chip-dot" aria-hidden="true"></span>Vendidas<strong>{{ $counts['sold'] }}</strong></button>
                    <button type="button" wire:click="toggleFilter('for_sale')" aria-pressed="{{ $filter === 'for_sale' ? 'true' : 'false' }}" @class(['ct-chip ct-chip-sale', 'is-active' => $filter === 'for_sale'])><span class="ct-chip-dot" aria-hidden="true"></span>Por vender<strong>{{ $counts['for_sale'] }}</strong></button>
                    <button type="button" wire:click="toggleFilter('rejected')" aria-pressed="{{ $filter === 'rejected' ? 'true' : 'false' }}" @class(['ct-chip ct-chip-rejected', 'is-active' => $filter === 'rejected'])><span class="ct-chip-dot" aria-hidden="true"></span>Rechazadas<strong>{{ $counts['rejected'] }}</strong></button>
                    <button type="button" wire:click="toggleFilter('trash')" aria-pressed="{{ $filter === 'trash' ? 'true' : 'false' }}" @disabled(! $trashAvailable) @class(['ct-chip ct-chip-trash', 'is-active' => $filter === 'trash'])><span class="ct-chip-dot" aria-hidden="true"></span>Papelera<strong>{{ $counts['trash'] }}</strong></button>
                    @if ($search !== '' || $filter !== 'all' || $albumFilter !== '' || $sort !== 'recently_updated' || $perPage !== 25)
                        <button type="button" wire:click="clearFilters" class="ct-chip ct-chip-clear">
                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m6 6 8 8M14 6l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                            Limpiar filtros
                        </button>
                    @endif
                </div>
                <div class="ct-cmd-actions">
                    @if ($albumsAvailable)
                        <div class="ct-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.stop="open = false">
                            <button type="button" class="ct-cmd-btn" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-haspopup="menu" title="Álbumes">
                                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M3.5 6.5a2 2 0 0 1 2-2h3l1.5 1.8h4.5a2 2 0 0 1 2 2v5.7a2 2 0 0 1-2 2h-9a2 2 0 0 1-2-2V6.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
                                <span class="ct-cmd-label">Álbumes</span>
                                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="ct-cmd-chevron"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </button>
                            <div x-cloak x-show="open" style="display:none" class="ct-menu-list" role="menu">
                                <button type="button" role="menuitem" x-on:click="open = false; albumsOpen = true; $nextTick(() => $refs.albumSearch?.focus())">Ver y filtrar álbumes</button>
                                <button type="button" role="menuitem" x-on:click="open = false; albumFormOpen = true; $nextTick(() => $refs.albumName?.focus())">Crear álbum</button>
                            </div>
                        </div>
                    @else
                        <span class="ct-cmd-btn is-disabled" role="status" title="Pendiente de actualizar el catálogo">Crear álbum no disponible</span>
                    @endif
                    <a href="{{ \App\Filament\Resources\PaginaResource::getUrl('create') }}" wire:navigate class="ct-cmd-btn ct-cmd-btn-primary" title="Crear página">
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M10 4.5v11M4.5 10h11" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                        <span class="ct-cmd-label">Crear página</span>
                    </a>
                </div>
            </div>

            <div class="ct-cmd-filters" x-data="{ moreOpen: false }">
                <div class="ct-cmd-field">
                    <div class="ct-cmd-search">
                        <label for="publication-search" class="sr-only">Buscar página o local</label>
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><circle cx="9" cy="9" r="5.5" stroke="currentColor" stroke-width="1.7"/><path d="m13.2 13.2 3.3 3.3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                        <input id="publication-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Buscar páginas" class="ct-field-input" autocomplete="off" />
                    </div>
                    <div id="ct-cmd-more" class="ct-cmd-more" x-bind:class="{ 'is-open': moreOpen }">
                        <div class="ct-cmd-select ct-cmd-select-sort">
                            <x-filter-select model="sort" label="Ordenar por" variant="bare" align="end" :options="['recently_updated' => 'Actualización reciente', 'oldest_updated' => 'Actualización antigua', 'recently_created' => 'Creación reciente', 'oldest_created' => 'Creación antigua', 'name_asc' => 'Nombre A–Z', 'name_desc' => 'Nombre Z–A']" />
                        </div>
                        <div class="ct-cmd-select">
                            <x-filter-select model="perPage" label="Mostrar páginas" variant="bare" align="end" :options="[10 => '10 por vista', 25 => '25 por vista', 50 => '50 por vista', 100 => '100 por vista']" />
                        </div>
                    </div>
                </div>
                <button type="button" class="ct-cmd-more-toggle" x-on:click="moreOpen = ! moreOpen" x-bind:aria-expanded="moreOpen.toString()" aria-controls="ct-cmd-more" aria-label="Orden y cantidad">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M4 6h12M6.5 10h7M9 14h2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
                <span class="sr-only" role="status">{{ $pages->total() }} {{ $pages->total() === 1 ? 'página encontrada' : 'páginas encontradas' }}</span>
            </div>

            @if ($albumsAvailable)
                <div id="ct-album-create-panel" x-cloak x-show="albumFormOpen" style="display:none" class="ct-cmd-panel">
                    <form wire:submit="createAlbum" class="ct-album-form !border-t-0 !pt-0" aria-label="Crear álbum">
                        <label>Nombre del álbum<input type="text" x-ref="albumName" wire:model="albumName" maxlength="120" placeholder="Ruta Concepción centro" required></label>
                        <label>Fecha opcional<input type="date" wire:model="albumDate"></label>
                        <label>Sector opcional<input type="text" wire:model="albumSector" maxlength="120" placeholder="Centro"></label>
                        <button type="submit" wire:loading.attr="disabled" wire:target="createAlbum">Crear álbum</button>
                        <button type="button" x-on:click="albumFormOpen = false" class="!bg-white !border !border-ct-line !text-ct-ink">Cancelar</button>
                    </form>
                    @error('albumName') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            @endif

            @if ($albumsAvailable && $albumFilter !== '')
                @php $activeAlbum = $albums->firstWhere('id', $albumFilter); @endphp
                <div class="ct-pages-filters-albums">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="ct-album-chip is-active">Álbum: {{ $activeAlbum?->nombre ?? 'seleccionado' }}</span>
                        <button type="button" wire:click="$set('albumFilter', '')" class="ct-pages-clear">Quitar filtro de álbum</button>
                        <button type="button" wire:click="startEditingAlbum" class="ct-album-delete !mt-0 !text-ct-blue">Editar álbum</button>
                        <button type="button" wire:click="deleteAlbum" wire:confirm="¿Eliminar este álbum? Sus páginas se conservarán." class="ct-album-delete !mt-0">Eliminar álbum</button>
                    </div>
                    @if ($editingAlbumId === $albumFilter)
                        <form wire:submit="saveAlbum" class="ct-album-form mt-3">
                            <label>Nombre del álbum<input type="text" wire:model="editingAlbumName" maxlength="120" required></label>
                            <label>Fecha opcional<input type="date" wire:model="editingAlbumDate"></label>
                            <label>Sector opcional<input type="text" wire:model="editingAlbumSector" maxlength="120"></label>
                            <button type="submit" wire:loading.attr="disabled" wire:target="saveAlbum">Guardar álbum</button>
                            <button type="button" wire:click="$set('editingAlbumId', '')" class="!bg-white !border !border-ct-line">Cancelar</button>
                        </form>
                        @error('editingAlbumName') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    @endif
                </div>
            @endif
        </section>
        @if ($albumsAvailable)
            <div x-cloak x-show="albumsOpen" style="display:none" class="ct-albums-modal-backdrop" x-on:click.self="albumsOpen = false" role="presentation">
                <section class="ct-albums-modal" role="dialog" aria-modal="true" aria-labelledby="ct-albums-modal-title">
                    <div class="ct-albums-modal-head">
                        <h2 id="ct-albums-modal-title">Álbumes</h2>
                        <button type="button" x-on:click="albumsOpen = false" aria-label="Cerrar" class="ct-status-close">✕</button>
                    </div>
                    <label for="ct-album-search" class="ct-field-label">Buscar álbum</label>
                    <input id="ct-album-search" x-ref="albumSearch" x-model="albumSearch" type="search" class="ct-field-input" placeholder="Nombre o sector" autocomplete="off">
                    <ul class="ct-albums-modal-list">
                        <li x-show="'todas las páginas'.includes(albumSearch.toLowerCase())">
                            <button type="button" wire:click="$set('albumFilter', '')" x-on:click="albumsOpen = false" @class(['ct-albums-modal-item', 'is-active' => $albumFilter === ''])><strong>Todas las páginas</strong></button>
                        </li>
                        @foreach ($albums as $album)
                            <li x-show="@js(mb_strtolower($album->nombre.' '.($album->sector ?? ''))).includes(albumSearch.toLowerCase())">
                                <button type="button" wire:click="$set('albumFilter', '{{ $album->id }}')" x-on:click="albumsOpen = false" @class(['ct-albums-modal-item', 'is-active' => $albumFilter === $album->id])>
                                    <strong>{{ $album->nombre }}</strong>
                                    <small>{{ collect([$album->sector, $album->fecha_ruta?->format('d/m/Y')])->filter()->implode(' · ') }}</small>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                    @if ($albums->isEmpty())<p class="ct-status-muted">Aún no hay álbumes. Crea uno con "Crear álbum".</p>@endif
                </section>
            </div>
        @endif
        @unless ($trashAvailable)
            <p class="rounded-xl border border-[#EACB77] bg-[#FFF8DE] p-4 text-sm text-[#854D0E]">La papelera estará disponible después de actualizar el catálogo.</p>
        @endunless

        @if ($pages->count() === 0)
            <div class="rounded-xl border border-dashed border-ct-line bg-white p-8 text-center">
                <h3 class="font-semibold text-ct-ink">{{ $search || $filter !== 'all' ? 'No hay páginas con estos filtros' : 'Aún no hay páginas' }}</h3>
                <p class="mt-1 text-sm text-ct-muted">{{ $search || $filter !== 'all' ? 'Prueba otra búsqueda o pulsa de nuevo el estado seleccionado para ver todas.' : 'Crea una página para preparar la primera publicación.' }}</p>
            </div>
        @else
            <ul class="ct-pages-grid">
                @foreach ($pages as $page)
                    @php
                        $sale = $sales->get($page->id);
                        $inTrash = $page->papelera_en !== null;
                        $isRejected = $page->estado_comercial === 'rechazada';
                        $isSold = $page->estado_comercial === 'vendida';
                        $isForSale = $page->estado_comercial === 'por_vender';
                        $hasError = in_array($page->publicacion_estado, ['fallida', 'retirada_fallida'], true);
                        $badgeLabel = match (true) {
                            $inTrash => 'En papelera',
                            $isRejected => 'Rechazada',
                            $isSold => 'Vendida',
                            $isForSale => 'Por vender',
                            default => 'Revisión comercial',
                        };
                        $badgeClass = match (true) {
                            $inTrash => 'bg-white text-[#34382F]',
                            $isRejected || $hasError => 'bg-[#F80000] text-white',
                            $isSold => 'bg-[#EAF7EE] text-[#166534]',
                            default => 'bg-[#FFCB00] text-ct-ink',
                        };
                        $techTone = match (true) {
                            $hasError => 'error',
                            in_array($page->publicacion_estado, ['publicada', 'enviada', 'legado'], true) => 'ok',
                            in_array($page->publicacion_estado, ['publicando', 'retirando', 'retirada_pendiente', 'retirada_enviada'], true) => 'busy',
                            default => 'idle',
                        };
                        $coverColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $page->color_fondo) ? $page->color_fondo : '#E9F1E1';
                    @endphp
                    <li wire:key="publication-page-{{ $page->id }}" @class(['ct-pages-card isolate flex min-w-0 flex-col overflow-hidden rounded-xl border border-ct-line bg-white shadow-sm', 'is-open' => $openPageId === $page->id])>
                        <div class="ct-pages-cover relative flex items-center justify-center overflow-hidden border-b border-ct-line" style="background-color: {{ $coverColor }}">
                            <div class="absolute inset-0 bg-gradient-to-br from-white/50 via-transparent to-ct-ink/10"></div>
                            @if (! $inTrash || in_array($page->id, $selectableIds, true))
                                <label class="ct-pages-pick absolute left-2 top-2 z-20 flex items-center justify-center rounded-lg bg-white/95 shadow-sm" title="Seleccionar">
                                    <input type="checkbox" wire:model="selectedPages" value="{{ $page->id }}" data-select-page data-name="{{ $page->nombre_publico ?: $page->slug }}" data-draft="{{ in_array($page->id, $selectableIds, true) ? '1' : '0' }}" data-rejectable="{{ $isForSale && ! $inTrash ? '1' : '0' }}" x-on:click="rangeClick($event)" class="rounded border-ct-muted text-ct-blue focus:ring-ct-blue" />
                                    <span class="sr-only">Seleccionar</span>
                                </label>
                            @endif
                            @if ($coverUrls[$page->id] ?? null)
                                <img src="{{ $coverUrls[$page->id] }}" alt="Logo de {{ $page->nombre_publico ?: $page->slug }}" loading="lazy" class="pointer-events-none absolute inset-0 z-0 h-full w-full object-contain p-3 drop-shadow-md" />
                            @else
                                <span class="relative z-10 flex h-14 w-14 items-center justify-center rounded-xl bg-ct-celeste text-2xl font-bold text-ct-blue shadow-lg" aria-hidden="true">{{ mb_strtoupper(mb_substr($page->nombre_publico ?: $page->slug, 0, 1)) }}</span>
                            @endif
                            <span class="absolute right-2 top-2 z-20 rounded-full px-2.5 py-0.5 text-[11px] font-bold shadow-sm {{ $badgeClass }}" aria-label="Estado comercial: {{ $badgeLabel }}">{{ $badgeLabel }}</span>
                        </div>
                        <div class="ct-pages-body flex flex-1 flex-col">
                            <h3 class="break-words text-sm font-semibold leading-snug text-ct-ink">
                                <button type="button" wire:click="openPage('{{ $page->id }}')" class="ct-card-open">{{ $page->nombre_publico ?: 'Página sin nombre' }}</button>
                            </h3>
                            <p class="mt-0.5 break-all text-xs text-ct-muted">/{{ $page->slug }} · {{ $page->local?->nombre_interno ?: 'Sin local' }}</p>
                            <p class="ct-card-tech"><span class="ct-tech-dot is-{{ $techTone }}" aria-hidden="true"></span><span>{{ $technicalStatus($page->publicacion_estado) }}</span></p>
                            @if ($inTrash)
                                <p class="ct-card-note">En papelera hasta el {{ $page->papelera_en->copy()->addDays(30)->format('d/m/Y') }}</p>
                            @endif
                            @if ($sale)
                                <p class="ct-card-note">Venta: {{ match ($sale->estado) { 'borrador' => 'Borrador', 'confirmada' => 'Confirmada', 'rechazada' => 'No concretada', 'cancelacion_pendiente' => 'Cancelación pendiente', default => ucfirst($sale->estado) } }}</p>
                            @endif
                        </div>
                        <span wire:loading.flex wire:target="openPage('{{ $page->id }}')" class="ct-card-loading" aria-hidden="true"><span></span></span>
                    </li>
                @endforeach
            </ul>
            <div>{{ $pages->links() }}</div>
        @endif

        @if ($detail)
            @teleport('body')
                @include('filament.pages.partials.pagina-detalle')
            @endteleport
        @endif

        @if ($trashAvailable || $selectableIds !== [])
            <div class="ct-sel-dock"
                x-cloak
                x-show="selected.length > 0 || @js($filter === 'trash')"
                x-transition:enter="ct-sel-enter" x-transition:enter-start="ct-sel-enter-start" x-transition:leave="ct-sel-leave" x-transition:leave-end="ct-sel-enter-start"
                @if (count($selectedPages) === 0 && $filter !== 'trash') style="display:none" @endif>
                <div class="ct-selection-bar" role="toolbar" aria-label="Acciones sobre las páginas seleccionadas">
                    @if ($filter !== 'trash')
                        <p x-cloak x-show="selected.length > bulkRejectLimit" style="display:none" class="ct-sel-pop ct-sel-warning" role="status">Para rechazar, selecciona hasta <span x-text="bulkRejectLimit"></span> páginas por vez.</p>
                        <div x-cloak x-show="rejectOpen && canRejectSelected" style="display:none" class="ct-sel-pop">
                            <p class="text-sm text-ct-muted">Se desactivarán <strong x-text="selected.length"></strong> páginas y se solicitará retirar su acceso público. Hasta verificar el despliegue podrían seguir visibles. Los pagos y tarjetas se resuelven aparte.</p>
                            <ul class="mt-2 max-h-28 list-disc overflow-auto pl-5 text-sm text-ct-ink">
                                <template x-for="id in selected" x-bind:key="id"><li x-text="nameOf(id)"></li></template>
                            </ul>
                            <label for="bulk-reject-reason" class="mt-3 block text-sm font-medium text-ct-ink">Motivo (se aplica a todas)</label>
                            <textarea id="bulk-reject-reason" wire:model="bulkRejectReason" rows="2" maxlength="500" class="mt-1 w-full rounded-lg border-ct-line"></textarea>
                            @error('bulkRejectReason') <p class="mt-1 text-sm text-[#B70000]" role="alert">{{ $message }}</p> @enderror
                            <div class="mt-3 flex flex-wrap gap-2">
                                <button type="button" wire:click="rejectSelectedPages" wire:confirm="¿Rechazar las páginas seleccionadas y solicitar su retirada pública?" wire:loading.attr="disabled" wire:target="rejectSelectedPages" class="ct-sel-confirm">Confirmar rechazo</button>
                                <button type="button" x-on:click="rejectOpen = false" class="ct-sel-cancel">Cancelar</button>
                            </div>
                        </div>
                    @endif

                    <div class="ct-sel-row">
                        <div class="ct-sel-info">
                            <span class="ct-sel-count" x-text="selected.length" aria-hidden="true">{{ count($selectedPages) }}</span>
                            <span class="ct-sel-text" role="status" x-text="selected.length === 1 ? 'seleccionada' : 'seleccionadas'">seleccionadas</span>
                            <button type="button" x-on:click="selectVisible()" x-show="selected.length > 0 && selected.length < boxes().length" class="ct-sel-link"><span class="ct-sel-long">Todas las visibles</span><span class="ct-sel-short">Todas</span></button>
                            <button type="button" x-on:click="clearSelection()" x-show="selected.length > 0" class="ct-sel-icon" aria-label="Limpiar selección" title="Limpiar selección">
                                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m6 6 8 8M14 6l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                            </button>
                        </div>

                        @if ($albumsAvailable && $filter !== 'trash')
                            <div class="ct-sel-group" x-show="selected.length > 0">
                                <x-ct-select
                                    model="targetAlbum"
                                    label="Agregar al álbum"
                                    placeholder="Agregar al álbum…"
                                    variant="dark"
                                    :live="false"
                                    :compact="true"
                                    create-action="createAlbumFromSelector"
                                    create-label="álbum"
                                    :options="$albums->mapWithKeys(fn ($album) => [$album->id => ['label' => $album->nombre, 'hint' => collect([$album->sector, $album->fecha_ruta?->format('d/m/Y')])->filter()->implode(' · ') ?: null]])->all()"
                                >
                                    <x-slot:icon><svg viewBox="0 0 20 20" fill="none"><path d="M3.5 6.5a2 2 0 0 1 2-2h3l1.5 1.8h4.5a2 2 0 0 1 2 2v5.7a2 2 0 0 1-2 2h-9a2 2 0 0 1-2-2V6.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></x-slot:icon>
                                </x-ct-select>
                                <button type="button" wire:click="addSelectedToAlbum" x-cloak x-show="$wire.targetAlbum" x-bind:disabled="selected.length === 0 || ! $wire.targetAlbum" class="ct-sel-btn ct-sel-btn-primary">Agregar</button>
                            </div>
                        @endif

                        <div class="ct-sel-actions">
                            @if ($filter === 'trash')
                                <button type="button" wire:click="deleteSelectedDrafts" wire:confirm="¿Eliminar definitivamente los borradores seleccionados y sus enlaces?" x-show="canActOnDrafts" x-bind:disabled="! canActOnDrafts" class="ct-sel-btn ct-sel-btn-danger">Eliminar seleccionados</button>
                                <button type="button" wire:click="emptyDraftTrash" wire:confirm="¿Vaciar la papelera de borradores nunca publicados? Se eliminarán definitivamente {{ $draftsInTrash }} borradores. Las páginas que estuvieron publicadas permanecerán protegidas." @disabled($draftsInTrash === 0) class="ct-sel-btn ct-sel-btn-danger">Vaciar papelera ({{ $draftsInTrash }})</button>
                            @else
                                <button type="button" wire:click="publishSelectedDrafts" wire:confirm="¿Activar y solicitar la publicación en Cloudflare de las páginas seleccionadas por vender?" wire:loading.attr="disabled" wire:target="publishSelectedDrafts" x-show="canActOnDrafts" x-bind:disabled="! canActOnDrafts" class="ct-sel-btn ct-sel-btn-primary">Por vender</button>
                                <button type="button" x-on:click="rejectOpen = ! rejectOpen" x-bind:aria-expanded="rejectOpen" x-show="canRejectSelected" x-bind:disabled="! canRejectSelected" class="ct-sel-btn">Rechazar</button>
                                @if ($trashAvailable)
                                    <button type="button" wire:click="moveSelectedToTrash" wire:confirm="¿Enviar las páginas seleccionadas a la papelera durante 30 días? Las publicadas se retirarán de Cloudflare." x-bind:disabled="! canAct" class="ct-sel-btn"><span class="ct-sel-long">A papelera</span><span class="ct-sel-short">Papelera</span></button>
                                    <button type="button" wire:click="deleteSelectedDraftsDirectly" wire:confirm="¿Eliminar directamente las páginas seleccionadas? Los borradores se borran ya; las publicadas pasan a la papelera hasta confirmar su retirada de Cloudflare." x-bind:disabled="! canAct" class="ct-sel-btn ct-sel-btn-danger"><span class="ct-sel-long">Eliminar directo</span><span class="ct-sel-short">Eliminar</span></button>
                                @endif
                            @endif
                        </div>

                        <details class="ct-sel-help">
                            <summary class="ct-sel-icon" aria-label="¿Qué hace cada acción?" title="¿Qué hace cada acción?">
                                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.6"/><path d="M10 9v4.5M10 6.6v.1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                            </summary>
                            <p class="ct-sel-hint">Rechazar aplica a páginas "Por vender". Por vender publica borradores en Cloudflare. Papelera y eliminar aplican a cualquier selección; las publicadas se retiran de Cloudflare antes de eliminarse. Truco: marca una página, mantén Mayús y marca otra para seleccionar las de en medio.</p>
                        </details>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
