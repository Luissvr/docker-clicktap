<?php

namespace App\Filament\Clusters\Contabilidad\Resources;

use App\Filament\Clusters\Contabilidad;
use App\Filament\Clusters\Contabilidad\Concerns\RequiereTablasContables;
use App\Filament\Clusters\Contabilidad\Resources\TerceroResource\Pages;
use App\Models\Contabilidad\Tercero;
use App\Support\Contabilidad\ValidadorRut;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Pages\SubNavigationPosition;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class TerceroResource extends Resource
{
    use RequiereTablasContables;

    protected static ?string $model = Tercero::class;

    protected static ?string $cluster = Contabilidad::class;

    protected static ?string $slug = 'terceros';

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationLabel = 'Clientes y proveedores';

    protected static ?string $modelLabel = 'cliente o proveedor';

    protected static ?string $pluralModelLabel = 'clientes y proveedores';

    protected static ?string $recordTitleAttribute = 'razon_social';

    protected static ?int $navigationSort = 7;

    protected static SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    /**
     * Campos del tercero, reutilizados al crearlo desde un documento o un pago.
     *
     * @return list<Forms\Components\Component>
     */
    public static function campos(): array
    {
        return [
            Forms\Components\TextInput::make('rut')
                ->label('RUT')
                ->placeholder('12.345.678-9')
                ->required()
                ->maxLength(12)
                ->formatStateUsing(fn (?string $state): ?string => $state ? ValidadorRut::formatear($state) : null)
                ->dehydrateStateUsing(fn (?string $state): string => ValidadorRut::normalizar($state))
                ->rule(fn (?Tercero $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (! ValidadorRut::esValido((string) $value)) {
                        $fail('El RUT no es válido: revisa el dígito verificador.');

                        return;
                    }

                    $existe = Tercero::query()->where('rut', ValidadorRut::normalizar((string) $value))
                        ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                        ->exists();

                    if ($existe) {
                        $fail('Ya hay un cliente o proveedor con ese RUT.');
                    }
                }),
            Forms\Components\TextInput::make('razon_social')->label('Razón social')->required()->maxLength(255),
            Forms\Components\Select::make('tipo')->label('Relación')->options(Tercero::TIPOS)->default('cliente')->required(),
            Forms\Components\TextInput::make('giro')->label('Giro')->maxLength(255),
            Forms\Components\TextInput::make('direccion')->label('Dirección')->maxLength(255),
            Forms\Components\TextInput::make('comuna')->label('Comuna')->maxLength(255),
            Forms\Components\TextInput::make('email')->label('Correo')->email()->maxLength(255),
        ];
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::campos())->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('razon_social')
            ->columns([
                Tables\Columns\TextColumn::make('razon_social')->label('Razón social')->weight('semibold')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('rut')->label('RUT')->formatStateUsing(fn (string $state): string => ValidadorRut::formatear($state))->searchable(),
                Tables\Columns\TextColumn::make('tipo')->label('Relación')->formatStateUsing(fn (string $state): string => Tercero::TIPOS[$state] ?? $state),
                Tables\Columns\TextColumn::make('documentos_count')->label('Documentos')->counts('documentos')->numeric(),
                Tables\Columns\TextColumn::make('email')->label('Correo')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('tipo')->label('Relación')->options(Tercero::TIPOS),
            ])
            ->actions([Tables\Actions\EditAction::make()->label('Editar')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTerceros::route('/'),
            'create' => Pages\CreateTercero::route('/crear'),
            'edit' => Pages\EditTercero::route('/{record}/editar'),
        ];
    }
}
