<?php

namespace App\Filament\Clusters\Contabilidad\Resources;

use App\Filament\Clusters\Contabilidad;
use App\Filament\Clusters\Contabilidad\Concerns\MuestraErroresContables;
use App\Filament\Clusters\Contabilidad\Concerns\RequiereTablasContables;
use App\Filament\Clusters\Contabilidad\Resources\PagoResource\Pages;
use App\Models\Contabilidad\Cuenta;
use App\Models\Contabilidad\Documento;
use App\Models\Contabilidad\Pago;
use App\Support\Contabilidad\LibroContable;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\SubNavigationPosition;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PagoResource extends Resource
{
    use MuestraErroresContables, RequiereTablasContables;

    protected static ?string $model = Pago::class;

    protected static ?string $cluster = Contabilidad::class;

    protected static ?string $slug = 'cobros-y-pagos';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Cobros y pagos';

    protected static ?string $modelLabel = 'cobro o pago';

    protected static ?string $pluralModelLabel = 'cobros y pagos';

    protected static ?int $navigationSort = 3;

    protected static SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    /**
     * Documentos vigentes con saldo, del lado que corresponde al movimiento.
     *
     * @return array<string, string>
     */
    public static function documentosConSaldo(?string $direccion, ?string $terceroId): array
    {
        $libro = app(LibroContable::class);

        return Documento::query()->vigentes()->with('tercero')
            ->where('direccion', $direccion === 'pago' ? 'recibido' : 'emitido')
            ->where('tipo', '!=', 'nota_credito')
            ->whereIn('estado_pago', ['pendiente', 'parcial'])
            ->when($terceroId, fn (Builder $query, string $tercero) => $query->where('tercero_id', $tercero))
            ->orderBy('fecha_emision')->limit(100)->get()
            ->mapWithKeys(fn (Documento $documento): array => [$documento->id => $documento->etiqueta().' · '.$documento->nombreTercero().' · saldo $'.number_format($libro->saldoPendiente($documento), 0, ',', '.')])
            ->all();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()
                ->schema([
                    Forms\Components\ToggleButtons::make('direccion')
                        ->label('Movimiento')
                        ->options(Pago::DIRECCIONES)
                        ->default('cobro')
                        ->inline()
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('documento_id', null))
                        ->columnSpanFull(),
                    Forms\Components\DatePicker::make('fecha')->label('Fecha')->native(false)->displayFormat('d-m-Y')->default(now('America/Santiago')->toDateString())->required(),
                    FormularioContable::dinero('monto', 'Monto')->required()->minValue(1),
                    FormularioContable::tercero()
                        ->label(fn (Get $get): string => $get('direccion') === 'pago' ? 'Proveedor' : 'Cliente')
                        ->live(),
                    Forms\Components\Select::make('documento_id')
                        ->label('Documento')
                        ->placeholder('Sin documento todavía')
                        ->options(fn (Get $get): array => static::documentosConSaldo($get('direccion'), $get('tercero_id')))
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?string $state): void {
                            if ($state && ($documento = Documento::query()->find($state))) {
                                $set('monto', app(LibroContable::class)->saldoPendiente($documento));
                                $set('tercero_id', $documento->tercero_id);
                            }
                        })
                        ->helperText(fn (Get $get): ?string => $get('direccion') === 'cobro' && blank($get('documento_id'))
                            ? 'Sin documento queda como anticipo por facturar y aparece en pendientes hasta que emitas la factura.'
                            : null),
                    Forms\Components\Select::make('cuenta_id')->label('Por dónde')->options(fn (): array => FormularioContable::cuentasDeFondos())->default(fn (): ?string => FormularioContable::idCuenta(Cuenta::BANCO))->required()->native(),
                    Forms\Components\Select::make('medio')->label('Medio')->options(Pago::MEDIOS)->default('transferencia')->required()->native(),
                    Forms\Components\TextInput::make('n_operacion')->label('N° de operación')->placeholder('Ej.: MP #190937871695')->maxLength(80),
                    FormularioContable::adjunto('comprobante_path', 'Comprobante', 'comprobantes')->columnSpanFull(),
                ])
                ->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $libro = app(LibroContable::class);
        $formato = fn (?int $monto): string => '$'.number_format((int) $monto, 0, ',', '.');

        return $table
            ->defaultSort('fecha', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['tercero', 'documento', 'cuenta']))
            ->columns([
                Tables\Columns\TextColumn::make('fecha')->label('Fecha')->date('d-m-Y')->sortable(),
                Tables\Columns\TextColumn::make('direccion')
                    ->label('Movimiento')
                    ->formatStateUsing(fn (string $state): string => $state === 'cobro' ? 'Cobro' : 'Pago')
                    ->description(fn (Pago $record): string => $record->tercero?->razon_social ?? 'Sin cliente o proveedor')
                    ->weight('semibold'),
                Tables\Columns\TextColumn::make('documento_id')
                    ->label('Documento')
                    ->state(fn (Pago $record): string => $record->documento?->etiqueta() ?? ($record->direccion === 'cobro' ? 'Anticipo por facturar' : 'Sin documento')),
                Tables\Columns\TextColumn::make('monto')->label('Monto')->formatStateUsing(fn (int $state): string => $formato($state))->alignEnd()->weight('semibold')->sortable(),
                Tables\Columns\TextColumn::make('cuenta.nombre')->label('Por dónde')->toggleable(),
                Tables\Columns\TextColumn::make('medio')->label('Medio')->formatStateUsing(fn (string $state): string => Pago::MEDIOS[$state] ?? $state)->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('n_operacion')->label('N° de operación')->toggleable()->searchable(),
                Tables\Columns\TextColumn::make('anulado_en')
                    ->label('Estado')
                    ->badge()
                    ->state(fn (Pago $record): string => match (true) {
                        $record->anulado() => 'Anulado',
                        $record->esAnticipo() => 'Falta factura',
                        $record->documento_id === null => 'Falta documento',
                        default => 'Conciliado',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Conciliado' => 'success',
                        'Anulado' => 'gray',
                        default => 'warning',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('direccion')->label('Movimiento')->options(['cobro' => 'Cobros', 'pago' => 'Pagos']),
                Tables\Filters\Filter::make('sin_documento')->label('Sin documento')->query(fn (Builder $query): Builder => $query->whereNull('documento_id')),
                Tables\Filters\TernaryFilter::make('anulados')
                    ->label('Anulados')
                    ->placeholder('Ocultar anulados')
                    ->trueLabel('Solo anulados')
                    ->falseLabel('Incluir anulados')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('anulado_en'),
                        false: fn (Builder $query): Builder => $query,
                        blank: fn (Builder $query): Builder => $query->whereNull('anulado_en'),
                    ),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('asociar')
                        ->label('Asociar documento')
                        ->icon('heroicon-o-link')
                        ->visible(fn (Pago $record): bool => ! $record->anulado() && $record->documento_id === null)
                        ->modalHeading('Asociar a un documento')
                        ->modalDescription(fn (Pago $record): string => $record->direccion === 'cobro'
                            ? 'El cobro anticipado pasa a saldar la factura elegida. Si la factura aún no existe, regístrala primero en Documentos.'
                            : 'El pago queda imputado al documento del proveedor.')
                        ->form(fn (Pago $record): array => [
                            Forms\Components\Select::make('documento_id')
                                ->label('Documento')
                                ->options(static::documentosConSaldo($record->direccion, $record->tercero_id) ?: static::documentosConSaldo($record->direccion, null))
                                ->searchable()
                                ->required(),
                        ])
                        ->action(function (Pago $record, array $data) use ($libro): void {
                            static::conAviso(fn () => $libro->asociarDocumento($record, Documento::query()->findOrFail($data['documento_id']), auth()->id()));
                            Notification::make()->title('Documento asociado')->success()->send();
                        }),
                    Tables\Actions\Action::make('descargar')
                        ->label('Descargar comprobante')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->visible(fn (Pago $record): bool => filled($record->comprobante_path))
                        ->action(fn (Pago $record): StreamedResponse => Storage::disk(config('clicktap.contabilidad.disco_adjuntos', 'local'))->download($record->comprobante_path)),
                    Tables\Actions\Action::make('anular')
                        ->label('Anular')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn (Pago $record): bool => ! $record->anulado() && ! $record->registrado_con_documento)
                        ->modalHeading('Anular movimiento')
                        ->modalDescription('Se crea el asiento inverso. El documento asociado vuelve a quedar con saldo.')
                        ->modalSubmitActionLabel('Anular')
                        ->form([Forms\Components\TextInput::make('motivo')->label('Motivo')->required()->maxLength(200)])
                        ->action(function (Pago $record, array $data) use ($libro): void {
                            static::conAviso(fn () => $libro->anularPago($record, $data['motivo'], auth()->id()));
                            Notification::make()->title('Movimiento anulado')->success()->send();
                        }),
                ])->label('Acciones')->icon('heroicon-m-ellipsis-vertical'),
            ])
            ->recordClasses(fn (Pago $record): ?string => $record->anulado() ? 'opacity-60' : null)
            ->emptyStateHeading('Todavía no hay cobros ni pagos')
            ->emptyStateDescription('Registra aquí lo que entra o sale de Mercado Pago o de caja, con o sin documento.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPagos::route('/'),
            'create' => Pages\CreatePago::route('/registrar'),
        ];
    }
}
