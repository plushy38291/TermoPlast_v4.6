<?php
// ============================================================
//  perfil.php - Perfil del emprendedor
//  Permite editar TODOS los datos (nombre, email) y la contraseña,
//  con medidas de seguridad:
//   - Token CSRF en cada formulario.
//   - Re-autenticación: para cambiar datos sensibles hay que
//     confirmar la contraseña actual.
//   - Email validado y verificado que no esté en uso por otro.
// ============================================================
require __DIR__ . '/../includes/proteger.php';
require_once __DIR__ . '/../includes/sesion_segura.php';
require __DIR__ . '/../config/conexion.php';
require __DIR__ . '/../includes/seguridad.php';
require __DIR__ . '/../includes/totp.php';

$mensaje = "";
$tipo_alerta = "";

// ¿La base ya tiene las columnas del perfil ampliado?
// (migración sql/8_perfil.sql). Si no se aplicó, la página sigue
// funcionando igual que antes: solo muestra nombre/email.
$perfil_ampliado = false;
try {
    $pdo->query("SELECT marca, rubro, descripcion, telefono, web, localidad FROM emprendedores LIMIT 0");
    $perfil_ampliado = true;
} catch (PDOException $e) {
    $perfil_ampliado = false;
}

// ------------------------------------------------------------
// A) ACTUALIZAR DATOS DE LA CUENTA (nombre + email + emprendimiento)
//    Requiere confirmar la contraseña actual (re-autenticación).
// ------------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['guardar_datos'])) {
    csrf_validar();

    $nombre    = trim($_POST['nombre'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $confirmar = $_POST['password_confirmar'] ?? '';

    // Datos del emprendimiento (solo si la base los soporta).
    $marca       = trim($_POST['marca'] ?? '');
    $rubro       = trim($_POST['rubro'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $telefono    = trim($_POST['telefono'] ?? '');
    $web         = trim($_POST['web'] ?? '');
    $localidad   = trim($_POST['localidad'] ?? '');

    // Traemos el hash actual para re-autenticar.
    $q = $pdo->prepare("SELECT password FROM emprendedores WHERE id = ?");
    $q->execute([$_SESSION['emprendedor_id']]);
    $hash_actual = $q->fetchColumn();

    if (!password_verify($confirmar, $hash_actual)) {
        $mensaje = "Para cambiar tus datos, confirmá tu contraseña actual correctamente.";
        $tipo_alerta = "error";
    } elseif ($nombre === "" || mb_strlen($nombre) > 100) {
        $mensaje = "El nombre no puede estar vacío ni superar los 100 caracteres.";
        $tipo_alerta = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $mensaje = "El email no tiene un formato válido.";
        $tipo_alerta = "error";
    } elseif ($perfil_ampliado && mb_strlen($descripcion) > 500) {
        $mensaje = "La descripción no puede superar los 500 caracteres.";
        $tipo_alerta = "error";
    } elseif ($web !== "" && !filter_var($web, FILTER_VALIDATE_URL) && !preg_match('#^[\w.-]+\.[a-z]{2,}#i', $web)) {
        $mensaje = "El sitio web no tiene un formato válido (ej.: https://mimarca.com).";
        $tipo_alerta = "error";
    } else {
        // ¿El email ya lo usa OTRO emprendedor?
        $dup = $pdo->prepare("SELECT id FROM emprendedores WHERE email = ? AND id <> ?");
        $dup->execute([$email, $_SESSION['emprendedor_id']]);
        if ($dup->fetch()) {
            $mensaje = "Ese email ya está registrado por otra cuenta.";
            $tipo_alerta = "error";
        } else {
            if ($perfil_ampliado) {
                $upd = $pdo->prepare(
                    "UPDATE emprendedores
                        SET nombre = ?, email = ?, marca = ?, rubro = ?,
                            descripcion = ?, telefono = ?, web = ?, localidad = ?
                      WHERE id = ?"
                );
                $upd->execute([
                    $nombre, $email,
                    ($marca === '' ? null : $marca),
                    ($rubro === '' ? null : $rubro),
                    ($descripcion === '' ? null : $descripcion),
                    ($telefono === '' ? null : $telefono),
                    ($web === '' ? null : $web),
                    ($localidad === '' ? null : $localidad),
                    $_SESSION['emprendedor_id']
                ]);
            } else {
                $upd = $pdo->prepare("UPDATE emprendedores SET nombre = ?, email = ? WHERE id = ?");
                $upd->execute([$nombre, $email, $_SESSION['emprendedor_id']]);
            }
            // Reflejamos el nombre nuevo en la sesión (lo usa el header).
            $_SESSION['emprendedor_nombre'] = $nombre;
            registrar_evento($pdo, 'cambio_datos', "Actualizó datos de cuenta/emprendimiento", $email);
            $mensaje = "¡Datos actualizados correctamente!";
            $tipo_alerta = "success";
        }
    }
}

// ------------------------------------------------------------
// B) CAMBIAR CONTRASEÑA
// ------------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['cambiar_password'])) {
    csrf_validar();

    $actual  = $_POST['password_actual']  ?? '';
    $nueva   = $_POST['password_nueva']   ?? '';
    $repetir = $_POST['password_repetir'] ?? '';

    $q = $pdo->prepare("SELECT password FROM emprendedores WHERE id = ?");
    $q->execute([$_SESSION['emprendedor_id']]);
    $hash_actual = $q->fetchColumn();

    if (!password_verify($actual, $hash_actual)) {
        $mensaje = "La contraseña actual no es correcta.";
        $tipo_alerta = "error";
    } elseif ($faltan = requisitos_password($nueva)) {
        // Mismo criterio que el registro y el reseteo (política única).
        $mensaje = mensaje_requisitos($faltan);
        $tipo_alerta = "error";
    } elseif ($nueva !== $repetir) {
        $mensaje = "La nueva contraseña y su repetición no coinciden.";
        $tipo_alerta = "error";
    } elseif ($nueva === $actual) {
        $mensaje = "La nueva contraseña debe ser distinta de la actual.";
        $tipo_alerta = "error";
    } else {
        $nuevo_hash = password_hash($nueva, PASSWORD_DEFAULT);
        $upd = $pdo->prepare("UPDATE emprendedores SET password = ? WHERE id = ?");
        $upd->execute([$nuevo_hash, $_SESSION['emprendedor_id']]);
        registrar_evento($pdo, 'cambio_password', "El emprendedor cambió su contraseña", (string)$_SESSION['emprendedor_id']);
        $mensaje = "¡Contraseña actualizada correctamente!";
        $tipo_alerta = "success";
    }
}

// ------------------------------------------------------------
// C) VERIFICACIÓN EN DOS PASOS (2FA) con app de autenticación (TOTP)
//    1) "Configurar" genera un secreto (queda en la sesión, no en la base).
//    2) El usuario escanea el QR y confirma con un código: recién ahí se
//       guarda el secreto y se activa. Así nadie queda bloqueado por un
//       QR mal escaneado.
//    3) Para desactivar hay que ingresar un código válido de la app.
// ------------------------------------------------------------
$totp_ok = totp_columnas_ok($pdo);
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['accion_2fa']) && $totp_ok) {
    csrf_validar();
    $eid2 = (int)$_SESSION['emprendedor_id'];
    $acc  = $_POST['accion_2fa'];
    if ($acc === 'iniciar') {
        $_SESSION['totp_nuevo'] = totp_generar_secreto();
        $mensaje = "Escaneá el código QR con tu app y confirmá con el código que te muestra.";
        $tipo_alerta = "success";
    } elseif ($acc === 'cancelar') {
        unset($_SESSION['totp_nuevo']);
        $mensaje = "Configuración del 2FA cancelada.";
        $tipo_alerta = "success";
    } elseif ($acc === 'confirmar' && !empty($_SESSION['totp_nuevo'])) {
        $paso = totp_verificar($_SESSION['totp_nuevo'], (string)($_POST['codigo_2fa'] ?? ''));
        if ($paso !== null) {
            $pdo->prepare("UPDATE emprendedores SET dosfa = 1, totp_secreto = ?, totp_ultimo_paso = ? WHERE id = ?")
                ->execute([$_SESSION['totp_nuevo'], $paso, $eid2]);
            unset($_SESSION['totp_nuevo']);
            registrar_evento($pdo, '2fa_config', "Activó 2FA con app de autenticación", (string)$eid2);
            $mensaje = "Verificación en dos pasos ACTIVADA. La próxima vez que entres te vamos a pedir el código de tu app.";
            $tipo_alerta = "success";
        } else {
            $mensaje = "El código no coincide. Revisá que la hora del teléfono sea automática y probá con el código nuevo.";
            $tipo_alerta = "error";
        }
    } elseif ($acc === 'desactivar') {
        $st = $pdo->prepare("SELECT totp_secreto, totp_ultimo_paso FROM emprendedores WHERE id = ?");
        $st->execute([$eid2]);
        $f = $st->fetch();
        $tiene_app = $f && !empty($f['totp_secreto']);
        $paso = $tiene_app ? totp_verificar($f['totp_secreto'], (string)($_POST['codigo_2fa'] ?? ''),
                                            $f['totp_ultimo_paso'] !== null ? (int)$f['totp_ultimo_paso'] : null) : 0;
        if (!$tiene_app || $paso !== null) {
            $pdo->prepare("UPDATE emprendedores SET dosfa = 0, totp_secreto = NULL, totp_ultimo_paso = NULL WHERE id = ?")
                ->execute([$eid2]);
            registrar_evento($pdo, '2fa_config', "Desactivó verificación en dos pasos", (string)$eid2);
            $mensaje = "Verificación en dos pasos desactivada.";
            $tipo_alerta = "success";
        } else {
            $mensaje = "Para desactivar el 2FA ingresá un código válido de tu app.";
            $tipo_alerta = "error";
        }
    }
}

