<?php

namespace App\Filament\Clusters\Contabilidad\Concerns;

use App\Support\Contabilidad\TablasContables;

/**
 * Oculta la vista mientras la base no tenga las tablas del módulo contable.
 */
trait RequiereTablasContables
{
    public static function canAccess(array $parameters = []): bool
    {
        return TablasContables::disponibles() && auth()->user()?->activo && parent::canAccess($parameters);
    }
}
