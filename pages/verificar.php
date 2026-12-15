<?php
// ============================================================
//  verificar.php — Verificación PÚBLICA de un certificado de impacto.
//  No pide sesión: es la página a la que lleva el QR del PDF, para
//  que un cliente o un jurado compruebe que el certificado es real.
// ============================================================
require_once __DIR__ . '/../includes/sesion_segura.php';
require __DIR__ . '/../config/conexion.php';
require __DIR__ . '/../includes/certificado.php';

$codigo = strtoupper(trim((string)($_GET['c'] ?? '')));
$cert = null;
if ($codigo !== '') {
    try { $cert = cert_buscar($pdo, $codigo); } catch (PDOException $e) { $cert = null; }
}
$num = fn($v, $d = 0) => number_format((float)$v, $d, ',', '.');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Verificar certificado - TermoPlast</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/estilos.css?v=<?php echo ASSET_V; ?>">
    <link rel="icon" type="image/svg+xml" href="<?php echo BASE_URL; ?>/assets/img/favicon.svg">
    <meta name="theme-color" content="#15b3a6">
</head>
<body>
    <div class="auth-wrapper">
        <div class="auth-card fade-in verif-card">
            <a class="auth-brand" href="<?php echo BASE_URL; ?>/index.php" style="justify-content:center;text-decoration:none;color:inherit;">
                <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2.5">
                    <path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"></path>
                </svg>
                <span>TermoPlast</span>
            </a>

            <?php if ($cert): ?>
                <div class="verif-estado ok">✓ Certificado válido</div>
                <p class="auth-subtitle" style="margin-bottom:6px;">Este certificado fue emitido por TermoPlast el <?php echo date('d/m/Y', strtotime($cert['emitido'])); ?> a nombre de</p>
                <h1 class="auth-title verif-nombre"><?php echo htmlspecialchars($cert['nombre']); ?></h1>
                <div class="verif-grid">
                    <div><b><?php echo $num($cert['kg'], (float)$cert['kg'] < 10 ? 2 : 1); ?> kg</b><span>plástico recuperado</span></div>
                    <div><b><?php echo $num($cert['tapitas']); ?></b><span>tapitas</span></div>
                    <div><b><?php echo $num($cert['co2'], 2); ?> kg</b><span>CO₂ evitado</span></div>
                    <div><b><?php echo $num($cert['piezas']); ?></b><span>piezas fabricadas</span></div>
                </div>
                <p class="verif-codigo">Código <strong><?php echo htmlspecialchars($cert['codigo']); ?></strong></p>
            <?php elseif ($codigo !== ''): ?>
                <div class="verif-estado mal">✗ No encontramos ese certificado</div>
                <p class="auth-subtitle">Revisá que el código esté bien escrito (por ejemplo <strong>TP-AB12-CD34</strong>).</p>
            <?php else: ?>
                <h1 class="auth-title">Verificar un certificado</h1>
                <p class="auth-subtitle">Ingresá el código que figura en el certificado de impacto para comprobar que es real.</p>
            <?php endif; ?>

            <form method="get" class="verif-form">
                <label for="c" class="sr-only">Código del certificado</label>
                <input type="text" id="c" name="c" placeholder="TP-XXXX-XXXX" maxlength="12" autocomplete="off"
                       value="<?php echo htmlspecialchars($codigo); ?>" style="text-transform:uppercase;">
                <button type="submit" class="btn">Verificar</button>
            </form>
            <a href="<?php echo BASE_URL; ?>/index.php" class="verif-volver">← Conocé TermoPlast</a>
        </div>
    </div>
    <script src="<?php echo BASE_URL; ?>/assets/js/tema.js?v=<?php echo ASSET_V; ?>"></script>
</body>
</html>
