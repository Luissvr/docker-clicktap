<?php

namespace App\Support\Contabilidad;

use App\Models\Contabilidad\Asiento;
use App\Models\Contabilidad\Cuenta;
use App\Models\Contabilidad\Declaracion;
use App\Models\Contabilidad\Documento;
use App\Models\Contabilidad\Pago;
use App\Models\Contabilidad\Tercero;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registro contable de ClickTap: cada documento, pago o ajuste genera su asiento en la misma transacción.
 *
 * Reglas (docs/requisitos/16-contabilidad.md): los asientos contabilizados no se editan; un error se corrige
 * anulando, lo que crea el asiento inverso y deja la traza completa.
 */
final class LibroContable
{
    /** @var array<string, Cuenta> */
    private array $cuentas = [];

    public function __construct(private readonly CalculadoraIva $calculadora) {}

    public function connection(): Connection
    {
        return DB::connection((new Asiento)->getConnectionName());
    }

    public function cuenta(string $codigo): Cuenta
    {
        return $this->cuentas[$codigo] ??= Cuenta::query()->where('codigo', $codigo)->firstOr(
            fn () => throw ValidationException::withMessages(['cuenta' => "Falta la cuenta {$codigo} en el plan de cuentas."])
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function registrarDocumento(array $datos, ?string $usuario = null): Documento
    {
        $direccion = (string) ($datos['direccion'] ?? '');
        $tipo = (string) ($datos['tipo'] ?? '');
        $fecha = $this->soloFecha($datos['fecha_emision'] ?? null);

        if (! in_array($tipo, Documento::TIPOS_POR_DIRECCION[$direccion] ?? [], true)) {
            $this->fallar('tipo', 'Ese tipo de documento no corresponde a un documento '.($direccion === 'emitido' ? 'emitido' : 'recibido').'.');
        }

        $this->exigirFecha($fecha, 'fecha_emision');
        $folio = filled($datos['folio'] ?? null) ? trim((string) $datos['folio']) : null;
        $terceroId = $datos['tercero_id'] ?? null ?: null;

        if ($tipo !== 'sin_documento' && $folio === null) {
            $this->fallar('folio', 'Indica el folio del documento.');
        }

        if ($terceroId === null && in_array($tipo, ['factura', 'factura_exenta', 'boleta_honorarios', 'nota_credito'], true)) {
            $this->fallar('tercero_id', $direccion === 'emitido' ? 'Indica el cliente de la factura.' : 'Indica el proveedor del documento.');
        }

        if ($folio !== null && $this->folioRepetido($direccion, $tipo, $folio, $terceroId)) {
            $this->fallar('folio', 'Ya existe un documento vigente con ese tipo y folio.');
        }

        $montos = $this->calculadora->montos($direccion, $tipo, $datos, $fecha);

        if ($montos['total'] <= 0) {
            $this->fallar($this->calculadora->seIngresaPorTotal($direccion, $tipo) ? 'total' : 'neto', 'El monto debe ser mayor que cero.');
        }

        $cuentaResultado = $this->cuentaResultado($direccion, $tipo, $datos['cuenta_resultado_id'] ?? null);
        $referencia = $this->referencia($tipo, $direccion, $datos['documento_ref_id'] ?? null);
        $contado = (bool) ($datos['pagado_al_contado'] ?? false);
        $anticipo = filled($datos['anticipo_pago_id'] ?? null) ? $this->anticipoAplicable((string) $datos['anticipo_pago_id'], $direccion, $tipo, $contado, $montos['total']) : null;
        $cuentaPago = $contado ? $this->cuentaDeFondos($datos['pago_cuenta_id'] ?? null) : null;

        if ($contado && $tipo === 'nota_credito') {
            $this->fallar('pagado_al_contado', 'Una nota de crédito no se paga al contado; se descuenta de la factura que corrige.');
        }

        return $this->connection()->transaction(function () use ($datos, $direccion, $tipo, $fecha, $folio, $terceroId, $montos, $cuentaResultado, $referencia, $contado, $anticipo, $cuentaPago, $usuario): Documento {
            $documento = Documento::query()->create([
                'direccion' => $direccion,
                'tipo' => $tipo,
                'folio' => $folio,
                'fecha_emision' => $fecha,
                'fecha_vencimiento' => filled($datos['fecha_vencimiento'] ?? null) ? $this->soloFecha($datos['fecha_vencimiento']) : null,
                'tercero_id' => $terceroId,
                'cuenta_resultado_id' => $cuentaResultado->id,
                'detalle' => filled($datos['detalle'] ?? null) ? trim((string) $datos['detalle']) : null,
                ...$montos,
                'estado_pago' => 'pendiente',
                'documento_ref_id' => $referencia?->id,
                'periodo_iva' => $this->periodo($datos['periodo_iva'] ?? null, $fecha),
                'adjunto_path' => $datos['adjunto_path'] ?? null,
                'venta_id' => $datos['venta_id'] ?? null ?: null,
                'compra_id' => $datos['compra_id'] ?? null ?: null,
                'registrado_por' => $usuario,
            ]);

            $contrapartida = $direccion === 'emitido' ? Cuenta::CLIENTES : Cuenta::PROVEEDORES;
            $contrapartidas = match (true) {
                $contado => [[$cuentaPago->id, $montos['total']]],
                $anticipo !== null => array_values(array_filter([
                    [$this->cuenta(Cuenta::ANTICIPO_CLIENTES)->id, $anticipo->monto],
                    [$this->cuenta($contrapartida)->id, $montos['total'] - $anticipo->monto],
                ], fn (array $par): bool => $par[1] > 0)),
                default => [[$this->cuenta($contrapartida)->id, $montos['total']]],
            };

            $asiento = $this->asentar($fecha, $this->glosaDocumento($documento), 'documento', $documento->id, $this->lineasDocumento($documento, $contrapartidas), $usuario);
            $documento->update(['asiento_id' => $asiento->id]);

            if ($contado) {
                Pago::query()->create([
                    'documento_id' => $documento->id,
                    'tercero_id' => $terceroId,
                    'direccion' => $direccion === 'emitido' ? 'cobro' : 'pago',
                    'fecha' => filled($datos['pago_fecha'] ?? null) ? $this->soloFecha($datos['pago_fecha']) : $fecha,
                    'monto' => $montos['total'],
                    'medio' => $datos['pago_medio'] ?? 'transferencia',
                    'cuenta_id' => $cuentaPago->id,
                    'n_operacion' => $datos['pago_n_operacion'] ?? null,
                    'asiento_id' => $asiento->id,
                    'registrado_con_documento' => true,
                    'registrado_por' => $usuario,
                ]);
            }

            $anticipo?->update(['documento_id' => $documento->id, 'aplicacion_asiento_id' => $asiento->id, 'tercero_id' => $anticipo->tercero_id ?? $terceroId]);
            $this->recalcularEstado($documento);

            if ($referencia) {
                $this->recalcularEstado($referencia);
            }

            return $documento->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function registrarPago(array $datos, ?string $usuario = null): Pago
    {
        $direccion = (string) ($datos['direccion'] ?? '');
        $monto = (int) ($datos['monto'] ?? 0);
        $fecha = $this->soloFecha($datos['fecha'] ?? null);

        if (! array_key_exists($direccion, Pago::DIRECCIONES)) {
            $this->fallar('direccion', 'Indica si es un cobro a cliente o un pago a proveedor.');
        }

        $this->exigirFecha($fecha, 'fecha');

        if ($monto <= 0) {
            $this->fallar('monto', 'El monto debe ser mayor que cero.');
        }

        $documento = filled($datos['documento_id'] ?? null) ? Documento::query()->findOrFail($datos['documento_id']) : null;

        if ($documento) {
            $this->validarDocumentoPagable($documento, $direccion, $monto);
        }

        $cuentaFondos = $this->cuentaDeFondos($datos['cuenta_id'] ?? null);
        $terceroId = $documento?->tercero_id ?? ($datos['tercero_id'] ?? null ?: null);

        return $this->connection()->transaction(function () use ($datos, $direccion, $monto, $fecha, $documento, $cuentaFondos, $terceroId, $usuario): Pago {
            $pago = Pago::query()->create([
                'documento_id' => $documento?->id,
                'tercero_id' => $terceroId,
                'direccion' => $direccion,
                'fecha' => $fecha,
                'monto' => $monto,
                'medio' => $datos['medio'] ?? 'transferencia',
                'cuenta_id' => $cuentaFondos->id,
                'n_operacion' => filled($datos['n_operacion'] ?? null) ? trim((string) $datos['n_operacion']) : null,
                'comprobante_path' => $datos['comprobante_path'] ?? null,
                'registrado_por' => $usuario,
            ]);

            $lineas = $direccion === 'cobro'
                ? [
                    $this->linea($cuentaFondos->id, $monto, 0),
                    $this->linea($this->cuenta($documento ? Cuenta::CLIENTES : Cuenta::ANTICIPO_CLIENTES)->id, 0, $monto),
                ]
                : [
                    $this->linea($this->cuenta(Cuenta::PROVEEDORES)->id, $monto, 0),
                    $this->linea($cuentaFondos->id, 0, $monto),
                ];
            $glosa = ($direccion === 'cobro' ? 'Cobro' : 'Pago').($documento ? ' de '.$documento->etiqueta() : ' sin documento').$this->sufijoTercero($terceroId);
            $asiento = $this->asentar($fecha, $glosa, 'pago', $pago->id, $lineas, $usuario);
            $pago->update(['asiento_id' => $asiento->id]);

            if ($documento) {
                $this->recalcularEstado($documento);
            }

            return $pago->refresh();
        });
    }

    /**
     * Asocia un cobro o pago registrado sin documento. Un cobro anticipado pasa de «Anticipo de clientes» a «Clientes por cobrar».
     */
    public function asociarDocumento(Pago $pago, Documento $documento, ?string $usuario = null): Pago
    {
        if ($pago->anulado() || $pago->documento_id !== null) {
            $this->fallar('documento_id', 'Este pago ya está asociado o anulado.');
        }

        $this->validarDocumentoPagable($documento, $pago->direccion, $pago->monto);

        return $this->connection()->transaction(function () use ($pago, $documento, $usuario): Pago {
            $aplicacion = null;

            if ($pago->direccion === 'cobro') {
                $aplicacion = $this->asentar(now('America/Santiago')->toDateString(), 'Aplica cobro anticipado a '.$documento->etiqueta(), 'ajuste', $pago->id, [
                    $this->linea($this->cuenta(Cuenta::ANTICIPO_CLIENTES)->id, $pago->monto, 0),
                    $this->linea($this->cuenta(Cuenta::CLIENTES)->id, 0, $pago->monto),
                ], $usuario);
            }

            $pago->update([
                'documento_id' => $documento->id,
                'tercero_id' => $pago->tercero_id ?? $documento->tercero_id,
                'aplicacion_asiento_id' => $aplicacion?->id,
            ]);
            $this->recalcularEstado($documento);

            return $pago->refresh();
        });
    }

    public function anularDocumento(Documento $documento, string $motivo, ?string $usuario = null): Documento
    {
        if ($documento->anulado()) {
            $this->fallar('documento', 'El documento ya está anulado.');
        }

        if (Documento::query()->vigentes()->where('documento_ref_id', $documento->id)->exists()) {
            $this->fallar('documento', 'Anula primero la nota de crédito que corrige este documento.');
        }

        return $this->connection()->transaction(function () use ($documento, $motivo, $usuario): Documento {
            $hoy = now('America/Santiago')->toDateString();

            foreach ($documento->pagos()->vigentes()->get() as $pago) {
                if ($pago->registrado_con_documento) {
                    $pago->update(['anulado_en' => now(), 'anulado_por' => $usuario, 'motivo_anulacion' => 'Anulado junto a '.$documento->etiqueta()]);

                    continue;
                }

                if ($pago->direccion === 'cobro' && $pago->aplicacion_asiento_id !== $documento->asiento_id) {
                    $this->asentar($hoy, 'Cobro vuelve a anticipo por anulación de '.$documento->etiqueta(), 'ajuste', $pago->id, [
                        $this->linea($this->cuenta(Cuenta::CLIENTES)->id, $pago->monto, 0),
                        $this->linea($this->cuenta(Cuenta::ANTICIPO_CLIENTES)->id, 0, $pago->monto),
                    ], $usuario);
                }

                $pago->update(['documento_id' => null, 'aplicacion_asiento_id' => null]);
            }

            if ($documento->asiento) {
                $this->revertir($documento->asiento, 'Anulación de '.$documento->etiqueta().': '.$motivo, $usuario);
            }

            $documento->update(['anulado_en' => now(), 'anulado_por' => $usuario, 'motivo_anulacion' => $motivo]);

            if ($documento->referencia) {
                $this->recalcularEstado($documento->referencia);
            }

            return $documento->refresh();
        });
    }

    public function anularPago(Pago $pago, string $motivo, ?string $usuario = null): Pago
    {
        if ($pago->anulado()) {
            $this->fallar('pago', 'El pago ya está anulado.');
        }

        if ($pago->registrado_con_documento) {
            $this->fallar('pago', 'Este pago se registró junto a su documento: anula el documento.');
        }

        $documento = $pago->documento;

        if ($documento && $pago->aplicacion_asiento_id !== null && $pago->aplicacion_asiento_id === $documento->asiento_id) {
            $this->fallar('pago', 'Este cobro se aplicó al registrar '.$documento->etiqueta().': anula ese documento primero.');
        }

        return $this->connection()->transaction(function () use ($pago, $motivo, $usuario, $documento): Pago {
            if ($pago->aplicacion_asiento_id && ($aplicacion = Asiento::query()->find($pago->aplicacion_asiento_id))) {
                $this->revertir($aplicacion, 'Anulación de la aplicación del cobro: '.$motivo, $usuario);
            }

            if ($pago->asiento) {
                $this->revertir($pago->asiento, 'Anulación de '.($pago->direccion === 'cobro' ? 'cobro' : 'pago').': '.$motivo, $usuario);
            }

            $pago->update(['anulado_en' => now(), 'anulado_por' => $usuario, 'motivo_anulacion' => $motivo]);

            if ($documento) {
                $this->recalcularEstado($documento);
            }

            return $pago->refresh();
        });
    }

    /**
     * @param  list<array{cuenta_id: string, debe?: int|string|null, haber?: int|string|null, detalle?: string|null}>  $lineas
     */
    public function registrarAsientoManual(string $fecha, string $glosa, array $lineas, ?string $usuario = null): Asiento
    {
        $fecha = $this->soloFecha($fecha);
        $this->exigirFecha($fecha, 'fecha');

        if (trim($glosa) === '') {
            $this->fallar('glosa', 'Describe el motivo del asiento.');
        }

        $normalizadas = array_map(fn (array $linea): array => $this->linea(
            (string) $linea['cuenta_id'],
            (int) ($linea['debe'] ?? 0),
            (int) ($linea['haber'] ?? 0),
            $linea['detalle'] ?? null,
        ), $lineas);

        return $this->connection()->transaction(fn (): Asiento => $this->asentar($fecha, trim($glosa), 'manual', null, $normalizadas, $usuario));
    }

    /**
     * @param  array{estado: string, folio?: string|null, fecha_declaracion?: string|null, monto_declarado?: int|string|null, fecha_pago?: string|null, notas?: string|null}  $datos
     */
    public function registrarDeclaracion(string $periodo, array $datos, ?string $usuario = null): Declaracion
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $periodo)) {
            $this->fallar('periodo', 'El período debe tener el formato AAAA-MM.');
        }

        if (! array_key_exists($datos['estado'] ?? '', Declaracion::ESTADOS)) {
            $this->fallar('estado', 'Indica si el F29 quedó declarado o declarado y pagado.');
        }

        return Declaracion::query()->updateOrCreate(['periodo' => $periodo], [
            'estado' => $datos['estado'],
            'folio' => $datos['folio'] ?? null,
            'fecha_declaracion' => $datos['fecha_declaracion'] ?? null,
            'monto_declarado' => (int) ($datos['monto_declarado'] ?? 0),
            'fecha_pago' => $datos['fecha_pago'] ?? null,
            'notas' => $datos['notas'] ?? null,
            'registrado_por' => $usuario,
        ]);
    }

    public function saldoPendiente(Documento $documento): int
    {
        if ($documento->tipo === 'nota_credito' || $documento->anulado()) {
            return 0;
        }

        $pagado = (int) $documento->pagos()->vigentes()->sum('monto');
        $notas = (int) Documento::query()->vigentes()->where('documento_ref_id', $documento->id)->sum('total');

        return max(0, $documento->total - $pagado - $notas);
    }

    /**
     * Cobros sin documento de un cliente que todavía se pueden aplicar a una factura.
     *
     * @return array<string, string>
     */
    public function anticiposDisponibles(?string $terceroId): array
    {
        return Pago::query()->vigentes()->where('direccion', 'cobro')->whereNull('documento_id')
            ->when($terceroId, fn ($query) => $query->where(fn ($q) => $q->where('tercero_id', $terceroId)->orWhereNull('tercero_id')))
            ->orderBy('fecha')->get()
            ->mapWithKeys(fn (Pago $pago): array => [$pago->id => $pago->fecha->format('d-m-Y').' · $'.number_format($pago->monto, 0, ',', '.').($pago->n_operacion ? ' · '.$pago->n_operacion : '')])
            ->all();
    }

    private function asentar(string $fecha, string $glosa, string $origen, ?string $origenId, array $lineas, ?string $usuario, ?string $revierte = null): Asiento
    {
        $lineas = array_values(array_filter($lineas, fn (array $linea): bool => $linea['debe'] > 0 || $linea['haber'] > 0));
        $debe = array_sum(array_column($lineas, 'debe'));
        $haber = array_sum(array_column($lineas, 'haber'));

        foreach ($lineas as $linea) {
            if ($linea['debe'] < 0 || $linea['haber'] < 0 || ($linea['debe'] > 0 && $linea['haber'] > 0)) {
                $this->fallar('lineas', 'Cada línea lleva monto solo en el debe o solo en el haber.');
            }
        }

        if (count($lineas) < 2 || $debe !== $haber || $debe === 0) {
            $this->fallar('lineas', 'El asiento no cuadra: debe $'.number_format($debe, 0, ',', '.').' y haber $'.number_format($haber, 0, ',', '.').'. Necesita al menos dos líneas y totales iguales.');
        }

        $anio = (int) substr($fecha, 0, 4);
        $asiento = Asiento::query()->create([
            'anio' => $anio,
            'numero' => $this->siguienteNumero($anio),
            'fecha' => $fecha,
            'glosa' => mb_substr($glosa, 0, 255),
            'origen' => $origen,
            'origen_id' => $origenId,
            'estado' => 'contabilizado',
            'revierte_asiento_id' => $revierte,
            'registrado_por' => $usuario,
        ]);
        $asiento->lineas()->createMany($lineas);

        return $asiento;
    }

    private function revertir(Asiento $asiento, string $glosa, ?string $usuario): Asiento
    {
        $lineas = $asiento->lineas->map(fn ($linea): array => $this->linea($linea->cuenta_id, $linea->haber, $linea->debe, $linea->detalle))->all();
        $inverso = $this->asentar(now('America/Santiago')->toDateString(), $glosa, 'ajuste', $asiento->origen_id, $lineas, $usuario, $asiento->id);
        $asiento->update(['estado' => 'anulado']);

        return $inverso;
    }

    private function siguienteNumero(int $anio): int
    {
        $tabla = $this->connection()->table('contabilidad_correlativos');
        $tabla->insertOrIgnore(['anio' => $anio, 'ultimo' => 0]);
        $ultimo = (int) $this->connection()->table('contabilidad_correlativos')->where('anio', $anio)->lockForUpdate()->value('ultimo');
        $this->connection()->table('contabilidad_correlativos')->where('anio', $anio)->update(['ultimo' => $ultimo + 1]);

        return $ultimo + 1;
    }

    /**
     * @param  list<array{0: string, 1: int}>  $contrapartidas
     * @return list<array{cuenta_id: string, debe: int, haber: int, detalle: string|null}>
     */
    private function lineasDocumento(Documento $documento, array $contrapartidas): array
    {
        $resultado = $documento->cuenta_resultado_id;
        $emitido = $documento->direccion === 'emitido';
        $iva = $this->cuenta($emitido ? Cuenta::IVA_DEBITO : Cuenta::IVA_CREDITO)->id;
        $invierte = $documento->tipo === 'nota_credito';
        $lineas = [];

        // Venta normal: contrapartidas al debe; ingreso e IVA débito al haber. Compra: lo contrario.
        $contraAlDebe = $emitido !== $invierte;

        foreach ($contrapartidas as [$cuentaId, $monto]) {
            $lineas[] = $contraAlDebe ? $this->linea($cuentaId, $monto, 0) : $this->linea($cuentaId, 0, $monto);
        }

        $lineas[] = $contraAlDebe ? $this->linea($resultado, 0, $documento->neto) : $this->linea($resultado, $documento->neto, 0);

        if ($documento->iva > 0) {
            $lineas[] = $contraAlDebe ? $this->linea($iva, 0, $documento->iva) : $this->linea($iva, $documento->iva, 0);
        }

        if ($documento->retencion > 0) {
            $lineas[] = $this->linea($this->cuenta(Cuenta::RETENCION_HONORARIOS)->id, 0, $documento->retencion);
        }

        return $lineas;
    }

    /**
     * @return array{cuenta_id: string, debe: int, haber: int, detalle: string|null}
     */
    private function linea(string $cuentaId, int $debe, int $haber, ?string $detalle = null): array
    {
        return ['cuenta_id' => $cuentaId, 'debe' => $debe, 'haber' => $haber, 'detalle' => $detalle];
    }

    private function recalcularEstado(Documento $documento): void
    {
        if ($documento->tipo === 'nota_credito') {
            $documento->update(['estado_pago' => 'pagado']);

            return;
        }

        $pendiente = $this->saldoPendiente($documento);
        $documento->update(['estado_pago' => match (true) {
            $pendiente === 0 => 'pagado',
            $pendiente < $documento->total => 'parcial',
            default => 'pendiente',
        }]);
    }

    private function validarDocumentoPagable(Documento $documento, string $direccion, int $monto): void
    {
        if ($documento->anulado()) {
            $this->fallar('documento_id', 'El documento está anulado.');
        }

        if (($direccion === 'cobro') !== ($documento->direccion === 'emitido')) {
            $this->fallar('documento_id', $direccion === 'cobro' ? 'Un cobro se asocia a un documento emitido.' : 'Un pago se asocia a un documento recibido.');
        }

        if ($documento->tipo === 'nota_credito') {
            $this->fallar('documento_id', 'Una nota de crédito no se cobra ni se paga.');
        }

        $pendiente = $this->saldoPendiente($documento);

        if ($monto > $pendiente) {
            $this->fallar('monto', 'El monto supera el saldo pendiente del documento ($'.number_format($pendiente, 0, ',', '.').').');
        }
    }

    private function cuentaResultado(string $direccion, string $tipo, mixed $cuentaId): Cuenta
    {
        if (blank($cuentaId)) {
            return $this->cuenta(match (true) {
                $direccion === 'emitido' => Cuenta::VENTAS_PRODUCTOS,
                $tipo === 'boleta_honorarios' => Cuenta::HONORARIOS,
                default => $this->fallar('cuenta_resultado_id', 'Indica la cuenta de gasto o activo de esta compra.'),
            });
        }

        $cuenta = Cuenta::query()->findOrFail($cuentaId);
        $permitidas = $direccion === 'emitido' ? ['ingreso'] : ['gasto', 'activo'];

        if (! in_array($cuenta->clase, $permitidas, true)) {
            $this->fallar('cuenta_resultado_id', $direccion === 'emitido' ? 'Una venta se registra en una cuenta de ingreso.' : 'Una compra se registra en una cuenta de gasto o de activo.');
        }

        return $cuenta;
    }

    private function cuentaDeFondos(mixed $cuentaId): Cuenta
    {
        $cuenta = blank($cuentaId) ? $this->cuenta(Cuenta::BANCO) : Cuenta::query()->find($cuentaId);

        if (! $cuenta || ! in_array($cuenta->codigo, [Cuenta::CAJA, Cuenta::BANCO], true)) {
            $this->fallar('cuenta_id', 'El dinero entra o sale por Caja o por Banco.');
        }

        return $cuenta;
    }

    private function referencia(string $tipo, string $direccion, mixed $documentoId): ?Documento
    {
        if ($tipo !== 'nota_credito' || blank($documentoId)) {
            return null;
        }

        $referencia = Documento::query()->findOrFail($documentoId);

        if ($referencia->direccion !== $direccion || $referencia->anulado() || $referencia->tipo === 'nota_credito') {
            $this->fallar('documento_ref_id', 'La nota de crédito debe corregir una factura o boleta vigente del mismo tipo de operación.');
        }

        return $referencia;
    }

    private function anticipoAplicable(string $pagoId, string $direccion, string $tipo, bool $contado, int $total): Pago
    {
        $pago = Pago::query()->findOrFail($pagoId);

        if ($direccion !== 'emitido' || $tipo === 'nota_credito' || $contado || ! $pago->esAnticipo()) {
            $this->fallar('anticipo_pago_id', 'Ese cobro anticipado no se puede aplicar a este documento.');
        }

        if ($pago->monto > $total) {
            $this->fallar('anticipo_pago_id', 'El cobro anticipado supera el total del documento.');
        }

        return $pago;
    }

    private function folioRepetido(string $direccion, string $tipo, string $folio, ?string $terceroId): bool
    {
        return Documento::query()->vigentes()
            ->where('direccion', $direccion)->where('tipo', $tipo)->where('folio', $folio)
            ->when($direccion === 'recibido', fn ($query) => $query->where('tercero_id', $terceroId))
            ->exists();
    }

    private function periodo(mixed $periodo, string $fecha): string
    {
        if (filled($periodo) && preg_match('/^\d{4}-\d{2}$/', (string) $periodo)) {
            return (string) $periodo;
        }

        return substr($fecha, 0, 7);
    }

    /**
     * Los selectores de fecha pueden entregar «AAAA-MM-DD HH:MM:SS»: el libro trabaja solo con el día.
     */
    private function soloFecha(mixed $valor): string
    {
        $texto = trim((string) $valor);

        return preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T].*)?$/', $texto, $partes) ? $partes[1] : $texto;
    }

    private function exigirFecha(string $fecha, string $campo): void
    {
        try {
            CarbonImmutable::createFromFormat('!Y-m-d', $fecha);
        } catch (\Throwable) {
            $this->fallar($campo, 'Indica una fecha válida.');
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $this->fallar($campo, 'Indica una fecha válida.');
        }
    }

    private function glosaDocumento(Documento $documento): string
    {
        return $documento->etiqueta().($documento->direccion === 'emitido' ? ' emitida' : ' recibida').$this->sufijoTercero($documento->tercero_id);
    }

    private function sufijoTercero(?string $terceroId): string
    {
        $nombre = $terceroId ? Tercero::query()->whereKey($terceroId)->value('razon_social') : null;

        return $nombre ? ' · '.$nombre : '';
    }

    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
