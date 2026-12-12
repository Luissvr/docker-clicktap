<?php

namespace App\Support;

/**
 * Modelos del libro de negocio (stock, ventas y contabilidad): leen y escriben en la misma base que BusinessLedger.
 */
trait UsesLedgerConnection
{
    public function getConnectionName(): ?string
    {
        return $this->connection ?? (CatalogConnection::enabled() ? 'supabase' : config('database.default'));
    }
}
