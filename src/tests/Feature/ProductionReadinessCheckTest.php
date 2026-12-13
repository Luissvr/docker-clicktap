<?php

namespace Tests\Feature;

use App\Models\Pagina;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionReadinessCheckTest extends TestCase
{
    use LazilyRefreshDatabase;

    private ?string $publicPath = null;

    protected function tearDown(): void
    {
        if ($this->publicPath !== null) {
            File::deleteDirectory($this->publicPath);
        }

        parent::tearDown();
    }

    public function test_development_settings_fail_the_check(): void
    {
        $this->artisan('clicktap:check-production')
            ->expectsOutputToContain('APP_ENV=testing')
            ->expectsOutputToContain('No está listo para producción')
            ->assertFailed();
    }

    public function test_a_prepared_server_passes(): void
    {
        $this->prepareServer();
        User::factory()->create(['activo' => true]);

        $this->artisan('clicktap:check-production')
            ->expectsOutputToContain('Listo para producción')
            ->assertSuccessful();
    }

    public function test_logos_still_on_supabase_are_reported_with_the_command_to_move_them(): void
    {
        $this->prepareServer();
        User::factory()->create(['activo' => true]);
        Pagina::factory()->create(['logo_disk' => 'supabase', 'logo_path' => 'logos/demo.png']);

        $this->artisan('clicktap:check-production')
            ->expectsOutputToContain('clicktap:migrate-media-from-supabase --apply')
            ->assertSuccessful();
    }

    public function test_a_server_still_pointing_to_supabase_fails(): void
    {
        $this->prepareServer();
        config(['database.connections.sqlite.host' => 'db.example.supabase.co']);

        $this->artisan('clicktap:check-production')
            ->expectsOutputToContain('DB_HOST todavía apunta a Supabase')
            ->assertFailed();
    }

    public function test_a_server_without_active_accounts_fails(): void
    {
        $this->prepareServer();
        User::factory()->create(['activo' => false]);

        $this->artisan('clicktap:check-production')
            ->expectsOutputToContain('clicktap:create-partner')
            ->assertFailed();
    }

    private function prepareServer(): void
    {
        $this->app['env'] = 'production';
        config([
            'app.debug' => false,
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'app.url' => 'https://panel.clicktap.test',
            'session.secure' => true,
            'clicktap.media_disk' => 'public',
        ]);
        Storage::fake('public');
        $this->publicPath = storage_path('framework/testing/public-'.uniqid());
        File::ensureDirectoryExists($this->publicPath.'/storage');
        $this->app->usePublicPath($this->publicPath);
    }
}
