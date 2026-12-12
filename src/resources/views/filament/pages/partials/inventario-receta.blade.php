{{-- Receta de fabricación de acrílicos: insumos disponibles y lo que sale de ellos. --}}
<div class="ct-recipe" aria-label="Insumos disponibles para fabricar">
    <div class="ct-recipe-in"><strong>{{ $bases }}</strong><span>Acrílicos sin NFC</span></div>
    <span class="ct-recipe-op" aria-hidden="true">+</span>
    <div class="ct-recipe-in"><strong>{{ $apartados }}</strong><span>Chips apartados</span>@if ($libres > 0)<em>y {{ $libres }} libres</em>@endif</div>
    <span class="ct-recipe-op" aria-hidden="true">=</span>
    <div class="ct-recipe-out"><strong>{{ min($bases, $apartados + $libres) }}</strong><span>Acrílicos posibles</span></div>
</div>
