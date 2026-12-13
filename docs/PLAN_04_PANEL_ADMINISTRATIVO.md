# Plan 04 — Panel administrativo de ClickTap

Fecha: 2026-12-12 · Rama: `produccion-vps`

## 1. Identidad visual (hecho)
El panel adopta la estética de clicktap.app:
- **Color:** azul #1559EE como único acento; tinta #141821 para texto; superficies celeste #EDF2FB y niebla #F5F7FB; líneas finas en lugar de sombras.
- **Tipo:** Inter, titulares 850 con tracking negativo, cifras tabulares en montos.
- **Forma:** radios de 9 px (controles) y 14 px (hojas); filas y hojas tipo libro en vez de tarjetas genéricas.
- **Menú lateral:** marca «clicktap.» que se contrae a «c.», indicador que se desliza al ítem activo, cajón cerrado al cargar en móvil.
- Tokens en `src/resources/css/filament/admin/tokens.css`; reglas en `theme.css`.

## 2. Agrupación del menú
| Grupo | Pantallas |
|---|---|
| Operación | Resumen, Páginas, Clientes, Locales, Ventas, Stock, Publicaciones |
| Administración | Contabilidad (IVA y F29, Documentos, Cobros y pagos, Libros, Balance, Terceros, Plan de cuentas, Caja y márgenes), Precios |

Regla: lo que se usa a diario en terreno va en Operación; lo que se revisa una vez al mes, en Administración, dentro de clústeres con pestañas para no alargar el menú.

## 3. Fluidez (objetivo: ninguna espera > 1 s)
- Navegación SPA de Filament con barra de progreso azul; sin pantallas de carga completas.
- Medición en desarrollo (Docker en Windows + Supabase remoto): 0,5–1,4 s por página, dominado por la latencia a Supabase. En el VPS con base local se espera bastante menos; **medir con la imagen de producción antes de abrir** (PEN-15).
- Siguientes pasos: precarga al pasar el cursor (`wire:navigate.hover`), caché de los totales del resumen, índices en `contabilidad_documentos(periodo_iva)` si crece el volumen.

## 4. Contabilidad hacia el SII
| Fase | Qué | Estado |
|---|---|---|
| 1 | Registro manual de documentos, asientos automáticos, libros, balance, IVA de apoyo al F29, pendientes, CSV | Hecho |
| 2 | Importar el Registro de Compras y Ventas desde sii.cl (CSV) para no tipear compras | PEN-25 |
| 3 | Emitir boletas y facturas por API de un proveedor DTE desde la venta confirmada | PEN-26 |
| 4 | Conciliar la cartola de Mercado Pago con cobros y pagos | PEN-10 |
| 5 | Borrador del F29 listo para transcribir y recordatorio del vencimiento | Pendiente |

El panel nunca declara por sí solo: prepara, el contador valida y la declaración se hace en sii.cl.

## 5. Ideas para el panel
- **Resumen como bandeja de trabajo:** ventas sin boleta, F29 por vencer, páginas por publicar, stock bajo (PEN-17).
- **Venta → boleta en un paso** cuando exista el proveedor DTE.
- **Roles** propietario / socio / solo lectura, con Contabilidad restringida (PEN-02).
- **Mantención mensual:** usar la tabla `cobros` para cobrar la suscripción de las páginas y que el cobro genere su documento.
- **Búsqueda global** (Ctrl+K) por cliente, local, folio o RUT.
- **Páginas:** reemplazar las tarjetas de estado por un filtro segmentado.
