<?php

namespace App\Filament\Clusters\Contabilidad\Pages;

use App\Filament\Clusters\Contabilidad;
use App\Filament\Clusters\Contabilidad\Concerns\EligePeriodo;
use App\Filament\Clusters\Contabilidad\Concerns\RequiereTablasContables;
use App\Filament\Clusters\Contabilidad\Resources\DocumentoResource;
use App\Filament\Clusters\Contabilidad\Resources\PagoResource;
use App\Models\Contabilidad\Declaracion;
use App\Support\Contabilidad\CacheContable;
use App\Support\Contabilidad\CalculadoraIva;
use App\Support\Contabilidad\ExportadorCsv;
use App\Support\Contabilidad\LibroContable;
use App\Support\Contabilidad\ReportesContables;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Pages\SubNavigationPosition;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Mesa del F29: IVA del mes, períodos por declarar y lo que falta resolver antes de declarar.
 */
class ResumenMensual extends Page
{
    use EligePeriodo, RequiereTablasContables;

    protected static ?string $cluster = Contabilidad::class;

    protected static ?string $slug = 'resumen';

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'IVA y F29';

    protected static ?string $title = 'IVA y F29';

    protected static ?int $navigationSort = 1;

    protected static SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static string $view = 'filament.clusters.contabilidad.resumen-mensual';

    /**
     * @param  list<string>  $periodos
     */
    protected function periodoPorDefecto(array $periodos): string
    {
        $actual = now('America/Santiago')->format('Y-m');
        $declarados = CacheContable::recordar('declarados', fn (): array => Declaracion::query()->pluck('periodo')->all());

        foreach ($periodos as $periodo) {
            if ($periodo < $actual && ! in_array($periodo, $declarados, true)) {
                return $periodo;
            }
        }

        return (string) end($periodos);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('registrarDocumento')
                ->label('Registrar documento')
                ->icon('heroicon-o-document-plus')
                ->url(DocumentoResource::getUrl('create')),
            Action::make('registrarPago')
                ->label('Registrar cobro o pago')
                ->color('gray')
                ->icon('heroicon-o-banknotes')
                ->url(PagoResource::getUrl('create')),
            Action::make('marcarDeclarado')
                ->label('Marcar F29 declarado')
                ->color('gray')
                ->icon('heroicon-o-check-badge')
                ->modalHeading(fn (): string => 'F29 de '.app(ReportesContables::class)->nombrePeriodo($this->periodo))
                ->modalDescription('Anota los datos del comprobante que entrega el SII al declarar. Así el panel deja de recordarte este período.')
                ->fillForm(function (): array {
                    $declaracion = Declaracion::query()->where('periodo', $this->periodo)->first();

                    return $declaracion?->only(['estado', 'folio', 'fecha_declaracion', 'monto_declarado', 'fecha_pago', 'notas']) ?? [
                        'estado' => 'pagado',
                        'fecha_declaracion' => now('America/Santiago')->toDateString(),
                        'monto_declarado' => app(CalculadoraIva::class)->resumen($this->periodo)['total_a_pagar'],
                    ];
                })
                ->form([
                    Forms\Components\ToggleButtons::make('estado')->label('Estado')->options(Declaracion::ESTADOS)->inline()->required(),
                    Forms\Components\TextInput::make('folio')->label('Folio del F29')->maxLength(40),
                    Forms\Components\DatePicker::make('fecha_declaracion')->label('Fecha de declaración')->native(false)->displayFormat('d-m-Y')->required(),
                    Forms\Components\TextInput::make('monto_declarado')->label('Monto declarado')->numeric()->minValue(0)->prefix('$'),
                    Forms\Components\DatePicker::make('fecha_pago')->label('Fecha de pago')->native(false)->displayFormat('d-m-Y'),
                    Forms\Components\Textarea::make('notas')->label('Notas')->rows(2)->maxLength(255),
                ])
                ->action(function (array $data): void {
                    app(LibroContable::class)->registrarDeclaracion($this->periodo, $data, auth()->id());
                    Notification::make()->title('F29 marcado como '.mb_strtolower(Declaracion::ESTADOS[$data['estado']]))->success()->send();
                }),
            ActionGroup::make([
                Action::make('exportarVentas')->label('Libro de ventas (CSV)')->icon('heroicon-o-arrow-down-tray')
                    ->action(fn (): StreamedResponse => app(ExportadorCsv::class)->libroCompraVenta($this->periodo, 'emitido')),
                Action::make('exportarCompras')->label('Libro de compras (CSV)')->icon('heroicon-o-arrow-down-tray')
                    ->action(fn (): StreamedResponse => app(ExportadorCsv::class)->libroCompraVenta($this->periodo, 'recibido')),
            ])->label('Exportar')->icon('heroicon-m-ellipsis-horizontal')->color('gray')->button(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $calculadora = app(CalculadoraIva::class);
        $reportes = app(ReportesContables::class);
        $declaraciones = CacheContable::recordar('declaraciones', fn () => Declaracion::query()->get()->keyBy('periodo'));
        $actual = now('America/Santiago')->format('Y-m');
        $hoy = now('America/Santiago')->startOfDay();
        $periodos = collect($calculadora->periodos())->map(function (string $periodo) use ($calculadora, $declaraciones, $actual, $hoy): array {
            $vencimiento = $calculadora->vencimiento($periodo);
            $estado = match (true) {
                $declaraciones->has($periodo) => 'declarado',
                $periodo >= $actual => 'en_curso',
                $vencimiento->lt($hoy) => 'vencido',
                default => 'por_declarar',
            };

            return ['periodo' => $periodo, 'estado' => $estado, 'vencimiento' => $vencimiento];
        });

        return [
            'resumen' => $calculadora->resumen($this->periodo),
            'nombrePeriodo' => $reportes->nombrePeriodo($this->periodo),
            'periodos' => $periodos,
            'pendientes' => $reportes->pendientes(DocumentoResource::getUrl(), PagoResource::getUrl()),
            'hoy' => $hoy,
            'actual' => $actual,
        ];
    }
}
