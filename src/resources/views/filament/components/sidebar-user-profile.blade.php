@php
    $user = filament()->auth()->user();
    if (! $user) {
        return;
    }

    $name = filament()->getUserName($user);
    $words = preg_split('/\s+/', trim($name));
    $userInitials = count($words) >= 2
        ? mb_strtoupper(mb_substr($words[0], 0, 1) . mb_substr($words[1], 0, 1))
        : mb_strtoupper(mb_substr($name, 0, 2));
    $logoutUrl = filament()->getLogoutUrl();
@endphp

<div class="fi-sidebar-footer">
    <button
        type="button"
        class="ct-sidebar-toggle"
        x-data="{}"
        x-on:click="
            document.documentElement.classList.add('ct-sidebar-animating');
            setTimeout(() => document.documentElement.classList.remove('ct-sidebar-animating'), 520);
            $store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open()
        "
        x-bind:aria-expanded="$store.sidebar.isOpen.toString()"
        x-bind:aria-label="$store.sidebar.isOpen ? 'Contraer menú' : 'Desplegar menú'"
        x-bind:title="$store.sidebar.isOpen ? 'Contraer menú' : 'Desplegar menú'"
    >
        <x-filament::icon icon="heroicon-o-chevron-double-left" class="ct-sidebar-toggle-icon" x-bind:class="{ 'rotate-180': ! $store.sidebar.isOpen }" />
        <span x-show="$store.sidebar.isOpen">Contraer menú</span>
    </button>

    <x-filament::dropdown placement="top-start" teleport class="w-full">
        <x-slot name="trigger">
            <button
                type="button"
                class="ct-user-button"
                x-bind:class="$store.sidebar.isOpen ? 'justify-start' : 'justify-center'"
                title="{{ $name }} ({{ $user->email }})"
            >
                <span class="ct-user-avatar">{{ $userInitials }}</span>

                <span
                    x-show="$store.sidebar.isOpen"
                    x-transition:enter="lg:transition lg:delay-100"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    class="min-w-0 flex-1"
                >
                    <span class="ct-user-name block truncate">{{ $name }}</span>
                    <span class="ct-user-state block truncate">Sesión activa</span>
                </span>

                <x-filament::icon
                    icon="heroicon-m-ellipsis-vertical"
                    x-show="$store.sidebar.isOpen"
                    class="ct-user-more"
                />
            </button>
        </x-slot>

        <x-filament::dropdown.header
            :icon="\Filament\Support\Facades\FilamentIcon::resolve('panels::user-menu.profile-item') ?? 'heroicon-m-user-circle'"
        >
            {{ $name }}
            <span class="block text-xs font-normal text-gray-500">
                {{ $user->email }}
            </span>
        </x-filament::dropdown.header>

        <x-filament::dropdown.list>
            <x-filament::dropdown.list.item
                :action="$logoutUrl"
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
