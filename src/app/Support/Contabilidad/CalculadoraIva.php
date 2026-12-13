<?php

namespace App\Support\Contabilidad;

use App\Models\Contabilidad\Declaracion;
use App\Models\Contabilidad\Documento;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Montos de cada documento y resumen mensual de IVA como apoyo al F29.
 *
 * El resultado es referencial: ordena la información para el contador y no reemplaza su revisión.
 */
final class CalculadoraIva
{
    /** Documentos cuyo IVA cuenta como débito (emitidos) o crédito (recibidos). */
    private const CON_IVA = [
        'emitido' => ['factura', 'boleta', 'nota_credito'],
        'recibido' => ['factura', 'nota_credito'],
    ];

    /** @var array<string, int>|null */
    private ?array $remanentes = null;

    public function tasa(): float
    {
        return (float) config('clicktap.contabilidad.iva', 19);
    }

    public function generaIva(string $direccion, string $tipo): bool
    {
        return in_array($tipo, self::CON_IVA[$direccion] ?? [], true);
    }

    public function tasaRetencion(string $fecha): float
    {
        $tasas = config('clicktap.contabilidad.retencion_honorarios', []);
        $anio = (int) substr($fecha, 0, 4);
        $vigentes = array_filter($tasas, fn (float|int $tasa, int $desde): bool => $desde <= $anio, ARRAY_FILTER_USE_BOTH);

        return (float) ($vigentes === [] ? 0 : $vigentes[max(array_keys($vigentes))]);
    }

    /**
     * Calcula neto, IVA, retención y total según el tipo de documento.
     *
     * Las boletas emitidas y los documentos sin IVA recuperable se ingresan por su total; el resto por su neto.
     *
     * @param  array{neto?: int|string|null, iva?: int|string|null, total?: int|string|null, retencion?: int|string|null}  $montos
     * @return array{neto: int, iva: int, retencion: int, total: int}
     */
    public function montos(string $direccion, string $tipo, array $montos, string $fecha): array
    {
        $neto = (int) ($montos['neto'] ?? 0);
        $total = (int) ($montos['total'] ?? 0);
        $ivaIngresado = isset($montos['iva']) && $montos['iva'] !== '' ? (int) $montos['iva'] : null;

        if ($this->seIngresaPorTotal($direccion, $tipo)) {
            if ($direccion === 'emitido' && $tipo === 'boleta') {
                $neto = (int) round($total / (1 + $this->tasa() / 100));

                return ['neto' => $neto, 'iva' => $total - $neto, 'retencion' => 0, 'total' => $total];
            }

            return ['neto' => $total, 'iva' => 0, 'retencion' => 0, 'total' => $total];
        }

        if ($tipo === 'boleta_honorarios') {
            $retencion = isset($montos['retencion']) && $montos['retencion'] !== ''
                ? (int) $montos['retencion']
                : (int) round($neto * $this->tasaRetencion($fecha) / 100);

            return ['neto' => $neto, 'iva' => 0, 'retencion' => $retencion, 'total' => $neto - $retencion];
        }

        $iva = $this->generaIva($direccion, $tipo) ? ($ivaIngresado ?? (int) round($neto * $this->tasa() / 100)) : 0;

        return ['neto' => $neto, 'iva' => $iva, 'retencion' => 0, 'total' => $neto + $iva];
    }

    public function seIngresaPorTotal(string $direccion, string $tipo): bool
    {
        return $tipo === 'sin_documento' || ($tipo === 'boleta' && in_array($direccion, ['emitido', 'recibido'], true));
    }

    /**
     * @return array<string, mixed>
     */
    public function resumen(string $periodo): array
    {
        return CacheContable::recordar("resumen:{$periodo}", fn (): array => $this->calcularResumen($periodo));
    }

    private function calcularResumen(string $periodo): array
    {
        $documentos = Documento::query()->vigentes()->where('periodo_iva', $periodo)->get();
        $emitidos = $documentos->where('direccion', 'emitido');
        $recibidos = $documentos->where('direccion', 'recibido');

        $ventas = [
            'facturas' => $this->grupo($emitidos, 'factura'),
            'facturas_exentas' => $this->grupo($emitidos, 'factura_exenta'),
            'boletas' => $this->grupo($emitidos, 'boleta'),
            'notas_credito' => $this->grupo($emitidos, 'nota_credito'),
        ];
        $compras = [
            'facturas' => $this->grupo($recibidos, 'factura'),
            'facturas_exentas' => $this->grupo($recibidos, 'factura_exenta'),
            'boletas' => $this->grupo($recibidos, 'boleta'),
            'honorarios' => $this->grupo($recibidos, 'boleta_honorarios'),
            'notas_credito' => $this->grupo($recibidos, 'nota_credito'),
            'sin_documento' => $this->grupo($recibidos, 'sin_documento'),
        ];

        $debito = $ventas['facturas']['iva'] + $ventas['boletas']['iva'] - $ventas['notas_credito']['iva'];
        $creditoMes = $compras['facturas']['iva'] - $compras['notas_credito']['iva'];
        $remanenteAnterior = $this->remanenteAl($this->periodoAnterior($periodo));
        $totalCreditos = $creditoMes + $remanenteAnterior;
        $diferencia = $debito - $totalCreditos;
        $tasaPpm = config('clicktap.contabilidad.ppm_tasa');
        $basePpm = $ventas['facturas']['neto'] + $ventas['facturas_exentas']['neto'] + $ventas['boletas']['neto'] - $ventas['notas_credito']['neto'];
        $ppm = filled($tasaPpm) ? (int) round(max(0, $basePpm) * (float) $tasaPpm / 100) : null;
        $retencion = $compras['honorarios']['retencion'];
        $ivaDeterminado = max(0, $diferencia);

        return [
            'periodo' => $periodo,
            'ventas' => $ventas,
            'compras' => $compras,
            'debito' => $debito,
            'credito_mes' => $creditoMes,
            'remanente_anterior' => $remanenteAnterior,
            'total_creditos' => $totalCreditos,
            'iva_determinado' => $ivaDeterminado,
            'remanente_siguiente' => max(0, -$diferencia),
            'retencion_honorarios' => $retencion,
            'ppm_tasa' => filled($tasaPpm) ? (float) $tasaPpm : null,
            'ppm_base' => max(0, $basePpm),
            'ppm' => $ppm,
            'total_a_pagar' => $ivaDeterminado + $retencion + ($ppm ?? 0),
            'sin_movimiento' => $documentos->isEmpty(),
            'vencimiento' => $this->vencimiento($periodo),
            'declaracion' => $this->declaraciones()->get($periodo),
        ];
    }

