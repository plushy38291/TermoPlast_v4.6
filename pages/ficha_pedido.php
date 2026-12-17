<?php
// ============================================================
//  ficha_pedido.php — destino del QR del pedido (?c=CODIGO).
//  · Sin sesión: muestra solo el estado y la línea de tiempo, sin
//    datos personales (el código actúa como token no adivinable).
//  · Con sesión del taller (administrador u operador): es el
//    COMPROBANTE DE RETIRO. El emprendedor muestra el QR en el punto
//    de retiro, el taller lo escanea, ve de quién es y qué tiene que
//    entregar, y registra la entrega con un botón.
// ============================================================
require_once __DIR__ . '/../includes/sesion_segura.php';   // cabeceras + CSP
require __DIR__ . '/../config/conexion.php';
require __DIR__ . '/../config/catalogo.php';
require __DIR__ . '/../includes/funciones.php';

require __DIR__ . '/../includes/avisos.php';   // pedido_marcar_entregado()

$codigo = trim($_GET['c'] ?? '');
entrega_columna_ok($pdo);
$pedido = null;

// ¿Quien escanea es del taller? (misma regla de inactividad que el panel admin)
$es_taller = isset($_SESSION['admin_id'])
    && (!isset($_SESSION['ultima_actividad']) || time() - $_SESSION['ultima_actividad'] <= 1800);
if ($es_taller) { $_SESSION['ultima_actividad'] = time(); }

// El código es alfanumérico de 10; validamos antes de consultar.
if ($codigo !== '' && preg_match('/^[A-Za-z0-9]{6,16}$/', $codigo)) {
    $st = $pdo->prepare(
        "SELECT p.id, p.cantidad, p.estado, p.fecha, p.codigo, p.entregado_en, p.gramos_totales,
                d.tipo_objeto, d.nombre AS diseno_nombre,
                e.nombre AS emp_nombre, e.email AS emp_email, m.nombre AS material_nombre
         FROM pedidos p
         LEFT JOIN disenos d ON p.diseno_id = d.id
         LEFT JOIN emprendedores e ON p.emprendedor_id = e.id
         LEFT JOIN materiales m ON p.material_id = m.id
         WHERE p.codigo = ? LIMIT 1"
    );
    $st->execute([$codigo]);
    $pedido = $st->fetch() ?: null;
}

// El taller registra la entrega desde el celular, después de escanear el QR.
if ($es_taller && $pedido && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'entregar') {
    csrf_validar();
    $r = pedido_marcar_entregado($pdo, (int)$pedido['id'], $_SESSION['admin_usuario'] ?? 'taller');
    $_SESSION['_flash'] = ['tipo' => $r['ok'] ? 'success' : 'error', 'msg' => $r['ok'] ? "Listo: el pedido #{$pedido['id']} quedó entregado y se le avisó al emprendedor." : $r['msg']];
    header('Location: ' . BASE_URL . '/pages/ficha_pedido.php?c=' . urlencode($pedido['codigo']), true, 303);
    exit;
}
$flash = $_SESSION['_flash'] ?? null; unset($_SESSION['_flash']);

$HOST_BASE = url_publica_base();
$self_url  = $HOST_BASE . '/pages/ficha_pedido.php?c=' . urlencode($codigo);

// Punto de retiro activo (desde la tabla; si no hubiera, cae al catálogo).
$retiro = null;
try {
    $retiro = $pdo->query("SELECT nombre, direccion FROM puntos_retiro WHERE activo=1 ORDER BY id LIMIT 1")->fetch() ?: null;
} catch (PDOException $e) {}
if (!$retiro && !empty($PUNTOS_RETIRO[0])) { $retiro = ['nombre' => $PUNTOS_RETIRO[0], 'direccion' => '']; }
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ficha de pedido — TermoPlast</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/estilos.css?v=<?php echo ASSET_V; ?>">
    <link rel="icon" type="image/svg+xml" href="<?php echo BASE_URL; ?>/assets/img/favicon.svg">
    <meta name="theme-color" content="#15b3a6">
