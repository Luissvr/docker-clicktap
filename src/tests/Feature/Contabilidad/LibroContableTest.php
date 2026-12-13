<?php

namespace Tests\Feature\Contabilidad;

use App\Models\Contabilidad\Asiento;
use App\Models\Contabilidad\AsientoLinea;
use App\Models\Contabilidad\Cuenta;
use App\Models\Contabilidad\Documento;
use App\Models\Contabilidad\Tercero;
use App\Support\Contabilidad\CalculadoraIva;
use App\Support\Contabilidad\LibroContable;
use App\Support\Contabilidad\ReportesContables;
use App\Support\Contabilidad\ValidadorRut;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LibroContableTest extends TestCase
{
    use RefreshDatabase;

    private function libro(): LibroContable
    {
        return app(LibroContable::class);
    }

    private function cuentaId(string $codigo): string
    {
        return Cuenta::query()->where('codigo', $codigo)->value('id');
    }

    private function bec(): Tercero
    {
        return Tercero::query()->create(['tipo' => 'cliente', 'rut' => '78.108.131-0', 'razon_social' => 'BEC']);
    }

    private function macro(): Tercero
    {
        return Tercero::query()->create(['tipo' => 'proveedor', 'rut' => '77551590-2', 'razon_social' => 'Macro Gráfica']);
    }

    /**
     * @return array<string, array{debe: int, haber: int}>
     */
    private function lineasPorCodigo(string $asientoId): array
    {
        return AsientoLinea::query()->where('asiento_id', $asientoId)->with('cuenta')->get()
            ->groupBy(fn (AsientoLinea $linea): string => $linea->cuenta->codigo)
            ->map(fn ($lineas): array => ['debe' => (int) $lineas->sum('debe'), 'haber' => (int) $lineas->sum('haber')])
            ->all();
    }

    private function saldo(string $codigo): int
    {
        $lineas = AsientoLinea::query()->where('cuenta_id', $this->cuentaId($codigo));

        return (int) $lineas->sum('debe') - (int) (clone $lineas)->sum('haber');
    }

    public function test_the_chart_of_accounts_is_seeded_by_the_migration(): void
    {
        $this->assertSame(19, Cuenta::query()->count());
        $this->assertSame('acreedora', Cuenta::query()->where('codigo', '2.1.02')->value('naturaleza'));
    }

    public function test_rut_validation_uses_modulo_11(): void
    {
        foreach (['78.558.369-8', '78108131-0', '77.551.590-2', '66.666.666-6'] as $rut) {
            $this->assertTrue(ValidadorRut::esValido($rut), $rut);
        }

        $this->assertFalse(ValidadorRut::esValido('78.558.369-7'));
        $this->assertFalse(ValidadorRut::esValido('abc'));
        $this->assertSame('78108131-0', ValidadorRut::normalizar('78.108.131-0'));
        $this->assertSame('78.108.131-0', ValidadorRut::formatear('78108131-0'));
    }

    public function test_an_issued_invoice_creates_a_balanced_three_line_entry(): void
    {
        $documento = $this->libro()->registrarDocumento([
            'direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '3', 'fecha_emision' => '2026-11-23',
            'tercero_id' => $this->bec()->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.01'), 'neto' => 125000,
        ]);

        $this->assertSame(23750, $documento->iva);
        $this->assertSame(148750, $documento->total);
        $this->assertSame('2026-11', $documento->periodo_iva);
        $this->assertSame('pendiente', $documento->estado_pago);
        $this->assertSame([
            '1.1.03' => ['debe' => 148750, 'haber' => 0],
            '4.1.01' => ['debe' => 0, 'haber' => 125000],
            '2.1.02' => ['debe' => 0, 'haber' => 23750],
        ], $this->lineasPorCodigo($documento->asiento_id));
        $this->assertSame(1, $documento->asiento->numero);
    }

    public function test_collecting_an_invoice_marks_it_paid(): void
    {
        $documento = $this->libro()->registrarDocumento([
            'direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '3', 'fecha_emision' => '2026-11-23',
            'tercero_id' => $this->bec()->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.01'), 'neto' => 125000,
        ]);

        $pago = $this->libro()->registrarPago(['direccion' => 'cobro', 'documento_id' => $documento->id, 'fecha' => '2026-11-24', 'monto' => 148750]);

        $this->assertSame('pagado', $documento->refresh()->estado_pago);
        $this->assertSame(['1.1.02' => ['debe' => 148750, 'haber' => 0], '1.1.03' => ['debe' => 0, 'haber' => 148750]], $this->lineasPorCodigo($pago->asiento_id));
        $this->assertSame(0, $this->saldo('1.1.03'));

        $this->expectException(ValidationException::class);
        $this->libro()->registrarPago(['direccion' => 'cobro', 'documento_id' => $documento->id, 'fecha' => '2026-11-25', 'monto' => 1]);
    }

    public function test_a_received_invoice_paid_on_the_spot_debits_expense_and_vat_against_the_bank(): void
    {
        $documento = $this->libro()->registrarDocumento([
            'direccion' => 'recibido', 'tipo' => 'factura', 'folio' => '127187', 'fecha_emision' => '2026-12-09',
            'tercero_id' => $this->macro()->id, 'cuenta_resultado_id' => $this->cuentaId('5.1.02'), 'neto' => 1345,
            'pagado_al_contado' => true,
        ]);

        $this->assertSame(256, $documento->iva);
        $this->assertSame(1601, $documento->total);
        $this->assertSame('pagado', $documento->estado_pago);
        $this->assertSame([
            '1.1.02' => ['debe' => 0, 'haber' => 1601],
            '5.1.02' => ['debe' => 1345, 'haber' => 0],
            '1.1.04' => ['debe' => 256, 'haber' => 0],
        ], $this->lineasPorCodigo($documento->asiento_id));
        $this->assertSame(1, $documento->pagos()->count());
    }

    public function test_a_collection_without_document_goes_to_customer_advances_and_is_listed_as_pending(): void
    {
        $bec = $this->bec();
        $pago = $this->libro()->registrarPago(['direccion' => 'cobro', 'tercero_id' => $bec->id, 'fecha' => '2026-11-27', 'monto' => 180000, 'n_operacion' => 'MP #190937871695']);

        $this->assertTrue($pago->esAnticipo());
        $this->assertSame(['1.1.02' => ['debe' => 180000, 'haber' => 0], '2.1.03' => ['debe' => 0, 'haber' => 180000]], $this->lineasPorCodigo($pago->asiento_id));
        $this->assertArrayHasKey($pago->id, $this->libro()->anticiposDisponibles($bec->id));
    }

    public function test_an_overdue_invoice_is_pending_for_its_unpaid_balance_only(): void
    {
        $bec = $this->bec();
        $documento = $this->libro()->registrarDocumento([
            'direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '9', 'fecha_emision' => '2026-01-05',
            'tercero_id' => $bec->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.02'), 'neto' => 100000,
        ]);
        $this->libro()->registrarPago(['direccion' => 'cobro', 'tercero_id' => $bec->id, 'documento_id' => $documento->id, 'fecha' => '2026-01-10', 'monto' => 19000]);

        $vencidos = collect(app(ReportesContables::class)->pendientes())->where('tipo', 'vencido');

        $this->assertSame([100000], $vencidos->pluck('monto')->all());
    }

    public function test_invoicing_against_an_advance_moves_it_to_sales_and_output_vat(): void
    {
        $bec = $this->bec();
        $pago = $this->libro()->registrarPago(['direccion' => 'cobro', 'tercero_id' => $bec->id, 'fecha' => '2026-11-27', 'monto' => 180000]);

        $documento = $this->libro()->registrarDocumento([
            'direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '4', 'fecha_emision' => '2026-12-12',
            'tercero_id' => $bec->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.02'), 'neto' => 151261,
            'anticipo_pago_id' => $pago->id,
        ]);

        $this->assertSame(28740, $documento->iva);
        $this->assertSame(180001, $documento->total);
        $this->assertSame([
            '2.1.03' => ['debe' => 180000, 'haber' => 0],
            '1.1.03' => ['debe' => 1, 'haber' => 0],
            '4.1.02' => ['debe' => 0, 'haber' => 151261],
            '2.1.02' => ['debe' => 0, 'haber' => 28740],
        ], $this->lineasPorCodigo($documento->asiento_id));
        $this->assertSame(0, $this->saldo('2.1.03'));
        $this->assertSame('parcial', $documento->estado_pago);
        $this->assertSame([], $this->libro()->anticiposDisponibles($bec->id));
    }

    public function test_linking_an_advance_later_moves_it_from_advances_to_receivables(): void
    {
        $bec = $this->bec();
        $pago = $this->libro()->registrarPago(['direccion' => 'cobro', 'tercero_id' => $bec->id, 'fecha' => '2026-11-27', 'monto' => 148750]);
        $documento = $this->libro()->registrarDocumento([
            'direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '5', 'fecha_emision' => '2026-12-12',
            'tercero_id' => $bec->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.01'), 'neto' => 125000,
        ]);

        $this->libro()->asociarDocumento($pago, $documento);

        $this->assertSame('pagado', $documento->refresh()->estado_pago);
        $this->assertSame(0, $this->saldo('2.1.03'));
        $this->assertSame(0, $this->saldo('1.1.03'));
    }

    public function test_an_unbalanced_manual_entry_is_rejected(): void
    {
        try {
            $this->libro()->registrarAsientoManual('2026-12-01', 'Prueba', [
                ['cuenta_id' => $this->cuentaId('1.1.01'), 'debe' => 1000],
                ['cuenta_id' => $this->cuentaId('3.1.01'), 'haber' => 900],
            ]);
            $this->fail('Se aceptó un asiento descuadrado.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lineas', $e->errors());
        }

        $this->assertSame(0, Asiento::query()->count());

        $asiento = $this->libro()->registrarAsientoManual('2026-12-01', 'Capital suscrito', [
            ['cuenta_id' => $this->cuentaId('3.1.02'), 'debe' => 100000],
            ['cuenta_id' => $this->cuentaId('3.1.01'), 'haber' => 100000],
        ]);
        $this->assertSame('manual', $asiento->origen);
    }

    public function test_voiding_a_document_creates_the_inverse_entry_and_leaves_zero_balances(): void
    {
        $documento = $this->libro()->registrarDocumento([
            'direccion' => 'recibido', 'tipo' => 'factura', 'folio' => '127187', 'fecha_emision' => '2026-12-09',
            'tercero_id' => $this->macro()->id, 'cuenta_resultado_id' => $this->cuentaId('5.1.02'), 'neto' => 1345,
            'pagado_al_contado' => true,
        ]);

        $this->libro()->anularDocumento($documento, 'Folio mal digitado');

        $this->assertTrue($documento->refresh()->anulado());
        $this->assertSame('anulado', $documento->asiento->estado);
        $this->assertSame(1, Asiento::query()->where('revierte_asiento_id', $documento->asiento_id)->count());

        foreach (['1.1.02', '5.1.02', '1.1.04'] as $codigo) {
            $this->assertSame(0, $this->saldo($codigo), $codigo);
        }

        $this->assertSame(0, app(CalculadoraIva::class)->resumen('2026-12')['credito_mes']);
    }

    public function test_monthly_vat_summary_matches_the_real_documents(): void
    {
        $this->libro()->registrarDocumento([
            'direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '3', 'fecha_emision' => '2026-11-23',
            'tercero_id' => $this->bec()->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.01'), 'neto' => 125000,
        ]);
        $this->libro()->registrarDocumento([
            'direccion' => 'recibido', 'tipo' => 'factura', 'folio' => '127187', 'fecha_emision' => '2026-12-09',
            'tercero_id' => $this->macro()->id, 'cuenta_resultado_id' => $this->cuentaId('5.1.02'), 'neto' => 1345,
            'pagado_al_contado' => true,
        ]);

        $noviembre = app(CalculadoraIva::class)->resumen('2026-11');
        $diciembre = app(CalculadoraIva::class)->resumen('2026-12');

        $this->assertSame(23750, $noviembre['debito']);
        $this->assertSame(23750, $noviembre['iva_determinado']);
        $this->assertSame(256, $diciembre['credito_mes']);
        $this->assertSame(256, $diciembre['remanente_siguiente']);
        $this->assertSame('2026-12-21', $noviembre['vencimiento']->toDateString());
    }

    public function test_cached_vat_summary_is_refreshed_after_each_ledger_change(): void
    {
        $this->assertSame(0, app(CalculadoraIva::class)->resumen('2026-11')['debito']);

        $factura = $this->libro()->registrarDocumento([
            'direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '3', 'fecha_emision' => '2026-11-23',
            'tercero_id' => $this->bec()->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.01'), 'neto' => 125000,
        ]);

        $this->assertSame(23750, app(CalculadoraIva::class)->resumen('2026-11')['debito']);

        $this->libro()->anularDocumento($factura, 'Folio equivocado');

        $this->assertSame(0, app(CalculadoraIva::class)->resumen('2026-11')['debito']);
    }

    public function test_fee_receipts_withhold_tax_and_credit_notes_reverse_sales(): void
    {
        $honorarios = $this->libro()->registrarDocumento([
            'direccion' => 'recibido', 'tipo' => 'boleta_honorarios', 'folio' => '15', 'fecha_emision' => '2026-12-10',
            'tercero_id' => $this->macro()->id, 'neto' => 100000,
        ]);

        $this->assertSame(15250, $honorarios->retencion);
        $this->assertSame(84750, $honorarios->total);
        $this->assertSame([
            '2.1.01' => ['debe' => 0, 'haber' => 84750],
            '5.1.04' => ['debe' => 100000, 'haber' => 0],
            '2.1.04' => ['debe' => 0, 'haber' => 15250],
        ], $this->lineasPorCodigo($honorarios->asiento_id));

        $bec = $this->bec();
        $factura = $this->libro()->registrarDocumento([
            'direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '6', 'fecha_emision' => '2026-12-10',
            'tercero_id' => $bec->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.03'), 'neto' => 10000,
        ]);
        $nota = $this->libro()->registrarDocumento([
            'direccion' => 'emitido', 'tipo' => 'nota_credito', 'folio' => '1', 'fecha_emision' => '2026-12-11',
            'tercero_id' => $bec->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.03'), 'neto' => 10000,
            'documento_ref_id' => $factura->id,
        ]);

        $this->assertSame([
            '1.1.03' => ['debe' => 0, 'haber' => 11900],
            '4.1.03' => ['debe' => 10000, 'haber' => 0],
            '2.1.02' => ['debe' => 1900, 'haber' => 0],
        ], $this->lineasPorCodigo($nota->asiento_id));
        $this->assertSame('pagado', $factura->refresh()->estado_pago);
        $this->assertSame(0, app(CalculadoraIva::class)->resumen('2026-12')['debito']);
    }

    public function test_duplicate_folios_and_wrong_document_types_are_rejected(): void
    {
        $bec = $this->bec();
        $datos = [
            'direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '3', 'fecha_emision' => '2026-11-23',
            'tercero_id' => $bec->id, 'cuenta_resultado_id' => $this->cuentaId('4.1.01'), 'neto' => 125000,
        ];
        $this->libro()->registrarDocumento($datos);

        foreach ([$datos, [...$datos, 'folio' => '9', 'tipo' => 'boleta_honorarios'], [...$datos, 'folio' => '10', 'cuenta_resultado_id' => $this->cuentaId('5.1.02')]] as $invalido) {
            try {
                $this->libro()->registrarDocumento($invalido);
                $this->fail('Se aceptó un documento inválido.');
            } catch (ValidationException) {
                $this->assertSame(1, Documento::query()->count());
            }
        }
    }
}
