<?php
// ============================================================
//  avisos.php — Avisos dentro de la app (la campanita 🔔).
//
//  Cuando el taller cambia el estado de un pedido, o aprueba / rechaza
//  un diseño, se le deja un aviso al emprendedor. En la barra se ve
//  la campanita con la cantidad de avisos sin leer.
//
//  pedido_cambiar_estado() es la ÚNICA forma de mover un pedido desde
//  el taller (panel y tablero): actualiza, registra el historial y avisa.
// ============================================================

function avisos_tabla_ok(PDO $pdo): void {
    static $hecho = false;
    if ($hecho) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS notificaciones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        emprendedor_id INT NOT NULL,
        pedido_id INT NULL,
        texto VARCHAR(255) NOT NULL,
        enlace VARCHAR(120) NULL,
        leida TINYINT(1) NOT NULL DEFAULT 0,
        fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_emp_leida (emprendedor_id, leida)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $hecho = true;
}

function avisar(PDO $pdo, int $eid, string $texto, ?int $pedido_id = null, ?string $enlace = null): void {
    try {
        avisos_tabla_ok($pdo);
        $st = $pdo->prepare("INSERT INTO notificaciones (emprendedor_id, pedido_id, texto, enlace) VALUES (?,?,?,?)");
        $st->execute([$eid, $pedido_id, mb_substr($texto, 0, 255), $enlace]);
    } catch (PDOException $e) {
        // Un aviso que falla no debe frenar el cambio de estado.
    }
}

function avisos_recientes(PDO $pdo, int $eid, int $limite = 8): array {
    try {
        avisos_tabla_ok($pdo);
        $st = $pdo->prepare("SELECT COUNT(*) FROM notificaciones WHERE emprendedor_id = ? AND leida = 0");
        $st->execute([$eid]);
        $sinLeer = (int)$st->fetchColumn();
        $st = $pdo->prepare("SELECT id, texto, enlace, leida, fecha FROM notificaciones
                             WHERE emprendedor_id = ? ORDER BY id DESC LIMIT " . (int)$limite);
        $st->execute([$eid]);
        return ['sin_leer' => $sinLeer, 'lista' => $st->fetchAll(PDO::FETCH_ASSOC)];
    } catch (PDOException $e) {
        return ['sin_leer' => 0, 'lista' => []];
    }
}

function avisos_marcar_leidos(PDO $pdo, int $eid): void {
    avisos_tabla_ok($pdo);
    $pdo->prepare("UPDATE notificaciones SET leida = 1 WHERE emprendedor_id = ? AND leida = 0")->execute([$eid]);
}

// "hace 5 min", "hace 2 h", "ayer"… para la lista de la campanita.
function avisos_hace(string $fecha): string {
    $s = max(0, time() - strtotime($fecha));
    if ($s < 60) return 'recién';
    if ($s < 3600) return 'hace ' . intdiv($s, 60) . ' min';
    if ($s < 86400) return 'hace ' . intdiv($s, 3600) . ' h';
    if ($s < 172800) return 'ayer';
    return date('d/m', strtotime($fecha));
}

// Texto del aviso según el estado nuevo.
function avisos_texto_estado(string $estado, int $pid, string $pieza): string {
    $frases = [
        'registrado'       => "Tu pedido #$pid ($pieza) volvió a la cola del taller.",
        'en_calentamiento' => "🔥 Tu pedido #$pid ($pieza) entró en calentamiento.",
        'moldeado'         => "🛠️ Tu pedido #$pid ($pieza) ya fue moldeado.",
        'finalizado'       => "✅ ¡Tu pedido #$pid ($pieza) está listo para retirar!",
        'cancelado'        => "Tu pedido #$pid ($pieza) fue cancelado.",
    ];
    return $frases[$estado] ?? "Tu pedido #$pid cambió de estado.";
}

/**
 * Cambia el estado de un pedido desde el taller.
 * Devuelve ['ok' => bool, 'msg' => string, 'cambio' => bool].
 * Requiere registrar_historial() (includes/funciones.php) y $ESTADOS_PEDIDO.
 */
function pedido_cambiar_estado(PDO $pdo, int $pedido_id, string $nuevo, array $ESTADOS_PEDIDO, string $admin): array {
    if (!array_key_exists($nuevo, $ESTADOS_PEDIDO)) {
        return ['ok' => false, 'msg' => 'Estado de pedido no válido.', 'cambio' => false];
    }
    $st = $pdo->prepare("SELECT p.estado, p.emprendedor_id, d.nombre AS diseno
                         FROM pedidos p LEFT JOIN disenos d ON d.id = p.diseno_id WHERE p.id = ?");
    $st->execute([$pedido_id]);
    $ped = $st->fetch(PDO::FETCH_ASSOC);
    if (!$ped) {
        return ['ok' => false, 'msg' => "El pedido #{$pedido_id} no existe.", 'cambio' => false];
    }
    if ($ped['estado'] === $nuevo) {
        return ['ok' => true, 'msg' => "El pedido #{$pedido_id} ya estaba en '{$ESTADOS_PEDIDO[$nuevo]}'.", 'cambio' => false];
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE pedidos SET estado = ? WHERE id = ?")->execute([$nuevo, $pedido_id]);
        registrar_historial($pdo, $pedido_id, $nuevo, null, $admin);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        return ['ok' => false, 'msg' => 'Error al actualizar el estado del pedido.', 'cambio' => false];
    }
    $pieza = trim((string)($ped['diseno'] ?? '')) ?: 'tu diseño';
    avisar($pdo, (int)$ped['emprendedor_id'], avisos_texto_estado($nuevo, $pedido_id, $pieza), $pedido_id, 'pages/seguimiento.php');
    return ['ok' => true, 'msg' => "¡Pedido #{$pedido_id} actualizado a '{$ESTADOS_PEDIDO[$nuevo]}'!", 'cambio' => true];
}

/** Registra que el taller entregó un pedido finalizado (y le avisa al emprendedor). */
function pedido_marcar_entregado(PDO $pdo, int $pedido_id, string $admin): array {
    entrega_columna_ok($pdo);
    $st = $pdo->prepare("UPDATE pedidos SET entregado_en = NOW() WHERE id = ? AND estado = 'finalizado' AND entregado_en IS NULL");
    $st->execute([$pedido_id]);
    if ($st->rowCount() === 0) {
        return ['ok' => false, 'msg' => "El pedido #{$pedido_id} no está listo para entregar o ya se entregó."];
    }
    registrar_historial($pdo, $pedido_id, 'finalizado', 'Entregado al emprendedor', $admin);
    $q = $pdo->prepare("SELECT emprendedor_id FROM pedidos WHERE id = ?");
    $q->execute([$pedido_id]);
    $eid = (int)$q->fetchColumn();
    if ($eid) { avisar($pdo, $eid, "📦 Registramos la entrega de tu pedido #{$pedido_id}. ¡Gracias por reciclar con TermoPlast!", $pedido_id, 'pages/seguimiento.php'); }
    return ['ok' => true, 'msg' => "Pedido #{$pedido_id} marcado como entregado."];
}
