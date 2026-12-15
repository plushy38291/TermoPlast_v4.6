-- ============================================================
--  9_svg_semilla.sql
--  Los 4 diseños de ejemplo de 1_termoplast.sql apuntaban a archivos
--  (diseno_1_17897...svg) que NO viajan en el repositorio, por eso el
--  visor mostraba "archivo no disponible". Los apuntamos a un SVG de
--  muestra que sí está en el repo. Solo toca esas filas de semilla.
-- ============================================================
UPDATE `disenos`
SET `archivo_svg` = 'disenos_svg/demo_semilla.svg'
WHERE `id` IN (1, 2, 3, 4)
  AND `archivo_svg` LIKE 'disenos_svg/diseno\_%';
