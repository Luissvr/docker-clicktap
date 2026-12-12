<?php

namespace App\Filament\Clusters\Contabilidad\Pages;

use App\Filament\Clusters\Contabilidad;
use App\Filament\Clusters\Contabilidad\Concerns\EligePeriodo;
use App\Filament\Clusters\Contabilidad\Concerns\RequiereTablasContables;
use App\Support\Contabilidad\ReportesContables;
use Filament\Pages\Page;
use Filament\Pages\SubNavigationPosition;

class LibroMayor extends Page
{
    use EligePeriodo, RequiereTablasContables;

    protected static ?string $cluster = Contabilidad::class;

    protected static ?string $slug = 'libro-mayor';

    protected static ?string $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $navigationLabel = 'Libro mayor';

    protected static ?string $title = 'Libro mayor';

    protected static ?int $navigationSort = 5;

    protected static SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static string $view = 'filament.clusters.contabilidad.libro-mayor';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'cuentas' => app(ReportesContables::class)->mayor($this->periodo),
            'nombrePeriodo' => app(ReportesContables::class)->nombrePeriodo($this->periodo),
        ];
    }
}
