# 09 — Contabilidad
Última revisión: 2026-12-12 · Estado: ✅ / 🟡 caja

## Objetivo
Ordenar la información tributaria de ClickTap SpA (RUT 78.558.369-8) para el contador: registrar cada documento una sola vez, generar el libro diario automáticamente, ver libros, balance y el IVA mensual como apoyo al F29, y avisar lo que falta resolver. **No reemplaza la revisión del contador ni la declaración en sii.cl.** También conserva la caja operativa del negocio (caja, márgenes y simulador).

## Actores
Socio activo (hoy no hay roles: ver PEN-02). Servicios: `LibroContable` (registro y asientos), `CalculadoraIva`, `ReportesContables`, `ExportadorCsv`, `ValidadorRut`; caja operativa: `BusinessLedger`.

## Navegación
Clúster «Contabilidad» (grupo Administración) con pestañas superiores: IVA y F29 (`/admin/contabilidad/resumen`, entrada por defecto), Documentos, Cobros y pagos, Libro diario, Libro mayor, Balance, Clientes y proveedores, Plan de cuentas y Caja y márgenes (`/admin/contabilidad/caja`). Mientras la base no tenga las tablas contables, solo se muestra Caja y márgenes.

## Requisitos

### Registro
| ID | El sistema debe… | Estado | Verificación |
|---|---|---|---|
| CON-01 | Registrar movimientos de caja (ingreso/egreso, categoría, monto, fecha, descripción, comprobante), por ejemplo el aporte inicial o la publicidad. | 🟡 | Cubierto indirectamente en BusinessLedgerTest; sin prueba específica de movimientos manuales. |
| CON-02 | Registrar el cobro (abono) de un pedido sin mezclarlo con el stock. | ✅ | BusinessLedgerTest: reservation_delivery_payment_and_purchase_payment_keep_stock_and_cash_separate |
| CON-03 | Pagar una compra a proveedor y rechazar el sobrepago. | ✅ | StockPurchasesTest: unknown_cost_is_not_reported_as_free_and_overpayment_is_rejected |
| CON-04 | Reembolsar una reserva. | 🟡 | Manual. |
| CON-05 | Consultar las finanzas por rango de fechas (`finances(from, to)`). | 🟡 | Manual. |
| CON-06 | Abrir Contabilidad en el panel: `/admin/contabilidad` lleva a IVA y F29, y la caja operativa sigue en «Caja y márgenes». | ✅ | BusinessLedgerTest: administrator_can_open_stock_and_accounting_pages; AdminUiTest: stock_tarjetas_and_contabilidad_screens_load_in_admin_panel |
| CON-08 | Mantener clientes y proveedores con RUT validado por módulo 11, guardado sin puntos y único. | ✅ | LibroContableTest: rut_validation_uses_modulo_11; PanelContableTest: third_parties_need_a_valid_unique_rut |
| CON-09 | Sembrar el plan de cuentas inicial (19 cuentas: caja, banco Mercado Pago, clientes, IVA crédito y débito, anticipos, retención de honorarios, capital, ventas por línea y gastos) sin duplicar al repetirse. | ✅ | LibroContableTest: the_chart_of_accounts_is_seeded_by_the_migration |
| CON-10 | Registrar documentos emitidos (factura, factura exenta, boleta, nota de crédito) y recibidos (además boleta de honorarios y gasto sin documento), con folio, fecha, tercero, cuenta de resultado y período de IVA (por defecto el mes de emisión). | ✅ | LibroContableTest: an_issued_invoice_creates_a_balanced_three_line_entry; PanelContableTest: registering_an_invoice_from_the_form_computes_vat_and_posts_the_entry |
| CON-11 | Calcular los montos: IVA = round(neto × 19 %) en facturas y notas de crédito con IVA; boletas emitidas por su total con IVA incluido; exentos sin IVA; boleta de honorarios con retención según la tasa del año (configurable) y total líquido. El formulario muestra el cálculo antes de guardar. | ✅ | LibroContableTest: fee_receipts_withhold_tax_and_credit_notes_reverse_sales; PanelContableTest: a_sale_can_be_turned_into_a_receipt |
| CON-12 | Rechazar folios repetidos (mismo tipo y dirección; en compras, mismo proveedor), tipos que no corresponden a la dirección, cuentas de clase equivocada y montos en cero, mostrando el error en el campo del formulario. | ✅ | LibroContableTest: duplicate_folios_and_wrong_document_types_are_rejected; PanelContableTest: ledger_rejections_appear_on_the_form_field |
| CON-13 | Registrar cobros y pagos con fecha, monto, medio, cuenta (Caja o Banco), N° de operación y comprobante; asociados a un documento con saldo o sin documento, sin superar el saldo pendiente. | ✅ | LibroContableTest: collecting_an_invoice_marks_it_paid |
| CON-14 | Tratar un cobro sin documento como anticipo de cliente, mostrarlo en pendientes y permitir aplicarlo al registrar la factura o asociarlo después. | ✅ | LibroContableTest: a_collection_without_document_goes_to_customer_advances_and_is_listed_as_pending, invoicing_against_an_advance_moves_it_to_sales_and_output_vat, linking_an_advance_later_moves_it_from_advances_to_receivables; PanelContableTest: an_advance_is_registered_linked_and_a_document_voided_from_the_tables |
| CON-15 | Adjuntar el PDF o la foto de cada documento y comprobante en el disco privado del servidor y descargarlo desde el panel. | 🟡 | Manual (formulario y acción de descarga). |
| CON-16 | Precargar una boleta desde una venta confirmada (`?venta=`), vinculada a la venta. | ✅ | PanelContableTest: a_sale_can_be_turned_into_a_receipt |

