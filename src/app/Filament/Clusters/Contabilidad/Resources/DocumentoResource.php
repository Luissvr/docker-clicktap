<?php

namespace App\Filament\Clusters\Contabilidad\Resources;

use App\Filament\Clusters\Contabilidad;
use App\Filament\Clusters\Contabilidad\Concerns\MuestraErroresContables;
use App\Filament\Clusters\Contabilidad\Concerns\RequiereTablasContables;
use App\Filament\Clusters\Contabilidad\Resources\DocumentoResource\Pages;
use App\Models\Contabilidad\Cuenta;
use App\Models\Contabilidad\Documento;
use App\Models\Contabilidad\Pago;
use App\Support\Contabilidad\CalculadoraIva;
use App\Support\Contabilidad\LibroContable;
use App\Support\Contabilidad\ReportesContables;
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

class DocumentoResource extends Resource
{
    use MuestraErroresContables, RequiereTablasContables;

    protected static ?string $model = Documento::class;

    protected static ?string $cluster = Contabilidad::class;

    protected static ?string $slug = 'documentos';

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Documentos';

    protected static ?string $modelLabel = 'documento';

    protected static ?string $pluralModelLabel = 'documentos';

    protected static ?int $navigationSort = 2;

    protected static SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function form(Form $form): Form
    {
        $calculadora = app(CalculadoraIva::class);
        $porTotal = fn (Get $get): bool => $calculadora->seIngresaPorTotal((string) $get('direccion'), (string) $get('tipo'));

        return $form->schema([
            Forms\Components\Section::make('Documento')
                ->schema([
                    Forms\Components\ToggleButtons::make('direccion')
                        ->label('Operación')
                        ->options(['emitido' => 'Venta (lo emitimos)', 'recibido' => 'Compra o gasto (lo recibimos)'])
                        ->default('emitido')
                        ->inline()
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?string $state): void {
                            $set('tipo', 'factura');
                            $set('cuenta_resultado_id', $state === 'emitido' ? FormularioContable::idCuenta(Cuenta::VENTAS_PRODUCTOS) : null);
                            $set('anticipo_pago_id', null);
                        })
                        ->columnSpanFull(),
                    Forms\Components\Select::make('tipo')
                        ->label('Tipo')
                        ->options(fn (Get $get): array => array_intersect_key(Documento::TIPOS, array_flip(Documento::TIPOS_POR_DIRECCION[$get('direccion') ?? 'emitido'] ?? [])))
                        ->default('factura')
                        ->required()
                        ->native()
                        ->live()
                        ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                            if ($state === 'boleta_honorarios') {
                                $set('cuenta_resultado_id', FormularioContable::idCuenta(Cuenta::HONORARIOS));
                            }
                        }),
                    Forms\Components\TextInput::make('folio')
                        ->label('Folio')
                        ->maxLength(40)
                        ->required(fn (Get $get): bool => $get('tipo') !== 'sin_documento')
                        ->visible(fn (Get $get): bool => $get('tipo') !== 'sin_documento'),
                    Forms\Components\DatePicker::make('fecha_emision')
                        ->label('Fecha de emisión')
                        ->native(false)
                        ->displayFormat('d-m-Y')
                        ->default(now('America/Santiago')->toDateString())
                        ->required()
                        ->live(),
                    FormularioContable::tercero()
                        ->label(fn (Get $get): string => $get('direccion') === 'recibido' ? 'Proveedor' : 'Cliente')
                        ->required(fn (Get $get): bool => in_array($get('tipo'), ['factura', 'factura_exenta', 'boleta_honorarios', 'nota_credito'], true))
                        ->helperText(fn (Get $get): ?string => $get('direccion') === 'emitido' && $get('tipo') === 'boleta' ? 'Opcional en boletas: sin cliente queda como consumidor final.' : null)
                        ->live(),
                    Forms\Components\Select::make('cuenta_resultado_id')
                        ->label(fn (Get $get): string => $get('direccion') === 'recibido' ? 'Cuenta de gasto o activo' : 'Línea de venta')
                        ->options(fn (Get $get): array => Cuenta::query()->where('activa', true)
                            ->whereIn('clase', $get('direccion') === 'recibido' ? ['gasto', 'activo'] : ['ingreso'])
                            ->whereNotIn('codigo', [Cuenta::CAJA, Cuenta::BANCO, Cuenta::CLIENTES, Cuenta::IVA_CREDITO])
                            ->orderBy('codigo')->get()
                            ->mapWithKeys(fn (Cuenta $cuenta): array => [$cuenta->id => $cuenta->etiqueta()])->all())
                        ->default(fn (): ?string => FormularioContable::idCuenta(Cuenta::VENTAS_PRODUCTOS))
                        ->required()
                        ->native(),
                    Forms\Components\Select::make('documento_ref_id')
                        ->label('Documento que corrige')
                        ->visible(fn (Get $get): bool => $get('tipo') === 'nota_credito')
                        ->required(fn (Get $get): bool => $get('tipo') === 'nota_credito')
                        ->options(fn (Get $get): array => Documento::query()->vigentes()
                            ->where('direccion', $get('direccion'))->where('tipo', '!=', 'nota_credito')
                            ->when($get('tercero_id'), fn (Builder $query, string $tercero) => $query->where('tercero_id', $tercero))
                            ->latest('fecha_emision')->limit(50)->get()
                            ->mapWithKeys(fn (Documento $documento): array => [$documento->id => $documento->etiqueta().' · '.$documento->fecha_emision->format('d-m-Y').' · $'.number_format($documento->total, 0, ',', '.')])->all())
                        ->searchable(),
                ])
                ->columns(['default' => 1, 'md' => 2]),
            Forms\Components\Section::make('Montos')
                ->schema([
                    FormularioContable::dinero('neto', 'Neto')
                        ->required(fn (Get $get): bool => ! $porTotal($get))
                        ->visible(fn (Get $get): bool => ! $porTotal($get))
                        ->helperText(fn (Get $get): ?string => $get('tipo') === 'boleta_honorarios' ? 'Monto bruto de la boleta.' : null)
                        ->live(onBlur: true),
                    FormularioContable::dinero('iva', 'IVA')
                        ->placeholder('Se calcula al 19 %')
                        ->helperText('Déjalo vacío para calcularlo. Cámbialo solo si el documento dice otro monto por redondeo.')
                        ->visible(fn (Get $get): bool => ! $porTotal($get) && $calculadora->generaIva((string) $get('direccion'), (string) $get('tipo')))
                        ->live(onBlur: true),
                    FormularioContable::dinero('retencion', 'Retención')
                        ->placeholder('Se calcula con la tasa del año')
                        ->visible(fn (Get $get): bool => $get('tipo') === 'boleta_honorarios')
                        ->live(onBlur: true),
                    FormularioContable::dinero('total', 'Total')
                        ->required(fn (Get $get): bool => $porTotal($get))
                        ->visible($porTotal)
                        ->helperText(fn (Get $get): ?string => $get('direccion') === 'emitido' && $get('tipo') === 'boleta' ? 'El total de la boleta, con IVA incluido.' : null)
                        ->live(onBlur: true),
                    Forms\Components\Placeholder::make('calculo')
                        ->label('Queda así')
                        ->content(function (Get $get) use ($calculadora): string {
                            $montos = $calculadora->montos((string) $get('direccion'), (string) $get('tipo'), [
                                'neto' => $get('neto'), 'iva' => $get('iva'), 'retencion' => $get('retencion'), 'total' => $get('total'),
                            ], (string) ($get('fecha_emision') ?: now()->toDateString()));
                            $formato = fn (int $monto): string => '$'.number_format($monto, 0, ',', '.');
                            $partes = ['Neto '.$formato($montos['neto'])];

                            if ($montos['iva'] > 0) {
                                $partes[] = 'IVA '.$formato($montos['iva']);
                            }

                            if ($montos['retencion'] > 0) {
                                $partes[] = 'Retención '.$formato($montos['retencion']);
                            }

                            return implode(' + ', $partes).' = Total '.$formato($montos['total']);
                        })
                        ->columnSpanFull(),
                ])
                ->columns(['default' => 1, 'md' => 3]),
            Forms\Components\Section::make('Pago')
                ->schema([
                    Forms\Components\Select::make('anticipo_pago_id')
                        ->label('Aplicar un cobro anticipado')
                        ->options(fn (Get $get): array => app(LibroContable::class)->anticiposDisponibles($get('tercero_id')))
                        ->visible(fn (Get $get): bool => $get('direccion') === 'emitido' && $get('tipo') !== 'nota_credito' && app(LibroContable::class)->anticiposDisponibles($get('tercero_id')) !== [])
                        ->helperText('Si el cliente pagó antes de recibir esta factura, elige ese cobro: queda saldado contra el documento.')
                        ->live(),
                    Forms\Components\Toggle::make('pagado_al_contado')
                        ->label(fn (Get $get): string => $get('direccion') === 'recibido' ? 'Ya lo pagamos' : 'Ya lo cobramos')
                        ->visible(fn (Get $get): bool => $get('tipo') !== 'nota_credito' && blank($get('anticipo_pago_id')))
                        ->live()
                        ->columnSpanFull(),
                    Forms\Components\Select::make('pago_cuenta_id')
                        ->label('Por dónde')
                        ->options(fn (): array => FormularioContable::cuentasDeFondos())
                        ->default(fn (): ?string => FormularioContable::idCuenta(Cuenta::BANCO))
                        ->visible(fn (Get $get): bool => (bool) $get('pagado_al_contado'))
                        ->required(fn (Get $get): bool => (bool) $get('pagado_al_contado'))
                        ->native(),
                    Forms\Components\Select::make('pago_medio')
                        ->label('Medio')
                        ->options(Pago::MEDIOS)
                        ->default('transferencia')
                        ->visible(fn (Get $get): bool => (bool) $get('pagado_al_contado'))
                        ->native(),
                    Forms\Components\TextInput::make('pago_n_operacion')
                        ->label('N° de operación')
                        ->maxLength(80)
                        ->visible(fn (Get $get): bool => (bool) $get('pagado_al_contado')),
                    Forms\Components\DatePicker::make('fecha_vencimiento')
                        ->label('Vence el')
                        ->native(false)
                        ->displayFormat('d-m-Y')
                        ->visible(fn (Get $get): bool => ! $get('pagado_al_contado') && $get('tipo') !== 'nota_credito')
                        ->helperText('Opcional. Sin fecha, se avisa a los '.config('clicktap.contabilidad.dias_para_vencer', 30).' días.'),
                ])
                ->columns(['default' => 1, 'md' => 3]),
            Forms\Components\Section::make('Respaldo')
                ->schema([
                    FormularioContable::adjunto('adjunto_path', 'PDF o foto del documento', 'documentos'),
                    Forms\Components\Textarea::make('detalle')->label('Detalle')->rows(3)->maxLength(2000),
                    Forms\Components\TextInput::make('periodo_iva')
                        ->label('Período de IVA')
                        ->placeholder('Mes de la fecha de emisión')
                        ->regex('/^\d{4}-\d{2}$/')
                        ->helperText('Solo si el contador indica declararlo en otro mes (AAAA-MM).'),
                    Forms\Components\Hidden::make('venta_id'),
                ])
                ->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $libro = app(LibroContable::class);
        $formato = fn (?int $monto): string => '$'.number_format((int) $monto, 0, ',', '.');

        return $table
            ->defaultSort('fecha_emision', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['tercero', 'cuentaResultado']))
            ->columns([
                Tables\Columns\TextColumn::make('fecha_emision')->label('Fecha')->date('d-m-Y')->sortable(),
                Tables\Columns\TextColumn::make('tipo')
                    ->label('Documento')
                    ->formatStateUsing(fn (Documento $record): string => $record->etiqueta())
                    ->description(fn (Documento $record): string => $record->nombreTercero())
                    ->weight('semibold')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q->where('folio', 'like', '%'.$search.'%')
                        ->orWhereHas('tercero', fn (Builder $t) => $t->whereRaw('lower(razon_social) like ?', ['%'.mb_strtolower($search).'%'])))),
                Tables\Columns\TextColumn::make('direccion')->label('Operación')->formatStateUsing(fn (string $state): string => $state === 'emitido' ? 'Venta' : 'Compra'),
                Tables\Columns\TextColumn::make('neto')->label('Neto')->formatStateUsing(fn (int $state): string => $formato($state))->alignEnd()->toggleable(),
                Tables\Columns\TextColumn::make('iva')->label('IVA')->formatStateUsing(fn (int $state): string => $formato($state))->alignEnd(),
                Tables\Columns\TextColumn::make('total')->label('Total')->formatStateUsing(fn (int $state): string => $formato($state))->alignEnd()->weight('semibold')->sortable(),
                Tables\Columns\TextColumn::make('estado_pago')
                    ->label('Estado')
                    ->badge()
                    ->state(fn (Documento $record): string => match (true) {
                        $record->anulado() => 'Anulado',
                        $record->tipo === 'nota_credito' => 'Aplicada',
                        $record->estado_pago === 'pagado' => $record->direccion === 'emitido' ? 'Cobrado' : 'Pagado',
                        $record->estado_pago === 'parcial' => 'Pago parcial',
                        default => $record->direccion === 'emitido' ? 'Por cobrar' : 'Por pagar',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Cobrado', 'Pagado', 'Aplicada' => 'success',
                        'Pago parcial' => 'info',
                        'Anulado' => 'gray',
                        default => 'warning',
                    }),
                Tables\Columns\TextColumn::make('periodo_iva')->label('Período')->toggleable(),
                Tables\Columns\IconColumn::make('adjunto_path')
                    ->label('Respaldo')
                    ->state(fn (Documento $record): bool => filled($record->adjunto_path))
                    ->boolean()
                    ->trueIcon('heroicon-o-paper-clip')
                    ->falseIcon('heroicon-o-minus')
                    ->tooltip(fn (Documento $record): string => filled($record->adjunto_path) ? 'Con respaldo' : 'Sin respaldo'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('periodo_iva')
                    ->label('Período')
                    ->options(fn (): array => collect(app(CalculadoraIva::class)->periodos())->reverse()
                        ->mapWithKeys(fn (string $periodo): array => [$periodo => ucfirst(app(ReportesContables::class)->nombrePeriodo($periodo))])->all()),
                Tables\Filters\SelectFilter::make('direccion')->label('Operación')->options(['emitido' => 'Ventas', 'recibido' => 'Compras']),
                Tables\Filters\SelectFilter::make('estado_pago')->label('Estado de pago')->options(['pendiente' => 'Sin pago', 'parcial' => 'Pago parcial', 'pagado' => 'Pagado']),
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
                    Tables\Actions\Action::make('registrarPago')
                        ->label(fn (Documento $record): string => $record->direccion === 'emitido' ? 'Registrar cobro' : 'Registrar pago')
                        ->icon('heroicon-o-banknotes')
                        ->visible(fn (Documento $record): bool => ! $record->anulado() && $record->tipo !== 'nota_credito' && $libro->saldoPendiente($record) > 0)
                        ->modalHeading(fn (Documento $record): string => ($record->direccion === 'emitido' ? 'Cobro de ' : 'Pago de ').$record->etiqueta())
                        ->fillForm(fn (Documento $record): array => [
                            'fecha' => now('America/Santiago')->toDateString(),
                            'monto' => $libro->saldoPendiente($record),
                            'cuenta_id' => FormularioContable::idCuenta(Cuenta::BANCO),
                            'medio' => 'transferencia',
                        ])
                        ->form([
                            Forms\Components\DatePicker::make('fecha')->label('Fecha')->native(false)->displayFormat('d-m-Y')->required(),
                            FormularioContable::dinero('monto', 'Monto')->required()->minValue(1),
                            Forms\Components\Select::make('cuenta_id')->label('Por dónde')->options(fn (): array => FormularioContable::cuentasDeFondos())->required()->native(),
                            Forms\Components\Select::make('medio')->label('Medio')->options(Pago::MEDIOS)->required()->native(),
                            Forms\Components\TextInput::make('n_operacion')->label('N° de operación')->maxLength(80),
                            FormularioContable::adjunto('comprobante_path', 'Comprobante', 'comprobantes'),
                        ])
                        ->action(function (Documento $record, array $data) use ($libro): void {
                            static::conAviso(fn () => $libro->registrarPago([...$data, 'documento_id' => $record->id, 'direccion' => $record->direccion === 'emitido' ? 'cobro' : 'pago'], auth()->id()));
                            Notification::make()->title($record->direccion === 'emitido' ? 'Cobro registrado' : 'Pago registrado')->success()->send();
                        }),
                    Tables\Actions\Action::make('adjuntar')
                        ->label(fn (Documento $record): string => filled($record->adjunto_path) ? 'Reemplazar respaldo' : 'Adjuntar respaldo')
                        ->icon('heroicon-o-paper-clip')
                        ->visible(fn (Documento $record): bool => ! $record->anulado())
                        ->form([FormularioContable::adjunto('adjunto_path', 'PDF o foto del documento', 'documentos')->required()])
                        ->action(function (Documento $record, array $data): void {
                            $record->update(['adjunto_path' => $data['adjunto_path']]);
                            Notification::make()->title('Respaldo guardado')->success()->send();
                        }),
                    Tables\Actions\Action::make('descargar')
                        ->label('Descargar respaldo')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->visible(fn (Documento $record): bool => filled($record->adjunto_path))
                        ->action(fn (Documento $record): StreamedResponse => Storage::disk(config('clicktap.contabilidad.disco_adjuntos', 'local'))->download($record->adjunto_path)),
                    Tables\Actions\Action::make('anular')
                        ->label('Anular')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn (Documento $record): bool => ! $record->anulado())
                        ->modalHeading(fn (Documento $record): string => 'Anular '.$record->etiqueta())
                        ->modalDescription('Se crea el asiento inverso y el documento deja de contar en el IVA. Si estaba mal digitado, después regístralo de nuevo.')
                        ->modalSubmitActionLabel('Anular documento')
                        ->form([Forms\Components\TextInput::make('motivo')->label('Motivo')->required()->maxLength(200)])
                        ->action(function (Documento $record, array $data) use ($libro): void {
                            static::conAviso(fn () => $libro->anularDocumento($record, $data['motivo'], auth()->id()));
                            Notification::make()->title('Documento anulado')->success()->send();
                        }),
                ])->label('Acciones')->icon('heroicon-m-ellipsis-vertical'),
            ])
            ->recordClasses(fn (Documento $record): ?string => $record->anulado() ? 'opacity-60' : null)
            ->emptyStateHeading('Todavía no hay documentos')
            ->emptyStateDescription('Registra cada factura o boleta una sola vez: el panel arma el asiento y el resumen de IVA.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDocumentos::route('/'),
            'create' => Pages\CreateDocumento::route('/registrar'),
        ];
    }
}
