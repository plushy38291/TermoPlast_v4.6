<?php
/**
 * catalogo.php
 * FUENTE ÚNICA de la configuración del sistema. Productos, pesos, horas,
 * estados, LÍMITES de la máquina y puntos de retiro: todo se lee DESDE ACÁ.
 * Si algo cambia, se toca en UN solo lugar.
 */

// Tipos oficiales. Claves SIEMPRE en minúscula.
$TIPOS_OBJETO = ['maceta', 'portavasos', 'llavero'];

// ------------------------------------------------------------
// PESO DE CADA PIEZA, calculado desde sus MEDIDAS de referencia.
//   gramos = volumen (cm³) × densidad del HDPE (0,95 g/cm³)
// Las medidas son las de la pieza estándar de cada tipo; si cambia el
// molde, se tocan acá y todo el sistema (pedidos, impacto, simulador,
// chatbot) se recalcula solo.
// ------------------------------------------------------------
$DENSIDAD_HDPE = 0.95;   // g/cm³ (polietileno de alta densidad, el de las tapitas)

$MEDIDAS_REF = [
    // Llavero rectangular de 50 × 30 mm, 4 mm de espesor, con agujero de Ø 5 mm.
    'llavero'    => ['ancho' => 50, 'largo' => 30, 'espesor' => 4, 'agujero' => 5],
    // Portavasos redondo de Ø 100 mm y 5 mm de espesor.
    'portavasos' => ['diametro' => 100, 'espesor' => 5],
    // Maceta cónica: boca Ø 100 mm, base Ø 75 mm, 90 mm de alto,
    // pared de 3 mm y fondo de 4 mm.
    'maceta'     => ['diam_boca' => 100, 'diam_base' => 75, 'alto' => 90, 'pared' => 3, 'fondo' => 4],
];

/** Volumen en cm³ de la pieza estándar de cada tipo (medidas en mm). */
if (!function_exists('volumen_pieza_cm3')) {
function volumen_pieza_cm3(string $tipo, array $m): float {
    switch ($tipo) {
        case 'llavero':
            $mm3 = $m['ancho'] * $m['largo'] * $m['espesor']
                 - M_PI * ($m['agujero'] / 2) ** 2 * $m['espesor'];
            break;
        case 'portavasos':
            $mm3 = M_PI * ($m['diametro'] / 2) ** 2 * $m['espesor'];
            break;
        case 'maceta':
            $r1 = $m['diam_boca'] / 2; $r2 = $m['diam_base'] / 2;
            $generatriz = sqrt($m['alto'] ** 2 + ($r1 - $r2) ** 2);
            $mm3 = M_PI * ($r1 + $r2) * $generatriz * $m['pared']   // pared lateral
                 + M_PI * $r2 ** 2 * $m['fondo'];                    // fondo
            break;
        default:
            $mm3 = 0;
    }
    return $mm3 / 1000;
}
}

// Gramos de plástico por UNIDAD (se calculan desde las medidas de arriba).
$GRAMOS_POR_TIPO = [];
foreach ($MEDIDAS_REF as $tipo => $m) {
    $GRAMOS_POR_TIPO[$tipo] = (int)ceil(volumen_pieza_cm3($tipo, $m) * $DENSIDAD_HDPE);
}

// Horas de taller por UNIDAD (para el KPI de trabajo inclusivo).
$HORAS_POR_TIPO = [
    'maceta'     => 1.4,
    'portavasos' => 0.3,
    'llavero'    => 0.9,
];

// Nombre "lindo" del tipo para mostrar en pantalla.
$NOMBRE_LINDO = [
    'maceta'     => 'Maceta',
    'portavasos' => 'Portavasos',
    'llavero'    => 'Llavero',
];

// Estados de un PEDIDO (clave interna => texto para el usuario).
$ESTADOS_PEDIDO = [
    'registrado'       => 'Registrado',
    'en_calentamiento' => 'En calentamiento',
    'moldeado'         => 'Moldeado',
    'finalizado'       => 'Finalizado',
    'cancelado'        => 'Cancelado',
];

// Estados de un DISEÑO.
$ESTADOS_DISENO = [
    'en_revision' => 'En revisión',
    'aprobado'    => 'Aprobado',
    'rechazado'   => 'Rechazado',
];

// ------------------------------------------------------------
// LÍMITES FÍSICOS DE LA MÁQUINA (área de trabajo).
// La máquina real mide 80 x 50 cm, con ~20 cm de altura tolerable.
// Lo guardamos en MILÍMETROS porque el formulario trabaja en mm.
// ⚠️ Si tu máquina fuera de otra escala, cambiás SOLO estos tres números.
// ------------------------------------------------------------
$LIMITES = [
    'ancho_mm'  => 800,   // 80 cm
    'largo_mm'  => 500,   // 50 cm
    'altura_mm' => 200,   // 20 cm (espesor/alto)
];

// Peso de una tapita de referencia: tapa de gaseosa 28 mm (rosca PCO 1881,
// la de las botellas de Manaos y la mayoría de las gaseosas), de HDPE,
// Ø 31,5 mm × 15,4 mm de alto, ≈ 2,15 g. Conviene confirmarlo pesando
// 10 tapitas reales en una balanza de cocina y dividiendo por 10.
$PESO_TAPITA_G = 2.15;

// Puntos de retiro disponibles (por ahora, uno solo).
$PUNTOS_RETIRO = [
    'Escuela Técnica N° 3 Roberto Arlt — Las Araucarias 1450, Tortuguitas',
];

// ------------------------------------------------------------
//  URL PÚBLICA (para los códigos QR)
//  Los QR deben apuntar a una dirección que OTRO dispositivo (un
//  celular) pueda abrir. "localhost" NO sirve: desde el celular
//  apunta al propio celular y da "conexión rechazada".
//
//  Dejala VACÍA ('') y el sistema intenta usar solo la IP de red de
//  la PC servidor. O, mejor y más estable, ESCRIBÍ acá la base
//  pública, por ejemplo la IP de tu PC en la red Wi-Fi:
//      define('URL_PUBLICA', 'http://192.168.0.15/TermoPlast');
//  (en Windows la ves con  ipconfig  → "Dirección IPv4").
//  Si algún día lo subís a un hosting con dominio:
//      define('URL_PUBLICA', 'https://termoplast.midominio.com');
//
//  Requisitos para escanear desde otro celular:
//   · el celular y la PC en la MISMA red Wi-Fi;
//   · el Firewall de Windows debe permitir Apache (puerto 80).
// ------------------------------------------------------------
if (!defined('URL_PUBLICA')) {
    // IP de red Wi-Fi de la PC servidor (ipconfig → "Dirección IPv4").
    // Si cambiás de red y la IP cambia, actualizá esta línea.
    // En Docker/Codespaces se toma de la variable de entorno URL_PUBLICA; vacio =
    // autodetectar desde el host de la peticion (recomendado en Codespaces).
    define('URL_PUBLICA', getenv('URL_PUBLICA') ?: '');
}