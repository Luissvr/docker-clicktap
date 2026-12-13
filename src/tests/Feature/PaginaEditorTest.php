<?php

namespace Tests\Feature;

use App\Filament\Resources\PaginaResource\Pages\CreatePagina;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PaginaEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_screen_groups_fields_under_a_single_action_bar(): void
    {
        $this->actingAs(User::factory()->create(['activo' => true]));

        Livewire::test(CreatePagina::class)
            ->assertSeeInOrder(['Buscar negocio en internet', 'Secciones del editor'])
            ->assertSee('Abrir vista')
            ->assertSee('Crear página')
            ->assertSee('Crear y crear otro')
            ->assertSeeInOrder(['Página pública', 'Contacto', 'Más detalles'])
            ->assertFormFieldExists('contenido_extra.place_id')
            ->assertFormFieldExists('direccion_publica');
    }
}
