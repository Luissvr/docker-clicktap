<?php

namespace App\Models\Contabilidad;

use App\Support\UsesLedgerConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Registro de que el F29 de un período ya se declaró (y, si corresponde, se pagó) en sii.cl.
 */
class Declaracion extends Model
{
    use HasUuids, UsesLedgerConnection;

    public const ESTADOS = ['declarado' => 'Declarado', 'pagado' => 'Declarado y pagado'];

    protected $table = 'contabilidad_declaraciones';

    protected $fillable = ['periodo', 'estado', 'folio', 'fecha_declaracion', 'monto_declarado', 'fecha_pago', 'notas', 'registrado_por'];

    protected function casts(): array
    {
        return ['fecha_declaracion' => 'date', 'fecha_pago' => 'date', 'monto_declarado' => 'integer'];
    }
}
