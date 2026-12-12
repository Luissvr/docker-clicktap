@php($clp = fn (int $monto): string => '$'.number_format($monto, 0, ',', '.'))
<x-filament-panels::page>
    <div class="ct-books" wire:loading.class="is-refreshing" wire:target="elegirPeriodo">
        @include('filament.clusters.contabilidad.periodos-simples')
        <p class="ct-books-lead">Cuentas T de {{ $nombrePeriodo }}: a la izquierda el debe, a la derecha el haber. El saldo inicial viene de los meses anteriores.</p>

        <div class="ct-taccounts">
            @forelse ($cuentas as $t)
                <section class="ct-taccount" aria-label="{{ $t['cuenta']->etiqueta() }}">
                    <h2><span class="ct-entry-code">{{ $t['cuenta']->codigo }}</span> {{ $t['cuenta']->nombre }}</h2>
                    <div class="ct-taccount-body">
                        <ul class="ct-taccount-side" aria-label="Debe">
                            @if ($t['inicial'] > 0)
                                <li class="is-opening"><span>Saldo inicial</span><span>{{ $clp($t['inicial']) }}</span></li>
                            @endif
                            @foreach ($t['movimientos']->where('debe', '>', 0) as $m)
                                <li title="{{ $m->glosa }}"><span>N° {{ $m->numero }} · {{ \Carbon\Carbon::parse($m->fecha)->format('d-m') }}</span><span>{{ $clp((int) $m->debe) }}</span></li>
                            @endforeach
                        </ul>
                        <ul class="ct-taccount-side" aria-label="Haber">
                            @if ($t['inicial'] < 0)
                                <li class="is-opening"><span>Saldo inicial</span><span>{{ $clp(abs($t['inicial'])) }}</span></li>
                            @endif
                            @foreach ($t['movimientos']->where('haber', '>', 0) as $m)
                                <li title="{{ $m->glosa }}"><span>N° {{ $m->numero }} · {{ \Carbon\Carbon::parse($m->fecha)->format('d-m') }}</span><span>{{ $clp((int) $m->haber) }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                    <footer class="ct-taccount-foot">
                        <span>{{ $clp($t['debe'] + max(0, $t['inicial'])) }}</span>
                        <span>{{ $clp($t['haber'] + max(0, -$t['inicial'])) }}</span>
                    </footer>
                    <p @class(['ct-taccount-balance', 'is-'.$t['lado']])>
                        {{ $t['lado'] === 'saldada' ? 'Saldada' : 'Saldo '.$t['lado'].' '.$clp($t['saldo']) }}
                    </p>
                </section>
            @empty
                <p class="ct-todo-empty">Sin movimientos hasta este período.</p>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
