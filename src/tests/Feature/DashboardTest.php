<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\StockTarjetas;
use App\Models\User;
use App\Support\BusinessLedger;
use App\Support\FieldSaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['activo' => true, 'name' => 'Ana Pérez']));
        app(BusinessLedger::class)->initializeCatalog();
        app(FieldSaleService::class)->catalog();
    }

    public function test_it_greets_and_says_everything_is_up_to_date_without_pending_work(): void
    {
        Livewire::test(Dashboard::class)
            ->assertSee('Hola, Ana')
            ->assertSee('Todo al día.')
            ->assertSee('Por acabarse')
            ->assertSee('Por vender');
    }

    public function test_it_lists_pending_orders_and_purchases_with_the_month_figures(): void
    {
        $ledger = app(BusinessLedger::class);
        $card = DB::table('inventario_productos')->where('sku', 'TAR-GOOGLE')->value('id');
        $ledger->receive($card, 6, 30000, 10000, 'Imprenta Sur', null, now()->toDateString(), 'compra-1');
        $ledger->reserveOrder($card, 2, 10000, 'Marcela Rojas', 'whatsapp', null, null, 'pedido-1');

        Livewire::test(Dashboard::class)
            ->assertSee('1 pedido por entregar')
            ->assertSee('1 compra por pagar')
            ->assertSee('−$10.000')
            ->assertDontSee('Todo al día.');
    }

    public function test_register_sale_creates_a_draft_and_opens_it_in_inventory(): void
    {
        $component = Livewire::test(Dashboard::class)->call('registerSale');

        $id = DB::table('ventas')->where('estado', 'borrador')->value('id');
        $this->assertNotNull($id);
        $component->assertRedirect(StockTarjetas::getUrl(['venta' => $id]));
    }
}
