# 07 — Ventas en terreno
Última revisión: 2026-12-12 · Estado: ✅

## Objetivo
Registrar la venta en terreno de tarjetas Google (NFC y NFC + QR) y acrílicos personalizados, descontar stock y marcar la página como vendida.

## Actores
Administrador.

## Requisitos
| ID | El sistema debe… | Estado | Verificación |
|---|---|---|---|
| VEN-01 | Crear una venta en borrador con cliente, local (opcional) y uno o varios productos, cada uno con su combo o con cantidad y total libres («Otra»): Tarjeta Google NFC y Tarjeta Google NFC + QR (1 × $15.000, 2 × $20.000) y Acrílico personalizado (1 × $20.000, 2 × $35.000). Al reabrir el borrador se recupera lo elegido. | ✅ | PageSaleFromDetailTest: a_custom_quantity_draft_is_saved_and_reopened_with_the_same_lines |
| VEN-02 | Al confirmar, validar que la cantidad sea la suma de los ítems, que los ítems sean de productos de venta en terreno (`TAR-GOOGLE`, `TAR-GOOGLE-QR`, `ACR-PERSONALIZADO`) y que el total sea Σ cantidad × precio. | ✅ | BusinessLedgerTest: over_reservation_and_unknown_costs_are_rejected_or_flagged |
| VEN-03 | Confirmar la venta reservando y entregando por ítem (descuenta stock, canal «directo»), marcando la venta como confirmada y la página como Vendida, **una sola vez** aunque se repita. | ✅ | BusinessLedgerTest: confirming_a_linked_sale_marks_the_page_sold_once |
| VEN-04 | Bloquear la confirmación, antes de tocar el stock, si la página vinculada fue rechazada. | ✅ | BusinessLedgerTest: confirming_a_rejected_page_is_blocked_before_stock_changes |
| VEN-05 | Eliminar solo borradores y liberar la página vinculada. | ✅ | InventarioTest: a_field_sale_is_created_saved_and_confirmed_in_the_inventory_modal |
| VEN-06 | «Cliente no continúa»: un borrador pasa a rechazada conservando su historial y encolando el retiro, sin cambiar stock. | ✅ | SaleRejectionTest: rejecting_a_draft_preserves_its_history_and_queues_removal_without_stock_changes |
| VEN-07 | En una venta confirmada, pasar a «cancelación pendiente» y exigir resolución financiera y física por separado (no revierte stock automáticamente). | ✅ | SaleRejectionTest: a_confirmed_sale_requires_separate_financial_and_physical_resolution |
| VEN-08 | Crear la venta con «Registrar venta» en Inventario y trabajarla en un modal (cliente, local, productos, guardar, confirmar, eliminar, página, boleta y «Cliente no continúa»); los borradores aparecen en «Por resolver» y las cerradas en Movimientos. La antigua vista Ventas ya no existe. | ✅ | InventarioTest: a_field_sale_is_created_saved_and_confirmed_in_the_inventory_modal |
| VEN-10 | Ofrecer en el catálogo la «Tarjeta Google NFC + QR» (`TAR-GOOGLE-QR`) con stock propio y renombrar «Tarjeta Google» a «Tarjeta Google NFC» sin tocar su stock ni su historial. | ✅ | PageSaleFromDetailTest: catalog_offers_nfc_nfc_qr_and_acrylic_and_renames_the_legacy_card |
| VEN-11 | Exigir para confirmar el nombre del cliente, al menos un producto y stock libre suficiente; si falta algo no se confirma ni se descuenta nada. | ✅ | PageSaleFromDetailTest: confirming_needs_a_product_and_a_customer_and_enough_stock |
| VEN-09 | Mostrar en cada venta confirmada su documento tributario vigente o el atajo «Registrar boleta», que abre el formulario contable precargado (CON-16). | 🟡 | PanelContableTest: a_sale_can_be_turned_into_a_receipt (formulario); la columna de la lista, manual. |

## Reglas de negocio
- Toda operación de stock lleva clave de idempotencia.
- La cancelación de una venta confirmada requiere conciliación manual.

## Limitaciones y pendientes
Los combos de precio van fijos en `FieldSaleService::PRODUCTS`, no en Configuración de precios (PEN-03). La carga inicial de inventario solo considera `TAR-GOOGLE` (PEN-30).
