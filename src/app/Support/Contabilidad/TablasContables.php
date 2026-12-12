<?php

namespace App\Support\Contabilidad;

use App\Models\Contabilidad\Asiento;
use Illuminate\Support\Facades\Schema;

/**
 * Indica si la base ya tiene las tablas del módulo contable (la migración pudo no haberse ejecutado aún).
 */
final class TablasContables
{
    public static function disponibles(): bool
    {
        return once(fn (): bool => Schema::connection((new Asiento)->getConnectionName())->hasTable('contabilidad_documentos'));
    }
}
