{{--
    Selector único del panel: mismo menú en escritorio y móvil (hoja inferior), con búsqueda opcional.
    El menú se dibuja en <body> para que nunca quede detrás de barras flotantes, modales o cajas con desborde.

    model         Propiedad Livewire enlazada.
    label         Nombre accesible del control.
    options       [valor => texto] o [valor => ['label' => texto, 'hint' => segunda línea]].
    placeholder   Texto cuando no hay valor; por defecto, la primera opción.
    live          true: envía el cambio al instante; false: diferido (como wire:model).
    searchable    null: automático con más de 8 opciones (siempre activo si se puede crear).
    variant       field (con borde) · bare (dentro de otra caja) · dark (sobre fondo oscuro).
    align         start · end: lado del control al que se alinea el menú.
    createAction  Método Livewire que recibe el texto buscado, crea la opción y devuelve su valor.
    createLabel   Nombre de lo que se crea, p. ej. «álbum».
    icon          Ícono opcional (slot); en móvil, el control muestra solo el ícono si se pide compact.
    compact       true: en móvil el control se reduce al ícono.
--}}
@props([
    'model',
    'label',
    'options' => [],
    'placeholder' => null,
    'live' => true,
    'searchable' => null,
    'variant' => 'field',
    'align' => 'start',
    'createAction' => null,
    'createLabel' => 'opción',
    'compact' => false,
])

@php
    $items = collect($options)->map(fn ($option, $value): array => [
        'value' => $value,
        'label' => (string) (is_array($option) ? $option['label'] : $option),
        'hint' => is_array($option) ? ($option['hint'] ?? null) : null,
    ])->values();
    $searchable = $createAction ? true : ($searchable ?? $items->count() > 8);
    $placeholder ??= $items->first()['label'] ?? '';
    $uid = 'cts-'.substr(md5($model.'|'.$label), 0, 10);
    $entangle = "\$wire.entangle('".e($model)."')".($live ? '.live' : '');
@endphp

