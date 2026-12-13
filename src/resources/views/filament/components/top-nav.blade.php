@php
    $user = filament()->auth()->user();
    $name = filament()->getUserName($user);
    $words = preg_split('/\s+/', trim($name));
    $initials = mb_strtoupper(count($words) >= 2 ? mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1) : mb_substr($name, 0, 2));
    // Nunca más de cinco: una vista nueva entra dentro de una sección, no al lado.
    $sections = [
        ['Inicio', \App\Filament\Pages\Dashboard::getUrl(), ['admin']],
        ['Clientes', \App\Filament\Resources\ClienteResource::getUrl(), ['admin/clientes*', 'admin/local-negocios*']],
        ['Páginas', \App\Filament\Pages\PublicacionesSitio::getUrl(), ['admin/publicaciones-sitio*', 'admin/paginas*']],
        ['Inventario', \App\Filament\Pages\StockTarjetas::getUrl(), ['admin/inventario*']],
        ['Finanzas', \App\Filament\Clusters\Contabilidad\Pages\ResumenMensual::getUrl(), ['admin/contabilidad*', 'admin/configuracion-precios*']],
    ];
@endphp

<header class="ct-topnav">
    {{-- El nombre de la vista ya lo marca la sección abierta; queda como título solo para lectores de pantalla. --}}
    <div class="sr-only">@include('filament.components.header-title')</div>

    <a href="{{ filament()->getHomeUrl() }}" class="ct-topnav-brand" wire:navigate>
        @include('filament.components.brand-logo')
    </a>

    <nav class="ct-nav" aria-label="Vistas">
        <div class="ct-nav-indicator" aria-hidden="true"><span class="ct-nav-dot"></span></div>

        <div class="ct-nav-hover" aria-hidden="true"></div>

        @foreach ($sections as [$label, $url, $patterns])
            @php($active = request()->is(...$patterns))
            <a href="{{ $url }}" wire:navigate.hover @class(['ct-nav-link', 'is-active' => $active]) @if ($active) aria-current="page" @endif>
                @include('filament.components.nav-icon', ['label' => $label])
                <span>{{ $label }}</span>
            </a>
        @endforeach
    </nav>

    <div class="ct-topnav-end">
    @persist('ct-connection-status')
        @livewire('connection-status')
    @endpersist

    <x-filament::dropdown placement="bottom-end" teleport class="ct-user">
        <x-slot name="trigger">
            <button type="button" class="ct-user-avatar" title="{{ $name }} ({{ $user->email }})" aria-label="Tu cuenta">{{ $initials }}</button>
        </x-slot>

        <x-filament::dropdown.header :icon="'heroicon-m-user-circle'">
            {{ $name }}
            <span class="block text-xs font-normal text-gray-500">{{ $user->email }}</span>
        </x-filament::dropdown.header>

        <x-filament::dropdown.list>
            <x-filament::dropdown.list.item
                :action="filament()->getLogoutUrl()"
                color="danger"
                icon="heroicon-m-arrow-left-on-rectangle"
                method="post"
                tag="form"
                x-on:submit="(() => { try { Object.keys(localStorage).filter(key => key.startsWith('clicktap:draft:')).forEach(key => localStorage.removeItem(key)); } catch (_) {} })()"
            >
                Cerrar sesión
            </x-filament::dropdown.list.item>
        </x-filament::dropdown.list>
    </x-filament::dropdown>
    </div>
</header>
