<?php

namespace App\Models\Contabilidad;

use App\Support\UsesLedgerConnection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Documento tributario emitido o recibido. Se registra una sola vez y genera su asiento al guardarse.
 */
class Documento extends Model
{
    use HasUuids, UsesLedgerConnection;

    public const DIRECCIONES = ['emitido' => 'Emitido (venta)', 'recibido' => 'Recibido (compra o gasto)'];

    public const TIPOS = [
        'factura' => 'Factura',
        'factura_exenta' => 'Factura exenta',
        'boleta' => 'Boleta',
        'boleta_honorarios' => 'Boleta de honorarios',
        'nota_credito' => 'Nota de crédito',
        'sin_documento' => 'Sin documento',
    ];

    /**
     * @var array<string, list<string>>
     */
    public const TIPOS_POR_DIRECCION = [
        'emitido' => ['factura', 'factura_exenta', 'boleta', 'nota_credito'],
        'recibido' => ['factura', 'factura_exenta', 'boleta', 'boleta_honorarios', 'nota_credito', 'sin_documento'],
    ];

    public const ESTADOS_PAGO = ['pendiente' => 'Pendiente', 'parcial' => 'Pago parcial', 'pagado' => 'Pagado'];

    protected $table = 'contabilidad_documentos';

    protected $fillable = [
        'direccion', 'tipo', 'folio', 'fecha_emision', 'fecha_vencimiento', 'tercero_id', 'cuenta_resultado_id',
        'detalle', 'neto', 'iva', 'retencion', 'total', 'estado_pago', 'documento_ref_id', 'periodo_iva',
        'adjunto_path', 'asiento_id', 'venta_id', 'compra_id', 'registrado_por', 'anulado_en', 'anulado_por', 'motivo_anulacion',
    ];

    protected function casts(): array
    {
        return [
            'fecha_emision' => 'date',
            'fecha_vencimiento' => 'date',
            'anulado_en' => 'datetime',
            'neto' => 'integer',
            'iva' => 'integer',
            'retencion' => 'integer',
            'total' => 'integer',
        ];
    }

    public function tercero(): BelongsTo
    {
        return $this->belongsTo(Tercero::class, 'tercero_id');
    }

    public function cuentaResultado(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class, 'cuenta_resultado_id');
    }

    public function asiento(): BelongsTo
    {
        return $this->belongsTo(Asiento::class, 'asiento_id');
    }

    public function referencia(): BelongsTo
    {
        return $this->belongsTo(self::class, 'documento_ref_id');
    }

    public function notas(): HasMany
    {
        return $this->hasMany(self::class, 'documento_ref_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'documento_id');
    }

    /**
     * @param  Builder<Documento>  $query
     */
    public function scopeVigentes(Builder $query): void
    {
        $query->whereNull('anulado_en');
    }

    public function anulado(): bool
    {
        return $this->anulado_en !== null;
    }

    public function etiqueta(): string
    {
        $tipo = self::TIPOS[$this->tipo] ?? $this->tipo;

        return $this->folio ? $tipo.' '.$this->folio : $tipo;
    }

    public function nombreTercero(): string
    {
        return $this->tercero?->razon_social ?? ($this->direccion === 'emitido' ? 'Consumidor final' : 'Sin proveedor');
    }
}
