<?php

namespace App\Models\Contabilidad;

use App\Support\UsesLedgerConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AsientoLinea extends Model
{
    use HasUuids, UsesLedgerConnection;

    public $timestamps = false;

    protected $table = 'contabilidad_asiento_lineas';

    protected $fillable = ['asiento_id', 'cuenta_id', 'debe', 'haber', 'detalle'];

    protected function casts(): array
    {
        return ['debe' => 'integer', 'haber' => 'integer'];
    }

    public function asiento(): BelongsTo
    {
        return $this->belongsTo(Asiento::class, 'asiento_id');
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class, 'cuenta_id');
    }
}