### Asientos
| ID | El sistema debe… | Estado | Verificación |
|---|---|---|---|
| CON-17 | Generar el asiento de cada documento y pago en la misma transacción, con numeración correlativa anual, según las reglas: factura emitida (Clientes / Ventas + IVA DF), cobro (Banco o Caja / Clientes), cobro anticipado (Banco / Anticipo), factura contra anticipo (Anticipo / Ventas + IVA DF), factura recibida (Gasto + IVA CF / Proveedores), pago (Proveedores / Banco), honorarios (Honorarios / Retención + Proveedores), nota de crédito emitida (Ventas + IVA DF / Clientes). «Ya lo pagamos/cobramos» genera un solo asiento contra Banco o Caja. | ✅ | LibroContableTest: an_issued_invoice_creates_a_balanced_three_line_entry, a_received_invoice_paid_on_the_spot_debits_expense_and_vat_against_the_bank, fee_receipts_withhold_tax_and_credit_notes_reverse_sales |
| CON-18 | Rechazar asientos que no cuadran o tienen menos de dos líneas, en el servicio y, en PostgreSQL, con un control diferido al confirmar la transacción y un CHECK de una sola columna con monto por línea. | ✅ / 🟡 | LibroContableTest: an_unbalanced_manual_entry_is_rejected (servicio). Control de PostgreSQL verificado a mano en la base del ensayo (2026-12-12). |
| CON-19 | Permitir asientos manuales (ajustes como el capital suscrito) con el total de debe y haber a la vista. | ✅ | LibroContableTest: an_unbalanced_manual_entry_is_rejected |
| CON-20 | No editar ni borrar documentos, pagos ni asientos contabilizados: anular crea el asiento inverso, marca el original como anulado, guarda motivo, fecha y socio, y deja saldo cero. Un cobro aplicado a una factura anulada vuelve a ser anticipo. | ✅ | LibroContableTest: voiding_a_document_creates_the_inverse_entry_and_leaves_zero_balances; PanelContableTest: an_advance_is_registered_linked_and_a_document_voided_from_the_tables |

