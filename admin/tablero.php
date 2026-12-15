<?php
// ============================================================
//  tablero.php — Tablero de producción del taller (tipo kanban).
//  Columnas: Registrado → En calentamiento → Moldeado → Finalizado.
//  Se arrastra la tarjeta del pedido a otra columna (o se usan las
//  flechas en el celular) y el cambio se guarda al instante con la
//  misma función del panel: historial + aviso al emprendedor.
// ============================================================
require __DIR__ . '/../includes/proteger_admin.php';
require_once __DIR__ . '/../includes/sesion_segura.php';
require __DIR__ . '/../config/conexion.php';
require __DIR__ . '/../config/catalogo.php';   // $ESTADOS_PEDIDO, $NOMBRE_LINDO, $PESO_TAPITA_G
require __DIR__ . '/../includes/funciones.php';
require __DIR__ . '/../includes/avisos.php';

$COLUMNAS = ['registrado', 'en_calentamiento', 'moldeado', 'finalizado'];

// ---- Mover un pedido (pedido por fetch desde tablero.js) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'mover') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        echo json_encode(['ok' => false, 'msg' => 'La sesión venció. Recargá la página.']);
        exit;
    }
    $pid    = filter_input(INPUT_POST, 'pedido_id', FILTER_VALIDATE_INT);
    $estado = (string)($_POST['estado'] ?? '');
    if (!$pid || !in_array($estado, $COLUMNAS, true)) {
        echo json_encode(['ok' => false, 'msg' => 'Movimiento no válido.']);
        exit;
    }
    $res = pedido_cambiar_estado($pdo, $pid, $estado, $ESTADOS_PEDIDO, $_SESSION['admin_usuario'] ?? 'Administrador');
    echo json_encode(['ok' => $res['ok'], 'msg' => $res['msg']]);
    exit;
}

// ---- Pedidos por columna ----
$sql = "SELECT p.id, p.cantidad, p.gramos_totales, p.estado, p.fecha, p.codigo,
               COALESCE(e.nombre, '(sin emprendedor)') AS emprendedor,
               COALESCE(d.nombre, '') AS diseno, COALESCE(d.tipo_objeto, '') AS tipo,
               COALESCE(m.nombre, '') AS material
        FROM pedidos p
        LEFT JOIN emprendedores e ON e.id = p.emprendedor_id
        LEFT JOIN disenos d       ON d.id = p.diseno_id
        LEFT JOIN materiales m    ON m.id = p.material_id
        WHERE p.estado IN ('registrado','en_calentamiento','moldeado')
           OR (p.estado = 'finalizado' AND p.fecha >= (NOW() - INTERVAL 30 DAY))
        ORDER BY p.fecha ASC, p.id ASC";
$por = array_fill_keys($COLUMNAS, []);
try {
    foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) { $por[$r['estado']][] = $r; }
} catch (PDOException $e) { /* tablero vacío */ }
// En "Finalizado" mostramos los más nuevos primero.
$por['finalizado'] = array_reverse($por['finalizado']);

$AYUDA = [
    'registrado'       => 'Pedidos nuevos esperando turno',
    'en_calentamiento' => 'Tapitas en la prensa caliente',
    'moldeado'         => 'Pieza prensada, enfriando',
    'finalizado'       => 'Listos para retirar (últimos 30 días)',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tablero de producción — TermoPlast Admin</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/estilos.css?v=<?php echo ASSET_V; ?>">
    <link rel="icon" type="image/svg+xml" href="<?php echo BASE_URL; ?>/assets/img/favicon.svg">
    <meta name="theme-color" content="#15b3a6">
</head>
<body>
    <?php $pagina_activa = 'tablero'; include __DIR__ . '/../includes/admin_header.php'; ?>

    <main class="main-content main-ancho">
        <div class="page-header">
            <h1>Tablero de producción 🏭</h1>
            <p>Arrastrá cada pedido a la etapa en la que está. El cambio queda en el historial y el emprendedor recibe un aviso.</p>
        </div>

        <div id="kbAviso" class="kb-aviso" role="status" aria-live="polite" hidden></div>

        <div class="kanban" id="kanban" data-csrf="<?php echo htmlspecialchars($_SESSION['csrf']); ?>">
            <?php foreach ($COLUMNAS as $i => $col): ?>
                <section class="kb-col kb-<?php echo $col; ?>" data-estado="<?php echo $col; ?>" aria-label="<?php echo htmlspecialchars($ESTADOS_PEDIDO[$col]); ?>">
                    <header class="kb-col-h">
                        <span class="kb-titulo"><?php echo htmlspecialchars($ESTADOS_PEDIDO[$col]); ?></span>
                        <span class="kb-cuenta"><?php echo count($por[$col]); ?></span>
                        <small><?php echo $AYUDA[$col]; ?></small>
                    </header>
                    <div class="kb-lista">
                        <?php foreach ($por[$col] as $p):
                            $tapitas = $PESO_TAPITA_G > 0 ? (int)ceil($p['gramos_totales'] / $PESO_TAPITA_G) : 0; ?>
                            <article class="kb-card" draggable="true" tabindex="0" data-id="<?php echo (int)$p['id']; ?>" data-estado="<?php echo $col; ?>">
                                <div class="kb-card-top">
                                    <strong>#<?php echo (int)$p['id']; ?></strong>
                                    <span class="kb-tipo"><?php echo htmlspecialchars($NOMBRE_LINDO[$p['tipo']] ?? ucfirst($p['tipo'])); ?> × <?php echo (int)$p['cantidad']; ?></span>
                                </div>
                                <div class="kb-diseno"><?php echo htmlspecialchars($p['diseno'] ?: 'Diseño sin nombre'); ?></div>
                                <div class="kb-meta">
                                    <span>👤 <?php echo htmlspecialchars($p['emprendedor']); ?></span>
                                    <span>🧴 <?php echo number_format($tapitas, 0, ',', '.'); ?> tapitas · <?php echo htmlspecialchars($p['material']); ?></span>
                                    <span>📅 <?php echo date('d/m', strtotime($p['fecha'])); ?></span>
                                </div>
                                <div class="kb-mover">
                                    <button type="button" class="kb-btn" data-dir="-1" aria-label="Mover a la etapa anterior" <?php echo $i === 0 ? 'disabled' : ''; ?>>◀</button>
                                    <button type="button" class="kb-btn" data-dir="1" aria-label="Mover a la etapa siguiente" <?php echo $i === count($COLUMNAS) - 1 ? 'disabled' : ''; ?>>▶</button>
                                </div>
                            </article>
                        <?php endforeach; ?>
                        <p class="kb-vacio"<?php echo $por[$col] ? ' hidden' : ''; ?>>Sin pedidos</p>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    </main>

    <script src="<?php echo BASE_URL; ?>/assets/js/tablero.js?v=<?php echo ASSET_V; ?>"></script>
</body>
</html>
