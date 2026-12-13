<?php

namespace App\Support;

use __PHP_Incomplete_Class;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use stdClass;

class InventoryReadCache
{
    /** Segundos que dura una lectura; cada operación del ledger la invalida antes. */
    public const TTL_SECONDS = 300;

    public function remember(Connection $connection, string $key, Closure $read): array
    {
        if ($connection->transactionLevel() > 0) {
            return $read();
        }

        $cache = app(CatalogSyncState::class)->cache();
        $scope = $this->scope($connection);
        $version = $cache->get($scope.':version', 'initial');
        $cacheKey = $scope.':'.$version.':'.hash('sha256', auth()->id().'|'.$key);

        $cached = $this->restore($cache->get($cacheKey));
        if ($cached !== null) {
            return $cached;
        }

        $value = $read();
        $cache->put($cacheKey, serialize($value), self::TTL_SECONDS);

        return $value;
    }

    /**
     * The cache stores refuse to unserialize objects (`cache.serializable_classes`), but these reads keep
     * query rows (stdClass) inside collections. They are stored as a string and restored allowing only
     * those two classes; anything else that cannot be restored makes the caller read again.
     */
    private function restore(mixed $payload): ?array
    {
        if (! is_string($payload)) {
            return null;
        }

        $value = @unserialize($payload, ['allowed_classes' => [Collection::class, stdClass::class]]);

        return is_array($value) && ! $this->hasIncompleteObjects($value) ? $value : null;
    }

    private function hasIncompleteObjects(mixed $value): bool
    {
        if ($value instanceof __PHP_Incomplete_Class) {
            return true;
        }

        $items = match (true) {
            $value instanceof Collection => $value->all(),
            $value instanceof stdClass => get_object_vars($value),
            is_array($value) => $value,
            default => [],
        };

        foreach ($items as $item) {
            if ($this->hasIncompleteObjects($item)) {
                return true;
            }
        }

        return false;
    }

    public function invalidate(Connection $connection): void
    {
        $invalidate = fn () => app(CatalogSyncState::class)->cache()
            ->put($this->scope($connection).':version', (string) Str::uuid(), 86400);

        if ($connection->transactionLevel() > 0) {
            $connection->afterCommit($invalidate);
        } else {
            $invalidate();
        }
    }

    private function scope(Connection $connection): string
    {
        return 'inventory-read:'.hash('sha256', json_encode([
            $connection->getName(), $connection->getConfig('host'),
            $connection->getDatabaseName(), $connection->getConfig('search_path'),
        ]));
    }
}