### Reportes
| ID | El sistema debe… | Estado | Verificación |
|---|---|---|---|
| CON-21 | Mostrar el IVA del período como apoyo al F29: débito (facturas y boletas menos notas de crédito, código 538), crédito del mes, remanente del mes anterior (504), total créditos (537), IVA determinado (89) o remanente para el mes siguiente (77), retención de honorarios, PPM si hay tasa configurada y total a pagar, con el aviso fijo «Referencial: valida con tu contador antes de declarar». | ✅ | LibroContableTest: monthly_vat_summary_matches_the_real_documents; PanelContableTest: every_accounting_screen_loads_with_real_numbers |
| CON-22 | Mostrar la franja de períodos desde el inicio de actividades (o el primer documento) con su estado (Declarado, Por declarar, Vencido, En curso) y abrir por defecto el período más antiguo sin declarar. Vencimiento: día 20 del mes siguiente, corrido al lunes si cae en fin de semana; los feriados no se calculan y la vista pide confirmar en sii.cl. | ✅ | PanelContableTest: the_f29_desk_opens_on_the_oldest_undeclared_period_and_can_be_marked_declared; LibroContableTest: monthly_vat_summary_matches_the_real_documents |
| CON-23 | Marcar el F29 de un período como declarado o declarado y pagado, con folio, fechas y monto, para que deje de aparecer en pendientes. | ✅ | PanelContableTest: the_f29_desk_opens_on_the_oldest_undeclared_period_and_can_be_marked_declared |
| CON-24 | Listar lo que falta resolver: F29 sin declarar de meses anteriores, cobros sin factura (con la advertencia de que en servicios el IVA puede devengarse al cobrar), documentos impagos vencidos (fecha de vencimiento o 30 días) y documentos sin respaldo. | ✅ | PanelContableTest: every_accounting_screen_loads_with_real_numbers; LibroContableTest: an_overdue_invoice_is_pending_for_its_unpaid_balance_only |
| CON-25 | Mostrar el libro diario del período con totales y estado «Cuadra / No cuadra», el libro mayor como cuentas T con saldo inicial y saldo deudor o acreedor, y el balance de comprobación acumulado. | ✅ | PanelContableTest: every_accounting_screen_loads_with_real_numbers |
| CON-26 | Exportar a CSV (separador «;», UTF-8 con BOM, celdas protegidas contra fórmulas) el libro de ventas, el de compras, el diario y el balance. | ✅ / 🟡 | PanelContableTest: the_sales_book_exports_to_csv (ventas); los demás, manual. |
| CON-27 | Cargar los movimientos reales iniciales (factura 3 a BEC, cobro anticipado de BEC por $180.000, factura 127187 de Macro Gráfica, capital suscrito por enterar) solo a pedido y una sola vez: `php artisan db:seed --class=DatosInicialesClickTapSeeder --force`. | ✅ | PanelContableTest: the_initial_data_seeder_loads_the_real_movements_once |
| CON-28 | Guardar en caché por 10 minutos los reportes ya calculados (IVA, períodos, pendientes, libros, balance, declaraciones y documentos de las ventas) e invalidarlos con cada escritura contable al confirmar la transacción, para no repetir consultas remotas al navegar. | ✅ | LibroContableTest: cached_vat_summary_is_refreshed_after_each_ledger_change |
| CON-29 | Guardar en caché las finanzas de «Caja y márgenes» por rango de fechas hasta 5 minutos (una copia por socio) e invalidarlas con cada operación de caja o inventario, para que volver a la pantalla no repita las consultas remotas. | ✅ | StockPurchasesTest: cached_finances_are_reused_and_invalidated_after_a_cash_movement |
| CON-07 | Conciliación contable formal con la cartola de Mercado Pago e importación del Registro de Compras y Ventas del SII. | ❌ | Ver PEN-10 y PEN-25. |

## Reglas de negocio
- Cada documento tributario se registra una sola vez; el asiento nace con él y no se edita.
- Las tasas (IVA 19 %, retención de honorarios por año, PPM) están en `config/clicktap.php` → `contabilidad` y son referenciales: el contador confirma las vigentes.
- Los números de casilla del F29 se muestran como referencia y se piden revisar en sii.cl antes de transcribir.
- Un cobro recibido antes de la factura es un anticipo hasta que se emite el documento.
- El inventario inicial comprado como persona natural antes del inicio de actividades no se asienta hasta que el contador defina su tratamiento.
- Los costos no se inventan: un costo desconocido se muestra como tal (caja operativa).

## Limitaciones y pendientes
Exportación XLSX (requiere aprobar una dependencia), importación del RCV del SII, conciliación con Mercado Pago, feriados en el vencimiento, roles admin/socio (PEN-02) y pruebas específicas de la caja operativa (CON-01, CON-04, CON-05). Ver PEN-10, PEN-25 a PEN-28.
