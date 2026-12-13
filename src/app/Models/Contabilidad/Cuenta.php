<?php

namespace App\Models\Contabilidad;

use App\Support\UsesLedgerConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cuenta del plan de cuentas. La naturaleza define el lado en que crece su saldo.
 */
class Cuenta extends Model
{
    use HasUuids, UsesLedgerConnection;

    public const CLASES = ['activo' => 'Activo', 'pasivo' => 'Pasivo', 'patrimonio' => 'Patrimonio', 'ingreso' => 'Ingreso', 'gasto' => 'Gasto'];

    public const NATURALEZAS = ['deudora' => 'Deudora', 'acreedora' => 'Acreedora'];

    public const CAJA = '1.1.01';

    public const BANCO = '1.1.02';

    public const CLIENTES = '1.1.03';

    public const IVA_CREDITO = '1.1.04';

    public const MERCADERIAS = '1.1.05';

    public const PROVEEDORES = '2.1.01';

    public const IVA_DEBITO = '2.1.02';

    public const ANTICIPO_CLIENTES = '2.1.03';

    public const RETENCION_HONORARIOS = '2.1.04';

    public const VENTAS_PRODUCTOS = '4.1.03';

    public const HONORARIOS = '5.1.04';

    protected $table = 'contabilidad_cuentas';

    protected $fillable = ['codigo', 'nombre', 'naturaleza', 'clase', 'activa'];

    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }

    public function lineas(): HasMany
    {
        return $this->hasMany(AsientoLinea::class, 'cuenta_id');
    }

    public function etiqueta(): string
    {
        return $this->codigo.' '.$this->nombre;
    }
}
