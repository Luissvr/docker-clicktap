<?php

namespace App\Models\Contabilidad;

use App\Support\UsesLedgerConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Asiento del libro diario. Una vez contabilizado no se edita: se revierte con otro asiento.
 */
class Asiento extends Model
{
    use HasUuids, UsesLedgerConnection;

    public const ORIGENES = ['documento' => 'Documento', 'pago' => 'Pago', 'manual' => 'Manual', 'ajuste' => 'Ajuste'];

    public const ESTADOS = ['borrador' => 'Borrador', 'contabilizado' => 'Contabilizado', 'anulado' => 'Anulado'];

    protected $table = 'contabilidad_asientos';

    protected $fillable = ['anio', 'numero', 'fecha', 'glosa', 'origen', 'origen_id', 'estado', 'revierte_asiento_id', 'registrado_por'];

    protected function casts(): array
    {
        return ['fecha' => 'date', 'anio' => 'integer', 'numero' => 'integer'];
    }

    public function lineas(): HasMany
    {
        return $this->hasMany(AsientoLinea::class, 'asiento_id');
    }

    public function revierte(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revierte_asiento_id');
    }
}
