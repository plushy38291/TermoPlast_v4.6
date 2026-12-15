<?php
// ============================================================
//  api/avisos.php — Marca como leídos los avisos del emprendedor.
//  Lo llama assets/js/avisos.js al abrir la campanita (POST + CSRF).
// ============================================================
require_once __DIR__ . '/../includes/sesion_segura.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['emprendedor_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    echo json_encode(['ok' => false]);
    exit;
}
if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
    http_response_code(419);
    echo json_encode(['ok' => false]);
    exit;
}
require __DIR__ . '/../config/conexion.php';
require __DIR__ . '/../includes/avisos.php';
avisos_marcar_leidos($pdo, (int)$_SESSION['emprendedor_id']);
echo json_encode(['ok' => true]);
