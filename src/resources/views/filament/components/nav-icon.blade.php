{{-- Iconos propios: trazo redondeado y el punto azul de la marca. --}}
<svg class="ct-nav-ic" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
    @switch($label)
        @case('Inicio')
            <rect x="3" y="3" width="8" height="8" rx="2.5"/><rect x="13" y="3" width="8" height="8" rx="2.5"/><rect x="3" y="13" width="8" height="8" rx="2.5"/><circle class="ct-nav-ic-dot" cx="17" cy="17" r="4"/>
            @break
        @case('Clientes')
            <circle cx="10" cy="8" r="4"/><path d="M3 20c.6-3.8 3.4-5.5 7-5.5s5.2 1.2 6.4 3"/><circle class="ct-nav-ic-dot" cx="19.5" cy="19.5" r="2.5"/>
            @break
        @case('Páginas')
            <rect x="3" y="2.5" width="12" height="19" rx="3"/><circle class="ct-nav-ic-dot" cx="9" cy="17" r="1.8"/><path d="M18 8c1.5 2.4 1.5 5.6 0 8M20.8 6c2.4 3.6 2.4 8.4 0 12"/>
            @break
        @case('Inventario')
            <rect x="3" y="9" width="15" height="11" rx="2.5"/><path d="M6 6h13a2 2 0 0 1 2 2v9M9 3h12"/><circle class="ct-nav-ic-dot" cx="7.5" cy="15.5" r="2"/>
            @break
        @case('Finanzas')
            <path d="M4 21V10M10 21V4M16 21v-8M2.5 21h19"/><circle class="ct-nav-ic-dot" cx="20" cy="8" r="2.8"/>
            @break
        @default
            <rect x="3" y="3" width="18" height="18" rx="5"/><circle class="ct-nav-ic-dot" cx="12" cy="12" r="3"/>
    @endswitch
</svg>
