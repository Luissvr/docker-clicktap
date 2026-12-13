@php
    $periodosSimples = collect(app(\App\Support\Contabilidad\CalculadoraIva::class)->periodos())
        ->map(fn (string $periodo): array => ['periodo' => $periodo, 'estado' => 'ver']);
@endphp
@include('filament.clusters.contabilidad.selector-periodo', ['periodos' => $periodosSimples, 'actual' => $this->periodo])
