<?php

namespace App\Support\Contabilidad;

use App\Models\Contabilidad\Asiento;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Indica si la base ya tiene las tablas del módulo contable (la migración pudo no haberse ejecutado aún).
 */
final class TablasContables
{
    public static function disponibles(): bool
    {
        return once(function (): bool {
            if (Cache::get('contabilidad:tablas') === true) {
                return true;
            }

            $existen = Schema::connection((new Asiento)->getConnectionName())->hasTable('contabilidad_documentos');

            if ($existen) {
                Cache::put('contabilidad:tablas', true, now()->addDay());
            }

            return $existen;
        });
    }
}
