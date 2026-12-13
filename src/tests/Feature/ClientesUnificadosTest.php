<?php

namespace Tests\Feature;

use App\Filament\Resources\ClienteResource\Pages\ListClientes;
use App\Filament\Resources\PaginaResource;
use App\Models\Cliente;
use App\Models\LocalNegocio;
use App\Models\Pagina;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ClientesUnificadosTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['activo' => true]));
    }

    public function test_clients_show_their_locals_with_page_state_and_missing_contact(): void
    {
        $client = Cliente::factory()->create(['nombre' => 'Café Sur', 'nombre_contacto' => 'María Soto', 'telefono_contacto' => null]);
        $local = LocalNegocio::factory()->create(['cliente_id' => $client->id, 'nombre_interno' => 'Café Sur Centro']);
        Pagina::factory()->create(['local_id' => $local->id, 'estado_comercial' => 'vendida']);
        LocalNegocio::factory()->create(['cliente_id' => null, 'nombre_interno' => 'Local huérfano']);

        $this->get('/admin/clientes')
            ->assertOk()
            ->assertSee('Crear cliente')
            ->assertSee('Café Sur')
            ->assertSee('Falta teléfono')
            ->assertSee('Café Sur Centro')
            ->assertSee('Vendida')
            ->assertSee('1 local sin cliente')
            ->assertDontSee('Locales de negocio');
    }

    public function test_filters_and_search_cover_contact_and_locals(): void
    {
        $complete = Cliente::factory()->create(['nombre' => 'Completo', 'nombre_contacto' => 'Ana', 'telefono_contacto' => '+56 9 1234 5678']);
        $missing = Cliente::factory()->create(['nombre' => 'Incompleto', 'nombre_contacto' => '', 'telefono_contacto' => null]);
        $lonely = Cliente::factory()->create(['nombre' => 'Sin locales', 'nombre_contacto' => 'Luis', 'telefono_contacto' => '123']);
        $local = LocalNegocio::factory()->create(['cliente_id' => $complete->id, 'direccion_operativa' => 'Arauco 512, Chillán']);
        Pagina::factory()->create(['local_id' => $local->id, 'estado_comercial' => 'por_vender']);
        LocalNegocio::factory()->create(['cliente_id' => $missing->id]);
        $orphan = LocalNegocio::factory()->create(['cliente_id' => null, 'nombre_interno' => 'Kiosco sin dueño']);

        $ids = fn ($component): array => $component->viewData('clients')->getCollection()->modelKeys();
        $component = Livewire::test(ListClientes::class)->assertViewHas('counts', fn (array $counts): bool => $counts['all'] === 3 && $counts['incomplete'] === 1 && $counts['no_locals'] === 1 && $counts['for_sale'] === 1 && $counts['orphans'] === 1);

        $this->assertSame([$missing->id], $ids($component->call('toggleFilter', 'incomplete')));
        $this->assertSame([$lonely->id], $ids($component->call('toggleFilter', 'no_locals')));
        $this->assertSame([$complete->id], $ids($component->call('toggleFilter', 'for_sale')));
        $this->assertSame([$complete->id], $ids($component->call('toggleFilter', 'all')->set('search', '1234 5678')));
        $this->assertSame([$complete->id], $ids($component->set('search', 'arauco')));
        $component->set('search', '')->call('toggleFilter', 'orphans')
            ->assertViewHas('orphans', fn ($orphans): bool => $orphans->getCollection()->modelKeys() === [$orphan->id])
            ->assertSee('Kiosco sin dueño');
    }

    public function test_a_client_is_created_and_its_contact_edited_inside_the_modal(): void
    {
        $component = Livewire::test(ListClientes::class)
            ->call('newClient')
            ->assertSee('Nuevo cliente')
            ->call('saveContact')
            ->assertHasErrors('contact.nombre')
            ->set('contact.nombre', 'Panadería Los Robles')
            ->call('saveContact')
            ->assertHasNoErrors()
            ->assertSet('editing', '');

        $client = Cliente::query()->where('nombre', 'Panadería Los Robles')->firstOrFail();
        $component->assertSet('openClientId', $client->id)
            ->assertSee('Añadir contacto y teléfono')
            ->call('editContact')
            ->set('contact.nombre_contacto', 'Rosa Díaz')
            ->set('contact.telefono_contacto', '+56 9 5555 0000')
            ->set('contact.correo_contacto', 'no-es-correo')
            ->call('saveContact')
            ->assertHasErrors('contact.correo_contacto')
            ->set('contact.correo_contacto', '')
            ->call('saveContact')
            ->assertHasNoErrors()
            ->assertSee('Editar contacto');

        $this->assertSame('+56 9 5555 0000', $client->fresh()->telefono_contacto);
        $this->assertNull($client->fresh()->correo_contacto);
    }

    public function test_locals_are_added_and_edited_from_the_client_detail(): void
    {
        $client = Cliente::factory()->create();
        $other = LocalNegocio::factory()->create();

        $component = Livewire::test(ListClientes::class)
            ->call('openClient', $client->id)
            ->assertSee('Este cliente todavía no tiene locales.')
            ->call('addLocal')
            ->set('localForm.nombre_interno', 'Café Sur Mall')
            ->set('localForm.direccion_operativa', 'Av. Collín 2550')
            ->call('saveLocal')
            ->assertHasNoErrors()
            ->assertSee('Café Sur Mall')
            ->assertSee('Crear página');

        $local = LocalNegocio::query()->where('nombre_interno', 'Café Sur Mall')->firstOrFail();
        $this->assertSame($client->id, $local->cliente_id);

        $component->call('editLocal', $local->id)
            ->set('localForm.direccion_operativa', 'Av. Collín 2550, local 14')
            ->call('saveLocal')
            ->assertHasNoErrors();
        $this->assertSame('Av. Collín 2550, local 14', $local->fresh()->direccion_operativa);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $component->call('editLocal', $other->id);
    }

    public function test_a_stale_edit_does_not_overwrite_another_partner(): void
    {
        $client = Cliente::factory()->create(['nombre' => 'Original']);
        $local = LocalNegocio::factory()->create(['cliente_id' => $client->id, 'nombre_interno' => 'Local original']);

        $component = Livewire::test(ListClientes::class)->call('openClient', $client->id)->call('editContact');
        $client->update(['nombre' => 'Cambio de otro socio']);
        $component->set('contact.nombre', 'Mi cambio')->call('saveContact')->assertHasErrors('contact.nombre');
        $this->assertSame('Cambio de otro socio', $client->fresh()->nombre);

        $component->call('cancelEdit')->call('editLocal', $local->id);
        $local->update(['nombre_interno' => 'Local de otro socio']);
        $component->set('localForm.nombre_interno', 'Mi local')->call('saveLocal')->assertHasErrors('localForm.nombre_interno');
        $this->assertSame('Local de otro socio', $local->fresh()->nombre_interno);
    }

    public function test_an_orphan_local_is_assigned_and_a_client_can_be_created_from_its_selector(): void
    {
        $client = Cliente::factory()->create(['nombre' => 'Destino']);
        $orphan = LocalNegocio::factory()->create(['cliente_id' => null]);

        $component = Livewire::test(ListClientes::class)
            ->call('toggleFilter', 'orphans')
            ->assertSee('Asignar a cliente')
            ->set('assignments.'.$orphan->id, $client->id);
        $this->assertSame($client->id, $orphan->fresh()->cliente_id);

        $newId = $component->instance()->createClientFromSelector('Cliente desde el selector');
        $this->assertDatabaseHas('clientes', ['id' => $newId, 'nombre' => 'Cliente desde el selector']);
    }

    public function test_confirmed_purchases_appear_on_the_card_and_in_the_detail(): void
    {
        $client = Cliente::factory()->create();
        $local = LocalNegocio::factory()->create(['cliente_id' => $client->id]);
        $page = Pagina::factory()->create(['local_id' => $local->id, 'estado_comercial' => 'vendida']);
        $product = (string) Str::uuid();
        DB::table('inventario_productos')->insert(['id' => $product, 'sku' => 'TAR-GOOGLE', 'nombre' => 'Tarjeta Google NFC', 'tipo' => 'terminado', 'vendible' => true, 'created_at' => now(), 'updated_at' => now()]);
        $sale = (string) Str::uuid();
        DB::table('ventas')->insert(['id' => $sale, 'pagina_id' => $page->id, 'estado' => 'confirmada', 'cliente_nombre' => 'Ana', 'cantidad_tarjetas' => 2, 'precio_recibido_clp' => 20000, 'confirmada_en' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('venta_items')->insert(['id' => (string) Str::uuid(), 'venta_id' => $sale, 'producto_id' => $product, 'cantidad' => 2, 'precio_unitario_clp' => 10000, 'created_at' => now(), 'updated_at' => now()]);

        Livewire::test(ListClientes::class)
            ->assertSee('$20.000 comprado')
            ->call('openClient', $client->id)
            ->assertSee('2 × Tarjeta Google NFC')
            ->assertSee('Total comprado');
    }

    public function test_a_page_can_be_created_for_an_existing_local_without_one(): void
    {
        $free = LocalNegocio::factory()->create(['nombre_interno' => 'Local libre']);
        $taken = LocalNegocio::factory()->create();
        Pagina::factory()->create(['local_id' => $taken->id]);

        $this->get(PaginaResource::getUrl('create', ['local_id' => $free->id]))->assertOk()->assertSee('Local libre');
        $this->get(PaginaResource::getUrl('create', ['local_id' => $taken->id]))->assertStatus(409);
    }
}
