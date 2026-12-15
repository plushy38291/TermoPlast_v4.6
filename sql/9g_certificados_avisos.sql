-- ============================================================
--  9g_certificados_avisos.sql
--  Tablas de los certificados de impacto (con código verificable)
--  y de los avisos de la campanita. La app también las crea sola
--  si no existen (includes/certificado.php e includes/avisos.php).
-- ============================================================

CREATE TABLE IF NOT EXISTS certificados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(14) NOT NULL UNIQUE,
    emprendedor_id INT NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    kg DECIMAL(10,3) NOT NULL,
    tapitas INT NOT NULL,
    co2 DECIMAL(10,2) NOT NULL,
    piezas INT NOT NULL,
    desde DATE NULL,
    hasta DATE NULL,
    emitido DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (emprendedor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notificaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    emprendedor_id INT NOT NULL,
    pedido_id INT NULL,
    texto VARCHAR(255) NOT NULL,
    enlace VARCHAR(120) NULL,
    leida TINYINT(1) NOT NULL DEFAULT 0,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_emp_leida (emprendedor_id, leida)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
