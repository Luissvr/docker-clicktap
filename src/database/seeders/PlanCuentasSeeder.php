<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Plan de cuentas inicial de ClickTap SpA. Idempotente: agrega las cuentas que falten y no toca las existentes.
 */
class PlanCuentasSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: string, 2: string, 3: string}>
     */
    public const CUENTAS = [
        ['1.1.01', 'Caja', 'activo', 'deudora'],
        ['1.1.02', 'Banco (Mercado Pago)', 'activo', 'deudora'],
        ['1.1.03', 'Clientes por cobrar', 'activo', 'deudora'],
        ['1.1.04', 'IVA Crédito Fiscal', 'activo', 'deudora'],
        ['1.1.05', 'Mercaderías (inventario NFC/QR)', 'activo', 'deudora'],
        ['2.1.01', 'Proveedores por pagar', 'pasivo', 'acreedora'],
        ['2.1.02', 'IVA Débito Fiscal', 'pasivo', 'acreedora'],
        ['2.1.03', 'Anticipo de clientes', 'pasivo', 'acreedora'],
        ['2.1.04', 'Retención honorarios por pagar', 'pasivo', 'acreedora'],
        ['3.1.01', 'Capital', 'patrimonio', 'acreedora'],
        ['3.1.02', 'Accionistas (capital por enterar)', 'patrimonio', 'deudora'],
        ['4.1.01', 'Ventas servicios web y software', 'ingreso', 'acreedora'],
        ['4.1.02', 'Ventas publicidad y contenido', 'ingreso', 'acreedora'],
        ['4.1.03', 'Ventas productos NFC/QR', 'ingreso', 'acreedora'],
        ['5.1.01', 'Costo de ventas productos', 'gasto', 'deudora'],
        ['5.1.02', 'Gastos de publicidad e impresión', 'gasto', 'deudora'],
        ['5.1.03', 'Hosting, dominios y software', 'gasto', 'deudora'],
        ['5.1.04', 'Honorarios', 'gasto', 'deudora'],
        ['5.1.05', 'Gastos notariales y legales', 'gasto', 'deudora'],
    ];

    public function run(): void
    {
        $existing = DB::table('contabilidad_cuentas')->pluck('codigo')->all();
        $now = now();
        $rows = [];

        foreach (self::CUENTAS as [$codigo, $nombre, $clase, $naturaleza]) {
            if (in_array($codigo, $existing, true)) {
                continue;
            }

            $rows[] = [
                'id' => (string) Str::uuid(),
                'codigo' => $codigo,
                'nombre' => $nombre,
                'clase' => $clase,
                'naturaleza' => $naturaleza,
                'activa' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            DB::table('contabilidad_cuentas')->insert($rows);
        }
    }
}
