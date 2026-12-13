# 01 — Acceso y usuarios
Última revisión: 2026-12-12 · Estado: ✅ (sin roles)

## Objetivo
Controlar quién entra al panel de administración y mostrar el estado de las conexiones.

## Actores
Administrador (usuario con `activo = true`), socio (alta por consola).

## Requisitos
| ID | El sistema debe… | Estado | Verificación |
|---|---|---|---|
| ACC-01 | Redirigir a los visitantes sin sesión al inicio de sesión de `/admin`. | ✅ | AdminUiTest: guests_are_redirected_to_the_existing_login |
| ACC-02 | Permitir el acceso al panel solo a usuarios activos; un usuario inactivo no puede entrar ni leer el catálogo privado ni la vista previa. | ✅ | AdminPanelTest: active_administrator_can_open_the_content_screens; SharedCatalogTest: guest_and_inactive_account_cannot_read_private_catalog_or_preview |
| ACC-03 | Dar de alta a un socio con `clicktap:create-partner correo --name=`, pidiendo una contraseña oculta de al menos 12 caracteres, sin modificar cuentas existentes y exigiendo terminal interactiva. | 🟡 | Sin prueba automática (comando probado a mano). |
| ACC-04 | Mostrar en la barra superior el estado de conexión: worker de publicación y, según el modo, la sincronización con Supabase o la base de datos del servidor (con aviso si no responde). | ✅ | PublicacionesSitioTest: connection_button_shows_the_queue_and_worker_signal, connection_button_level_follows_worker_queue_and_failures; OwnDatabaseModeTest |
| ACC-05 | Ofrecer cerrar sesión y ver nombre y correo desde el avatar de la barra superior. | 🟡 | Manual. |
| ACC-06 | Usar el mismo panel Filament para el resumen y las pantallas de contenido, con navegación plana. | ✅ | AdminUiTest: dashboard_uses_the_same_filament_panel_as_content_screens, top_bar_displays_five_sections_without_removed_screens |
| ACC-08 | Usar la identidad visual celeste de clicktap.app (azul #1559EE, tinta #141821), con la marca «clicktap.» grande y una barra superior centrada en lugar de menú lateral: iconos propios, una píldora que se desliza a la sección abierta y un resalte que sigue al cursor. En pantallas de menos de 1024 px las secciones van abajo. | ✅ / 🟡 | AdminUiTest: theme_css_uses_the_clicktap_celeste_palette_and_top_bar_rules, top_bar_displays_five_sections_without_removed_screens; animación y móvil, manual. |
| ACC-10 | Tener como máximo cinco secciones (Inicio, Clientes, Páginas, Inventario y Finanzas); una vista nueva entra dentro de una. Finanzas se divide en Impuestos, Movimientos, Libros y Ajustes (incluye Precios). | ✅ | AdminUiTest: top_bar_displays_five_sections_without_removed_screens, finance_views_are_grouped_in_four_tabs |
| ACC-09 | Precargar la vista al pasar el cursor sobre la barra de vistas y las pestañas de un clúster, para que el clic la muestre sin esperar al servidor; la lista de Páginas muestra 12 tarjetas por vista (12, 24 o 48). | 🟡 | Manual (2026-12-12: una sola petición al pasar el cursor, ninguna al hacer clic y cambio de vista de 24 ms). |
| ACC-07 | Registrar qué socio hizo cada cambio compartido. | ✅ | SharedCatalogTest: partners_share_clients_and_locales_and_changes_record_the_actor |

## Reglas de negocio
- No hay roles: todo usuario activo ve y modifica todo. Los roles propietario/editor y solo lectura son un requisito futuro (PEN-02).
- Las pruebas fuerzan la conexión de cuentas a la base de pruebas (`tests/TestCase.php`) y no necesitan parámetros extra para no tocar Supabase (OPE-05).

## Limitaciones y pendientes
Roles y propiedad (PEN-02); prueba automática del alta de socios.
