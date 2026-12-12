<?php

namespace App\Filament\Clusters\Contabilidad\Resources;

use App\Models\Contabilidad\Cuenta;
use App\Models\Contabilidad\Tercero;
use App\Support\Contabilidad\ValidadorRut;
use Filament\Forms;

/**
 * Campos compartidos entre documentos y pagos.
 */
final class FormularioContable
{
    public static function dinero(string $campo, string $etiqueta): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make($campo)->label($etiqueta)->numeric()->integer()->minValue(0)->prefix('$')->extraInputAttributes(['class' => 'tabular-nums']);
    }

    public static function tercero(string $etiqueta = 'Cliente o proveedor'): Forms\Components\Select
    {
        return Forms\Components\Select::make('tercero_id')
            ->label($etiqueta)
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => Tercero::query()
                ->where(fn ($query) => $query->whereRaw('lower(razon_social) like ?', ['%'.mb_strtolower($search).'%'])->orWhere('rut', 'like', '%'.ValidadorRut::normalizar($search).'%'))
                ->orderBy('razon_social')->limit(20)->get()
                ->mapWithKeys(fn (Tercero $tercero): array => [$tercero->id => $tercero->razon_social.' · '.$tercero->rutFormateado()])->all())
            ->getOptionLabelUsing(fn (?string $value): ?string => ($tercero = Tercero::query()->find($value)) ? $tercero->razon_social.' · '.$tercero->rutFormateado() : null)
            ->options(fn (): array => Tercero::query()->orderBy('razon_social')->limit(50)->get()
                ->mapWithKeys(fn (Tercero $tercero): array => [$tercero->id => $tercero->razon_social.' · '.$tercero->rutFormateado()])->all())
            ->createOptionForm(TerceroResource::campos())
            ->createOptionUsing(fn (array $data): string => Tercero::query()->create($data)->getKey())
            ->createOptionAction(fn (Forms\Components\Actions\Action $action): Forms\Components\Actions\Action => $action->label('Agregar cliente o proveedor')->modalHeading('Agregar cliente o proveedor')->modalSubmitActionLabel('Agregar y seleccionar'));
    }

    /**
     * @return array<string, string>
     */
    public static function cuentasDeFondos(): array
    {
        return Cuenta::query()->whereIn('codigo', [Cuenta::BANCO, Cuenta::CAJA])->orderByDesc('codigo')->pluck('nombre', 'id')->all();
    }

    public static function idCuenta(string $codigo): ?string
    {
        return Cuenta::query()->where('codigo', $codigo)->value('id');
    }

    public static function adjunto(string $campo, string $etiqueta, string $carpeta): Forms\Components\FileUpload
    {
        return Forms\Components\FileUpload::make($campo)
            ->label($etiqueta)
            ->disk(config('clicktap.contabilidad.disco_adjuntos', 'local'))
            ->directory('contabilidad/'.$carpeta)
            ->visibility('private')
            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(10240)
            ->helperText('PDF o foto, hasta 10 MB.');
    }
}
