<?php

namespace Tests\Feature;

use App\Models\EnlacePagina;
use App\Models\Pagina;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaMigrationFromSupabaseTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('supabase');
        Storage::fake('public');
        Storage::fake('local');
    }

    public function test_simulation_reports_without_copying_or_changing_pages(): void
    {
        Storage::disk('supabase')->put('logos/demo.png', 'logo-original');
        $page = Pagina::factory()->create(['logo_disk' => 'supabase', 'logo_path' => 'logos/demo.png']);

        $this->artisan('clicktap:migrate-media-from-supabase')
            ->expectsOutputToContain('Simulación')
            ->assertSuccessful();

        Storage::disk('public')->assertMissing('logos/demo.png');
        $this->assertSame('supabase', $page->fresh()->logo_disk);
    }

    public function test_apply_copies_logos_and_menus_and_moves_pages_without_a_new_revision(): void
    {
        Storage::disk('supabase')->put('logos/demo.png', 'logo-original');
        Storage::disk('supabase')->put('menus/carta.pdf', '%PDF-menu');
        $page = Pagina::factory()->create(['logo_disk' => 'supabase', 'logo_path' => 'logos/demo.png']);
        EnlacePagina::factory()->for($page, 'pagina')->create(['tipo' => 'menu', 'url' => null, 'archivo_path' => 'menus/carta.pdf']);
        $revision = $page->fresh()->revision;

        $this->artisan('clicktap:migrate-media-from-supabase', ['--apply' => true])
            ->expectsOutputToContain('Archivos verificados')
            ->assertSuccessful();

        $this->assertSame('logo-original', Storage::disk('public')->get('logos/demo.png'));
        $this->assertSame('%PDF-menu', Storage::disk('public')->get('menus/carta.pdf'));
        $this->assertSame('public', $page->fresh()->logo_disk);
        $this->assertSame($revision, $page->fresh()->revision);
        Storage::disk('supabase')->assertExists(['logos/demo.png', 'menus/carta.pdf']);

        $this->artisan('clicktap:migrate-media-from-supabase', ['--apply' => true])->assertSuccessful();
        $this->assertSame('logo-original', Storage::disk('public')->get('logos/demo.png'));
    }

    public function test_a_different_file_in_the_destination_is_a_conflict_and_is_not_overwritten(): void
    {
        Storage::disk('supabase')->put('logos/demo.png', 'logo-original');
        Storage::disk('public')->put('logos/demo.png', 'otro-archivo');
        $page = Pagina::factory()->create(['logo_disk' => 'supabase', 'logo_path' => 'logos/demo.png']);

        $this->artisan('clicktap:migrate-media-from-supabase', ['--apply' => true])
            ->expectsOutputToContain('Conflicto')
            ->assertFailed();

        $this->assertSame('otro-archivo', Storage::disk('public')->get('logos/demo.png'));
        $this->assertSame('supabase', $page->fresh()->logo_disk);
    }

    public function test_a_logo_missing_in_supabase_is_recovered_from_the_local_cache(): void
    {
        $page = Pagina::factory()->create(['logo_disk' => 'supabase', 'logo_path' => 'logos/cache.png']);
        Storage::disk('local')->put('logo-cache/'.hash('sha256', 'logos/cache.png').'.png', 'logo-en-cache');

        $this->artisan('clicktap:migrate-media-from-supabase', ['--apply' => true])->assertSuccessful();

        $this->assertSame('logo-en-cache', Storage::disk('public')->get('logos/cache.png'));
        $this->assertSame('public', $page->fresh()->logo_disk);
    }

    public function test_a_logo_without_any_copy_is_reported_and_its_page_is_left_untouched(): void
    {
        $page = Pagina::factory()->create(['logo_disk' => 'supabase', 'logo_path' => 'logos/perdido.png']);

        $this->artisan('clicktap:migrate-media-from-supabase', ['--apply' => true])
            ->expectsOutputToContain('Sin origen')
            ->assertSuccessful();

        $this->assertSame('supabase', $page->fresh()->logo_disk);
        Storage::disk('public')->assertMissing('logos/perdido.png');
    }

    public function test_it_refuses_while_the_local_catalog_copy_is_active(): void
    {
        Storage::disk('supabase')->put('logos/demo.png', 'logo-original');
        config(['clicktap.local_catalog' => true]);

        $this->artisan('clicktap:migrate-media-from-supabase', ['--apply' => true])
            ->expectsOutputToContain('base propia')
            ->assertFailed();

        Storage::disk('public')->assertMissing('logos/demo.png');
    }

    public function test_it_refuses_when_the_destination_disk_is_still_supabase(): void
    {
        config(['clicktap.media_disk' => 'supabase']);

        $this->artisan('clicktap:migrate-media-from-supabase', ['--apply' => true])
            ->expectsOutputToContain('CLICKTAP_MEDIA_DISK')
            ->assertFailed();
    }
}
