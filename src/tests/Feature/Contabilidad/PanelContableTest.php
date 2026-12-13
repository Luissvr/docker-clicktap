<?php

namespace Tests\Feature\Contabilidad;

use App\Filament\Clusters\Contabilidad\Pages\ResumenMensual;
use App\Filament\Clusters\Contabilidad\Resources\DocumentoResource\Pages\CreateDocumento;
use App\Filament\Clusters\Contabilidad\Resources\DocumentoResource\Pages\ListDocumentos;
use App\Filament\Clusters\Contabilidad\Resources\PagoResource\Pages\CreatePago;
use App\Filament\Clusters\Contabilidad\Resources\PagoResource\Pages\ListPagos;
use App\Filament\Clusters\Contabilidad\Resources\TerceroResource\Pages\CreateTercero;
use App\Models\Contabilidad\Cuenta;
use App\Models\Contabilidad\Declaracion;
use App\Models\Contabilidad\Documento;
use App\Models\Contabilidad\Pago;
use App\Models\Contabilidad\Tercero;
use App\Models\Pagina;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatosInicialesClickTapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PanelContableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'America/Santiago'));
        $this->actingAs(User::factory()->create());
    }

    private function cuentaId(string $codigo): string
    {
        return Cuenta::query()->where('codigo', $codigo)->value('id');
    }

    public function test_the_initial_data_seeder_loads_the_real_movements_once(): void
    {
        $this->seed(DatosInicialesClickTapSeeder::class);
        $this->seed(DatosInicialesClickTapSeeder::class);

        $this->assertSame(2, Documento::query()->count());
        $this->assertSame(1, Pago::query()->whereNull('documento_id')->count());
        $this->assertSame(1, DB::table('contabilidad_asientos')->where('origen', 'manual')->count());
    }

    public function test_every_accounting_screen_loads_with_real_numbers(): void
    {
        $this->seed(DatosInicialesClickTapSeeder::class);

        $this->get('/admin/contabilidad/resumen?periodo=2026-11')->assertOk()
            ->assertSee('IVA de noviembre 2026')
            ->assertSee('$23.750')
            ->assertSee('538')
            ->assertSee('Cobro sin factura: BEC')
            ->assertSee('$180.000')
            ->assertSee('F29 de noviembre 2026 sin declarar')
            ->assertSee('Referencial.');
        $this->get('/admin/contabilidad/resumen?periodo=2026-12')->assertOk()->assertSee('Remanente para el mes siguiente')->assertSee('$256');
        $this->get('/admin/contabilidad/libro-diario?periodo=2026-11')->assertOk()->assertSee('Cuadra')->assertSee('Factura 3 emitida');
        $this->get('/admin/contabilidad/libro-mayor?periodo=2026-12')->assertOk()->assertSee('Saldo deudor $327.149');
        $this->get('/admin/contabilidad/balance?periodo=2026-12')->assertOk()->assertSee('Cuadra');
        $this->get('/admin/contabilidad/documentos')->assertOk()->assertSee('Factura 127187');
        $this->get('/admin/contabilidad/cobros-y-pagos')->assertOk()->assertSee('Anticipo por facturar');
        $this->get('/admin/contabilidad/terceros')->assertOk()->assertSee('Macro Gráfica');
        $this->get('/admin/contabilidad/plan-de-cuentas')->assertOk()->assertSee('IVA Débito Fiscal');
        $this->get('/admin/contabilidad/documentos/registrar')->assertOk();
        $this->get('/admin/contabilidad/cobros-y-pagos/registrar')->assertOk();
    }

    public function test_the_f29_desk_opens_on_the_oldest_undeclared_period_and_can_be_marked_declared(): void
    {
        $this->seed(DatosInicialesClickTapSeeder::class);

        Livewire::test(ResumenMensual::class)
            ->assertSet('periodo', '2026-11')
            ->callAction('marcarDeclarado', ['estado' => 'pagado', 'folio' => '123456', 'fecha_declaracion' => '2026-12-15', 'monto_declarado' => 23750])
            ->assertHasNoActionErrors();

        $this->assertSame('pagado', Declaracion::query()->where('periodo', '2026-11')->value('estado'));
        $this->get('/admin/contabilidad/resumen?periodo=2026-11')->assertSee('Declarado y pagado')->assertDontSee('F29 de noviembre 2026 sin declarar');
    }

    public function test_the_sales_book_exports_to_csv(): void
    {
        $this->seed(DatosInicialesClickTapSeeder::class);

        $component = Livewire::test(ResumenMensual::class)->set('periodo', '2026-11')->callAction('exportarVentas');

        $component->assertFileDownloaded('libro-ventas-2026-11.csv');
    }

    public function test_registering_an_invoice_from_the_form_computes_vat_and_posts_the_entry(): void
    {
        $proveedor = Tercero::factory()->create();

        Livewire::test(CreateDocumento::class)
            ->fillForm([
                'direccion' => 'recibido',
                'tipo' => 'factura',
                'folio' => '555',
                'fecha_emision' => '2026-12-10',
                'tercero_id' => $proveedor->id,
                'cuenta_resultado_id' => $this->cuentaId('5.1.03'),
                'neto' => 10000,
                'pagado_al_contado' => true,
                'pago_cuenta_id' => $this->cuentaId('1.1.02'),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $documento = Documento::query()->where('folio', '555')->firstOrFail();
        $this->assertSame(1900, $documento->iva);
        $this->assertSame('pagado', $documento->estado_pago);
        $this->assertNotNull($documento->asiento_id);
    }

    public function test_ledger_rejections_appear_on_the_form_field(): void
    {
        $cliente = Tercero::factory()->create();
        $datos = [
            'direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '7', 'fecha_emision' => '2026-12-10',
            'tercero_id' => $cliente->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.03'), 'neto' => 5000,
        ];
        Livewire::test(CreateDocumento::class)->fillForm($datos)->call('create')->assertHasNoFormErrors();

        Livewire::test(CreateDocumento::class)->fillForm($datos)->call('create')->assertHasFormErrors(['folio']);
        $this->assertSame(1, Documento::query()->count());
    }

    public function test_a_sale_can_be_turned_into_a_receipt(): void
    {
        $ventaId = (string) Str::uuid();
        DB::table('ventas')->insert([
            'id' => $ventaId, 'pagina_id' => Pagina::factory()->create()->id, 'estado' => 'confirmada',
            'cliente_nombre' => 'Café Demo', 'cantidad_tarjetas' => 1, 'precio_recibido_clp' => 15000,
            'confirmada_en' => '2026-12-05 12:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Livewire::withQueryParams(['venta' => $ventaId])->test(CreateDocumento::class)
            ->assertFormSet(['tipo' => 'boleta', 'total' => 15000, 'venta_id' => $ventaId, 'fecha_emision' => '2026-12-05'])
            ->fillForm(['folio' => '101'])
            ->call('create')
            ->assertHasNoFormErrors();

        $boleta = Documento::query()->where('venta_id', $ventaId)->firstOrFail();
        $this->assertSame(12605, $boleta->neto);
        $this->assertSame(2395, $boleta->iva);
    }

    public function test_an_advance_is_registered_linked_and_a_document_voided_from_the_tables(): void
    {
        $cliente = Tercero::factory()->create();

        Livewire::test(CreatePago::class)
            ->fillForm(['direccion' => 'cobro', 'fecha' => '2026-12-01', 'monto' => 11900, 'tercero_id' => $cliente->id, 'cuenta_id' => $this->cuentaId('1.1.02'), 'medio' => 'transferencia'])
            ->call('create')
            ->assertHasNoFormErrors();
        $anticipo = Pago::query()->firstOrFail();
        $this->assertTrue($anticipo->esAnticipo());

        Livewire::test(CreateDocumento::class)
            ->fillForm(['direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '8', 'fecha_emision' => '2026-12-11', 'tercero_id' => $cliente->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.01'), 'neto' => 10000])
            ->call('create')
            ->assertHasNoFormErrors();
        $factura = Documento::query()->where('folio', '8')->firstOrFail();

        Livewire::test(ListPagos::class)
            ->callTableAction('asociar', $anticipo, ['documento_id' => $factura->id])
            ->assertHasNoTableActionErrors();
        $this->assertSame('pagado', $factura->refresh()->estado_pago);

        Livewire::test(ListDocumentos::class)
            ->callTableAction('anular', $factura, ['motivo' => 'Folio equivocado'])
            ->assertHasNoTableActionErrors();
        $this->assertTrue($factura->refresh()->anulado());
        $this->assertTrue($anticipo->refresh()->esAnticipo());
    }

    public function test_third_parties_need_a_valid_unique_rut(): void
    {
        Livewire::test(CreateTercero::class)
            ->fillForm(['rut' => '78.558.369-7', 'razon_social' => 'Mal RUT', 'tipo' => 'cliente'])
            ->call('create')
            ->assertHasFormErrors(['rut']);

        Livewire::test(CreateTercero::class)
            ->fillForm(['rut' => '78.558.369-8', 'razon_social' => 'ClickTap SpA', 'tipo' => 'ambos'])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame('78558369-8', Tercero::query()->value('rut'));

        Livewire::test(CreateTercero::class)
            ->fillForm(['rut' => '785583698', 'razon_social' => 'Duplicado', 'tipo' => 'cliente'])
            ->call('create')
            ->assertHasFormErrors(['rut']);
    }
}
