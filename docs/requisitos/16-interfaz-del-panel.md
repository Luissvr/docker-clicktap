# 16 — Interfaz común del panel
Última revisión: 2026-12-12 · Estado: ✅

## Objetivo
Que los controles que se repiten en todas las vistas del panel (selectores, barras de filtros) se vean y se comporten igual en escritorio y en móvil.

## Actores
Administrador.

## Requisitos
| ID | El sistema debe… | Estado | Verificación |
|---|---|---|---|
| UI-01 | Usar un solo selector (`x-ct-select`) para filtros y elecciones del panel, con el mismo menú en escritorio y en móvil (hoja inferior), sin el `<select>` nativo del sistema. | ✅ | CtSelectComponentTest: filter_select_wraps_the_shared_selector_and_applies_changes_live |
| UI-02 | Mostrar en el selector cada opción con su texto, una segunda línea opcional y su valor con el tipo original (número o texto). | ✅ | CtSelectComponentTest: it_renders_every_option_with_its_label_hint_and_typed_value |
| UI-03 | Aplicar el cambio al instante en los filtros y de forma diferida cuando la elección se confirma con un botón aparte. | ✅ | CtSelectComponentTest: live_and_deferred_binding_follow_the_live_flag |
| UI-04 | Ofrecer búsqueda dentro del selector cuando tiene más de 8 opciones (o cuando la vista lo pide), sin distinguir tildes. | ✅ | CtSelectComponentTest: search_appears_automatically_with_more_than_eight_options |
| UI-05 | Manejar el selector con teclado (flechas, Inicio, Fin, Enter, Esc, salto por inicial) y abrirlo hacia arriba cuando no hay espacio abajo. | 🟡 | Manual pendiente. |
| UI-06 | Dibujar el menú del selector por encima de todo (barras flotantes, modales, cajas con desborde), alineado al control. | 🟡 | Manual (revisado en escritorio y 375 px el 2026-12-12: sobre la barra de selección flotante). |
| UI-07 | Permitir crear una opción nueva desde el selector escribiendo su nombre, cuando la vista lo ofrece. | ✅ | PublicacionesSitioTest: an_album_can_be_created_from_the_selector_and_pages_removed_from_the_detail |
| UI-08 | Inicio muestra «Por hacer» (pedidos por entregar, saldo por cobrar, ventas sin terminar, compras por pagar y publicaciones fallidas), cada fila lleva a donde se resuelve; sin pendientes dice «Todo al día». | ✅ | DashboardTest |
| UI-09 | Inicio muestra lo vendido y la ganancia del mes, la caja, los productos bajo el mínimo y las páginas por vender y vendidas. Con costos sin registrar, la ganancia dice «Faltan costos». | ✅ | DashboardTest |
| UI-10 | Desde Inicio, «Registrar venta» crea un borrador y lo abre en Inventario. | ✅ | DashboardTest |

## Reglas de negocio
- En móvil, el selector puede reducirse a su ícono (`compact`).
- Las variantes visuales son tres: `field` (con borde), `bare` (dentro de otra caja) y `dark` (sobre la barra de selección oscura).

## Limitaciones y pendientes
Los `Select::make` de los formularios Filament (Contabilidad, Locales, editor de Páginas) siguen con su propio motor y estilos; unificarlos queda pendiente (PEN-29).
