<?php

namespace App\Filament\Clusters\Contabilidad\Pages;

use App\Filament\Clusters\Contabilidad;
use App\Filament\Clusters\Contabilidad\Concerns\EligePeriodo;
use App\Filament\Clusters\Contabilidad\Concerns\RequiereTablasContables;
use App\Support\Contabilidad\ExportadorCsv;
use App\Support\Contabilidad\ReportesContables;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Pages\SubNavigationPosition;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BalanceComprobacion extends Page
{
    use EligePeriodo, RequiereTablasContables;

    protected static ?string $cluster = Contabilidad::class;

    protected static ?string $slug = 'balance';

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationLabel = 'Balance';

    protected static ?string $title = 'Balance de comprobación';

    protected static ?int $navigationSort = 6;

    protected static SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static string $view = 'filament.clusters.contabilidad.balance';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportar')
                ->label('Exportar CSV')
                ->color('gray')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn (): StreamedResponse => app(ExportadorCsv::class)->balance($this->periodo)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'balance' => app(ReportesContables::class)->balance($this->periodo),
            'nombrePeriodo' => app(ReportesContables::class)->nombrePeriodo($this->periodo),
        ];
    }
}
