<?php
// ============================================================
//  ver_diseno.php — Visor seguro de diseños SVG.
//  Reemplaza el enlace directo al archivo (que daba 404 si el
//  archivo no estaba, y dejaba ver el SVG de cualquiera por la
//  ruta). Acá:
//   · se exige sesión (emprendedor o admin),
//   · el emprendedor SOLO ve sus propios diseños; el admin, todos,
//   · se valida la ruta (anti path traversal) y se RE-SANEA el SVG,
//   · si el archivo no está, se muestra un aviso amable (no un 404).
// ============================================================
require_once __DIR__ . '/../includes/sesion_segura.php';   // sesión + BASE_URL + RAIZ + CSP
require __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
require __DIR__ . '/../config/catalogo.php';                // $NOMBRE_LINDO, $ESTADOS_PEDIDO
require __DIR__ . '/../includes/svg_seguro.php';

$aid = $_SESSION['admin_id'] ?? null;
$eid = $_SESSION['emprendedor_id'] ?? null;
if (!$aid && !$eid) {
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}
$es_admin = (bool)$aid;
$volver = $es_admin ? BASE_URL . '/admin/admin_panel.php' : BASE_URL . '/pages/mis_disenos.php';

$id = (int)($_GET['id'] ?? 0);
$dis = null;
if ($id > 0) {
    if ($es_admin) {
        $st = $pdo->prepare("SELECT d.*, e.nombre AS emp_nombre FROM disenos d
                             LEFT JOIN emprendedores e ON e.id = d.emprendedor_id WHERE d.id = ?");
        $st->execute([$id]);
    } else {
        $st = $pdo->prepare("SELECT d.*, NULL AS emp_nombre FROM disenos d
                             WHERE d.id = ? AND d.emprendedor_id = ?");
        $st->execute([$id, $eid]);
    }
    $dis = $st->fetch();
}

// --- Resolver y validar el archivo (anti path traversal) ---
$svg_inline = null; $motivo = '';
if ($dis) {
    $rel  = (string)$dis['archivo_svg'];
    // Validamos la ruta como TEXTO (no con realpath, que falla si el archivo
    // no existe): debe estar directamente dentro de disenos_svg/, terminar en
    // .svg y no contener "..". Así distinguimos "ruta inválida" de "falta el archivo".
    $rutaValida = $rel !== '' && strpos($rel, '..') === false
                  && preg_match('#^disenos_svg/[^/\\\\]+\.svg$#i', $rel);
    $full = RAIZ . '/' . $rel;
    if ($rel === '') {
        $motivo = 'Este diseño no tiene un archivo asociado.';
    } elseif (!$rutaValida) {
        $motivo = 'La ruta del archivo no es válida.';
    } elseif (!is_file($full)) {
        $motivo = 'El archivo del diseño no está disponible en el servidor.';
    } else {
        $limpio = svg_validar_y_limpiar($full);          // re-saneo defensivo
        if ($limpio === false) {
            $motivo = 'El archivo no pudo validarse como un SVG seguro.';
        } else {
            // Quitamos el prólogo XML / DOCTYPE para incrustarlo inline en HTML.
            $svg_inline = preg_replace('/^\s*<\?xml.*?\?>\s*/is', '', $limpio);
            $svg_inline = preg_replace('/<!DOCTYPE.*?>/is', '', $svg_inline);
        }
    }
}

// --- MODO MINIATURA (?miniatura=1): devuelve SOLO la imagen SVG saneada ---
// La usan las tarjetas de "Mis diseños" como <img>. Como imagen no ejecuta
// scripts, y además la CSP de esta respuesta no permite nada externo.
// Forzamos trazos de 1,5 px en pantalla para que los contornos finos de los
// archivos de corte (hairline) se vean también en tamaño chico.
if (isset($_GET['miniatura'])) {
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
    header('Cache-Control: private, max-age=300');
    if ($svg_inline !== null) {
        $estilo = '<style>*{vector-effect:non-scaling-stroke;stroke-width:1.5px !important}</style>';
        echo preg_replace('/(<svg\b[^>]*>)/i', '$1' . $estilo, $svg_inline, 1);
    } else {
        // Sin archivo: ícono gris genérico.
        echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="10" fill="#eef2f1"/>'
           . '<path d="M20 16h18l8 8v24H20z" fill="none" stroke="#9db0a3" stroke-width="3" stroke-linejoin="round"/></svg>';
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $dis ? 'Diseño: ' . htmlspecialchars($dis['nombre']) : 'Diseño no encontrado'; ?> — TermoPlast</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/estilos.css?v=<?php echo ASSET_V; ?>">
    <link rel="icon" type="image/svg+xml" href="<?php echo BASE_URL; ?>/assets/img/favicon.svg">
    <meta name="theme-color" content="#15b3a6">
    <script src="<?php echo BASE_URL; ?>/assets/js/svg_trazos.js?v=<?php echo ASSET_V; ?>" defer></script>
</head>
<body>
    <?php
    // Menú normal del sitio (antes el visor se abría "suelto", sin navegación).
    if ($es_admin) {
        require_once __DIR__ . '/../includes/roles.php';
        $pagina_activa = 'panel';
        include __DIR__ . '/../includes/admin_header.php';
    } else {
        $pagina_activa = 'disenos';
        include __DIR__ . '/../includes/header.php';
    }
    ?>
    <main class="main-content">
      <div style="max-width:760px;margin-inline:auto;">
        <div class="page-header">
            <h1>Visor de diseño 🔍</h1>
            <p><a href="<?php echo $volver; ?>">← Volver</a></p>
        </div>

        <?php if (!$dis): ?>
            <div class="card reveal">
                <div class="card-h">Diseño no encontrado</div>
                <p>No existe ese diseño o no tenés permiso para verlo.</p>
                <a class="btn" href="<?php echo $volver; ?>">Volver</a>
            </div>
        <?php else: ?>
            <div class="card reveal">
                <div class="rowh" style="flex-wrap:wrap;gap:8px;">
                    <div class="card-h" style="margin:0;"><?php echo htmlspecialchars($dis['nombre']); ?></div>
                    <?php
                      // Misma convención de badges que mis_disenos.php.
                      $cls = $dis['estado']==='aprobado' ? 'badge-finalizado'
                           : ($dis['estado']==='rechazado' ? 'badge-cancelado' : 'badge-calentamiento');
                      $estadoLindo = $ESTADOS_DISENO[$dis['estado']] ?? ucfirst(str_replace('_',' ',$dis['estado']));
                    ?>
                    <span class="badge <?php echo $cls; ?>"><?php echo htmlspecialchars($estadoLindo); ?></span>
                </div>
                <p style="color:var(--text-muted);font-size:.9rem;margin:.4rem 0 0;">
                    <?php echo htmlspecialchars($NOMBRE_LINDO[$dis['tipo_objeto']] ?? $dis['tipo_objeto']); ?>
                    · <?php echo tp_num((float)$dis['ancho_mm']); ?> × <?php echo tp_num((float)$dis['largo_mm']); ?> × <?php echo tp_num((float)$dis['espesor_mm']); ?> mm
                    <?php if ($es_admin && !empty($dis['emp_nombre'])): ?> · <?php echo htmlspecialchars($dis['emp_nombre']); ?><?php endif; ?>
                </p>

                <?php if ($svg_inline !== null): ?>
                <div class="visor-modos" role="group" aria-label="Modo de vista">
                    <div class="preview-toggle">
                        <button type="button" id="visorBtn2D" class="btn-toggle activo" aria-pressed="true">2D</button>
                        <button type="button" id="visorBtn3D" class="btn-toggle" aria-pressed="false">3D ✨</button>
                    </div>
                    <div class="visor-3d-ctrl preview-toggle" id="visor3dCtrl" hidden>
                        <button type="button" class="btn-toggle" id="visorGiro" aria-pressed="true">⏸ Pausar giro</button>
                        <button type="button" class="btn-toggle" id="visorReset">⟲ Centrar</button>
                    </div>
                </div>
                <div class="visor-3d" id="visor3d" hidden
                     data-ancho="<?php echo (float)$dis['ancho_mm']; ?>"
                     data-largo="<?php echo (float)$dis['largo_mm']; ?>"
                     data-espesor="<?php echo (float)$dis['espesor_mm']; ?>"></div>
                <p class="visor-3d-hint" id="visor3dHint" hidden>Arrastrá para girar la pieza · rueda o pellizco para acercar · medidas reales <?php echo tp_num((float)$dis['ancho_mm']); ?> × <?php echo tp_num((float)$dis['largo_mm']); ?> × <?php echo tp_num((float)$dis['espesor_mm']); ?> mm</p>
                <?php endif; ?>
                <div class="svg-visor" id="visor2d">
                    <?php if ($svg_inline !== null): ?>
                        <?php echo $svg_inline; /* ya saneado por svg_validar_y_limpiar() */ ?>
                    <?php else: ?>
                        <div class="svg-visor-aviso">
                            <span style="font-size:2rem;">🗂️</span>
                            <p><?php echo htmlspecialchars($motivo); ?></p>
                            <small>Si el diseño es tuyo, podés volver a subirlo desde «¿Tenés una idea?».</small>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($dis['motivo_rechazo']) && $dis['estado']==='rechazado'): ?>
                    <p style="color:var(--danger);font-size:.88rem;margin-top:12px;"><strong>Motivo de rechazo:</strong> <?php echo htmlspecialchars($dis['motivo_rechazo']); ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
      </div>
    </main>
    <?php if ($dis && $svg_inline !== null): ?>
    <script src="<?php echo BASE_URL; ?>/assets/js/visor_modos.js?v=<?php echo ASSET_V; ?>" defer></script>
    <script type="module" src="<?php echo BASE_URL; ?>/assets/js/preview3d.js?v=<?php echo ASSET_V; ?>"></script>
    <?php endif; ?>
    <?php if (!$es_admin) include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
