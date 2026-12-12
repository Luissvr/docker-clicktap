<?php

namespace App\Filament\Clusters\Contabilidad\Resources;

use App\Filament\Clusters\Contabilidad;
use App\Filament\Clusters\Contabilidad\Concerns\RequiereTablasContables;
use App\Filament\Clusters\Contabilidad\Resources\CuentaResource\Pages;
use App\Models\Contabilidad\Cuenta;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Pages\SubNavigationPosition;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class CuentaResource extends Resource
{
    use RequiereTablasContables;

    protected static ?string $model = Cuenta::class;

    protected static ?string $cluster = Contabilidad::class;

    protected static ?string $slug = 'plan-de-cuentas';

    protected static ?string $navigationIcon = 'heroicon-o-list-bullet';

    protected static ?string $navigationLabel = 'Plan de cuentas';

    protected static ?string $modelLabel = 'cuenta';

    protected static ?string $pluralModelLabel = 'plan de cuentas';

    protected static ?string $recordTitleAttribute = 'nombre';

    protected static ?int $navigationSort = 8;

    protected static SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function form(Form $form): Form
    {
        $conMovimientos = fn (?Cuenta $record): bool => $record?->lineas()->exists() ?? false;

        return $form->schema([
            Forms\Components\TextInput::make('codigo')->label('Código')->placeholder('5.1.06')->required()->maxLength(10)
                ->regex('/^\d\.\d\.\d{2}$/')->unique(ignoreRecord: true)->disabled($conMovimientos)
                ->helperText('Formato 0.0.00. No se cambia si la cuenta ya tiene movimientos.'),
            Forms\Components\TextInput::make('nombre')->label('Nombre')->required()->maxLength(255),
            Forms\Components\Select::make('clase')->label('Clase')->options(Cuenta::CLASES)->required()->disabled($conMovimientos),
            Forms\Components\Select::make('naturaleza')->label('Naturaleza')->options(Cuenta::NATURALEZAS)->required()->disabled($conMovimientos),
            Forms\Components\Toggle::make('activa')->label('Disponible para nuevos registros')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('codigo')
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('codigo')->label('Código')->sortable()->extraAttributes(['class' => 'tabular-nums']),
                Tables\Columns\TextColumn::make('nombre')->label('Cuenta')->weight('semibold')->searchable(),
                Tables\Columns\TextColumn::make('clase')->label('Clase')->formatStateUsing(fn (string $state): string => Cuenta::CLASES[$state] ?? $state),
                Tables\Columns\TextColumn::make('naturaleza')->label('Naturaleza')->formatStateUsing(fn (string $state): string => Cuenta::NATURALEZAS[$state] ?? $state),
                Tables\Columns\TextColumn::make('activa')->label('Estado')->formatStateUsing(fn (bool $state): string => $state ? 'Disponible' : 'Archivada')->badge()->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->actions([Tables\Actions\EditAction::make()->label('Editar')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCuentas::route('/'),
            'create' => Pages\CreateCuenta::route('/crear'),
            'edit' => Pages\EditCuenta::route('/{record}/editar'),
        ];
    }
}
