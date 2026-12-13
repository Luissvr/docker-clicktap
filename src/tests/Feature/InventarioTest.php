<?php

namespace Tests\Feature;

use App\Filament\Pages\StockTarjetas;
use App\Models\User;
use App\Support\BusinessLedger;
use App\Support\FieldSaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class InventarioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['activo' => true]));
        app(BusinessLedger::class)->initializeCatalog();
        app(FieldSaleService::class)->catalog();
    }

    public function test_shelf_pending_list_and_single_feed_show_stock_sales_orders_and_purchases(): void
    {
        $ledger = app(BusinessLedger::class);
        $card = $this->product('TAR-GOOGLE');
        $ledger->receive($card, 6, 30000, 10000, 'Imprenta Sur', null, '2026-12-01', 'compra-1');
        $ledger->reserveOrder($card, 2, 10000, 'Marcela Rojas', 'whatsapp', null, null, 'pedido-1');
        $sale = $this->draftSale(['TAR-GOOGLE' => 'una'], 'Café Origen');
        app(FieldSaleService::class)->confirm($sale, $this->lines(['TAR-GOOGLE' => 'una']), 'Café Origen', null);

        Livewire::test(StockTarjetas::class)
            ->assertSee('Tarjeta Google NFC')
            ->assertSee('Se está acabando')
            ->assertSee('Pedido por entregar, whatsapp')
            ->assertSee('Marcela Rojas')
            ->assertSee('Faltan $20.000')
            ->call('setFilter', 'todo')
            ->assertSee('Café Origen')
            ->assertSee('Imprenta Sur')
            ->call('setFilter', 'pedidos')
            ->assertSee('Marcela Rojas')
            ->assertDontSee('ct-feed-tag is-info', false)
            ->call('setFilter', 'ventas')
            ->assertSee('Café Origen')
            ->assertDontSee('2 × Tarjeta Google NFC, whatsapp')
            ->call('setFilter', 'todo')
            ->set('buscar', 'imprenta')
            ->assertSee('ct-feed-tag is-info', false)
            ->assertDontSee('ct-feed-tag is-ok', false);
    }

    public function test_a_field_sale_is_created_saved_and_confirmed_in_the_inventory_modal(): void
    {
        $ledger = app(BusinessLedger::class);
        $ledger->receive($this->product('TAR-GOOGLE-QR'), 3, 9000, 9000, null, null, '2026-12-01', 'stock-qr');

        $component = Livewire::test(StockTarjetas::class)->call('createSale');
        $saleId = $component->get('openSaleId');
        $this->assertNotSame('', $saleId);
        $this->assertDatabaseHas('ventas', ['id' => $saleId, 'estado' => 'borrador']);

        $component->assertSee('Confirmar venta')
            ->set('saleLines.TAR-GOOGLE-QR.modo', 'dos')
            ->set('saleClient', 'Barbería Los Robles')
            ->call('saveSale')
            ->assertHasNoErrors();
        $this->assertDatabaseHas('ventas', ['id' => $saleId, 'cliente_nombre' => 'Barbería Los Robles', 'cantidad_tarjetas' => 2]);

        Livewire::test(StockTarjetas::class)->assertSee('Barbería Los Robles')->assertSee('Continuar')
            ->call('openSale', $saleId)
            ->assertSet('saleClient', 'Barbería Los Robles')
            ->assertSet('saleLines.TAR-GOOGLE-QR.modo', 'dos')
            ->call('confirmSale')
            ->assertHasNoErrors()
            ->assertSee('Venta confirmada')
            ->assertSee('$20.000');

        $this->assertDatabaseHas('ventas', ['id' => $saleId, 'estado' => 'confirmada', 'precio_recibido_clp' => 20000]);
        $this->assertSame(1, (int) DB::table('inventario_productos')->where('sku', 'TAR-GOOGLE-QR')->value('existencia'));

        $emptyDraft = Livewire::test(StockTarjetas::class)->call('createSale');
        $emptyId = $emptyDraft->get('openSaleId');
        $emptyDraft->call('confirmSale')->assertHasErrors();
        $emptyDraft->call('deleteDraft')->assertSet('openSaleId', '');
        $this->assertDatabaseMissing('ventas', ['id' => $emptyId]);
    }

    public function test_the_order_modal_takes_payments_refunds_cancels_and_delivers(): void
    {
        $ledger = app(BusinessLedger::class);
        $card = $this->product('TAR-GOOGLE');
        $ledger->receive($card, 5, 15000, 15000, null, null, '2026-12-01', 'stock');
        $first = $ledger->reserveOrder($card, 2, 10000, 'Marcela Rojas', 'whatsapp', 'WA-7', null, 'pedido-a');
        $second = $ledger->reserveOrder($card, 1, 10000, 'Pedro Soto', 'mercadolibre', null, null, 'pedido-b');

        $component = Livewire::test(StockTarjetas::class)->call('openOrder', $first)
            ->assertSee('Marcela Rojas')->assertSee('WA-7')->assertSee('Registrar abono')
            ->set('abonoMonto', '30000')->call('registrarAbono', $first)->assertHasErrors('monto_clp')
            ->set('abonoMonto', '5000')->call('registrarAbono', $first)->assertHasNoErrors()
            ->assertSee('Devolver $5.000');
        $this->assertSame(5000, (int) DB::table('caja_movimientos')->where('pedido_id', $first)->sum('monto_clp'));

        $component->call('refund', $first);
        $this->assertSame(0, (int) DB::table('caja_movimientos')->where('pedido_id', $first)->sum('monto_clp'));
        $component->call('cancel', $first);
        $this->assertDatabaseHas('inventario_pedidos', ['id' => $first, 'estado' => 'cancelado']);

        Livewire::test(StockTarjetas::class)->call('deliver', $second);
        $this->assertDatabaseHas('inventario_pedidos', ['id' => $second, 'estado' => 'entregado']);
        $this->assertDatabaseHas('inventario_productos', ['id' => $card, 'existencia' => 4, 'reservado_pedidos' => 0]);
    }

    public function test_fabricating_sets_aside_missing_chips_in_the_same_step(): void
    {
        $ledger = app(BusinessLedger::class);
        $ledger->receive($this->product('ACR-BASE'), 3, 3000, 3000, null, null, '2026-12-01', 'bases');
        $ledger->receive($this->product('NFC-CHIP'), 3, 1500, 1500, null, null, '2026-12-01', 'chips');
        $ledger->reserveProduction(1, 'apartado-inicial');

        Livewire::test(StockTarjetas::class)
            ->call('show', 'productos')
            ->assertSee('Puedes fabricar 3')
            ->callAction('producir', data: ['cantidad' => 4, 'fecha' => '2026-12-02', 'impresion_pagada' => false, 'clave_operacion' => 'too-many'])
            ->assertHasActionErrors()
            ->callAction('producir', data: ['cantidad' => 2, 'impresion_clp' => 1000, 'impresion_pagada' => true, 'fecha' => '2026-12-02', 'clave_operacion' => 'lote-1'])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('inventario_productos', ['sku' => 'ACR-PERSONALIZADO', 'existencia' => 2]);
        $this->assertDatabaseHas('inventario_productos', ['sku' => 'ACR-BASE', 'existencia' => 1]);
        $this->assertDatabaseHas('inventario_productos', ['sku' => 'NFC-CHIP', 'existencia' => 1, 'reservado_produccion' => 0]);
        $this->assertDatabaseHas('caja_movimientos', ['tipo' => 'pago_produccion', 'monto_clp' => -1000]);
    }

    public function test_price_and_low_stock_alert_are_edited_from_the_product_detail(): void
    {
        $chip = $this->product('NFC-CHIP');
        app(BusinessLedger::class)->receive($chip, 5, 2500, 2500, null, null, '2026-12-01', 'chips');

        Livewire::test(StockTarjetas::class)
            ->call('openItem', $chip)
            ->assertSee('En bodega')->assertSee('Apartar chips')->assertSee('Alcanza para')
            ->call('editProduct', $chip)
            ->set('productSettings.minimo', '-1')->call('saveProductSettings')->assertHasErrors('productSettings.minimo')
            ->set('productSettings', ['precio' => '2500', 'minimo' => '10'])->call('saveProductSettings')->assertHasNoErrors()
            ->assertSet('editingProduct', '')
            ->assertSee('$2.500')->assertSee('Al quedar 10');

        $this->assertDatabaseHas('inventario_productos', ['id' => $chip, 'precio_clp' => 2500, 'minimo' => 10]);
        Livewire::test(StockTarjetas::class)->assertSee('bajo el mínimo de 10')
            ->call('show', 'insumos')->assertSee('Bajo el mínimo de 10');
    }

    public function test_movements_page_by_10_and_search_reaches_older_rows_before_paging(): void
    {
        $ledger = app(BusinessLedger::class);
        $chip = $this->product('NFC-CHIP');
        $ledger->receive($chip, 40, 4000, 4000, null, null, '2026-12-01', 'chips');
        $ledger->adjust($chip, -1, 'Chip quemado en la prensa', 'ajuste-viejo');
        $this->travel(1)->minutes();
        foreach (range(1, 11) as $i) {
            $this->travel(1)->seconds();
            $ledger->adjust($chip, -1, 'Conteo semanal '.$i, 'ajuste-'.$i);
        }

        Livewire::test(StockTarjetas::class)->call('setFilter', 'ajustes')
            ->assertSee('<span>Conteo semanal 10</span>', false)->assertDontSee('<span>Chip quemado en la prensa</span>', false)->assertSee('Siguiente')
            ->set('stockPage', 2)->assertSee('<span>Chip quemado en la prensa</span>', false)
            ->set('buscar', 'prensa')->assertSet('stockPage', 1)->assertSee('<span>Chip quemado en la prensa</span>', false)->assertDontSee('<span>Conteo semanal', false);
    }

    public function test_each_product_projects_days_left_reorder_and_profit_only_with_enough_data(): void
    {
        $ledger = app(BusinessLedger::class);
        $card = $this->product('TAR-GOOGLE');
        $ledger->receive($card, 10, 30000, 30000, 'Imprenta Sur', null, '2026-12-01', 'compra');
        $ledger->fulfillOrder($ledger->reserveOrder($card, 2, 10000, 'Marcela Rojas', 'whatsapp', null, null, 'uno'), 'uno:entrega');

        $few = Livewire::test(StockTarjetas::class)->call('openItem', $card)->assertSee('Pocos datos')->assertSee('$7.000');
        $this->assertNull($few->viewData('item')->dias);

        $ledger->fulfillOrder($ledger->reserveOrder($card, 6, 10000, 'Pedro Soto', 'whatsapp', null, null, 'dos'), 'dos:entrega');

        $component = Livewire::test(StockTarjetas::class)->call('openItem', $card)
            ->assertSee('7 días')->assertSee('Pide 6 para cubrir un mes')->assertSee('$56.000 en 30 días')
            ->call('showTab', 'ventas')->assertSee('Pedro Soto')
            ->call('showTab', 'compras')->assertSee('Imprenta Sur')
            ->call('showTab', 'movimientos')->assertSee('Vendida');

        $component->call('show', 'productos')->set('q', 'QR')->assertSee('Tarjeta Google NFC + QR')->assertDontSee('Acrílico personalizado');
    }

    public function test_old_sales_and_stock_addresses_lead_to_the_inventory(): void
    {
        $this->get('/admin/ventas?venta=abc')->assertRedirect(StockTarjetas::getUrl(['venta' => 'abc']));
        $this->get('/admin/ventas')->assertRedirect(StockTarjetas::getUrl());
        $this->get('/admin/stock-tarjetas')->assertRedirect(StockTarjetas::getUrl());
    }

    private function product(string $sku): string
    {
        return (string) DB::table('inventario_productos')->where('sku', $sku)->value('id');
    }

    /**
     * @param  array<string, string>  $modes
     */
    private function draftSale(array $modes, string $customer): string
    {
        $id = (string) Str::uuid();
        DB::table('ventas')->insert(['id' => $id, 'estado' => 'borrador', 'created_at' => now(), 'updated_at' => now()]);
        app(FieldSaleService::class)->saveDraft($id, $this->lines($modes), $customer, null);

        return $id;
    }

    /**
     * @param  array<string, string>  $modes
     * @return array<string, array{modo: string, cantidad: int, total: int}>
     */
    private function lines(array $modes): array
    {
        $lines = app(FieldSaleService::class)->emptyLines();
        foreach ($modes as $sku => $mode) {
            $lines[$sku]['modo'] = $mode;
        }

        return $lines;
    }
}
