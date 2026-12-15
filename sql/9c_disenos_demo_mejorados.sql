-- ============================================================
--  9c_disenos_demo_mejorados.sql
--  Para bases YA creadas: pone nombres, medidas y dibujos SVG prolijos
--  a los diseños de ejemplo (en una base nueva no hace falta: 1_ y 7_
--  ya los traen). Es seguro correrlo más de una vez.
--  Los archivos SVG nuevos están en disenos_svg/demo_*.svg.
-- ============================================================
SET NAMES utf8mb4;
-- Semillas 1–4 (solo si siguen con los datos de prueba originales).
UPDATE disenos SET nombre='Llavero corazón (borrador)', archivo_svg='disenos_svg/demo_llavero_corazon.svg', tipo_objeto='llavero',
  ancho_mm=40, largo_mm=36, espesor_mm=3, motivo_rechazo='El contorno exterior tiene trazos abiertos. Cerralos y volvé a subir el archivo.', observaciones='Primera versión del corazón'
  WHERE id=1 AND observaciones='awdwadad';
UPDATE disenos SET nombre='Portavasos panal', archivo_svg='disenos_svg/demo_portavasos_hexagonal.svg', tipo_objeto='portavasos',
  ancho_mm=95, largo_mm=95, espesor_mm=4, observaciones='Acabado liso en la cara inferior'
  WHERE id=2 AND observaciones='awdawdawd';
UPDATE disenos SET nombre='Llavero tapita (borrador)', archivo_svg='disenos_svg/demo_llavero_redondo.svg', tipo_objeto='llavero',
  ancho_mm=40, largo_mm=40, espesor_mm=3, motivo_rechazo='El agujero para la argolla queda muy cerca del borde. Alejalo al menos 3 mm.', observaciones='Estrías como una tapita'
  WHERE id=3 AND observaciones='awdasd';
UPDATE disenos SET nombre='Llavero institucional', archivo_svg='disenos_svg/demo_llavero_logo.svg', tipo_objeto='llavero',
  ancho_mm=40, largo_mm=20, espesor_mm=3, observaciones='Logo en relieve'
  WHERE id=4 AND observaciones='asda3wd';
-- Diseños de demostración (7_datos_demo.sql): un dibujo propio para cada uno.
UPDATE disenos SET archivo_svg='disenos_svg/demo_llavero_logo.svg'         WHERE nombre='Llavero logo'         AND archivo_svg='disenos_svg/demo.svg';
UPDATE disenos SET archivo_svg='disenos_svg/demo_portavasos_hexagonal.svg' WHERE nombre='Portavasos hexagonal' AND archivo_svg='disenos_svg/demo.svg';
UPDATE disenos SET archivo_svg='disenos_svg/demo_maceta_chica.svg'         WHERE nombre='Maceta chica'         AND archivo_svg='disenos_svg/demo.svg';
UPDATE disenos SET archivo_svg='disenos_svg/demo_llavero_redondo.svg'      WHERE nombre='Llavero redondo'      AND archivo_svg='disenos_svg/demo.svg';
UPDATE disenos SET archivo_svg='disenos_svg/demo_portavasos_liso.svg'      WHERE nombre='Portavasos liso'      AND archivo_svg='disenos_svg/demo.svg';
UPDATE disenos SET archivo_svg='disenos_svg/demo_maceta_colgante.svg'      WHERE nombre='Maceta colgante'      AND archivo_svg='disenos_svg/demo.svg';
UPDATE disenos SET archivo_svg='disenos_svg/demo_llavero_corazon.svg'      WHERE nombre='Llavero corazón'      AND archivo_svg='disenos_svg/demo.svg';
