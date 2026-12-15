-- ============================================================
--  9h_entregas.sql
--  Registro de ENTREGA: un pedido finalizado queda "listo para
--  retirar" hasta que el taller marca que lo entregó.
--  (La app también crea la columna sola si no existe.)
-- ============================================================
ALTER TABLE pedidos ADD COLUMN IF NOT EXISTS entregado_en DATETIME NULL;

-- Datos de demostración: los pedidos finalizados de hace más de 15 días
-- se consideran ya entregados (así la demo no muestra decenas de pedidos
-- "listos para retirar" desde hace meses).
UPDATE pedidos
   SET entregado_en = DATE_ADD(fecha, INTERVAL 3 DAY)
 WHERE estado = 'finalizado' AND entregado_en IS NULL
   AND fecha < (NOW() - INTERVAL 15 DAY);
