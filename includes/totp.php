<?php
// ============================================================
//  totp.php — Códigos de un solo uso por app de autenticación
//  (TOTP, RFC 6238: los mismos de Google Authenticator,
//  Microsoft Authenticator, Authy, 2FAS…). No necesita email
//  ni internet: el teléfono y el servidor calculan el mismo
//  código de 6 dígitos a partir de un secreto compartido y la hora.
// ============================================================

const TOTP_PASO    = 30;   // segundos que dura cada código
const TOTP_DIGITOS = 6;
const TOTP_EMISOR  = 'TermoPlast';

/** Secreto aleatorio de 160 bits en base32 (32 caracteres). */
function totp_generar_secreto(): string {
    return totp_base32_encode(random_bytes(20));
}

function totp_base32_encode(string $bin): string {
    $alfa = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) { $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT); }
    $out = '';
    foreach (str_split($bits, 5) as $grupo) { $out .= $alfa[bindec(str_pad($grupo, 5, '0'))]; }
    return $out;
}

function totp_base32_decode(string $b32): string {
    $alfa = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32));
    $bits = '';
    foreach (str_split($b32) as $c) {
        $v = strpos($alfa, $c);
        if ($v === false) continue;
        $bits .= str_pad(decbin($v), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) { if (strlen($byte) === 8) $out .= chr(bindec($byte)); }
    return $out;
}

/** Código de 6 dígitos para un paso de tiempo dado. */
function totp_codigo(string $secreto, int $paso): string {
    $clave = totp_base32_decode($secreto);
    $msg   = pack('N2', ($paso >> 32) & 0xFFFFFFFF, $paso & 0xFFFFFFFF);
    $hash  = hash_hmac('sha1', $msg, $clave, true);
    $off   = ord($hash[19]) & 0x0F;
    $num   = ((ord($hash[$off]) & 0x7F) << 24) | (ord($hash[$off + 1]) << 16)
           | (ord($hash[$off + 2]) << 8) | ord($hash[$off + 3]);
    return str_pad((string)($num % (10 ** TOTP_DIGITOS)), TOTP_DIGITOS, '0', STR_PAD_LEFT);
}

/**
 * Verifica un código aceptando ±1 paso (±30 s) por diferencias de reloj.
 * Devuelve el paso que coincidió (para impedir reusar el mismo código)
 * o null si no es válido.
 */
function totp_verificar(string $secreto, string $codigo, ?int $ultimo_paso = null, int $ventana = 1): ?int {
    $codigo = preg_replace('/\D/', '', $codigo);
    if (strlen($codigo) !== TOTP_DIGITOS || $secreto === '') return null;
    $ahora = intdiv(time(), TOTP_PASO);
    for ($i = -$ventana; $i <= $ventana; $i++) {
        $paso = $ahora + $i;
        if ($ultimo_paso !== null && $paso <= $ultimo_paso) continue;   // ya usado
        if (hash_equals(totp_codigo($secreto, $paso), $codigo)) return $paso;
    }
    return null;
}

/** URI otpauth:// que se convierte en QR para escanear con la app. */
function totp_uri(string $secreto, string $cuenta): string {
    $etiqueta = rawurlencode(TOTP_EMISOR . ':' . $cuenta);
    return "otpauth://totp/{$etiqueta}?secret={$secreto}&issuer=" . rawurlencode(TOTP_EMISOR)
         . '&algorithm=SHA1&digits=' . TOTP_DIGITOS . '&period=' . TOTP_PASO;
}

/** Secreto agrupado de a 4 para copiarlo a mano: ABCD EFGH … */
function totp_formatear(string $secreto): string {
    return trim(chunk_split($secreto, 4, ' '));
}

/**
 * Se asegura de que existan las columnas del 2FA por app (migración
 * sql/9d_totp.sql). Si la base es vieja, las agrega sola, así el
 * Codespace no necesita correr el SQL a mano. Devuelve true si están.
 */
function totp_columnas_ok(PDO $pdo): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $pdo->query("SELECT totp_secreto, totp_ultimo_paso FROM emprendedores LIMIT 0");
        return $ok = true;
    } catch (PDOException $e) { /* faltan: intentamos crearlas */ }
    try {
        $pdo->exec("ALTER TABLE emprendedores
                    ADD COLUMN IF NOT EXISTS totp_secreto VARCHAR(64) NULL DEFAULT NULL,
                    ADD COLUMN IF NOT EXISTS totp_ultimo_paso BIGINT NULL DEFAULT NULL");
        return $ok = true;
    } catch (PDOException $e) {
        return $ok = false;
    }
}
