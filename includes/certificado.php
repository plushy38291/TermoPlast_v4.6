<?php
// ============================================================
//  certificado.php — Certificado de impacto ambiental del emprendedor.
//
//  · cert_datos()   → suma los pedidos FINALIZADOS (kg, tapitas, CO₂, piezas).
//  · cert_emitir()  → guarda el certificado con un código único
//                     (TP-XXXX-XXXX). Si los números no cambiaron desde el
//                     último, reutiliza ese código (no llena la tabla).
//  · cert_buscar()  → para la página pública de verificación.
//  · cert_pdf()     → arma el PDF (A4 apaisado) con un QR que apunta a
//                     la verificación. Sin librerías externas.
// ============================================================
require_once __DIR__ . '/qr_matriz.php';

function cert_tabla_ok(PDO $pdo): void {
    static $hecho = false;
    if ($hecho) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS certificados (
        id INT AUTO_INCREMENT PRIMARY KEY,
        codigo VARCHAR(14) NOT NULL UNIQUE,
        emprendedor_id INT NOT NULL,
        nombre VARCHAR(100) NOT NULL,
        kg DECIMAL(10,3) NOT NULL,
        tapitas INT NOT NULL,
        co2 DECIMAL(10,2) NOT NULL,
        piezas INT NOT NULL,
        desde DATE NULL,
        hasta DATE NULL,
        emitido DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (emprendedor_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $hecho = true;
}

function cert_datos(PDO $pdo, int $eid, float $pesoTapita): array {
    $st = $pdo->prepare(
        "SELECT COALESCE(SUM(p.gramos_totales),0) AS g,
                COALESCE(SUM(p.gramos_totales * m.co2_por_gramo),0) AS co2,
                COALESCE(SUM(p.cantidad),0) AS piezas,
                MIN(DATE(p.fecha)) AS desde, MAX(DATE(p.fecha)) AS hasta
         FROM pedidos p INNER JOIN materiales m ON p.material_id = m.id
         WHERE p.emprendedor_id = ? AND p.estado = 'finalizado'");
    $st->execute([$eid]);
    $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $g = (float)($r['g'] ?? 0);
    return [
        'kg'      => round($g / 1000, 3),
        'tapitas' => $pesoTapita > 0 ? (int)round($g / $pesoTapita) : 0,
        'co2'     => round((float)($r['co2'] ?? 0), 2),
        'piezas'  => (int)($r['piezas'] ?? 0),
        'desde'   => $r['desde'] ?? null,
        'hasta'   => $r['hasta'] ?? null,
    ];
}

function cert_codigo_nuevo(): string {
    $alf = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // sin 0/O ni 1/I para que no se confundan
    $s = '';
    for ($i = 0; $i < 8; $i++) { $s .= $alf[random_int(0, strlen($alf) - 1)]; }
    return 'TP-' . substr($s, 0, 4) . '-' . substr($s, 4);
}

function cert_emitir(PDO $pdo, int $eid, string $nombre, array $d): array {
    cert_tabla_ok($pdo);
    $st = $pdo->prepare("SELECT * FROM certificados WHERE emprendedor_id = ? ORDER BY id DESC LIMIT 1");
    $st->execute([$eid]);
    $ult = $st->fetch(PDO::FETCH_ASSOC);
    if ($ult && abs((float)$ult['kg'] - $d['kg']) < 0.0005 && (int)$ult['piezas'] === $d['piezas']
        && $ult['nombre'] === $nombre) {
        return $ult;
    }
    for ($intento = 0; $intento < 5; $intento++) {
        $codigo = cert_codigo_nuevo();
        try {
            $ins = $pdo->prepare("INSERT INTO certificados (codigo, emprendedor_id, nombre, kg, tapitas, co2, piezas, desde, hasta)
                                  VALUES (?,?,?,?,?,?,?,?,?)");
            $ins->execute([$codigo, $eid, $nombre, $d['kg'], $d['tapitas'], $d['co2'], $d['piezas'], $d['desde'], $d['hasta']]);
            $st = $pdo->prepare("SELECT * FROM certificados WHERE codigo = ?");
            $st->execute([$codigo]);
            return $st->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            if ($intento === 4) throw $e;   // código repetido (muy raro): probamos otro
        }
    }
    throw new RuntimeException('No se pudo emitir el certificado');
}

function cert_buscar(PDO $pdo, string $codigo): ?array {
    $codigo = strtoupper(trim($codigo));
    if (!preg_match('/^TP-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $codigo)) return null;
    cert_tabla_ok($pdo);
    $st = $pdo->prepare("SELECT * FROM certificados WHERE codigo = ?");
    $st->execute([$codigo]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

// ------------------------------------------------------------
//  PDF del certificado
// ------------------------------------------------------------
function cert_num(float $v, int $dec = 0): string {
    return number_format($v, $dec, ',', '.');
}
function cert_fecha(?string $f): string {
    return $f ? date('d/m/Y', strtotime($f)) : '-';
}

// Anchos de Helvetica (1/1000 de em) para centrar el texto, caracteres 32..126.
function cert_anchos(bool $negrita): array {
    static $cache = [];
    $k = $negrita ? 'b' : 'r';
    if (isset($cache[$k])) return $cache[$k];
    $reg = '278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584';
    $bol = '278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584';
    return $cache[$k] = array_map('intval', explode(',', $negrita ? $bol : $reg));
}

class CertificadoPDF
{
    private string $s = '';            // contenido de la página
    public float $W = 842, $H = 595;   // A4 apaisado (puntos)

    private function win(string $t): string {
        $r = @iconv('UTF-8', 'CP1252//TRANSLIT', $t);
        if ($r === false) { $r = $t; }
        return $r;
    }
    private function esc(string $cp): string {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $cp);
    }
    public function ancho(string $t, float $tam, bool $neg = false): float {
        $a = cert_anchos($neg);
        $cp = $this->win($t);
        $w = 0;
        for ($i = 0, $n = strlen($cp); $i < $n; $i++) {
            $c = ord($cp[$i]);
            if ($c >= 32 && $c <= 126) { $w += $a[$c - 32]; }
            else {
                $base = @iconv('CP1252', 'ASCII//TRANSLIT', $cp[$i]);
                $b = ($base !== false && $base !== '') ? ord($base[0]) : 110;
                $w += ($b >= 32 && $b <= 126) ? $a[$b - 32] : 556;
            }
        }
        return $w * $tam / 1000;
    }
    private function rgb(string $hex): string {
        $hex = ltrim($hex, '#');
        return sprintf('%.3f %.3f %.3f', hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255);
    }
    // Coordenadas "de arriba hacia abajo" (y = distancia desde el borde superior).
    public function texto(float $x, float $y, string $t, float $tam, string $color = '#1f2d2a', bool $neg = false, string $alin = 'L'): void {
        if ($alin === 'C') { $x -= $this->ancho($t, $tam, $neg) / 2; }
        if ($alin === 'R') { $x -= $this->ancho($t, $tam, $neg); }
        $f = $neg ? 'F2' : 'F1';
        $yy = $this->H - $y;
        $this->s .= sprintf("BT %s rg /%s %.1f Tf %.2f %.2f Td (%s) Tj ET\n", $this->rgb($color), $f, $tam, $x, $yy, $this->esc($this->win($t)));
    }
    public function rect(float $x, float $y, float $w, float $h, ?string $relleno, ?string $borde = null, float $grosor = 1): void {
        $yy = $this->H - $y - $h;
        $op = $relleno && $borde ? 'B' : ($relleno ? 'f' : 'S');
        $pre = '';
        if ($relleno) $pre .= $this->rgb($relleno) . ' rg ';
        if ($borde)   $pre .= $this->rgb($borde) . ' RG ' . $grosor . ' w ';
        $this->s .= sprintf("%s%.2f %.2f %.2f %.2f re %s\n", $pre, $x, $yy, $w, $h, $op);
    }
    public function linea(float $x1, float $y1, float $x2, float $y2, string $color, float $grosor = 1): void {
        $this->s .= sprintf("%s RG %.2f w %.2f %.2f m %.2f %.2f l S\n", $this->rgb($color), $grosor, $x1, $this->H - $y1, $x2, $this->H - $y2);
    }
    public function circulo(float $cx, float $cy, float $r, string $relleno): void {
        $k = 0.5523 * $r; $y = $this->H - $cy;
        $this->s .= $this->rgb($relleno) . ' rg ' . sprintf(
            "%.2f %.2f m %.2f %.2f %.2f %.2f %.2f %.2f c %.2f %.2f %.2f %.2f %.2f %.2f c %.2f %.2f %.2f %.2f %.2f %.2f c %.2f %.2f %.2f %.2f %.2f %.2f c f\n",
            $cx + $r, $y,
            $cx + $r, $y + $k, $cx + $k, $y + $r, $cx, $y + $r,
            $cx - $k, $y + $r, $cx - $r, $y + $k, $cx - $r, $y,
            $cx - $r, $y - $k, $cx - $k, $y - $r, $cx, $y - $r,
            $cx + $k, $y - $r, $cx + $r, $y - $k, $cx + $r, $y);
    }
    public function qr(float $x, float $y, float $lado, array $mat): void {
        $n = count($mat);
        $q = 2;                               // zona blanca alrededor (módulos)
        $mod = $lado / ($n + 2 * $q);
        $this->rect($x, $y, $lado, $lado, '#ffffff');
        $ops = '0 0 0 rg ';
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if (!$mat[$r][$c]) continue;
                $px = $x + ($c + $q) * $mod;
                $py = $this->H - ($y + ($r + $q + 1) * $mod);
                $ops .= sprintf('%.3f %.3f %.3f %.3f re ', $px, $py, $mod + 0.02, $mod + 0.02);
            }
        }
        $this->s .= $ops . "f\n";
    }
    public function salida(string $titulo): string {
        $stream = $this->s;
        $objs = [];
        $objs[] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objs[] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
        $objs[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$this->W} {$this->H}] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>";
        $objs[] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objs[] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $objs[] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
        $objs[] = "<< /Title (" . $this->esc($this->win($titulo)) . ") /Producer (TermoPlast) /CreationDate (D:" . date('YmdHis') . ") >>";
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $off = [];
        foreach ($objs as $i => $o) {
            $off[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n" . $o . "\nendobj\n";
        }
        $xref = strlen($out);
        $n = count($objs) + 1;
        $out .= "xref\n0 $n\n0000000000 65535 f \n";
        foreach ($off as $o) { $out .= sprintf("%010d 00000 n \n", $o); }
        $out .= "trailer\n<< /Size $n /Root 1 0 R /Info " . count($objs) . " 0 R >>\nstartxref\n$xref\n%%EOF";
        return $out;
    }
}

function cert_pdf(array $c, string $urlVerificar, float $pesoTapita): string {
    $p = new CertificadoPDF();
    $W = $p->W; $cx = $W / 2;
    $verde = '#0e8f86'; $verdeOsc = '#0b6b64'; $gris = '#5b6b67'; $suave = '#e7f6f3';

    // Marco
    $p->rect(0, 0, $W, $p->H, '#fbfdfc');
    $p->rect(18, 18, $W - 36, $p->H - 36, null, $verde, 3);
    $p->rect(26, 26, $W - 52, $p->H - 52, null, '#9fd9d1', 0.8);

    // Marca
    $p->circulo(62, 62, 14, $verde);
    $p->texto(62, 66, 'TP', 11, '#ffffff', true, 'C');
    $p->texto(84, 60, 'TermoPlast', 16, $verdeOsc, true);
    $p->texto(84, 74, 'Plástico reciclado con impacto medible', 8.5, $gris);
    $p->texto($W - 50, 60, 'Certificado N° ' . $c['codigo'], 9.5, $gris, true, 'R');
    $p->texto($W - 50, 74, 'Emitido el ' . cert_fecha($c['emitido']), 8.5, $gris, false, 'R');

    // Título
    $p->texto($cx, 132, 'CERTIFICADO DE IMPACTO AMBIENTAL', 25, '#1f2d2a', true, 'C');
    $p->linea($cx - 60, 146, $cx + 60, 146, $verde, 2);
    $p->texto($cx, 176, 'Se certifica que', 13, $gris, false, 'C');
    $nombre = $c['nombre'];
    $tam = 30;
    while ($tam > 16 && $p->ancho($nombre, $tam, true) > $W - 160) { $tam -= 1; }
    $p->texto($cx, 214, $nombre, $tam, $verdeOsc, true, 'C');
    $p->texto($cx, 244, 'recuperó plástico de tapitas a través de TermoPlast y lo transformó en piezas nuevas,', 12, '#33413e', false, 'C');
    $p->texto($cx, 261, 'evitando que terminen en la basura. Este es el impacto que logró:', 12, '#33413e', false, 'C');

    // Cuatro indicadores
    $kgTxt = (float)$c['kg'] < 10 ? cert_num((float)$c['kg'], 2) : cert_num((float)$c['kg'], 1);
    $items = [
        [$kgTxt . ' kg', 'de plástico recuperado'],
        [cert_num((float)$c['tapitas']), 'tapitas que no fueron a la basura'],
        [cert_num((float)$c['co2'], 2) . ' kg', 'de CO2 evitado'],
        [cert_num((float)$c['piezas']), 'piezas fabricadas'],
    ];
    $bw = 160; $gap = 16; $x0 = $cx - (4 * $bw + 3 * $gap) / 2; $by = 284; $bh = 78;
    foreach ($items as $i => [$num, $lbl]) {
        $bx = $x0 + $i * ($bw + $gap);
        $p->rect($bx, $by, $bw, $bh, $suave);
        $p->rect($bx, $by, 4, $bh, $verde);
        $p->texto($bx + $bw / 2 + 2, $by + 38, $num, 22, $verdeOsc, true, 'C');
        $p->texto($bx + $bw / 2 + 2, $by + 60, $lbl, 9, $gris, false, 'C');
    }
    $periodo = ($c['desde'] && $c['hasta'])
        ? 'Período: pedidos finalizados del ' . cert_fecha($c['desde']) . ' al ' . cert_fecha($c['hasta']) . '.'
        : 'Período: pedidos finalizados hasta la fecha de emisión.';
    $p->texto($cx, 388, $periodo, 10, $gris, false, 'C');

    // Firma
    $p->linea(80, 470, 290, 470, '#9aa8a4', 0.8);
    $p->texto(185, 486, 'Equipo TermoPlast', 11, '#1f2d2a', true, 'C');
    $p->texto(185, 500, 'Taller de moldeado de plástico reciclado', 8.5, $gris, false, 'C');

    // QR de verificación
    $lado = 104; $qx = $W - 60 - $lado; $qy = 412;
    try { $p->qr($qx, $qy, $lado, qr_matriz($urlVerificar)); } catch (Throwable $e) { /* sin QR si la URL fuera enorme */ }
    $tx = $qx - 14;
    $p->texto($tx, 440, 'Verificá este certificado', 11, '#1f2d2a', true, 'R');
    $p->texto($tx, 456, 'Escaneá el código QR o ingresá el código', 8.5, $gris, false, 'R');
    $p->texto($tx, 470, $c['codigo'], 12, $verdeOsc, true, 'R');
    $p->texto($tx, 484, 'en "Verificar certificado", al pie de la página de TermoPlast.', 8.5, $gris, false, 'R');

    // Nota al pie
    $nota = 'Valores calculados con los pedidos finalizados. CO2 según el factor de cada material. Tapita de referencia: '
          . cert_num($pesoTapita, 2) . ' g (tapa de gaseosa de 28 mm).';
    $p->texto($cx, $p->H - 40, $nota, 7.5, '#7d8b87', false, 'C');

    return $p->salida('Certificado de impacto ' . $c['codigo']);
}
