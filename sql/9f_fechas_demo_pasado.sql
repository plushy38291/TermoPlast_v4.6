-- ============================================================
--  9f_fechas_demo_pasado.sql — Ningún pedido con fecha futura.
--  Los datos demo viejos sumaban días a la fecha de carga y algunos
--  pedidos quedaban "en el futuro" (se veía en listados y exportes).
--  Corre las fechas futuras 30 días hacia atrás. Repetible.
-- ============================================================
UPDATE pedidos SET fecha = DATE_SUB(fecha, INTERVAL 30 DAY) WHERE fecha > NOW();