    /**
     * Todas las declaraciones por período, en una sola lectura compartida por la pantalla y sus avisos.
     *
     * @return Collection<string, Declaracion>
     */
    public function declaraciones(): Collection
    {
        return CacheContable::recordar('declaraciones', fn () => Declaracion::query()->get()->keyBy('periodo'));
    }

    /**
     * Día 20 del mes siguiente (factura electrónica con pago en línea); si cae en fin de semana, el lunes siguiente.
     * Los feriados no se calculan: la vista pide confirmar la fecha en sii.cl.
     */
    public function vencimiento(string $periodo): CarbonImmutable
    {
        $fecha = CarbonImmutable::createFromFormat('Y-m-d', $periodo.'-01', 'America/Santiago')->addMonthNoOverflow()->day(20);

        return match ($fecha->dayOfWeekIso) {
            6 => $fecha->addDays(2),
            7 => $fecha->addDay(),
            default => $fecha,
        };
    }

    /**
     * Períodos desde el inicio de actividades (o el primer documento) hasta el mes en curso.
     *
     * @return list<string>
     */
    public function periodos(): array
    {
        return CacheContable::recordar('periodos', fn (): array => $this->calcularPeriodos());
    }

    private function calcularPeriodos(): array
    {
        $actual = now('America/Santiago')->format('Y-m');
        $inicio = config('clicktap.contabilidad.inicio_actividades')
            ?: Documento::query()->vigentes()->min('periodo_iva')
            ?: $actual;
        $inicio = min(substr((string) $inicio, 0, 7), $actual);
        $periodos = [];
        $cursor = CarbonImmutable::createFromFormat('Y-m-d', $inicio.'-01');

        while ($cursor->format('Y-m') <= $actual) {
            $periodos[] = $cursor->format('Y-m');
            $cursor = $cursor->addMonthNoOverflow();
        }

        return $periodos;
    }

    public function periodoAnterior(string $periodo): string
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $periodo.'-01')->subMonthNoOverflow()->format('Y-m');
    }

    /**
     * Remanente de crédito fiscal que deja un período para el siguiente (código 77), acumulado desde el primer documento.
     */
    public function remanenteAl(string $periodo): int
    {
        if ($this->remanentes === null) {
            $this->remanentes = [];
            $filas = Documento::query()->vigentes()
                ->selectRaw('periodo_iva, direccion, tipo, sum(iva) as iva')
                ->groupBy('periodo_iva', 'direccion', 'tipo')
                ->orderBy('periodo_iva')
                ->get()
                ->groupBy('periodo_iva');
            $remanente = 0;

            foreach ($filas as $periodoFila => $grupo) {
                $iva = fn (string $direccion, string $tipo): int => (int) $grupo->where('direccion', $direccion)->where('tipo', $tipo)->sum('iva');
                $debito = $iva('emitido', 'factura') + $iva('emitido', 'boleta') - $iva('emitido', 'nota_credito');
                $credito = $iva('recibido', 'factura') - $iva('recibido', 'nota_credito');
                $remanente = max(0, $credito + $remanente - $debito);
                $this->remanentes[$periodoFila] = $remanente;
            }
        }

        $anteriores = array_filter($this->remanentes, fn (string $clave): bool => $clave <= $periodo, ARRAY_FILTER_USE_KEY);

        return $anteriores === [] ? 0 : (int) end($anteriores);
    }

    /**
     * @param  Collection<int, Documento>  $documentos
     * @return array{cantidad: int, neto: int, iva: int, retencion: int, total: int}
     */
    private function grupo(Collection $documentos, string $tipo): array
    {
        $delTipo = $documentos->where('tipo', $tipo);

        return [
            'cantidad' => $delTipo->count(),
            'neto' => (int) $delTipo->sum('neto'),
            'iva' => (int) $delTipo->sum('iva'),
            'retencion' => (int) $delTipo->sum('retencion'),
            'total' => (int) $delTipo->sum('total'),
        ];
    }
}
