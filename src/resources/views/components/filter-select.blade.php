{{-- Filtro de listados: envoltorio de x-ct-select que aplica el cambio al instante. --}}
@props(['model', 'label', 'options', 'variant' => 'field'])

<x-ct-select :model="$model" :label="$label" :options="$options" :variant="$variant" live {{ $attributes }} />
