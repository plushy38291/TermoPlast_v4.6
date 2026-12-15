-- ============================================================
--  9d_totp.sql — 2FA con app de autenticación (TOTP)
--  Guarda el secreto compartido con la app y el último paso de
--  30 s usado (para que un mismo código no sirva dos veces).
--  El sistema también crea estas columnas solo si faltan.
-- ============================================================
SET NAMES utf8mb4;
ALTER TABLE `emprendedores`
  ADD COLUMN IF NOT EXISTS `totp_secreto` VARCHAR(64) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `totp_ultimo_paso` BIGINT NULL DEFAULT NULL;
