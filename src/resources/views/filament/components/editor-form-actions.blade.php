<div class="ct-editor-preview-actions">
    <button type="button" class="ct-editor-peek" x-data x-on:click="$dispatch('toggle-page-preview')">Ver</button>
    <x-filament-panels::form.actions :actions="$getLivewire()->getCachedFormActions()" />
    <button type="button" class="ct-editor-tile" x-data x-on:click="$wire.loadPagePreview()" wire:loading.attr="disabled" wire:target="loadPagePreview">
        <x-filament::icon icon="heroicon-o-arrow-path" />Actualizar
    </button>
    <button type="button" class="ct-editor-tile" x-data x-on:click="$dispatch('open-final-preview')" data-tone="ver">
        <x-filament::icon icon="heroicon-o-arrow-top-right-on-square" />Abrir vista
    </button>
</div>
