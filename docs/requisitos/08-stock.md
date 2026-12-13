# 08 — Inventario (stock, ventas y pedidos)
Última revisión: 2026-12-12 · Estado: ✅

## Objetivo
Controlar en una sola vista, **Inventario**, los productos, las compras, las ventas de terreno, los pedidos o reservas, los chips apartados y la fabricación de acrílicos, con costos y stock siempre trazables. Reemplaza las antiguas vistas Stock de tarjetas (con sus pestañas Inventario, Pedidos y reservas, Producción e Historial) y Ventas.

## Actores
Administrador. Fachadas: `BusinessLedger` (operaciones) e `InventoryBoard` (lecturas de la vista).

## Requisitos
| ID | El sistema debe… | Estado | Verificación |
|---|---|---|---|
| STK-01 | Registrar productos con nombre, SKU único, tipo (terminado/insumo), si es vendible, precio y mínimo de alerta. | 🟡 | Manual. |
| STK-02 | Registrar una compra (producto, cantidad, costo total, pagado, proveedor, documento, fecha) que suma stock y caja una sola vez. | ✅ | StockPurchasesTest: product_purchase_and_payment_flow_records_stock_and_cash_once |
| STK-03 | Registrar el pago de una compra pendiente y rechazar un sobrepago; un costo desconocido no se informa como gratis. | ✅ | StockPurchasesTest: unknown_cost_is_not_reported_as_free_and_overpayment_is_rejected |
| STK-04 | Mostrar un error y no cambiar stock ni caja ante una compra inválida. | ✅ | StockPurchasesTest: invalid_purchase_shows_an_error_and_does_not_change_stock_or_cash |
| STK-05 | Crear pedidos/reservas (producto vendible, cantidad, precio, cliente, canal, folio, abono inicial a caja) y revertir la reserva si el abono inicial es excesivo. | ✅ | StockPurchasesTest: excessive_initial_payment_rolls_back_the_reservation |
| STK-06 | Entregar, abonar, cancelar o reembolsar un pedido manteniendo separados stock y caja. | ✅ | BusinessLedgerTest: reservation_delivery_payment_and_purchase_payment_keep_stock_and_cash_separate |
| STK-07 | Derivar con exactitud el estado de pago de un pedido. | ✅ | BusinessLedgerTest: order_payment_status_is_accurately_derived |
| STK-08 | Rechazar reservas por encima del stock disponible y señalar costos desconocidos. | ✅ | BusinessLedgerTest: over_reservation_and_unknown_costs_are_rejected_or_flagged |
| STK-09 | Apartar chips para producción una sola vez, liberarlos a venta libre y registrar acrílicos terminados consumiendo 1 acrílico base + 1 chip apartado por unidad, con costo de impresión opcional (pagado o pendiente). | ✅ | BusinessLedgerTest: chips_are_aparted_once_and_acrylic_production_carries_real_costs |
| STK-10 | Ajustar inventario con sentido y motivo obligatorios (conteo, defecto, rotura), actualizando stock y movimientos. | ✅ | BusinessLedgerTest: inventory_adjustments_require_reason_and_update_stock_and_movements |
| STK-11 | Cargar el inventario inicial (50 tarjetas, 20 acrílicos, 50 chips, 20 reservados). | ✅ | BusinessLedgerTest: load_initial_inventory_sets_up_exact_50_cards_20_acrylics_and_50_chips_with_20_earmarked (cifras por conciliar) |
| STK-12 | Paginar Movimientos de a 10, buscar en los registros antiguos antes de paginar y conservar el filtro y la búsqueda al volver a la vista. | ✅ | InventarioTest: movements_page_by_10_and_search_reaches_older_rows_before_paging; StockPurchasesTest: stock_filters_survive_switching_sections, search_reaches_old_purchases_orders_and_movements_before_pagination |
| STK-13 | Reutilizar lecturas en caché (5 min), invalidarlas tras cada operación y permitir actualizarlas a pedido con el botón junto a «Al día HH:MM». La lectura se guarda serializada y se restaura permitiendo solo colecciones y filas de consulta, porque las cachés rechazan objetos (`cache.serializable_classes`); si algo no se puede restaurar, se vuelve a leer en vez de fallar. | ✅ | StockPurchasesTest: cached_reads_are_reused_and_invalidated_after_a_purchase; InventoryReadCacheTest |
| STK-14 | Mostrar en la fila del producto «Bajo el mínimo de N» y la cifra en ámbar cuando las unidades libres llegan al mínimo de aviso. | ✅ | InventarioTest: price_and_low_stock_alert_are_edited_from_the_product_detail |
| STK-15 | Abrir Inventario y Contabilidad en el panel; el menú muestra «Inventario» y ya no «Stock de tarjetas» ni «Ventas». | ✅ | AdminUiTest: stock_tarjetas_and_contabilidad_screens_load_in_admin_panel, sidebar_displays_flat_navigation_without_removed_screens |
| STK-16 | Portada «Inicio»: «Se está acabando» (agotados, bajo el mínimo o con 14 días o menos, hasta 5, con compra sugerida y botón Comprar o Fabricar) y «Por resolver». | ✅ | InventarioTest: shelf_pending_list_and_single_feed_show_stock_sales_orders_and_purchases, price_and_low_stock_alert_are_edited_from_the_product_detail |
| STK-17 | Reunir en «Por resolver» las ventas en preparación, los pedidos por entregar y las compras por pagar, cada uno con su acción directa. | ✅ | InventarioTest: shelf_pending_list_and_single_feed_show_stock_sales_orders_and_purchases |
| STK-18 | Reunir en un solo registro «Movimientos» las ventas, pedidos, compras, fabricación y ajustes por día, con filtros por tipo y búsqueda por cliente, producto o proveedor; cada fila muestra su efecto en unidades y en dinero y abre el detalle de la venta, del pedido o del producto. | ✅ | InventarioTest: shelf_pending_list_and_single_feed_show_stock_sales_orders_and_purchases; StockPurchasesTest: product_purchase_and_payment_flow_records_stock_and_cash_once |
| STK-19 | Fabricar acrílicos desde una herramienta que muestra la receta y el máximo posible, y apartar en el mismo paso los chips libres que falten; si no alcanza, no cambia nada. | ✅ | InventarioTest: fabricating_sets_aside_missing_chips_in_the_same_step |
| STK-20 | Cada producto e insumo tiene una ficha con dirección propia (`?item=`): desglose, precio y mínimo editables, herramientas, y pestañas Ventas, Compras y Movimientos paginadas de a 10. | ✅ | InventarioTest: price_and_low_stock_alert_are_edited_from_the_product_detail, each_product_projects_days_left_reorder_and_profit_only_with_enough_data |
| STK-21 | Desde el detalle de un pedido, registrar abonos (sin superar el saldo), devolver lo abonado, cancelarlo y entregarlo. | ✅ | InventarioTest: the_order_modal_takes_payments_refunds_cancels_and_delivers |
| STK-22 | Redirigir las direcciones antiguas `/admin/ventas` (con su `?venta=`) y `/admin/stock-tarjetas` a Inventario. | ✅ | InventarioTest: old_sales_and_stock_addresses_lead_to_the_inventory |
| STK-23 | Mostrar la vista en móvil con el estante apilado y las acciones Compra, Fabricar, Más y Venta fijas abajo. | 🟡 | Manual (revisado a 1440 y 375 px el 2026-12-12). |
| STK-24 | Al abrir un pedido o una venta, mostrar «Abriendo…» mientras carga; los formularios de acción se abren por delante del detalle. | 🟡 | Manual. |
| STK-25 | Paginar «Por resolver» de a 5. Botones y controles de al menos 44 px; en móvil, «Venta» a todo el ancho fija abajo y la hamburguesa antes del título. | 🟡 | Manual. |
| STK-26 | Catálogos «Productos» e «Insumos» con búsqueda, orden (se acaba antes o nombre) y 12 por página. | ✅ | InventarioTest: each_product_projects_days_left_reorder_and_profit_only_with_enough_data (búsqueda); paginado manual |
| STK-27 | Calcular con los últimos 30 días: para cuántos días alcanza, cuánto pedir para cubrir un mes y la ganancia por unidad y total. Con menos de 3 unidades usadas se muestra «Pocos datos»; si falta algún costo, «Sin costo». | ✅ | InventarioTest: each_product_projects_days_left_reorder_and_profit_only_with_enough_data |

## Reglas de negocio
- Toda operación lleva clave de idempotencia.
- El stock **nunca** se decide desde la copia local (puede atrasarse hasta 20 minutos).
- Un costo desconocido es «desconocido», no cero.

## Limitaciones y pendientes
Conciliar cifras iniciales (STK-11); refactor de `BusinessLedger` por áreas (PEN-09).

Con Supabase remoto (unos 200 ms por consulta), cargar la vista tarda varios segundos la primera vez, y abrir un pedido o una venta vuelve a leer lo que haya salido de la caché (5 min). La primera vez que se abre una pestaña de una ficha también consulta.
