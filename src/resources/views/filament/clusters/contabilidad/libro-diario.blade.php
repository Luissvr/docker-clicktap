@php($clp = fn (int $monto): string => '$'.number_format($monto, 0, ',', '.'))
<x-filament-panels::page>
    <div class="ct-books" wire:loading.class="is-refreshing" wire:target="elegirPeriodo">
        @include('filament.clusters.contabilidad.periodos-simples')

        <section class="ct-sheet ct-journal" aria-labelledby="diario-titulo">
            <header class="ct-journal-head">
                <h2 id="diario-titulo" class="ct-sheet-title">Asientos de {{ $nombrePeriodo }}</h2>
                <p @class(['ct-balance-state', 'is-ok' => $diario['cuadra'], 'is-bad' => ! $diario['cuadra']])>
                    {{ $diario['cuadra'] ? 'Cuadra' : 'No cuadra' }}: debe {{ $clp($diario['debe']) }}, haber {{ $clp($diario['haber']) }}
                </p>
            </header>

            @forelse ($diario['asientos'] as $asiento)
                <article @class(['ct-entry', 'is-void' => $asiento->estado === 'anulado', 'is-reversal' => $asiento->revierte_asiento_id])>
                    <header>
                        <span class="ct-entry-number">N° {{ $asiento->numero }}</span>
                        <time datetime="{{ $asiento->fecha->toDateString() }}">{{ $asiento->fecha->format('d-m-Y') }}</time>
                        <span class="ct-entry-gloss">{{ $asiento->glosa }}</span>
                        <span class="ct-entry-origin">{{ $asiento->estado === 'anulado' ? 'Anulado' : (\App\Models\Contabilidad\Asiento::ORIGENES[$asiento->origen] ?? $asiento->origen) }}</span>
                    </header>
                    <table>
                        <thead class="sr-only"><tr><th>Cuenta</th><th>Debe</th><th>Haber</th></tr></thead>
                        <tbody>
                            @foreach ($asiento->lineas as $linea)
                                <tr @class(['is-credit' => $linea->haber > 0])>
                                    <th scope="row"><span class="ct-entry-code">{{ $linea->cuenta->codigo }}</span> {{ $linea->cuenta->nombre }}</th>
                                    <td>{{ $linea->debe > 0 ? $clp($linea->debe) : '' }}</td>
                                    <td>{{ $linea->haber > 0 ? $clp($linea->haber) : '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </article>
            @empty
                <p class="ct-todo-empty">Sin asientos en este período. Se crean solos al registrar documentos y pagos.</p>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
