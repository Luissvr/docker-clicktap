@php
    $isResourceDetail = $this instanceof \Filament\Resources\Pages\Page
        && ! ($this instanceof \Filament\Resources\Pages\ListRecords)
        && ! ($this instanceof \App\Filament\Resources\ClienteResource\Pages\ListClientes);
    $heading = $this->getHeading();
    $headerHeading = $heading;
    $contentHeading = $heading;

    if ($isResourceDetail) {
        $resource = $this::getResource();
        $backLabel = 'Volver a ' . ucfirst($resource::getPluralModelLabel());
        $backUrl = $resource === \App\Filament\Resources\PaginaResource::class
            ? \App\Filament\Pages\PublicacionesSitio::getUrl()
            : $resource::getUrl('index');
        $headerHeading = match (true) {
            $this instanceof \Filament\Resources\Pages\EditRecord => 'Editar ' . $resource::getModelLabel(),
            $this instanceof \Filament\Resources\Pages\CreateRecord => $heading !== __('filament-panels::resources/pages/create-record.title', ['label' => $resource::getTitleCaseModelLabel()])
                ? $heading
                : 'Crear ' . $resource::getModelLabel(),
            $this instanceof \Filament\Resources\Pages\ViewRecord => 'Ver ' . $resource::getModelLabel(),
            default => ucfirst($resource::getPluralModelLabel()),
        };

        if ($this instanceof \Filament\Resources\Pages\EditRecord || $this instanceof \Filament\Resources\Pages\ViewRecord) {
            $contentHeading = $this->getRecordTitle();
        }
    }
@endphp

<template x-data="{}" x-teleport="#ct-page-title">
    @if ($isResourceDetail)
        <p class="ct-page-heading">{{ $headerHeading }}</p>
    @else
        <h1 class="ct-page-heading">{{ $headerHeading }}</h1>
    @endif
</template>

@if ($isResourceDetail)
    <div class="ct-content-heading">
        @if ($resource::hasPage('index'))
            @unless ($resource === \App\Filament\Resources\PaginaResource::class)
            <a href="{{ $backUrl }}" class="ct-page-back" wire:navigate>
                <x-filament::icon icon="heroicon-o-arrow-left" class="ct-page-back-icon" />
                <span>{{ $backLabel }}</span>
            </a>
            @endunless
            @if (($this instanceof \App\Filament\Resources\PaginaResource\Pages\CreatePagina || $this instanceof \App\Filament\Resources\PaginaResource\Pages\EditPagina) && $this->ventaId)
                <a href="{{ \App\Filament\Pages\StockTarjetas::getUrl(['venta' => $this->ventaId]) }}" class="ct-page-back" wire:navigate>
                    <x-filament::icon icon="heroicon-o-arrow-left" class="ct-page-back-icon" />
                    <span>Volver a la venta</span>
                </a>
            @endif
        @endif
        @unless ($resource === \App\Filament\Resources\PaginaResource::class)
            <h1 class="ct-content-title">{{ $contentHeading }}</h1>
        @endunless
    </div>
@endif
