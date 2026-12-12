{{-- Apertura común de los modales de Inventario: fondo, Esc y botón cerrar. Requiere $title, $subtitle y $key; $modalPhoto es opcional. --}}
<div
    class="ct-detail-backdrop"
    wire:key="{{ $key }}"
    x-data="{
        closing: false,
        close() { this.closing = true; document.documentElement.classList.remove('ct-modal-open'); this.$wire.closeDetail(); },
        init() { document.documentElement.classList.add('ct-modal-open'); this.$nextTick(() => (this.$root.querySelector('[data-autofocus]') ?? this.$refs.dialog).focus({ preventScroll: true })); },
        destroy() { document.documentElement.classList.remove('ct-modal-open'); },
    }"
    x-show="! closing"
    x-on:keydown.escape.window="if (! [...document.querySelectorAll('.fi-modal-window')].some((m) => m.offsetParent)) close()"
    x-on:click.self="close()"
>
    <section x-ref="dialog" tabindex="-1" class="ct-detail ct-inv-detail" role="dialog" aria-modal="true" aria-labelledby="{{ $key }}-title">
        <header class="ct-detail-head">
            @if (is_string($modalPhoto ?? null))
                <span class="ct-shelf-photo is-large" aria-hidden="true">@if ($modalPhoto !== '')<img src="{{ asset('images/inventory/'.$modalPhoto) }}" alt="" width="56" height="56">@endif</span>
            @endif
            <div class="ct-detail-heading">
                <h2 id="{{ $key }}-title">{{ $title }}</h2>
                <p>{{ $subtitle }}</p>
            </div>
            <div class="ct-detail-nav">
                <button type="button" x-on:click="close()" class="ct-detail-icon" aria-label="Cerrar" title="Cerrar (Esc)">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m6 6 8 8M14 6l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
        </header>
        <div class="ct-detail-body">
