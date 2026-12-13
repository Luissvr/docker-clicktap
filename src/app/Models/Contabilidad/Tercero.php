<?php

namespace App\Models\Contabilidad;

use App\Support\Contabilidad\ValidadorRut;
use App\Support\UsesLedgerConnection;
use Database\Factories\Contabilidad\TerceroFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cliente o proveedor con RUT, tal como aparece en los documentos tributarios.
 */
class Tercero extends Model
{
    /** @use HasFactory<TerceroFactory> */
    use HasFactory, HasUuids, UsesLedgerConnection;

    public const TIPOS = ['cliente' => 'Cliente', 'proveedor' => 'Proveedor', 'ambos' => 'Cliente y proveedor'];

    protected $table = 'contabilidad_terceros';

    protected $fillable = ['tipo', 'rut', 'razon_social', 'giro', 'direccion', 'comuna', 'email'];

    protected static function newFactory(): TerceroFactory
    {
        return TerceroFactory::new();
    }

    protected static function booted(): void
    {
        static::saving(function (Tercero $tercero): void {
            $tercero->rut = ValidadorRut::normalizar($tercero->rut);
        });
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class, 'tercero_id');
    }

    public function rutFormateado(): string
    {
        return ValidadorRut::formatear($this->rut);
    }
}
