<?php

namespace Database\Seeders;

use App\Models\Contabilidad\Asiento;
use App\Models\Contabilidad\Cuenta;
use App\Models\Contabilidad\Documento;
use App\Models\Contabilidad\Tercero;
use App\Support\Contabilidad\LibroContable;
use Illuminate\Database\Seeder;

/**
 * Movimientos reales de ClickTap SpA hasta el 12-12-2026. Se ejecuta a mano y una sola vez:
 * php artisan db:seed --class=DatosInicialesClickTapSeeder --force
 *
 * El inventario inicial (placas y stickers comprados como persona natural antes del inicio de actividades)
 * no se asienta: su tratamiento lo define el contador.
 */
class DatosInicialesClickTapSeeder extends Seeder
{
    public function run(LibroContable $libro): void
    {
        if (Documento::query()->where('direccion', 'emitido')->where('tipo', 'factura')->where('folio', '3')->exists()) {
            $this->command?->warn('Los datos iniciales ya estaban cargados.');

            return;
        }

        $cuenta = fn (string $codigo): string => $libro->cuenta($codigo)->id;
        $bec = Tercero::query()->firstOrCreate(['rut' => '78108131-0'], ['tipo' => 'cliente', 'razon_social' => 'BEC']);
        $macro = Tercero::query()->firstOrCreate(['rut' => '77551590-2'], ['tipo' => 'proveedor', 'razon_social' => 'Macro Gráfica']);

        $libro->registrarDocumento([
            'direccion' => 'emitido', 'tipo' => 'factura', 'folio' => '3', 'fecha_emision' => '2026-11-23',
            'tercero_id' => $bec->id, 'cuenta_resultado_id' => $cuenta('4.1.01'), 'neto' => 125000,
            'detalle' => 'Primera factura emitida', 'pagado_al_contado' => true, 'pago_cuenta_id' => $cuenta(Cuenta::BANCO),
        ]);

        $libro->registrarPago([
            'direccion' => 'cobro', 'tercero_id' => $bec->id, 'fecha' => '2026-11-27', 'monto' => 180000,
            'medio' => 'transferencia', 'cuenta_id' => $cuenta(Cuenta::BANCO), 'n_operacion' => 'MP #190937871695',
        ]);

        $libro->registrarDocumento([
            'direccion' => 'recibido', 'tipo' => 'factura', 'folio' => '127187', 'fecha_emision' => '2026-12-09',
            'tercero_id' => $macro->id, 'cuenta_resultado_id' => $cuenta('5.1.02'), 'neto' => 1345,
            'detalle' => 'Impresión', 'pagado_al_contado' => true, 'pago_cuenta_id' => $cuenta(Cuenta::BANCO),
        ]);

        if (! Asiento::query()->where('origen', 'manual')->where('glosa', 'Capital suscrito por enterar')->exists()) {
            $libro->registrarAsientoManual('2026-11-01', 'Capital suscrito por enterar', [
                ['cuenta_id' => $cuenta('3.1.02'), 'debe' => 100000],
                ['cuenta_id' => $cuenta('3.1.01'), 'haber' => 100000],
            ]);
        }
    }
}
