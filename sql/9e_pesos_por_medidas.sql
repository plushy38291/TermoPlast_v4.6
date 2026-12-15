-- ============================================================
--  9e_pesos_por_medidas.sql — Recalcula el plástico de los pedidos
--  con los pesos nuevos por pieza, calculados desde las medidas de
--  referencia (config/catalogo.php) y la densidad del HDPE:
--    llavero 50×30×4 mm  →  6 g   ·  portavasos Ø100×5 mm  →  38 g
--    maceta Ø100/75×90 mm (pared 3, fondo 4)  →  88 g
--  Se puede correr más de una vez (siempre deja el mismo resultado).
-- ============================================================
SET NAMES utf8mb4;
UPDATE pedidos p
  INNER JOIN disenos d ON d.id = p.diseno_id
  SET p.gramos_totales = p.cantidad * CASE d.tipo_objeto
        WHEN 'llavero'    THEN 6
        WHEN 'portavasos' THEN 38
        WHEN 'maceta'     THEN 88
        ELSE p.gramos_totales / GREATEST(p.cantidad, 1)
      END;