<div
    {{ $attributes->class(['ct-select', 'ct-select--'.$variant, 'ct-select--compact' => $compact]) }}
    x-data="{
        open: false,
        query: '',
        active: 0,
        creating: false,
        createdLabel: null,
        place: {},
        value: {!! $entangle !!},
        placeholder: @js($placeholder),
        alignEnd: @js($align === 'end'),
        get items() { return this.$refs.list ? [...this.$refs.list.querySelectorAll('[role=option]')] : []; },
        get visible() { return this.items.filter((el) => this.matches(el)); },
        normalize(text) { return String(text ?? '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim(); },
        matches(el) { return el.dataset.search.includes(this.normalize(this.query)); },
        get exact() { const q = this.normalize(this.query); return this.items.some((el) => this.normalize(el.dataset.label) === q); },
        isSelected(el) { return String(this.value ?? '') === String(JSON.parse(el.dataset.value)); },
        isActive(el) { return this.visible[this.active] === el; },
        get current() { return this.items.find((el) => this.isSelected(el))?.dataset.label ?? (this.value ? this.createdLabel : null); },
        position() {
            const box = this.$refs.trigger.getBoundingClientRect();
            const below = window.innerHeight - box.bottom;
            const up = below < 320 && box.top > below;
            const style = { minWidth: Math.max(box.width, 240) + 'px' };
            if (up) { style.bottom = (window.innerHeight - box.top + 6) + 'px'; style.maxHeight = Math.min(352, box.top - 16) + 'px'; }
            else { style.top = (box.bottom + 6) + 'px'; style.maxHeight = Math.min(352, below - 16) + 'px'; }
            if (this.alignEnd) { style.right = (document.documentElement.clientWidth - box.right) + 'px'; }
            else { style.left = Math.min(box.left, document.documentElement.clientWidth - Math.max(box.width, 240) - 8) + 'px'; }
            this.place = style;
        },
        show() {
            if (this.open) return;
            this.query = '';
            this.position();
            this.open = true;
            this.$nextTick(() => {
                this.active = Math.max(0, this.visible.findIndex((el) => this.isSelected(el)));
                this.reveal();
                const wide = window.matchMedia('(min-width: 640px)').matches;
                ((wide && this.$refs.search) || this.$refs.list)?.focus({ preventScroll: true });
            });
        },
        hide(refocus = false) {
            if (! this.open) return;
            this.open = false;
            if (refocus) this.$refs.trigger.focus({ preventScroll: true });
        },
        move(step) {
            const total = this.visible.length;
            if (! total) return;
            this.active = (this.active + step + total) % total;
            this.reveal();
        },
        edge(last) { this.active = last ? this.visible.length - 1 : 0; this.reveal(); },
        reveal() { this.$nextTick(() => this.visible[this.active]?.scrollIntoView({ block: 'nearest' })); },
        choose(el) {
            if (! el) return;
            this.value = JSON.parse(el.dataset.value);
            this.hide(true);
        },
        submit() {
            const el = this.visible[this.active];
            if (el) { this.choose(el); return; }
            if (@js((bool) $createAction) && this.normalize(this.query) !== '') this.create();
        },
        async create() {
            const name = this.query.trim();
            if (! name || this.creating) return;
            this.creating = true;
            try {
                const created = await this.$wire.call(@js($createAction), name);
                if (created !== null && created !== undefined && created !== '') {
                    this.createdLabel = name;
                    this.value = created;
                    this.hide(true);
                }
            } finally {
                this.creating = false;
            }
        },
        typeahead(event) {
            if (event.key === ' ' || event.key.length !== 1 || event.ctrlKey || event.metaKey || event.altKey) return;
            const key = this.normalize(event.key);
            const list = this.visible;
            for (let step = 1; step <= list.length; step++) {
                const index = (this.active + step) % list.length;
                if (list[index].dataset.search.startsWith(key)) { this.active = index; this.reveal(); break; }
            }
        },
    }"
    x-on:click.outside="if (! $refs.panel?.contains($event.target)) hide()"
    x-on:keydown.escape="if (open) { $event.stopPropagation(); hide(true); }"
    x-on:resize.window="open && position()"
    x-on:scroll.window.passive="open && position()"
>
    <button
        x-ref="trigger"
        type="button"
        class="ct-select-trigger"
        aria-haspopup="listbox"
        aria-label="{{ $label }}"
        aria-controls="{{ $uid }}-list"
        title="{{ $label }}"
        x-bind:aria-expanded="open.toString()"
        x-on:click="open ? hide(true) : show()"
        x-on:keydown.arrow-down.prevent="show()"
        x-on:keydown.arrow-up.prevent="show()"
    >
        @isset($icon)<span class="ct-select-icon" aria-hidden="true">{{ $icon }}</span>@endisset
        <span class="ct-select-value" x-bind:class="{ 'is-placeholder': ! current }" x-text="current ?? placeholder">{{ $placeholder }}</span>
        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="ct-select-chevron"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>

    <template x-teleport="body">
        <div class="ct-select-layer" x-show="open" x-cloak style="display:none">
            <div class="ct-select-backdrop" x-on:click="hide(true)" aria-hidden="true"></div>
            <div
                x-ref="panel"
                class="ct-select-panel"
                x-bind:style="place"
                x-on:keydown.arrow-down.prevent="move(1)"
                x-on:keydown.arrow-up.prevent="move(-1)"
                x-on:keydown.home.prevent="edge(false)"
                x-on:keydown.end.prevent="edge(true)"
                x-on:keydown.enter.prevent="submit()"
                x-on:keydown.escape.stop="hide(true)"
                x-on:keydown.tab="hide()"
            >
                <p class="ct-select-sheet-title" aria-hidden="true">{{ $label }}</p>
                @if ($searchable)
                    <div class="ct-select-search">
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><circle cx="9" cy="9" r="5.5" stroke="currentColor" stroke-width="1.7"/><path d="m13.2 13.2 3.3 3.3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                        <input x-ref="search" x-model="query" x-on:input="active = 0" type="search" placeholder="{{ $createAction ? 'Buscar o crear '.$createLabel.'…' : 'Buscar…' }}" aria-label="Buscar en {{ $label }}" aria-controls="{{ $uid }}-list" x-bind:aria-activedescendant="visible[active]?.id" autocomplete="off">
                    </div>
                @endif
                <ul
                    x-ref="list"
                    id="{{ $uid }}-list"
                    role="listbox"
                    tabindex="-1"
                    aria-label="{{ $label }}"
                    class="ct-select-list"
                    x-bind:aria-activedescendant="visible[active]?.id"
                    @unless ($searchable) x-on:keydown="typeahead($event)" x-on:keydown.space.prevent="choose(visible[active])" @endunless
                >
                    @foreach ($items as $item)
                        <li
                            id="{{ $uid }}-{{ $loop->index }}"
                            role="option"
                            class="ct-select-option"
                            data-value="{{ json_encode($item['value']) }}"
                            data-label="{{ $item['label'] }}"
                            data-search="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($item['label'].' '.$item['hint'])) }}"
                            x-show="matches($el)"
                            x-bind:aria-selected="isSelected($el).toString()"
                            x-bind:class="{ 'is-active': isActive($el), 'is-selected': isSelected($el) }"
                            x-on:click="choose($el)"
                            x-on:mousemove="active = visible.indexOf($el)"
                        >
                            <span class="ct-select-option-text">
                                <span>{{ $item['label'] }}</span>
                                @if ($item['hint'])<small>{{ $item['hint'] }}</small>@endif
                            </span>
                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="ct-select-check"><path d="m5 10.5 3.2 3L15 6.5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </li>
                    @endforeach
                    @if ($items->isEmpty() && ! $createAction)
                        <li class="ct-select-empty" role="presentation">No hay opciones todavía.</li>
                    @endif
                    <li class="ct-select-empty" role="presentation" x-cloak x-show="query !== '' && visible.length === 0 && {{ $createAction ? 'false' : 'true' }}">Sin resultados para «<span x-text="query"></span>»</li>
                </ul>
                @if ($createAction)
                    <div class="ct-select-create">
                        <button type="button" x-show="normalize(query) !== '' && ! exact" x-on:click="create()" x-bind:disabled="creating" class="ct-select-create-btn">
                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M10 4.5v11M4.5 10h11" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                            <span x-text="creating ? 'Creando…' : 'Crear {{ $createLabel }} «' + query.trim() + '»'"></span>
                        </button>
                        <p x-show="normalize(query) === ''" class="ct-select-create-hint">Escribe un nombre para crear un {{ $createLabel }} nuevo.</p>
                    </div>
                @endif
            </div>
        </div>
    </template>
</div>
