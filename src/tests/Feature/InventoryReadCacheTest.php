<?php

namespace Tests\Feature;

use App\Support\InventoryReadCache;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryReadCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'clicktap.sync_cache_store' => 'file',
            'cache.stores.file.path' => storage_path('framework/testing/inventory-read-cache'),
            'cache.serializable_classes' => false,
        ]);
        Cache::forgetDriver('file');
    }

    protected function tearDown(): void
    {
        Cache::store('file')->flush();

        parent::tearDown();
    }

    public function test_a_cached_read_keeps_its_rows_on_a_store_that_refuses_objects(): void
    {
        $reads = 0;
        $read = function () use (&$reads): array {
            $reads++;

            return ['products' => collect([(object) ['sku' => 'TAR-01', 'existencia' => 4]]), 'hasMore' => false];
        };

        $first = app(InventoryReadCache::class)->remember(DB::connection(), 'products', $read);
        $second = app(InventoryReadCache::class)->remember(DB::connection(), 'products', $read);

        $this->assertSame(1, $reads);
        $this->assertInstanceOf(Collection::class, $second['products']);
        $this->assertSame('TAR-01', $second['products']->first()->sku);
        $this->assertEquals($first, $second);
    }

    public function test_a_cached_read_with_objects_outside_the_allowed_list_is_read_again(): void
    {
        $reads = 0;
        $read = function () use (&$reads): array {
            $reads++;

            return ['readAt' => now()];
        };

        app(InventoryReadCache::class)->remember(DB::connection(), 'snapshot', $read);
        $second = app(InventoryReadCache::class)->remember(DB::connection(), 'snapshot', $read);

        $this->assertSame(2, $reads);
        $this->assertInstanceOf(CarbonInterface::class, $second['readAt']);
    }
}
