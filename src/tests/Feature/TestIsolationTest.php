<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TestIsolationTest extends TestCase
{
    public function test_accounts_and_content_use_the_in_memory_test_database_without_extra_options(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', config('auth.database_connection'));
        $this->assertSame('sqlite', (new User)->getConnectionName());
        $this->assertFalse((bool) config('clicktap.local_catalog'));
        $this->assertFalse(app()->configurationIsCached());
    }

    public function test_remote_database_storage_and_service_credentials_are_unreachable(): void
    {
        $this->assertContains(config('database.connections.supabase.host'), TestCase::LOCAL_HOSTS);
        $this->assertSame('', config('database.connections.supabase.password'));
        $this->assertContains(config('database.connections.local.host'), TestCase::LOCAL_HOSTS);
        $this->assertSame(TestCase::UNREACHABLE_ENDPOINT, config('filesystems.disks.supabase.endpoint'));
        $this->assertSame('public', config('clicktap.media_disk'));
        $this->assertNull(config('services.github.token'));
        $this->assertNull(config('services.cloudflare.token'));
        $this->assertNull(config('services.openrouter.key'));
        $this->assertNull(config('services.brave.key'));
    }

    public function test_unfaked_http_requests_are_rejected(): void
    {
        $this->expectException(StrayRequestException::class);

        Http::get('https://api.github.com/repos/clicktap/test');
    }
}
