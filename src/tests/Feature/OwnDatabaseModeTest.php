<?php

namespace Tests\Feature;

use App\Livewire\ConnectionStatus;
use App\Livewire\PublicationActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Schema;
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
}
