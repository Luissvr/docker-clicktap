<?php

namespace App\Models\Contabilidad;

use App\Support\UsesLedgerConnection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cobro a un cliente o pago a un proveedor. Sin documento asociado, un cobro queda como anticipo por facturar.
 */
class Pago extends Model
{
    use HasUuids, UsesLedgerConnection;

    public const DIRECCIONES = ['cobro' => 'Cobro a cliente', 'pago' => 'Pago a proveedor'];

    public const MEDIOS = ['transferencia' => 'Transferencia', 'efectivo' => 'Efectivo', 'debito' => 'Tarjeta de débito', 'credito' => 'Tarjeta de crédito'];

    protected $table = 'contabilidad_pagos';

    protected $fillable = [
        'documento_id', 'tercero_id', 'direccion', 'fecha', 'monto', 'medio', 'cuenta_id', 'n_operacion',
        'comprobante_path', 'asiento_id', 'aplicacion_asiento_id', 'registrado_con_documento', 'registrado_por',
        'anulado_en', 'anulado_por', 'motivo_anulacion',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'anulado_en' => 'datetime',
            'monto' => 'integer',
            'registrado_con_documento' => 'boolean',
        ];
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class, 'documento_id');
    }

    public function tercero(): BelongsTo
    {
        return $this->belongsTo(Tercero::class, 'tercero_id');
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class, 'cuenta_id');
    }

    public function asiento(): BelongsTo
    {
        return $this->belongsTo(Asiento::class, 'asiento_id');
    }

    /**
     * @param  Builder<Pago>  $query
     */
    public function scopeVigentes(Builder $query): void
    {
        $query->whereNull('anulado_en');
    }

    public function anulado(): bool
    {
        return $this->anulado_en !== null;
    }

    public function esAnticipo(): bool
    {
        return $this->direccion === 'cobro' && $this->documento_id === null && ! $this->anulado();
    }
}
