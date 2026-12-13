<div class="ct-cat-tools">
    <label class="ct-feed-search">
        <x-heroicon-o-magnifying-glass aria-hidden="true" />
        <span class="sr-only">Buscar {{ $vista }}</span>
        <input type="search" wire:model.live.debounce.400ms="q" placeholder="Buscar {{ $vista === 'insumos' ? 'insumo' : 'producto' }}">
    </label>
    <label class="ct-cat-order">
        <span class="sr-only">Ordenar</span>
        <select wire:model.live="orden">
            <option value="dias">Se acaba antes</option>
            <option value="nombre">Por nombre</option>
        </select>
    </label>
</div>
<ul class="ct-cat">
    @forelse ($catalog['rows'] as $prod)
        <li wire:key="item-{{ $prod->id }}">
            <button type="button" wire:click="openItem('{{ $prod->id }}')" @class(['ct-cat-card', 'is-empty' => $prod->libre === 0, 'is-low' => $prod->libre > 0 && $prod->bajo])>
                <span class="ct-shelf-photo is-large">@if ($prod->foto)<img src="{{ asset('images/inventory/'.$prod->foto) }}" alt="" width="56" height="56" loading="lazy">@endif</span>
                <span class="ct-cat-name">{{ $prod->nombre }}</span>
                <span class="ct-cat-qty"><strong>{{ number_format($prod->libre, 0, ',', '.') }}</strong> {{ $prod->libre === 1 ? 'libre' : 'libres' }}</span>
                <span class="ct-cat-note">
                    @if ($prod->sku === 'ACR-PERSONALIZADO' && $capacity > 0)
                        Puedes fabricar {{ $capacity }}
                    @elseif ($prod->bajo && $prod->libre > 0)
                        Bajo el mínimo de {{ $prod->minimo }}
                    @elseif ($prod->libre === 0)
                        Sin stock
                    @elseif ($prod->dias !== null)
                        Alcanzan unos {{ $prod->dias }} días
                    @else
                        Pocos datos para proyectar
                    @endif
                </span>
            </button>
        </li>
    @empty
        <li class="ct-cat-none">{{ trim($q) !== '' ? 'Nada coincide con «'.$q.'».' : 'Aún no hay '.$vista.'.' }}</li>
    @endforelse
</ul>
@if ($catalog['pages'] > 1)
    <nav class="ct-feed-pages" aria-label="Paginación del catálogo">
        <button type="button" wire:click="$set('hoja', {{ $hoja - 1 }})" @disabled($hoja <= 1) class="ct-inv-btn">Anterior</button>
        <span>{{ $hoja }} de {{ $catalog['pages'] }}</span>
        <button type="button" wire:click="$set('hoja', {{ $hoja + 1 }})" @disabled($hoja >= $catalog['pages']) class="ct-inv-btn">Siguiente</button>
    </nav>
@endif
