@php
    $clp = fn (int $monto): string => '$'.number_format($monto, 0, ',', '.');
    $r = $resumen;
    $declaracion = $r['declaracion'];
    $dias = (int) $hoy->diffInDays($r['vencimiento'], false);
    $diasSemana = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $esPasado = $r['periodo'] < $actual;
@endphp
<x-filament-panels::page>
    <div class="ct-books" wire:loading.class="is-refreshing" wire:target="elegirPeriodo">
        <p class="ct-books-note" role="note">
            <x-filament::icon icon="heroicon-m-information-circle" class="h-5 w-5 shrink-0" />
            <span><strong>Referencial.</strong> Ordena tus documentos para el F29; valida los montos con tu contador antes de declarar.</span>
        </p>

        @include('filament.clusters.contabilidad.selector-periodo', ['periodos' => $periodos, 'actual' => $r['periodo']])

        <div class="ct-desk">
            <section class="ct-sheet ct-f29" aria-labelledby="f29-titulo">
                <header class="ct-f29-head">
                    <div>
                        <h2 id="f29-titulo" class="ct-sheet-title">IVA de {{ $nombrePeriodo }}</h2>
                        <p class="ct-f29-status">
                            @if ($declaracion)
                                <span class="ct-chip is-ok">{{ \App\Models\Contabilidad\Declaracion::ESTADOS[$declaracion->estado] }}</span>
                                @if ($declaracion->folio) Folio {{ $declaracion->folio }}. @endif
                                @if ($declaracion->fecha_declaracion) Declarado el {{ $declaracion->fecha_declaracion->format('d-m-Y') }}. @endif
                            @elseif (! $esPasado)
                                <span class="ct-chip is-info">En curso</span>
                                Se declara en {{ \Illuminate\Support\Str::of($r['vencimiento']->locale('es')->monthName)->lower() }}, hasta el {{ $diasSemana[$r['vencimiento']->dayOfWeek] }} {{ $r['vencimiento']->format('d-m-Y') }}.
                            @elseif ($dias < 0)
                                <span class="ct-chip is-bad">Vencido</span>
                                Venció el {{ $r['vencimiento']->format('d-m-Y') }}.
                            @else
                                <span class="ct-chip is-warn">Por declarar</span>
                                Vence el {{ $diasSemana[$r['vencimiento']->dayOfWeek] }} {{ $r['vencimiento']->format('d-m-Y') }}{{ $dias === 0 ? ', hoy' : ', en '.$dias.' '.($dias === 1 ? 'día' : 'días') }}. Confirma la fecha en sii.cl.
                            @endif
                        </p>
                    </div>
                    <div class="ct-f29-result">
                        <span class="ct-f29-result-label">{{ $r['total_a_pagar'] > 0 ? 'A pagar' : ($r['remanente_siguiente'] > 0 ? 'Remanente' : 'A pagar') }}</span>
                        <span class="ct-f29-result-amount">{{ $clp($r['total_a_pagar'] > 0 ? $r['total_a_pagar'] : $r['remanente_siguiente']) }}</span>
                    </div>
                </header>

                @if ($r['sin_movimiento'])
                    <p class="ct-f29-empty">Sin documentos en este período. El F29 se declara igual, en cero, mientras la empresa tenga inicio de actividades.</p>
                @endif

                <dl class="ct-f29-lines">
                    <div class="ct-f29-group">Débito fiscal</div>
                    <div class="ct-f29-line"><dt>IVA de facturas emitidas <small>{{ $r['ventas']['facturas']['cantidad'] }} doc.</small></dt><dd>{{ $clp($r['ventas']['facturas']['iva']) }}</dd></div>
                    <div class="ct-f29-line"><dt>IVA de boletas emitidas <small>{{ $r['ventas']['boletas']['cantidad'] }} doc.</small></dt><dd>{{ $clp($r['ventas']['boletas']['iva']) }}</dd></div>
                    @if ($r['ventas']['notas_credito']['cantidad'] > 0)
                        <div class="ct-f29-line"><dt>Menos notas de crédito emitidas <small>{{ $r['ventas']['notas_credito']['cantidad'] }} doc.</small></dt><dd>−{{ $clp($r['ventas']['notas_credito']['iva']) }}</dd></div>
                    @endif
                    <div class="ct-f29-line is-subtotal"><dt><span class="ct-f29-code" title="Código del F29">538</span> Total débitos</dt><dd>{{ $clp($r['debito']) }}</dd></div>

                    <div class="ct-f29-group">Crédito fiscal</div>
                    <div class="ct-f29-line"><dt>IVA de facturas recibidas <small>{{ $r['compras']['facturas']['cantidad'] }} doc.</small></dt><dd>{{ $clp($r['compras']['facturas']['iva']) }}</dd></div>
                    @if ($r['compras']['notas_credito']['cantidad'] > 0)
                        <div class="ct-f29-line"><dt>Menos notas de crédito recibidas</dt><dd>−{{ $clp($r['compras']['notas_credito']['iva']) }}</dd></div>
                    @endif
                    <div class="ct-f29-line"><dt><span class="ct-f29-code" title="Código del F29">504</span> Remanente del mes anterior</dt><dd>{{ $clp($r['remanente_anterior']) }}</dd></div>
                    <div class="ct-f29-line is-subtotal"><dt><span class="ct-f29-code" title="Código del F29">537</span> Total créditos</dt><dd>{{ $clp($r['total_creditos']) }}</dd></div>

                    <div class="ct-f29-group">Resultado</div>
                    @if ($r['remanente_siguiente'] > 0)
                        <div class="ct-f29-line"><dt><span class="ct-f29-code" title="Código del F29">77</span> Remanente para el mes siguiente</dt><dd>{{ $clp($r['remanente_siguiente']) }}</dd></div>
                    @else
                        <div class="ct-f29-line"><dt><span class="ct-f29-code" title="Código del F29">89</span> IVA determinado</dt><dd>{{ $clp($r['iva_determinado']) }}</dd></div>
                    @endif
                    @if ($r['retencion_honorarios'] > 0)
                        <div class="ct-f29-line"><dt>Retención de boletas de honorarios <small>{{ $r['compras']['honorarios']['cantidad'] }} doc.</small></dt><dd>{{ $clp($r['retencion_honorarios']) }}</dd></div>
                    @endif
                    <div class="ct-f29-line">
                        <dt>PPM @if ($r['ppm_tasa'] !== null)<small>{{ rtrim(rtrim(number_format($r['ppm_tasa'], 3, ',', '.'), '0'), ',') }} % de {{ $clp($r['ppm_base']) }}</small>@endif</dt>
                        <dd>{{ $r['ppm'] !== null ? $clp($r['ppm']) : 'Pregunta la tasa a tu contador' }}</dd>
                    </div>
                    <div class="ct-f29-line is-total"><dt>Total a pagar</dt><dd>{{ $clp($r['total_a_pagar']) }}</dd></div>
                </dl>
                <p class="ct-f29-foot">Los números de casilla corresponden al formulario F29; revísalos en sii.cl antes de transcribir.</p>
            </section>

            <aside class="ct-sheet ct-todo" aria-labelledby="pendientes-titulo">
                <h2 id="pendientes-titulo" class="ct-sheet-title">Por resolver</h2>
                @forelse ($pendientes as $aviso)
                    <article @class(['ct-todo-item', 'is-urgent' => $aviso['urgente']])>
                        <h3>{{ $aviso['titulo'] }}</h3>
                        <p>{{ $aviso['detalle'] }}</p>
                        <div class="ct-todo-meta">
                            @if ($aviso['monto'] !== null)
                                <span class="ct-todo-amount">{{ $clp($aviso['monto']) }}</span>
                            @endif
                            @if ($aviso['url'])
                                <a href="{{ $aviso['url'] }}" wire:navigate class="ct-todo-link">Revisar</a>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="ct-todo-empty">Nada pendiente. Todos los cobros tienen documento y los F29 anteriores están marcados.</p>
                @endforelse
            </aside>
        </div>

        <section class="ct-sheet" aria-labelledby="libros-titulo">
            <h2 id="libros-titulo" class="ct-sheet-title">Compras y ventas de {{ $nombrePeriodo }}</h2>
            <div class="ct-cv">
                @foreach ([['Ventas', $r['ventas'], ['facturas' => 'Facturas', 'facturas_exentas' => 'Facturas exentas', 'boletas' => 'Boletas', 'notas_credito' => 'Notas de crédito']], ['Compras', $r['compras'], ['facturas' => 'Facturas', 'facturas_exentas' => 'Facturas exentas', 'boletas' => 'Boletas', 'honorarios' => 'Boletas de honorarios', 'notas_credito' => 'Notas de crédito', 'sin_documento' => 'Sin documento']]] as [$titulo, $grupo, $filas])
                    <table class="ct-cv-table">
                        <caption>{{ $titulo }}</caption>
                        <thead><tr><th scope="col">Tipo</th><th scope="col">Doc.</th><th scope="col">Neto</th><th scope="col">IVA</th><th scope="col">Total</th></tr></thead>
                        <tbody>
                            @foreach ($filas as $clave => $etiqueta)
                                @continue($grupo[$clave]['cantidad'] === 0 && ! in_array($clave, ['facturas', 'boletas'], true))
                                <tr @class(['is-zero' => $grupo[$clave]['cantidad'] === 0])>
                                    <th scope="row">{{ $etiqueta }}</th>
                                    <td>{{ $grupo[$clave]['cantidad'] }}</td>
                                    <td>{{ $clp($grupo[$clave]['neto']) }}</td>
                                    <td>{{ $clp($grupo[$clave]['iva']) }}</td>
                                    <td>{{ $clp($grupo[$clave]['total']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endforeach
            </div>
        </section>
    </div>
</x-filament-panels::page>
