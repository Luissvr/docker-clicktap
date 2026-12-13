@php
    use App\Filament\Clusters\Contabilidad\Pages as Libros;
    use App\Filament\Clusters\Contabilidad\Resources as Registros;
    use App\Filament\Pages as Paginas;

    // Se decide por la clase de la vista y no por la URL: al filtrar, Livewire redibuja desde otra ruta.
    $current = $this instanceof \Filament\Resources\Pages\Page ? $this::getResource() : $this::class;

    $groups = [
        'Impuestos' => ['IVA y F29' => Libros\ResumenMensual::class],
        'Movimientos' => ['Caja y márgenes' => Paginas\Contabilidad::class, 'Documentos' => Registros\DocumentoResource::class, 'Cobros y pagos' => Registros\PagoResource::class],
        'Libros' => ['Diario' => Libros\LibroDiario::class, 'Mayor' => Libros\LibroMayor::class, 'Balance' => Libros\BalanceComprobacion::class],
        'Ajustes' => ['Precios' => Paginas\ConfiguracionPrecios::class, 'Plan de cuentas' => Registros\CuentaResource::class, 'Clientes y proveedores' => Registros\TerceroResource::class],
    ];
    $activeGroup = collect($groups)->search(fn (array $items): bool => in_array($current, $items, true));
@endphp

@if ($activeGroup !== false)
    <div class="ct-section">
        <nav class="ct-tabs" aria-label="Finanzas">
            @foreach ($groups as $group => $items)
                <a href="{{ reset($items)::getUrl() }}" wire:navigate.hover @class(['ct-tab', 'is-active' => $group === $activeGroup])>{{ $group }}</a>
            @endforeach
        </nav>

        @if (count($groups[$activeGroup]) > 1)
            <nav class="ct-subtabs" aria-label="{{ $activeGroup }}">
                @foreach ($groups[$activeGroup] as $label => $view)
                    <a href="{{ $view::getUrl() }}" wire:navigate.hover @class(['ct-subtab', 'is-active' => $view === $current]) @if ($view === $current) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
    </div>
@endif
