<?php

namespace App\Support\Contabilidad;

use App\Models\Contabilidad\Asiento;
use App\Models\Contabilidad\Documento;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exporta libros a CSV con separador «;» y BOM UTF-8, para abrirlos directo en Excel con configuración chilena.
 */
final class ExportadorCsv
{
    public function __construct(private readonly ReportesContables $reportes) {}

    public function libroCompraVenta(string $periodo, string $direccion): StreamedResponse
    {
        $filas = $this->reportes->libroCompraVenta($periodo, $direccion)->map(fn (Documento $documento): array => [
            $documento->fecha_emision->format('d-m-Y'),
            Documento::TIPOS[$documento->tipo] ?? $documento->tipo,
            $documento->folio,
            $documento->tercero?->rutFormateado(),
            $documento->nombreTercero(),
            $documento->neto,
            $documento->iva,
            $documento->retencion,
            $documento->total,
            $documento->estado_pago,
        ]);
        $nombre = ($direccion === 'emitido' ? 'libro-ventas-' : 'libro-compras-').$periodo.'.csv';

        return $this->descargar($nombre, ['Fecha', 'Tipo', 'Folio', 'RUT', 'Razón social', 'Neto', 'IVA', 'Retención', 'Total', 'Estado de pago'], $filas->all());
    }

    public function diario(string $periodo): StreamedResponse
    {
        $filas = [];

        foreach ($this->reportes->diario($periodo)['asientos'] as $asiento) {
            /** @var Asiento $asiento */
            foreach ($asiento->lineas as $linea) {
                $filas[] = [$asiento->numero, $asiento->fecha->format('d-m-Y'), $asiento->glosa, $asiento->estado, $linea->cuenta->codigo, $linea->cuenta->nombre, $linea->debe, $linea->haber];
            }
        }

        return $this->descargar('libro-diario-'.$periodo.'.csv', ['N°', 'Fecha', 'Glosa', 'Estado', 'Código', 'Cuenta', 'Debe', 'Haber'], $filas);
    }

    public function balance(string $periodo): StreamedResponse
    {
        $balance = $this->reportes->balance($periodo);
        $filas = array_map(fn (array $fila): array => [$fila['cuenta']->codigo, $fila['cuenta']->nombre, $fila['debe'], $fila['haber'], $fila['deudor'], $fila['acreedor']], $balance['filas']);
        $filas[] = ['', 'Totales', ...array_values($balance['totales'])];

        return $this->descargar('balance-comprobacion-'.$periodo.'.csv', ['Código', 'Cuenta', 'Debe', 'Haber', 'Saldo deudor', 'Saldo acreedor'], $filas);
    }

    /**
     * @param  list<string>  $encabezados
     * @param  list<list<int|string|null>>  $filas
     */
    private function descargar(string $nombre, array $encabezados, array $filas): StreamedResponse
    {
        return response()->streamDownload(function () use ($encabezados, $filas): void {
            $salida = fopen('php://output', 'wb');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, $encabezados, ';', '"', '');

            foreach ($filas as $fila) {
                fputcsv($salida, array_map(fn (mixed $valor): string => $this->celda($valor), $fila), ';', '"', '');
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Evita que Excel interprete como fórmula un texto que empieza con =, +, - o @.
     */
    private function celda(mixed $valor): string
    {
        $texto = (string) $valor;

        return is_string($valor) && $texto !== '' && in_array($texto[0], ['=', '+', '-', '@'], true) ? "'".$texto : $texto;
    }
}
