<?php

namespace Tests\Feature;

use App\Filament\Pages\PublicacionesSitio;
use App\Models\Pagina;
use App\Models\User;
use App\Support\BusinessLedger;
use App\Support\FieldSaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PageSaleFromDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['activo' => true]));
    }

    public function test_catalog_offers_nfc_nfc_qr_and_acrylic_and_renames_the_legacy_card(): void
    {
        app(BusinessLedger::class)->connection()->table('inventario_productos')->insert([
            'id' => (string) Str::uuid(), 'sku' => 'TAR-GOOGLE', 'nombre' => 'Tarjeta Google',
            'tipo' => 'terminado', 'vendible' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $catalog = app(FieldSaleService::class)->catalog();

        $this->assertSame(['TAR-GOOGLE', 'TAR-GOOGLE-QR', 'ACR-PERSONALIZADO'], array_keys($catalog));
        $this->assertSame([1 => 20000, 2 => 35000], $catalog['ACR-PERSONALIZADO']['combos']);
        $this->assertSame([1 => 15000, 2 => 20000], $catalog['TAR-GOOGLE-QR']['combos']);
        $this->assertDatabaseHas('inventario_productos', ['sku' => 'TAR-GOOGLE', 'nombre' => 'Tarjeta Google NFC']);
        $this->assertDatabaseHas('inventario_productos', ['sku' => 'TAR-GOOGLE-QR', 'nombre' => 'Tarjeta Google NFC + QR', 'vendible' => true]);
    }

    public function test_a_sale_with_several_products_is_confirmed_from_the_page_detail(): void
    {
        $this->stock(['TAR-GOOGLE-QR' => 2, 'ACR-PERSONALIZADO' => 2]);
        $page = Pagina::factory()->create();

        Livewire::test(PublicacionesSitio::class)
            ->call('openPage', $page->id)
            ->assertSee('Registrar venta')
            ->assertSee('Tarjeta Google NFC + QR')
            ->assertSee('Acrílico personalizado')
            ->set('saleLines.TAR-GOOGLE-QR.modo', 'dos')
            ->set('saleLines.ACR-PERSONALIZADO.modo', 'una')
            ->set('saleClient', 'Ana Pérez')
            ->call('confirmPageSale')
            ->assertHasNoErrors()
            ->assertSee('Total');

        $sale = DB::table('ventas')->where('pagina_id', $page->id)->first();
        $this->assertSame('confirmada', $sale->estado);
        $this->assertSame('mixta', $sale->forma_cobro);
        $this->assertSame(3, (int) $sale->cantidad_tarjetas);
        $this->assertSame(40000, (int) $sale->precio_recibido_clp);
        $this->assertSame('vendida', $page->fresh()->estado_comercial);
        $this->assertSame(0, (int) DB::table('inventario_productos')->where('sku', 'TAR-GOOGLE-QR')->value('existencia'));
        $this->assertSame(1, (int) DB::table('inventario_productos')->where('sku', 'ACR-PERSONALIZADO')->value('existencia'));
    }

    public function test_confirming_needs_a_product_and_a_customer_and_enough_stock(): void
    {
        $this->stock(['TAR-GOOGLE' => 1]);
        $page = Pagina::factory()->create();

        Livewire::test(PublicacionesSitio::class)
            ->call('openPage', $page->id)
            ->set('saleClient', 'Ana')
            ->call('confirmPageSale')
            ->assertHasErrors('saleLines')
            ->set('saleLines.TAR-GOOGLE.modo', 'una')
            ->set('saleClient', '')
            ->call('confirmPageSale')
            ->assertHasErrors('saleClient')
            ->set('saleClient', 'Ana')
            ->set('saleLines.TAR-GOOGLE.modo', 'dos')
            ->call('confirmPageSale')
            ->assertHasErrors('saleLines');

        $this->assertSame('por_vender', $page->fresh()->estado_comercial);
        $this->assertSame(1, (int) DB::table('inventario_productos')->where('sku', 'TAR-GOOGLE')->value('existencia'));
        $this->assertSame(0, DB::table('ventas')->where('estado', 'confirmada')->count());
    }

    public function test_a_custom_quantity_draft_is_saved_and_reopened_with_the_same_lines(): void
    {
        $page = Pagina::factory()->create();

        Livewire::test(PublicacionesSitio::class)
            ->call('openPage', $page->id)
            ->set('saleLines.TAR-GOOGLE.modo', 'otra')
            ->set('saleLines.TAR-GOOGLE.cantidad', 3)
            ->set('saleLines.TAR-GOOGLE.total', 40000)
            ->set('saleLines.ACR-PERSONALIZADO.modo', 'dos')
            ->set('saleClient', 'Café Sur')
            ->call('saveSaleDraft')
            ->assertHasNoErrors();

        $sale = DB::table('ventas')->where('pagina_id', $page->id)->first();
        $this->assertSame('borrador', $sale->estado);
        $this->assertSame(75000, (int) DB::table('venta_items')->where('venta_id', $sale->id)->sum(DB::raw('cantidad * precio_unitario_clp')));

        Livewire::test(PublicacionesSitio::class)
            ->call('openPage', $page->id)
            ->assertSet('saleClient', 'Café Sur')
            ->assertSet('saleLines.TAR-GOOGLE', ['modo' => 'otra', 'cantidad' => 3, 'total' => 40000])
            ->assertSet('saleLines.ACR-PERSONALIZADO.modo', 'dos')
            ->assertSet('saleLines.TAR-GOOGLE-QR.modo', '')
            ->assertSee('Continuar venta');
    }

    /**
     * @param  array<string, int>  $quantities
     */
    private function stock(array $quantities): void
    {
        $ledger = app(BusinessLedger::class);
        $catalog = app(FieldSaleService::class)->catalog();
        foreach ($quantities as $sku => $quantity) {
            $ledger->receive($catalog[$sku]['id'], $quantity, 4000 * $quantity, 4000 * $quantity, null, null, '2026-12-01', 'stock-'.$sku);
        }
    }
}
