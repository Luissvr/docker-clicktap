<?php

namespace App\Filament\Clusters\Contabilidad\Concerns;

use App\Support\Contabilidad\CalculadoraIva;
use App\Support\Contabilidad\ReportesContables;
use Livewire\Attributes\Url;

/**
 * Período tributario (AAAA-MM) elegido en la vista y conservado en la dirección.
 */
trait EligePeriodo
{
    #[Url(as: 'periodo')]
    public string $periodo = '';

    public function mountEligePeriodo(): void
    {
        $periodos = app(CalculadoraIva::class)->periodos();

        if (! in_array($this->periodo, $periodos, true)) {
            $this->periodo = $this->periodoPorDefecto($periodos);
        }
    }

    public function elegirPeriodo(string $periodo): void
    {
        if (in_array($periodo, app(CalculadoraIva::class)->periodos(), true)) {
            $this->periodo = $periodo;
        }
    }

    /**
     * @param  list<string>  $periodos
     */
    protected function periodoPorDefecto(array $periodos): string
    {
        return (string) end($periodos);
    }

    /**
     * @return array<string, string>
     */
    public function opcionesPeriodo(): array
    {
        $reportes = app(ReportesContables::class);

        return collect(app(CalculadoraIva::class)->periodos())->reverse()
            ->mapWithKeys(fn (string $periodo): array => [$periodo => ucfirst($reportes->nombrePeriodo($periodo))])
            ->all();
    }
}
