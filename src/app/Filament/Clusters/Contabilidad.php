<?php

namespace App\Filament\Clusters;

use Filament\Clusters\Cluster;

/**
 * Agrupa la contabilidad formal (documentos, pagos, libros e IVA) y la caja operativa bajo un solo ítem del menú.
 */
class Contabilidad extends Cluster
{
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Contabilidad';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'contabilidad';

    protected static ?string $clusterBreadcrumb = 'Contabilidad';
}
