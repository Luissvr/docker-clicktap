<?php

namespace App\Support\Contabilidad;

use App\Models\Contabilidad\Asiento;
use App\Models\Contabilidad\Cuenta;
use App\Models\Contabilidad\Documento;
use App\Models\Contabilidad\Pago;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Libros y reportes del módulo contable, calculados desde los asientos contabilizados y anulados (que se compensan).
 */
final class ReportesContables
{
    public function __construct(private readonly CalculadoraIva $calculadora, private readonly LibroContable $libro) {}

    /**
     * @return array{asientos: Collection<int, Asiento>, debe: int, haber: int, cuadra: bool}
     */
    public function diario(string $periodo): array
    {
        return CacheContable::recordar("diario:{$periodo}", fn (): array => $this->calcularDiario($periodo));
    }

    private function calcularDiario(string $periodo): array
    {
        [$desde, $hasta] = $this->rango($periodo);
        $asientos = Asiento::query()
            ->with(['lineas' => fn ($query) => $query->orderByDesc('debe'), 'lineas.cuenta'])
            ->whereBetween('fecha', [$desde, $hasta])
            ->orderBy('fecha')->orderBy('anio')->orderBy('numero')
            ->get();
        $debe = (int) $asientos->sum(fn (Asiento $asiento): int => (int) $asiento->lineas->sum('debe'));
        $haber = (int) $asientos->sum(fn (Asiento $asiento): int => (int) $asiento->lineas->sum('haber'));

        return ['asientos' => $asientos, 'debe' => $debe, 'haber' => $haber, 'cuadra' => $debe === $haber];
    }

    /**
     * Cuentas T con movimiento: saldo inicial antes del período y movimientos del período.
     *
     * @return list<array{cuenta: Cuenta, inicial: int, movimientos: Collection<int, object>, debe: int, haber: int, saldo: int, lado: string}>
     */
    public function mayor(string $periodo): array
    {
        return CacheContable::recordar("mayor:{$periodo}", fn (): array => $this->calcularMayor($periodo));
    }

    private function calcularMayor(string $periodo): array
    {
        [$desde, $hasta] = $this->rango($periodo);
        $conexion = $this->libro->connection();
        $iniciales = $conexion->table('contabilidad_asiento_lineas as l')
            ->join('contabilidad_asientos as a', 'a.id', '=', 'l.asiento_id')
            ->where('a.fecha', '<', $desde)
            ->groupBy('l.cuenta_id')
            ->selectRaw('l.cuenta_id, sum(l.debe) - sum(l.haber) as saldo')
            ->pluck('saldo', 'cuenta_id');
        $movimientos = $conexion->table('contabilidad_asiento_lineas as l')
            ->join('contabilidad_asientos as a', 'a.id', '=', 'l.asiento_id')
            ->whereBetween('a.fecha', [$desde, $hasta])
            ->orderBy('a.fecha')->orderBy('a.numero')
            ->get(['l.cuenta_id', 'l.debe', 'l.haber', 'a.fecha', 'a.numero', 'a.glosa'])
            ->groupBy('cuenta_id');
        $cuentas = [];

        foreach (Cuenta::query()->orderBy('codigo')->get() as $cuenta) {
            $inicial = (int) ($iniciales[$cuenta->id] ?? 0);
            $propios = $movimientos->get($cuenta->id, collect());

            if ($inicial === 0 && $propios->isEmpty()) {
                continue;
            }

            $debe = (int) $propios->sum('debe');
            $haber = (int) $propios->sum('haber');
            $saldo = $inicial + $debe - $haber;
            $cuentas[] = [
                'cuenta' => $cuenta,
                'inicial' => $inicial,
                'movimientos' => $propios,
                'debe' => $debe,
                'haber' => $haber,
                'saldo' => abs($saldo),
                'lado' => $saldo === 0 ? 'saldada' : ($saldo > 0 ? 'deudor' : 'acreedor'),
            ];
        }

        return $cuentas;
    }

    /**
     * Balance de comprobación acumulado hasta el cierre del período.
     *
     * @return array{filas: list<array{cuenta: Cuenta, debe: int, haber: int, deudor: int, acreedor: int}>, totales: array{debe: int, haber: int, deudor: int, acreedor: int}, cuadra: bool}
     */
    public function balance(string $periodo): array
    {
        return CacheContable::recordar("balance:{$periodo}", fn (): array => $this->calcularBalance($periodo));
    }

    private function calcularBalance(string $periodo): array
    {
        [, $hasta] = $this->rango($periodo);
        $sumas = $this->libro->connection()->table('contabilidad_asiento_lineas as l')
            ->join('contabilidad_asientos as a', 'a.id', '=', 'l.asiento_id')
            ->where('a.fecha', '<=', $hasta)
            ->groupBy('l.cuenta_id')
            ->selectRaw('l.cuenta_id, sum(l.debe) as debe, sum(l.haber) as haber')
            ->get()->keyBy('cuenta_id');
        $filas = [];
        $totales = ['debe' => 0, 'haber' => 0, 'deudor' => 0, 'acreedor' => 0];

        foreach (Cuenta::query()->orderBy('codigo')->get() as $cuenta) {
            $suma = $sumas->get($cuenta->id);

            if (! $suma) {
                continue;
            }

            $debe = (int) $suma->debe;
            $haber = (int) $suma->haber;
            $fila = ['cuenta' => $cuenta, 'debe' => $debe, 'haber' => $haber, 'deudor' => max(0, $debe - $haber), 'acreedor' => max(0, $haber - $debe)];
            $filas[] = $fila;

            foreach ($totales as $clave => $valor) {
                $totales[$clave] = $valor + $fila[$clave];
            }
        }

        return ['filas' => $filas, 'totales' => $totales, 'cuadra' => $totales['debe'] === $totales['haber'] && $totales['deudor'] === $totales['acreedor']];
    }

