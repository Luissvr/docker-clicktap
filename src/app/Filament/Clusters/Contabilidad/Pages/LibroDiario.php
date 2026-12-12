<?php

namespace App\Filament\Clusters\Contabilidad\Pages;

use App\Filament\Clusters\Contabilidad;
use App\Filament\Clusters\Contabilidad\Concerns\EligePeriodo;
use App\Filament\Clusters\Contabilidad\Concerns\RequiereTablasContables;
use App\Models\Contabilidad\Cuenta;
use App\Support\Contabilidad\ExportadorCsv;
use App\Support\Contabilidad\LibroContable;
use App\Support\Contabilidad\ReportesContables;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Pages\SubNavigationPosition;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LibroDiario extends Page
{
    use EligePeriodo, RequiereTablasContables;

    protected static ?string $cluster = Contabilidad::class;

    protected static ?string $slug = 'libro-diario';

    protected static ?string $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $navigationLabel = 'Libro diario';

    protected static ?string $title = 'Libro diario';

    protected static ?int $navigationSort = 4;

    protected static SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static string $view = 'filament.clusters.contabilidad.libro-diario';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('asientoManual')
                ->label('Asiento manual')
                ->icon('heroicon-o-plus')
                ->modalHeading('Asiento manual')
                ->modalDescription('Para ajustes que no nacen de un documento o pago, como el capital suscrito. El debe y el haber deben sumar lo mismo.')
                ->modalWidth('3xl')
                ->form([
                    Forms\Components\Grid::make(['default' => 1, 'sm' => 3])->schema([
                        Forms\Components\DatePicker::make('fecha')->label('Fecha')->native(false)->displayFormat('d-m-Y')->default(now('America/Santiago')->toDateString())->required(),
                        Forms\Components\TextInput::make('glosa')->label('Glosa')->required()->maxLength(255)->columnSpan(['sm' => 2]),
                    ]),
                    Forms\Components\Repeater::make('lineas')
                        ->label('Líneas')
                        ->schema([
                            Forms\Components\Select::make('cuenta_id')->label('Cuenta')->options(fn (): array => Cuenta::query()->where('activa', true)->orderBy('codigo')->get()->mapWithKeys(fn (Cuenta $cuenta): array => [$cuenta->id => $cuenta->etiqueta()])->all())->searchable()->required()->columnSpan(['sm' => 2]),
                            Forms\Components\TextInput::make('debe')->label('Debe')->numeric()->minValue(0)->prefix('$')->live(onBlur: true),
                            Forms\Components\TextInput::make('haber')->label('Haber')->numeric()->minValue(0)->prefix('$')->live(onBlur: true),
                        ])
                        ->columns(['default' => 1, 'sm' => 4])
                        ->defaultItems(2)
                        ->minItems(2)
                        ->addActionLabel('Agregar línea')
                        ->reorderable(false),
                    Forms\Components\Placeholder::make('totales')
                        ->label('Totales')
                        ->content(function (Get $get): string {
                            $lineas = collect($get('lineas') ?? []);
                            $debe = (int) $lineas->sum(fn (array $linea): int => (int) ($linea['debe'] ?? 0));
                            $haber = (int) $lineas->sum(fn (array $linea): int => (int) ($linea['haber'] ?? 0));
                            $formato = fn (int $monto): string => '$'.number_format($monto, 0, ',', '.');

                            return 'Debe '.$formato($debe).' · Haber '.$formato($haber).($debe === $haber && $debe > 0 ? ' · Cuadra' : ' · Falta '.$formato(abs($debe - $haber)));
                        }),
                ])
                ->action(function (array $data): void {
                    app(LibroContable::class)->registrarAsientoManual($data['fecha'], $data['glosa'], array_values($data['lineas']), auth()->id());
                    $this->periodo = substr($data['fecha'], 0, 7);
                    Notification::make()->title('Asiento registrado')->success()->send();
                }),
            Action::make('exportar')
                ->label('Exportar CSV')
                ->color('gray')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn (): StreamedResponse => app(ExportadorCsv::class)->diario($this->periodo)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'diario' => app(ReportesContables::class)->diario($this->periodo),
            'nombrePeriodo' => app(ReportesContables::class)->nombrePeriodo($this->periodo),
        ];
    }
}