// Traemos los datos actuales para mostrarlos en el formulario.
$cols = $perfil_ampliado
    ? "nombre, email, dosfa, marca, rubro, descripcion, telefono, web, localidad"
    : "nombre, email, dosfa";
if ($totp_ok) { $cols .= ", totp_secreto"; }
$stmt = $pdo->prepare("SELECT $cols FROM emprendedores WHERE id = ?");
$stmt->execute([$_SESSION['emprendedor_id']]);
$yo = $stmt->fetch();

// Mini-resumen de actividad e impacto (solo lectura). Con fallback a 0.
$mi_kg = 0.0; $mi_co2 = 0.0; $mi_piezas = 0; $mi_pedidos = 0;
try {
    $eid = $_SESSION['emprendedor_id'];

    $q = $pdo->prepare("SELECT COALESCE(SUM(gramos_totales),0)/1000 FROM pedidos WHERE emprendedor_id = ? AND estado = 'finalizado'");
    $q->execute([$eid]);
    $mi_kg = (float)$q->fetchColumn();

    $q = $pdo->prepare(
        "SELECT COALESCE(SUM(p.gramos_totales * m.co2_por_gramo),0)
           FROM pedidos p INNER JOIN materiales m ON p.material_id = m.id
          WHERE p.emprendedor_id = ? AND p.estado = 'finalizado'"
    );
    $q->execute([$eid]);
    $mi_co2 = (float)$q->fetchColumn();

    $q = $pdo->prepare("SELECT COALESCE(SUM(cantidad),0) FROM pedidos WHERE emprendedor_id = ? AND estado = 'finalizado'");
    $q->execute([$eid]);
    $mi_piezas = (int)$q->fetchColumn();

    $q = $pdo->prepare("SELECT COUNT(*) FROM pedidos WHERE emprendedor_id = ?");
    $q->execute([$eid]);
    $mi_pedidos = (int)$q->fetchColumn();
} catch (PDOException $e) { /* dejamos los ceros */ }
// PRG: si el POST salió bien, redirigimos (F5 ya no reenvía el formulario).
if ($_SERVER["REQUEST_METHOD"] === "POST" && $tipo_alerta === "success") {
    prg_redirigir($tipo_alerta, $mensaje);
}
// Mensaje de éxito que dejó el POST anterior (se muestra una sola vez).
if ($_SERVER["REQUEST_METHOD"] === "GET" && ($flash = flash_tomar())) {
    $mensaje = $flash['msg'];
    $tipo_alerta = $flash['tipo'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil - TermoPlast</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/estilos.css?v=<?php echo ASSET_V; ?>">
    <link rel="icon" type="image/svg+xml" href="<?php echo BASE_URL; ?>/assets/img/favicon.svg">
    <meta name="theme-color" content="#15b3a6">
</head>
<body>

    <?php $pagina_activa = "perfil"; include __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Mi Perfil 👤</h1>
            <p>Editá los datos de tu cuenta y tu emprendimiento, revisá tu impacto y gestioná tu seguridad.</p>
        </div>

        <?php if (!empty($mensaje)): ?>
            <div class="alert alert-<?php echo $tipo_alerta === 'success' ? 'success' : 'error'; ?> fade-in">
                <?php echo ($tipo_alerta === 'success' ? '✅ ' : '⚠️ ') . htmlspecialchars($mensaje); ?>
            </div>
        <?php endif; ?>

        <div class="order-grid perfil-grid">
            <div class="perfil-col">
            <!-- Resumen de actividad e impacto (solo lectura) -->
            <div class="card">
                <h3 style="margin-top:0;">Tu actividad e impacto 🌱</h3>
                <p style="font-size:0.9rem; color:var(--text-muted); margin-top:0;">
                    Un vistazo rápido a lo que ya produjiste con TermoPlast.
                </p>
                <div class="perfil-stats">
                    <div class="perfil-stat">
                        <div class="ps-num"><?php echo number_format($mi_kg, 1, ',', '.'); ?><small> kg</small></div>
                        <div class="ps-lbl">Plástico recuperado</div>
                    </div>
                    <div class="perfil-stat">
                        <div class="ps-num"><?php echo number_format($mi_co2, 1, ',', '.'); ?><small> kg</small></div>
                        <div class="ps-lbl">CO₂ evitado</div>
                    </div>
                    <div class="perfil-stat">
                        <div class="ps-num"><?php echo number_format($mi_piezas, 0, ',', '.'); ?></div>
                        <div class="ps-lbl">Piezas fabricadas</div>
                    </div>
                    <div class="perfil-stat">
                        <div class="ps-num"><?php echo number_format($mi_pedidos, 0, ',', '.'); ?></div>
                        <div class="ps-lbl">Pedidos en total</div>
                    </div>
                </div>
                <a href="<?php echo BASE_URL; ?>/pages/impacto.php" class="btn btn-secondary btn-block" style="margin-top:1rem;">Ver mi impacto en detalle →</a>
            </div>

            <!-- B) Cambiar contraseña -->
            <form method="post" action="" class="card">
                <h3 style="margin-top:0;">Cambiar contraseña</h3>
                <?php csrf_campo(); ?>
                <div class="form-group">
                    <label for="perfil_password_actual">Contraseña actual</label>
                    <input id="perfil_password_actual" type="password" name="password_actual" autocomplete="current-password" required>
                </div>
                <div class="form-group">
                    <label for="perfil_password_nueva">Nueva contraseña (mínimo 8 caracteres)</label>
                    <input id="perfil_password_nueva" type="password" name="password_nueva" class="pw-fuerza" minlength="8" autocomplete="new-password" required>
                </div>
                <div class="form-group">
                    <label for="perfil_password_repetir">Repetir nueva contraseña</label>
                    <input id="perfil_password_repetir" type="password" name="password_repetir" minlength="8" autocomplete="new-password" required>
                </div>
                <button type="submit" name="cambiar_password" class="btn btn-block">Actualizar contraseña</button>
            </form>

            <?php
              $con_app   = !empty($yo['totp_secreto']);
              $activo2fa = (int)$yo['dosfa'] === 1;
              $nuevo     = $_SESSION['totp_nuevo'] ?? null;
            ?>
            <div class="card" id="dosfa">
                <h3 style="margin-top:0;">Verificación en dos pasos (2FA)</h3>
                <p style="font-size:0.9rem; color:var(--text-muted);">
                    Además de la contraseña, al entrar te pedimos un código de 6 dígitos que genera una app en tu celular
                    (Google Authenticator, Microsoft Authenticator, Authy…). Estado:
                    <strong style="color:<?php echo $activo2fa ? 'var(--success-text)' : 'var(--warning-text)'; ?>;">
                        <?php echo $activo2fa ? ($con_app ? 'ACTIVADA con app' : 'ACTIVADA (modo demostración)') : 'Desactivada'; ?></strong>.
                </p>
                <?php if (!$totp_ok): ?>
                    <p class="alert alert-error" style="margin:0;">No se pudo preparar la base para el 2FA. Aplicá <code>sql/9d_totp.sql</code>.</p>
                <?php elseif ($nuevo): ?>
                    <ol class="dosfa-pasos">
                        <li>Abrí tu app de autenticación y tocá <strong>+</strong> → <em>Escanear código QR</em>.</li>
                        <li>Escaneá este código (o cargá la clave a mano).</li>
                        <li>Escribí abajo el código de 6 dígitos que te muestra la app.</li>
                    </ol>
                    <div class="dosfa-qr">
                        <div class="qr-box" data-qr="<?php echo htmlspecialchars(totp_uri($nuevo, $yo['email'])); ?>" aria-label="Código QR para la app de autenticación"></div>
                        <div>
                            <small style="color:var(--text-muted);">Clave para cargar a mano</small>
                            <code class="dosfa-clave"><?php echo htmlspecialchars(totp_formatear($nuevo)); ?></code>
                            <small style="color:var(--text-muted);">Tipo: basada en tiempo · 6 dígitos</small>
                        </div>
                    </div>
                    <form method="post" action="#dosfa" class="dosfa-form">
                        <?php csrf_campo(); ?>
                        <label for="codigo_2fa">Código de la app</label>
                        <input type="text" id="codigo_2fa" name="codigo_2fa" inputmode="numeric" pattern="\d{6}" maxlength="6"
                               placeholder="______" autocomplete="one-time-code" required class="dosfa-input">
                        <button type="submit" name="accion_2fa" value="confirmar" class="btn btn-block">Confirmar y activar</button>
                    </form>
                    <form method="post" action="#dosfa" style="margin-top:8px;">
                        <?php csrf_campo(); ?>
                        <button type="submit" name="accion_2fa" value="cancelar" class="btn btn-secondary btn-block">Cancelar</button>
                    </form>
                <?php elseif ($activo2fa && $con_app): ?>
                    <form method="post" action="#dosfa" class="dosfa-form">
                        <?php csrf_campo(); ?>
                        <label for="codigo_2fa">Para desactivarla, ingresá un código de tu app</label>
                        <input type="text" id="codigo_2fa" name="codigo_2fa" inputmode="numeric" pattern="\d{6}" maxlength="6"
                               placeholder="______" autocomplete="one-time-code" required class="dosfa-input">
                        <button type="submit" name="accion_2fa" value="desactivar" class="btn btn-secondary btn-block">Desactivar 2FA</button>
                    </form>
                <?php else: ?>
                    <form method="post" action="#dosfa">
                        <?php csrf_campo(); ?>
                        <?php if ($activo2fa): ?>
                            <p style="font-size:.85rem;">Tu 2FA está en modo demostración (el código se muestra en pantalla). Pasalo a una app para que sea seguro de verdad.</p>
                        <?php endif; ?>
                        <button type="submit" name="accion_2fa" value="iniciar" class="btn btn-block"><?php echo $activo2fa ? 'Configurar con app' : 'Activar 2FA'; ?></button>
                        <?php if ($activo2fa): ?>
                            <button type="submit" name="accion_2fa" value="desactivar" class="btn btn-secondary btn-block" style="margin-top:8px;">Desactivar 2FA</button>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </div>
            </div>
            <div class="perfil-col">
            <!-- A) Datos de la cuenta y del emprendimiento -->
            <form method="post" action="" class="card">
                <h3 style="margin-top:0;">Datos de la cuenta<?php echo $perfil_ampliado ? ' y emprendimiento' : ''; ?></h3>
                <?php csrf_campo(); ?>
                <div class="form-group">
                    <label for="perfil_nombre">Nombre</label>
                    <input id="perfil_nombre" type="text" name="nombre" maxlength="100" required
                           value="<?php echo htmlspecialchars($yo['nombre']); ?>">
                </div>
                <div class="form-group">
                    <label for="perfil_email">Email</label>
                    <input id="perfil_email" type="email" name="email" required
                           value="<?php echo htmlspecialchars($yo['email']); ?>">
                </div>

                <?php if ($perfil_ampliado): ?>
                <hr style="border:none; border-top:1px solid var(--border); margin:1.2rem 0;">
                <p style="font-size:0.85rem; color:var(--text-muted); margin:0 0 .8rem;">
                    Contanos sobre tu emprendimiento. Estos datos nos ayudan a acompañarte mejor y son opcionales.
                </p>
                <div class="form-group">
                    <label for="perfil_marca">Marca / nombre del emprendimiento</label>
                    <input id="perfil_marca" type="text" name="marca" maxlength="120"
                           value="<?php echo htmlspecialchars($yo['marca'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="perfil_rubro">Rubro</label>
                    <input id="perfil_rubro" type="text" name="rubro" maxlength="80" placeholder="Ej.: deco, bijouterie, gastronomía…"
                           value="<?php echo htmlspecialchars($yo['rubro'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="perfil_descripcion">Descripción (hasta 500 caracteres)</label>
                    <textarea id="perfil_descripcion" name="descripcion" maxlength="500" rows="3"
                              placeholder="¿Qué hacés y qué buscás producir en plástico reciclado?"><?php echo htmlspecialchars($yo['descripcion'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label for="perfil_telefono">Teléfono / WhatsApp</label>
                    <input id="perfil_telefono" type="text" name="telefono" maxlength="40"
                           value="<?php echo htmlspecialchars($yo['telefono'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="perfil_web">Sitio web o red social</label>
                    <input id="perfil_web" type="text" name="web" maxlength="150" placeholder="https://… o @tumarca"
                           value="<?php echo htmlspecialchars($yo['web'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="perfil_localidad">Localidad</label>
                    <input id="perfil_localidad" type="text" name="localidad" maxlength="120"
                           value="<?php echo htmlspecialchars($yo['localidad'] ?? ''); ?>">
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="perfil_password_confirmar">Confirmá tu contraseña actual para guardar</label>
                    <input id="perfil_password_confirmar" type="password" name="password_confirmar" autocomplete="current-password" required>
                </div>
                <button type="submit" name="guardar_datos" class="btn btn-block">Guardar cambios</button>
            </form>

            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script src="<?php echo BASE_URL; ?>/assets/js/password_fuerza.js?v=<?php echo ASSET_V; ?>"></script>
    <script src="<?php echo BASE_URL; ?>/assets/js/vendor/qrcode.js"></script>
    <script src="<?php echo BASE_URL; ?>/assets/js/qr.js?v=<?php echo ASSET_V; ?>"></script>
</body>
</html>
