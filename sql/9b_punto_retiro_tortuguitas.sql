-- ============================================================
--  9b_punto_retiro_tortuguitas.sql
--  Corrige el punto de retiro: la E.E.S.T. N°3 "Roberto Arlt" está en
--  Tortuguitas (Malvinas Argentinas), no en Isidro Casanova.
--  Es seguro correrlo más de una vez. En una base NUEVA no hace falta
--  (6_requisitos_minimos.sql ya trae la dirección correcta).
-- ============================================================
SET NAMES utf8mb4;
UPDATE `puntos_retiro`
SET `direccion` = 'Las Araucarias 1450, Tortuguitas, Malvinas Argentinas, Buenos Aires',
    `lat` = -34.4666000,
    `lng` = -58.7561000
WHERE `nombre` LIKE '%Roberto Arlt%';
