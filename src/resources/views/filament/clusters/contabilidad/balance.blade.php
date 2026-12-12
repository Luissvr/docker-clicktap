@php($clp = fn (int $monto): string => $monto === 0 ? '' : '$'.number_format($monto, 0, ',', '.'))
<x-filament-panels::page>
    <div class="ct-books" wire:loading.class="is-refreshing" wire:target="elegirPeriodo">
        @include('filament.clusters.contabilidad.periodos-simples')

        <section class="ct-sheet" aria-labelledby="balance-titulo">
            <header class="ct-journal-head">
                <h2 id="balance-titulo" class="ct-sheet-title">Acumulado al cierre de {{ $nombrePeriodo }}</h2>
                <p @class(['ct-balance-state', 'is-ok' => $balance['cuadra'], 'is-bad' => ! $balance['cuadra']])>{{ $balance['cuadra'] ? 'Cuadra' : 'No cuadra' }}</p>
            </header>
            <div class="ct-trial-wrap">
                <table class="ct-trial">
                    <thead>
                        <tr><th scope="col">Cuenta</th><th scope="col">Debe</th><th scope="col">Haber</th><th scope="col">Saldo deudor</th><th scope="col">Saldo acreedor</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($balance['filas'] as $fila)
                            <tr>
                                <th scope="row"><span class="ct-entry-code">{{ $fila['cuenta']->codigo }}</span> {{ $fila['cuenta']->nombre }}</th>
                                <td>{{ $clp($fila['debe']) }}</td>
                                <td>{{ $clp($fila['haber']) }}</td>
                                <td>{{ $clp($fila['deudor']) }}</td>
                                <td>{{ $clp($fila['acreedor']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="ct-todo-empty">Sin movimientos hasta este período.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Totales</th>
                            <td>{{ $clp($balance['totales']['debe']) }}</td>
                            <td>{{ $clp($balance['totales']['haber']) }}</td>
                            <td>{{ $clp($balance['totales']['deudor']) }}</td>
                            <td>{{ $clp($balance['totales']['acreedor']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    </div>
</x-filament-panels::page>
