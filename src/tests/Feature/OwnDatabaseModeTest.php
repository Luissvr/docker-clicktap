<?php

namespace Tests\Feature;

use App\Filament\Resources\PaginaResource\Pages\EditPagina;
use App\Livewire\ConnectionStatus;
use App\Livewire\PublicationActivity;
use App\Models\Pagina;
use App\Models\User;
use App\Support\LogoCache;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OwnDatabaseModeTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_header_reports_the_server_database_instead_of_supabase_sync(): void
    {
        $this->actingAs(User::factory()->create(['activo' => true]));

        Livewire::test(ConnectionStatus::class)
            ->assertSee('Base de datos conectada')
            ->assertSee('Los cambios se guardan directo en el servidor.')
            ->assertDontSee('Supabase sincronizado')
            ->assertDontSee('Sincronizar');
    }

    public function test_the_header_flags_a_database_that_does_not_answer(): void
    {
        $this->actingAs(User::factory()->create(['activo' => true]));
        Schema::rename('paginas', 'paginas_fuera_de_linea');

        Livewire::test(ConnectionStatus::class)
            ->assertSee('Base de datos sin respuesta')
            ->assertSee('Requiere revisión');
    }

    public function test_the_activity_panel_shows_the_server_database_node(): void
    {
        $this->actingAs(User::factory()->create(['activo' => true]));

        Livewire::test(PublicationActivity::class)
            ->assertSee('Base de datos')
            ->assertSee('Guardado directo')
            ->assertDontSee('supabase-icon.svg', false)
            ->assertDontSee('Sin sincronización confirmada');
    }

    public function test_a_page_left_on_supabase_gets_its_new_logo_on_the_server_disk(): void
    {
        Storage::fake('public');
        Storage::fake('supabase');
        Storage::fake('local');
        $page = Pagina::factory()->create(['logo_disk' => 'supabase', 'logo_path' => 'logos/perdido.png']);
        $this->assertNull(app(LogoCache::class)->path($page));
        $this->actingAs(User::factory()->create(['activo' => true]));

        Livewire::test(EditPagina::class, ['record' => $page->getRouteKey()])
            ->assertFormSet(['logo_path' => []])
            ->fillForm(['logo_path' => UploadedFile::fake()->image('nuevo.png')])
            ->call('save', false)
            ->assertHasNoFormErrors();

        $page->refresh();
        $this->assertNotSame('logos/perdido.png', $page->logo_path);
        $this->assertSame('public', $page->logo_disk);
        Storage::disk('public')->assertExists($page->logo_path);
        $this->assertSame([], Storage::disk('supabase')->allFiles());
    }

    public function test_editing_other_fields_keeps_the_logo_on_its_current_disk(): void
    {
        $page = Pagina::factory()->create(['logo_disk' => 'supabase', 'logo_path' => 'logos/original.png']);

        $page->update(['nombre_publico' => 'Nombre nuevo']);

        $this->assertSame('supabase', $page->fresh()->logo_disk);
    }
}