</head>
<body>
    <div class="ficha-wrap">
        <div class="ficha-card card fade-in">
            <div class="auth-brand" style="justify-content:center; margin-bottom:10px;">
                <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2.5">
                    <path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"></path>
                </svg>
                <span>TermoPlast</span>
            </div>

            <?php if (!$pedido): ?>
                <h1 class="auth-title" style="text-align:center;">Pedido no encontrado 🔍</h1>
                <p class="auth-subtitle" style="text-align:center;">El código no corresponde a ningún pedido. Verificá el QR o el enlace.</p>
                <a class="btn btn-block" href="<?php echo BASE_URL; ?>/index.php">Ir al inicio</a>
            <?php else: ?>
                <?php
                    $tipoLindo = $NOMBRE_LINDO[$pedido['tipo_objeto']] ?? $pedido['tipo_objeto'];
                    $estadoTxt = $ESTADOS_PEDIDO[$pedido['estado']] ?? $pedido['estado'];
                    $hist = historial_pedido($pdo, (int)$pedido['id']);
                ?>
                <h1 class="auth-title" style="text-align:center; margin-bottom:4px;">Pedido #<?php echo (int)$pedido['id']; ?></h1>
                <p class="auth-subtitle" style="text-align:center;">
                    <?php echo htmlspecialchars($tipoLindo); ?> · <?php echo (int)$pedido['cantidad']; ?> unidad<?php echo (int)$pedido['cantidad'] === 1 ? '' : 'es'; ?>
                </p>

                <div style="text-align:center; margin:14px 0;">
                    <span class="badge <?php echo clase_badge_pedido($pedido['estado']); ?>" style="font-size:1rem; padding:8px 16px;">
                        <?php echo htmlspecialchars($estadoTxt); ?>
                    </span>
                </div>

                <?php if ($hist): ?>
                    <h2 class="section-title" style="margin-top:10px;">Trazabilidad</h2>
                    <ol class="timeline">
                        <?php foreach ($hist as $h): ?>
                            <li class="timeline-item">
                                <span class="timeline-dot <?php echo clase_badge_pedido($h['estado']); ?>"></span>
                                <div class="timeline-body">
                                    <strong><?php echo htmlspecialchars($ESTADOS_PEDIDO[$h['estado']] ?? $h['estado']); ?></strong>
                                    <span class="timeline-fecha"><?php echo date('d/m/Y H:i', strtotime($h['fecha'])); ?> hs</span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>

                <?php $listo = $pedido['estado'] === 'finalizado' && empty($pedido['entregado_en']); ?>
                <?php if ($flash): ?>
                    <div class="alert alert-<?php echo $flash['tipo'] === 'success' ? 'success' : 'error'; ?>" style="margin-top:14px;"><?php echo htmlspecialchars($flash['msg']); ?></div>
                <?php endif; ?>

                <?php if ($es_taller): ?>
                    <?php // ---- Vista del TALLER: comprobante de retiro ---- ?>
                    <div class="retiro-taller">
                        <h2 class="section-title" style="margin-top:0;">Retiro en el taller</h2>
                        <dl class="retiro-datos">
                            <dt>Emprendedor</dt><dd><?php echo htmlspecialchars($pedido['emp_nombre'] ?? '—'); ?><?php if (!empty($pedido['emp_email'])): ?><br><small><?php echo htmlspecialchars($pedido['emp_email']); ?></small><?php endif; ?></dd>
                            <dt>Pieza</dt><dd><?php echo htmlspecialchars(tp_nombre_pieza($pedido['diseno_nombre'], $pedido['tipo_objeto'], $NOMBRE_LINDO)); ?> × <?php echo (int)$pedido['cantidad']; ?></dd>
                            <dt>Material</dt><dd><?php echo htmlspecialchars($pedido['material_nombre'] ?? '—'); ?> · <?php echo tp_num((float)$pedido['gramos_totales'], 1); ?> g</dd>
                            <dt>Pedido el</dt><dd><?php echo date('d/m/Y', strtotime($pedido['fecha'])); ?></dd>
                        </dl>
                        <?php if (!empty($pedido['entregado_en'])): ?>
                            <div class="alert alert-success" style="margin:0;">✅ Ya se entregó el <strong><?php echo date('d/m/Y H:i', strtotime($pedido['entregado_en'])); ?> hs</strong>. No hay que entregar nada.</div>
                        <?php elseif ($listo): ?>
                            <form method="post" action="" style="margin:0; padding:0; background:none; border:none; box-shadow:none; max-width:none;">
                                <?php csrf_campo(); ?>
                                <input type="hidden" name="accion" value="entregar">
                                <button type="submit" class="btn btn-block btn-entregar">📦 Entregar y registrar el retiro</button>
                            </form>
                            <p class="retiro-nota">Revisá que la persona sea el emprendedor (o alguien de su parte) antes de entregar.</p>
                        <?php elseif ($pedido['estado'] === 'cancelado'): ?>
                            <div class="alert alert-error" style="margin:0;">Este pedido está cancelado: no hay nada para entregar.</div>
                        <?php else: ?>
                            <div class="alert alert-error" style="margin:0;">⏳ Todavía no está listo (<?php echo htmlspecialchars($estadoTxt); ?>). No lo entregues aún.</div>
                        <?php endif; ?>
                        <p style="text-align:center; margin:12px 0 0;"><a href="<?php echo BASE_URL; ?>/admin/tablero.php">Ir al tablero de producción →</a></p>
                    </div>
                <?php else: ?>
                    <?php // ---- Vista pública ---- ?>
                    <?php if (!empty($pedido['entregado_en'])): ?>
                        <div class="alert alert-success" style="margin-top:14px;">
                            ✅ Entregado el <strong><?php echo date('d/m/Y', strtotime($pedido['entregado_en'])); ?></strong>. ¡Gracias por reciclar!
                        </div>
                    <?php elseif ($listo): ?>
                        <div class="alert alert-success" style="margin-top:14px;">
                            📦 Listo para retirar<?php if ($retiro): ?> en <strong><?php echo htmlspecialchars($retiro['nombre']); ?></strong>
                            <?php if (!empty($retiro['direccion'])): ?><br><small><?php echo htmlspecialchars($retiro['direccion']); ?></small><?php endif; ?><?php endif; ?>
                            <br><small>Mostrá este código QR al retirar: el taller lo escanea y te entrega el pedido.</small>
                        </div>
                        <div class="qr-flow" style="justify-content:center; margin-top:14px;">
                            <div class="qr-box" data-qr="<?php echo htmlspecialchars($self_url); ?>" aria-label="Código QR para retirar el pedido"></div>
                            <div class="qr-text"><small>Código del pedido<br><strong><?php echo htmlspecialchars($pedido['codigo']); ?></strong></small></div>
                        </div>
                    <?php endif; ?>
                    <p class="ficha-taller-link"><a href="<?php echo BASE_URL; ?>/admin/admin_login.php?volver=<?php echo urlencode($pedido['codigo']); ?>">¿Sos del taller? Ingresá para registrar el retiro</a></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <p style="text-align:center; margin-top:14px;">
            <button type="button" class="tema-toggle" aria-label="Cambiar tema">🌙</button>
        </p>
    </div>

    <script src="<?php echo BASE_URL; ?>/assets/js/vendor/qrcode.js"></script>
    <script src="<?php echo BASE_URL; ?>/assets/js/qr.js?v=<?php echo ASSET_V; ?>"></script>
    <script src="<?php echo BASE_URL; ?>/assets/js/tema.js?v=<?php echo ASSET_V; ?>"></script>
</body>
</html>
