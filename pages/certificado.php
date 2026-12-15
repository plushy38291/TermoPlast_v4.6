<?php
// ============================================================
//  certificado.php — Descarga el certificado de impacto en PDF.
//  Toma los pedidos FINALIZADOS del emprendedor, guarda el
//  certificado con un código único y devuelve el PDF con un QR
//  que lleva a la verificación pública (pages/verificar.php).
// ============================================================
require __DIR__ . '/../includes/proteger.php';
require __DIR__ . '/../config/conexion.php';
require __DIR__ . '/../config/catalogo.php';
require __DIR__ . '/../includes/funciones.php';
require __DIR__ . '/../includes/certificado.php';

$eid = (int)$_SESSION['emprendedor_id'];
$st = $pdo->prepare("SELECT nombre FROM emprendedores WHERE id = ?");
$st->execute([$eid]);
$nombre = trim((string)$st->fetchColumn()) ?: ($_SESSION['emprendedor_nombre'] ?? 'Emprendedor');

$datos = cert_datos($pdo, $eid, (float)$PESO_TAPITA_G);
if ($datos['kg'] <= 0) {
    header('Location: ' . BASE_URL . '/pages/impacto.php?sin_cert=1');
    exit;
}

$cert = cert_emitir($pdo, $eid, $nombre, $datos);
$url  = url_publica_base() . '/pages/verificar.php?c=' . rawurlencode($cert['codigo']);
$pdf  = cert_pdf($cert, $url, (float)$PESO_TAPITA_G);

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="Certificado_TermoPlast_' . $cert['codigo'] . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
