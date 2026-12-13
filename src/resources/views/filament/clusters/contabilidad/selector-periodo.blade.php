@props(['periodos', 'actual'])
{{-- Franja de meses: cada período con su estado en palabras. --}}
@php
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $estados = ['declarado' => 'Declarado', 'en_curso' => 'En curso', 'vencido' => 'Vencido', 'por_declarar' => 'Por declarar', 'ver' => ''];
@endphp
<nav class="ct-periods" aria-label="Período">
    <ol>
        @foreach ($periodos as $item)
            @php
                [$anio, $mes] = explode('-', $item['periodo']);
            @endphp
            <li>
                <button
                    type="button"
                    wire:click="elegirPeriodo('{{ $item['periodo'] }}')"
                    @class(['ct-period', 'is-'.$item['estado'], 'is-active' => $item['periodo'] === $actual])
                    @if ($item['periodo'] === $actual) aria-current="true" @endif
                >
                    <span class="ct-period-month">{{ $meses[(int) $mes - 1] }} <span class="ct-period-year">{{ $anio }}</span></span>
                    @if ($estados[$item['estado']] ?? '')
                        <span class="ct-period-state">{{ $estados[$item['estado']] }}</span>
                    @endif
                </button>
            </li>
        @endforeach
    </ol>
</nav>
