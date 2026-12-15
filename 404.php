<?php
// ============================================================
//  404.php — Página propia para "no encontrado" (y accesos
//  bloqueados). La usa Apache vía ErrorDocument en .htaccess.
// ============================================================
require_once __DIR__ . '/includes/sesion_segura.php';
if (http_response_code() === 200) { http_response_code(404); }
$logueado = isset($_SESSION['emprendedor_id']) || isset($_SESSION['admin_id']);
$destino  = isset($_SESSION['admin_id']) ? BASE_URL . '/admin/admin_panel.php'
          : (isset($_SESSION['emprendedor_id']) ? BASE_URL . '/pages/panel.php' : BASE_URL . '/index.php');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Página no encontrada - TermoPlast</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/estilos.css?v=<?php echo ASSET_V; ?>">
    <link rel="icon" type="image/svg+xml" href="<?php echo BASE_URL; ?>/assets/img/favicon.svg">
    <meta name="theme-color" content="#15b3a6">
</head>
<body>
    <div class="auth-wrapper">
        <div class="auth-card fade-in" style="text-align:center;">
            <div class="auth-brand" style="justify-content:center;">
                <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2.5">
                    <path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"></path>
                </svg>
                <span>TermoPlast</span>
            </div>
            <div class="e404-num" aria-hidden="true">4<span>♻</span>4</div>
            <h1 class="auth-title">Esta página no existe</h1>
            <p class="auth-subtitle">Puede que el enlace esté mal escrito o que la página se haya movido. Esta tapita no llegó a reciclarse… pero vos podés seguir.</p>
            <a class="btn btn-block" href="<?php echo $destino; ?>"><?php echo $logueado ? 'Volver a mi panel' : 'Ir al inicio'; ?></a>
        </div>
    </div>
    <script src="<?php echo BASE_URL; ?>/assets/js/tema.js?v=<?php echo ASSET_V; ?>"></script>
</body>
</html>
