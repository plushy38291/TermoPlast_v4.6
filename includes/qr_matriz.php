<?php
// ============================================================
//  qr_matriz.php — Generador de códigos QR en PHP, SIN librerías.
//  Se usa para dibujar el QR de verificación dentro del certificado
//  en PDF (ahí no hay navegador, así que no sirve qrcode.js).
//
//  Alcance: modo byte, corrección nivel M (~15 %), versiones 1 a 10
//  (hasta 213 caracteres, de sobra para una URL de verificación).
//  Sigue la norma ISO/IEC 18004: Reed-Solomon sobre GF(256),
//  intercalado de bloques, patrones fijos y elección de la mejor máscara.
//
//  qr_matriz('texto') devuelve una matriz [fila][columna] de bool
//  (true = módulo negro).
// ============================================================

if (!function_exists('qr_matriz')) {

function qr_gf_mul(int $x, int $y): int {
    $z = 0;
    for ($i = 7; $i >= 0; $i--) {
        $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
        $z ^= (($y >> $i) & 1) * $x;
    }
    return $z & 0xFF;
}

function qr_rs_divisor(int $grado): array {
    $r = array_fill(0, $grado, 0);
    $r[$grado - 1] = 1;
    $raiz = 1;
    for ($i = 0; $i < $grado; $i++) {
        for ($j = 0; $j < $grado; $j++) {
            $r[$j] = qr_gf_mul($r[$j], $raiz);
            if ($j + 1 < $grado) { $r[$j] ^= $r[$j + 1]; }
        }
        $raiz = qr_gf_mul($raiz, 0x02);
    }
    return $r;
}

function qr_rs_resto(array $datos, array $div): array {
    $r = array_fill(0, count($div), 0);
    foreach ($datos as $b) {
        $f = $b ^ array_shift($r);
        $r[] = 0;
        foreach ($div as $i => $c) { $r[$i] ^= qr_gf_mul($c, $f); }
    }
    return $r;
}

// Módulos disponibles para datos en una versión (fórmula de la norma).
function qr_modulos_datos(int $v): int {
    $r = (16 * $v + 128) * $v + 64;
    if ($v >= 2) {
        $na = intdiv($v, 7) + 2;
        $r -= (25 * $na - 10) * $na - 55;
        if ($v >= 7) { $r -= 36; }
    }
    return $r;
}

function qr_pos_alineacion(int $v): array {
    if ($v === 1) return [];
    $n = 17 + 4 * $v;
    $na = intdiv($v, 7) + 2;
    $paso = (int)(ceil(($v * 4 + 4) / ($na * 2 - 2)) * 2);
    $res = [];
    for ($p = $n - 7; count($res) < $na - 1; $p -= $paso) { array_unshift($res, $p); }
    array_unshift($res, 6);
    return $res;
}

function qr_matriz(string $texto): array {
    // Nivel M: codewords de corrección por bloque y cantidad de bloques (v1..v10).
    $EC_POR_BLOQUE = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
    $NUM_BLOQUES   = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];

    $bytes = $texto === '' ? [] : array_values(unpack('C*', $texto));
    $len = count($bytes);

    // 1) La versión más chica en la que entra el texto.
    $ver = 0;
    for ($v = 1; $v <= 10; $v++) {
        $capBits = (intdiv(qr_modulos_datos($v), 8) - $EC_POR_BLOQUE[$v] * $NUM_BLOQUES[$v]) * 8;
        if (4 + ($v <= 9 ? 8 : 16) + 8 * $len <= $capBits) { $ver = $v; break; }
    }
    if ($ver === 0) { throw new InvalidArgumentException('Texto demasiado largo para el QR'); }

    $totalCw = intdiv(qr_modulos_datos($ver), 8);
    $ecLen   = $EC_POR_BLOQUE[$ver];
    $nBloq   = $NUM_BLOQUES[$ver];
    $datosCw = $totalCw - $ecLen * $nBloq;

    // 2) Bits: modo byte (0100) + largo + datos + terminador + relleno.
    $bits = [];
    $agregar = function (int $val, int $cant) use (&$bits) {
        for ($i = $cant - 1; $i >= 0; $i--) { $bits[] = ($val >> $i) & 1; }
    };
    $agregar(0b0100, 4);
    $agregar($len, $ver <= 9 ? 8 : 16);
    foreach ($bytes as $b) { $agregar($b, 8); }
    $capBits = $datosCw * 8;
    $agregar(0, min(4, $capBits - count($bits)));
    $agregar(0, (8 - count($bits) % 8) % 8);
    for ($pad = 0xEC; count($bits) < $capBits; $pad ^= (0xEC ^ 0x11)) { $agregar($pad, 8); }
    $cw = [];
    for ($i = 0; $i < count($bits); $i += 8) {
        $b = 0;
        for ($j = 0; $j < 8; $j++) { $b = ($b << 1) | $bits[$i + $j]; }
        $cw[] = $b;
    }

    // 3) Bloques + Reed-Solomon + intercalado.
    $nCortos    = $nBloq - $totalCw % $nBloq;
    $largoCorto = intdiv($totalCw, $nBloq);
    $div = qr_rs_divisor($ecLen);
    $bloques = [];
    $k = 0;
    for ($i = 0; $i < $nBloq; $i++) {
        $nd = $largoCorto - $ecLen + ($i < $nCortos ? 0 : 1);
        $dat = array_slice($cw, $k, $nd);
        $k += $nd;
        $bloques[] = ['d' => $dat, 'e' => qr_rs_resto($dat, $div)];
    }
    $final = [];
    for ($i = 0; $i <= $largoCorto - $ecLen; $i++) {
        foreach ($bloques as $bl) { if (isset($bl['d'][$i])) { $final[] = $bl['d'][$i]; } }
    }
    for ($i = 0; $i < $ecLen; $i++) {
        foreach ($bloques as $bl) { $final[] = $bl['e'][$i]; }
    }

    // 4) Patrones fijos. $m[y][x]; $fijo marca lo que no son datos.
    $n = 17 + 4 * $ver;
    $m    = array_fill(0, $n, array_fill(0, $n, false));
    $fijo = array_fill(0, $n, array_fill(0, $n, false));
    $set = function (array &$mat, int $x, int $y, bool $negro) use (&$fijo) {
        $mat[$y][$x] = $negro; $fijo[$y][$x] = true;
    };

    for ($i = 0; $i < $n; $i++) { $set($m, 6, $i, $i % 2 === 0); $set($m, $i, 6, $i % 2 === 0); }  // timing
    foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {                                     // buscadores
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx; $y = $cy + $dy;
                if ($x < 0 || $y < 0 || $x >= $n || $y >= $n) continue;
                $d = max(abs($dx), abs($dy));
                $set($m, $x, $y, $d !== 2 && $d !== 4);
            }
        }
    }
    $al = qr_pos_alineacion($ver);
    $na = count($al);
    for ($i = 0; $i < $na; $i++) {
        for ($j = 0; $j < $na; $j++) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $na - 1) || ($i === $na - 1 && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $set($m, $al[$i] + $dx, $al[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                }
            }
        }
    }
    // Información de formato (nivel M = 00 + máscara), con BCH(15,5).
    $formato = function (array &$mat, int $mascara) use ($n, $set) {
        $dato = (0b00 << 3) | $mascara;
        $r = $dato;
        for ($i = 0; $i < 10; $i++) { $r = ($r << 1) ^ (($r >> 9) * 0x537); }
        $b = (($dato << 10) | $r) ^ 0x5412;
        $bit = fn($i) => (($b >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) { $set($mat, 8, $i, $bit($i)); }
        $set($mat, 8, 7, $bit(6)); $set($mat, 8, 8, $bit(7)); $set($mat, 7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) { $set($mat, 14 - $i, 8, $bit($i)); }
        for ($i = 0; $i < 8; $i++)  { $set($mat, $n - 1 - $i, 8, $bit($i)); }
        for ($i = 8; $i < 15; $i++) { $set($mat, 8, $n - 15 + $i, $bit($i)); }
        $set($mat, 8, $n - 8, true);   // módulo oscuro fijo
    };
    $formato($m, 0);   // reserva su lugar antes de ubicar los datos
    if ($ver >= 7) {   // información de versión, BCH(18,6)
        $r = $ver;
        for ($i = 0; $i < 12; $i++) { $r = ($r << 1) ^ (($r >> 11) * 0x1F25); }
        $b = ($ver << 12) | $r;
        for ($i = 0; $i < 18; $i++) {
            $neg = (($b >> $i) & 1) === 1;
            $a = $n - 11 + $i % 3; $c = intdiv($i, 3);
            $set($m, $a, $c, $neg); $set($m, $c, $a, $neg);
        }
    }

    // 5) Datos en zigzag, de a dos columnas desde la derecha.
    $i = 0; $totBits = count($final) * 8;
    for ($der = $n - 1; $der >= 1; $der -= 2) {
        if ($der === 6) { $der = 5; }
        for ($vert = 0; $vert < $n; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $der - $j;
                $y = ((($der + 1) & 2) === 0) ? $n - 1 - $vert : $vert;
                if (!$fijo[$y][$x] && $i < $totBits) {
                    $m[$y][$x] = (($final[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                    $i++;
                }
            }
        }
    }

    // 6) Las 8 máscaras: nos quedamos con la de menor penalización.
    $mejor = null; $mejorP = PHP_INT_MAX;
    for ($k = 0; $k < 8; $k++) {
        $p = $m;
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($fijo[$y][$x]) continue;
                switch ($k) {
                    case 0: $inv = ($x + $y) % 2 === 0; break;
                    case 1: $inv = $y % 2 === 0; break;
                    case 2: $inv = $x % 3 === 0; break;
                    case 3: $inv = ($x + $y) % 3 === 0; break;
                    case 4: $inv = (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0; break;
                    case 5: $inv = ($x * $y) % 2 + ($x * $y) % 3 === 0; break;
                    case 6: $inv = (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0; break;
                    default: $inv = ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0;
                }
                if ($inv) { $p[$y][$x] = !$p[$y][$x]; }
            }
        }
        $formato($p, $k);
        $pen = qr_penalizacion($p, $n);
        if ($pen < $mejorP) { $mejorP = $pen; $mejor = $p; }
    }
    return $mejor;
}

// Reglas de penalización 1, 2 y 4 de la norma (la 3 es opcional para elegir máscara).
function qr_penalizacion(array $mat, int $n): int {
    $p = 0; $negros = 0;
    for ($a = 0; $a < $n; $a++) {
        foreach ([0, 1] as $eje) {
            $run = 1;
            for ($b = 1; $b < $n; $b++) {
                $cur  = $eje ? $mat[$b][$a] : $mat[$a][$b];
                $prev = $eje ? $mat[$b - 1][$a] : $mat[$a][$b - 1];
                if ($cur === $prev) { $run++; if ($run === 5) $p += 3; elseif ($run > 5) $p++; }
                else { $run = 1; }
            }
        }
    }
    for ($y = 0; $y < $n; $y++) {
        for ($x = 0; $x < $n; $x++) {
            if ($mat[$y][$x]) $negros++;
            if ($x < $n - 1 && $y < $n - 1) {
                $c = $mat[$y][$x];
                if ($c === $mat[$y][$x + 1] && $c === $mat[$y + 1][$x] && $c === $mat[$y + 1][$x + 1]) $p += 3;
            }
        }
    }
    return $p + intdiv(abs($negros * 20 - $n * $n * 10), $n * $n) * 10;
}

}
