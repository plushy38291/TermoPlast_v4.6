<?php
// ============================================================
//  reset_admin.php — Fija la contraseña de un administrador.
//  SOLO por línea de comandos (si alguien lo abre desde el navegador, 404).
//
//  Uso (en Docker):
//    docker compose exec web php tools/reset_admin.php                 -> admin, clave aleatoria
//    docker compose exec web php tools/reset_admin.php admin MiClave123456
//    docker compose exec web php tools/reset_admin.php operador OtraClave123456
//  Si el usuario no existe, lo crea.
// ============================================================
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../config/conexion.php';

$usuario = $argv[1] ?? 'admin';
$clave   = $argv[2] ?? bin2hex(random_bytes(6));   // 12 caracteres
$generada = !isset($argv[2]);

if (strlen($clave) < 10) { fwrite(STDERR, "La clave debe tener al menos 10 caracteres.\n"); exit(1); }

$hash = password_hash($clave, PASSWORD_BCRYPT, ['cost' => 12]);
$st = $pdo->prepare("SELECT id FROM administradores WHERE usuario = ?");
$st->execute([$usuario]);

if ($st->fetchColumn()) {
    $pdo->prepare("UPDATE administradores SET password = ?, activo = 1 WHERE usuario = ?")->execute([$hash, $usuario]);
    echo "Contraseña actualizada para '$usuario'.\n";
} else {
    $pdo->prepare("INSERT INTO administradores (usuario, password) VALUES (?, ?)")->execute([$usuario, $hash]);
    echo "Administrador '$usuario' creado.\n";
}
if ($generada) { echo "Clave: $clave\n(Anotala ahora: no se vuelve a mostrar.)\n"; }