    /**
     * Lo que necesita atención: cobros sin factura, documentos impagos vencidos, sin respaldo y F29 sin declarar.
     *
     * @return list<array{tipo: string, titulo: string, detalle: string, monto: int|null, url: string|null, urgente: bool}>
     */
    public function pendientes(?string $urlDocumentos = null, ?string $urlPagos = null): array
    {
        return CacheContable::recordar('pendientes:'.md5($urlDocumentos.'|'.$urlPagos), fn (): array => $this->calcularPendientes($urlDocumentos, $urlPagos));
    }

    private function calcularPendientes(?string $urlDocumentos = null, ?string $urlPagos = null): array
    {
        $hoy = now('America/Santiago')->startOfDay();
        $avisos = [];

        foreach ($this->calculadora->periodos() as $periodo) {
            $vencimiento = $this->calculadora->vencimiento($periodo);

            if ($periodo >= $hoy->format('Y-m') || $this->calculadora->declaraciones()->has($periodo)) {
                continue;
            }

            $dias = (int) $hoy->diffInDays($vencimiento, false);
            $avisos[] = [
                'tipo' => 'f29',
                'titulo' => 'F29 de '.$this->nombrePeriodo($periodo).' sin declarar',
                'detalle' => $dias < 0
                    ? 'Venció el '.$vencimiento->format('d-m-Y').'. Revisa con tu contador si corresponde declarar con multa.'
                    : 'Vence el '.$vencimiento->format('d-m-Y').($dias === 0 ? ' (hoy)' : ' (en '.$dias.' '.($dias === 1 ? 'día' : 'días').')').'. Confirma la fecha en sii.cl.',
                'monto' => null,
                'url' => null,
                'urgente' => $dias <= 8,
            ];
        }

        foreach (Pago::query()->vigentes()->with('tercero')->where('direccion', 'cobro')->whereNull('documento_id')->orderBy('fecha')->get() as $pago) {
            $avisos[] = [
                'tipo' => 'anticipo',
                'titulo' => 'Cobro sin factura'.($pago->tercero ? ': '.$pago->tercero->razon_social : ''),
                'detalle' => 'Recibido el '.$pago->fecha->format('d-m-Y').'. Emite la factura y aplícale este cobro. En servicios, el IVA puede devengarse al recibir el pago: confírmalo con tu contador.',
                'monto' => $pago->monto,
                'url' => $urlPagos,
                'urgente' => true,
            ];
        }

        $diasPlazo = (int) config('clicktap.contabilidad.dias_para_vencer', 30);
        // Las sumas van dentro de la misma consulta para no preguntar dos veces por cada documento impago.
        $impagos = Documento::query()->vigentes()->with('tercero')
            ->withSum(['pagos as pagado' => fn ($query) => $query->vigentes()], 'monto')
            ->withSum(['notas as acreditado' => fn ($query) => $query->vigentes()], 'total')
            ->whereIn('estado_pago', ['pendiente', 'parcial'])->where('tipo', '!=', 'nota_credito')
            ->orderBy('fecha_emision')->get()
            ->filter(fn (Documento $documento): bool => ($documento->fecha_vencimiento ?? CarbonImmutable::parse($documento->fecha_emision)->addDays($diasPlazo))->lt($hoy));

        foreach ($impagos as $documento) {
            $avisos[] = [
                'tipo' => 'vencido',
                'titulo' => $documento->etiqueta().' '.($documento->direccion === 'emitido' ? 'por cobrar' : 'por pagar').' · '.$documento->nombreTercero(),
                'detalle' => 'Emitido el '.$documento->fecha_emision->format('d-m-Y').' y sigue '.($documento->estado_pago === 'parcial' ? 'con pago parcial' : 'sin pago').'.',
                'monto' => max(0, $documento->total - (int) $documento->pagado - (int) $documento->acreditado),
                'url' => $urlDocumentos,
                'urgente' => false,
            ];
        }

        $sinAdjunto = Documento::query()->vigentes()->whereNull('adjunto_path')->where('tipo', '!=', 'sin_documento')->count();

        if ($sinAdjunto > 0) {
            $avisos[] = [
                'tipo' => 'adjunto',
                'titulo' => $sinAdjunto === 1 ? '1 documento sin respaldo adjunto' : $sinAdjunto.' documentos sin respaldo adjunto',
                'detalle' => 'Adjunta el PDF o la foto de cada documento para tener el respaldo ante el SII.',
                'monto' => null,
                'url' => $urlDocumentos,
                'urgente' => false,
            ];
        }

        return $avisos;
    }

    /**
     * Filas del libro de ventas o de compras de un período, en el orden en que se informan.
     *
     * @return Collection<int, Documento>
     */
    public function libroCompraVenta(string $periodo, string $direccion): Collection
    {
        return CacheContable::recordar("libro:{$direccion}:{$periodo}", fn (): Collection => $this->calcularLibroCompraVenta($periodo, $direccion));
    }

    private function calcularLibroCompraVenta(string $periodo, string $direccion): Collection
    {
        return Documento::query()->vigentes()->with('tercero')
            ->where('periodo_iva', $periodo)->where('direccion', $direccion)
            ->orderBy('fecha_emision')->orderBy('tipo')->orderBy('folio')
            ->get();
    }

    public function nombrePeriodo(string $periodo): string
    {
        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        [$anio, $mes] = explode('-', $periodo);

        return $meses[(int) $mes - 1].' '.$anio;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function rango(string $periodo): array
    {
        $inicio = CarbonImmutable::createFromFormat('Y-m-d', $periodo.'-01');

        return [$inicio->toDateString(), $inicio->endOfMonth()->toDateString()];
    }
}
