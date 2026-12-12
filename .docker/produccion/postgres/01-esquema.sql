-- Se ejecuta una sola vez, cuando el volumen de PostgreSQL está vacío.
-- ClickTap guarda sus tablas en el esquema clicktap (DB_SCHEMA), igual que en Supabase.
CREATE SCHEMA IF NOT EXISTS clicktap;
ALTER ROLE CURRENT_USER SET search_path = clicktap, public;
