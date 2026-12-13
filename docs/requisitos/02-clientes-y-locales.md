# 02 — Clientes y locales
Última revisión: 2026-12-12 · Estado: ✅

## Objetivo
Registrar las personas y negocios a los que se les vende una tarjeta y asociarlos a una página. Clientes y locales se gestionan en una sola vista, «Clientes»: tarjetas por cliente y detalle en modal.

## Actores
Administrador.

## Requisitos
| ID | El sistema debe… | Estado | Verificación |
|---|---|---|---|
| CLI-01 | Registrar un cliente con nombre (obligatorio), persona de contacto, teléfono, correo y notas internas. | ✅ | LocalManualEntryTest: customer_creation_validates_manual_fields |
| CLI-02 | Buscar con un solo campo por cliente, contacto, teléfono, correo, nombre de local o dirección, y filtrar con chips (con su conteo): Incompletos (sin contacto o sin teléfono), Por vender (alguna página por vender), Sin locales y Locales sin cliente; la búsqueda se combina con el chip. | ✅ | ClientesUnificadosTest: filters_and_search_cover_contact_and_locals |
| CLI-03 | Avisar en la tarjeta qué falta («Falta teléfono», «Falta contacto y teléfono») y ofrecer en el detalle «Añadir …» en vez de «Editar contacto» mientras falte. | ✅ | ClientesUnificadosTest: a_client_is_created_and_its_contact_edited_inside_the_modal |
| CLI-04 | Mostrar en cada tarjeta los locales del cliente (hasta 3 y «+N») con el color del estado de su página (Vendida, Por vender, Rechazada, Sin página), cuántos locales tiene y cuánto ha comprado. | ✅ | ClientesUnificadosTest: clients_show_their_locals_with_page_state_and_missing_contact, confirmed_purchases_appear_on_the_card_and_in_the_detail |
| CLI-05 | Crear un local con cliente (que puede crearse en el mismo formulario), nombre interno, dirección operativa y notas. | ✅ | LocalManualEntryTest: administrator_can_type_a_new_customer_and_address_without_leaving_the_local_form |
| CLI-06 | Asignar a un local existente un cliente y una dirección manual. | ✅ | LocalManualEntryTest: existing_local_can_be_assigned_a_customer_and_a_manual_address |
| CLI-07 | Listar locales con su cliente («Sin asignar» si no tiene), la dirección completa («Sin completar» si falta) y la página asociada. La lista de locales ya no está en el menú; sigue disponible por URL. | ✅ | ResponsiveContentTablesTest: locals_show_full_addresses_and_missing_relations |
| CLI-08 | Autorizar la creación de clientes según la política; un usuario sin permiso no puede crearlos. | ✅ | LocalManualEntryTest: customer_creation_respects_authorization |
| CLI-09 | Impedir que un formulario antiguo de cliente o local sobrescriba el cambio de otro socio (control de revisión), también en la edición dentro del detalle. | ✅ | SharedCatalogTest: stale_client_form_cannot_overwrite_another_partner, stale_local_form_cannot_overwrite_another_partner; ClientesUnificadosTest: a_stale_edit_does_not_overwrite_another_partner |
| CLI-10 | Abrir el detalle de un cliente al tocar su tarjeta (modal; hoja inferior en móvil; ← → y Esc; enlace `?cliente=`) con contacto (teléfono y correo como enlaces), notas, locales y compras confirmadas con su total. | ✅ | ClientesUnificadosTest: confirmed_purchases_appear_on_the_card_and_in_the_detail |
| CLI-11 | Crear un cliente y editar su contacto dentro del modal, validando nombre obligatorio y correo. | ✅ | ClientesUnificadosTest: a_client_is_created_and_its_contact_edited_inside_the_modal |
| CLI-12 | Agregar y editar locales del cliente dentro del detalle; no permite editar un local de otro cliente. | ✅ | ClientesUnificadosTest: locals_are_added_and_edited_from_the_client_detail |
| CLI-13 | Asignar un local sin cliente desde su tarjeta con el selector común, que también permite crear el cliente escribiendo su nombre. | ✅ | ClientesUnificadosTest: an_orphan_local_is_assigned_and_a_client_can_be_created_from_its_selector |
| CLI-14 | Desde un local sin página, abrir «Crear página» ya asociada a ese local (con su nombre precargado); si el local ya tiene página, se rechaza. Desde un local con página, abrir su detalle en Páginas. | ✅ | ClientesUnificadosTest: a_page_can_be_created_for_an_existing_local_without_one |
| CLI-15 | Verse completa en escritorio y en 375 px: barra de una fila con búsqueda e íconos, tarjetas en una columna y detalle como hoja inferior. | 🟡 | Manual (revisado en escritorio y 375 px el 2026-12-12). |

## Reglas de negocio
- El cliente es **opcional** para crear páginas (páginas demo y de ruta).
- Un local tiene una sola página (`pagina`); la restricción no está comprobada en la base de datos.

## Limitaciones y pendientes
Unicidad local → página sin restricción en BD; portal del cliente (PEN-01). Cada apertura del detalle vuelve a consultar la lista y los conteos, lo que con Supabase remoto tarda unos segundos.
