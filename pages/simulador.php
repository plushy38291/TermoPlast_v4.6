<?php
// ============================================================
//  simulador.php — Simulación interactiva de la prensa de
//  moldeo por compresión. No guarda nada en la base: sirve para
//  mostrar (al usuario y al jurado) cómo una carga de tapitas se
//  convierte en una pieza, usando los MISMOS números del sistema
//  (gramos por pieza, peso de tapita y CO₂ por material).
// ============================================================
require __DIR__ . '/../includes/proteger.php';
require __DIR__ . '/../config/conexion.php';
require __DIR__ . '/../config/catalogo.php';
require __DIR__ . '/../includes/funciones.php';

$materiales = $pdo->query("SELECT id, nombre, co2_por_gramo FROM materiales ORDER BY id")->fetchAll();

// Temperatura aproximada de moldeo por material.
$TEMP_MOLDEO = ['HDPE' => 180, 'PP' => 200];

// Tiempos del ciclo (minutos). Calentamiento MEDIDO en la máquina real:
// llega a 200 °C en 3 a 4 minutos (tomamos 3,5). Prensado y enfriado son
// estimados hasta medirlos; se cambian solo acá.
$CICLO_MIN = [
    'calentar_a_200' => 3.5,
    'prensado'       => 3,
    'enfriado'       => 5,
];

$piezas = [];
foreach ($TIPOS_OBJETO as $t) {
    $g = (int)($GRAMOS_POR_TIPO[$t] ?? 0);
    $piezas[] = [
        'tipo'    => $t,
        'nombre'  => $NOMBRE_LINDO[$t] ?? $t,
        'gramos'  => $g,
        'tapitas' => $PESO_TAPITA_G > 0 ? (int)ceil($g / $PESO_TAPITA_G) : 0,
    ];
}
// Pieza de la prueba real (feria Ideart): una moneda = UNA tapita.
$piezas[] = [
    'tipo'    => 'moneda',
    'nombre'  => 'Moneda (prueba Ideart)',
    'gramos'  => round((float)$PESO_TAPITA_G, 2),
    'tapitas' => 1,
];
$mats = [];
foreach ($materiales as $m) {
    $mats[] = [
        'nombre' => $m['nombre'],
        'co2'    => (float)$m['co2_por_gramo'],
        'temp'   => $TEMP_MOLDEO[strtoupper($m['nombre'])] ?? 190,
    ];
}
$CONFIG_SIM = [
    'piezas'      => $piezas,
    'materiales'  => $mats,
    'pesoTapita'  => (float)$PESO_TAPITA_G,
    'ciclo'       => $CICLO_MIN,
    'estados'     => array_values(array_intersect_key($ESTADOS_PEDIDO, array_flip(['registrado','en_calentamiento','moldeado','finalizado']))),
    'urlPedido'   => url_publica_base() . '/pages/hacer_pedido.php',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Simulador de la máquina - TermoPlast</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/estilos.css?v=<?php echo ASSET_V; ?>">
    <link rel="icon" type="image/svg+xml" href="<?php echo BASE_URL; ?>/assets/img/favicon.svg">
    <meta name="theme-color" content="#15b3a6">
</head>
<body>

    <?php $pagina_activa = "simulador"; include __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Simulador de la prensa ⚙️</h1>
            <p>Cargá tapitas, elegí la pieza y mirá cómo la prensa de moldeo por compresión las convierte en un producto nuevo.</p>
        </div>

        <div class="sim-grid" id="simulador" data-config="<?php echo htmlspecialchars(json_encode($CONFIG_SIM), ENT_QUOTES); ?>">

            <!-- ===== Máquina ===== -->
            <div class="card sim-maquina">
                <div class="rowh">
                    <div class="card-h">Prensa TermoPlast · 80 × 50 cm</div>
                    <span class="sim-estado" id="simEstado">En espera</span>
                </div>
                <svg class="sim-svg" viewBox="0 0 440 420" role="img" aria-labelledby="simSvgT">
                    <title id="simSvgT">Prensa de moldeo por compresión</title>
                    <defs>
                        <linearGradient id="gMetal" x1="0" x2="1">
                            <stop offset="0" stop-color="#5d6b66"/><stop offset=".5" stop-color="#8fa09a"/><stop offset="1" stop-color="#55635e"/>
                        </linearGradient>
                        <linearGradient id="gCuerpo" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#1c8f86"/><stop offset="1" stop-color="#0f6e67"/>
                        </linearGradient>
                        <filter id="fFundido"><feGaussianBlur id="simBlur" stdDeviation="0"/></filter>
                        <radialGradient id="gBrillo"><stop offset="0" stop-color="#ffb347" stop-opacity=".85"/><stop offset="1" stop-color="#ff5a1f" stop-opacity="0"/></radialGradient>
                        <clipPath id="clipCavidad"><rect x="140" y="252" width="160" height="22" rx="3"/></clipPath>
                    </defs>

                    <ellipse cx="220" cy="398" rx="190" ry="14" class="sim-sombra"/>

                    <!-- Termómetro lateral -->
                    <g class="sim-termo">
                        <rect x="26" y="120" width="16" height="200" rx="8" class="sim-termo-tubo"/>
                        <rect id="simTermoNivel" x="29" y="317" width="10" height="0" rx="5" fill="#ff6b3d"/>
                        <circle cx="34" cy="330" r="13" fill="#ff6b3d"/>
                        <text x="34" y="110" text-anchor="middle" class="sim-mini">°C</text>
                    </g>

                    <!-- Base / gabinete -->
                    <rect x="70" y="320" width="300" height="70" rx="12" fill="url(#gCuerpo)"/>
                    <g class="sim-rejilla"><rect x="92" y="340" width="70" height="4" rx="2"/><rect x="92" y="350" width="70" height="4" rx="2"/><rect x="92" y="360" width="70" height="4" rx="2"/></g>
                    <text x="300" y="365" text-anchor="middle" class="sim-marca">TERMOPLAST</text>

                    <!-- Columnas -->
                    <rect x="96" y="60" width="18" height="262" rx="4" fill="url(#gMetal)"/>
                    <rect x="326" y="60" width="18" height="262" rx="4" fill="url(#gMetal)"/>

                    <!-- Travesaño superior + cilindro hidráulico -->
                    <rect x="180" y="8" width="80" height="44" rx="8" fill="url(#gCuerpo)"/>
                    <rect x="70" y="46" width="300" height="34" rx="10" fill="url(#gCuerpo)"/>
                    <circle cx="96" cy="63" r="5" class="sim-tornillo"/><circle cx="344" cy="63" r="5" class="sim-tornillo"/>

                    <!-- Plato superior (se mueve) -->
                    <g id="simPlatoSup">
                        <rect x="208" y="80" width="24" height="60" fill="url(#gMetal)"/>
                        <rect x="120" y="138" width="200" height="30" rx="5" class="sim-plato sim-calor"/>
                        <path d="M132 153 h176" class="sim-resist"/>
                        <rect x="140" y="166" width="160" height="10" rx="2" class="sim-macho"/>
                    </g>

                    <!-- Brillo de calor -->
                    <ellipse id="simBrillo" cx="220" cy="262" rx="150" ry="46" fill="url(#gBrillo)" opacity="0"/>

                    <!-- Plato inferior + molde -->
                    <rect x="120" y="274" width="200" height="30" rx="5" class="sim-plato sim-calor"/>
                    <path d="M132 289 h176" class="sim-resist"/>
                    <rect x="134" y="246" width="172" height="30" rx="4" class="sim-molde"/>
                    <rect x="140" y="252" width="160" height="22" rx="3" class="sim-cavidad"/>

                    <!-- Carga de tapitas dentro del molde -->
                    <g clip-path="url(#clipCavidad)"><g id="simCarga" filter="url(#fFundido)"></g></g>

                    <!-- Tapitas cayendo -->
                    <g id="simCaida"></g>

                    <!-- Vapor -->
                    <g id="simVapor" opacity="0">
                        <circle cx="150" cy="236" r="7" class="sim-vapor v1"/>
                        <circle cx="220" cy="232" r="9" class="sim-vapor v2"/>
                        <circle cx="290" cy="236" r="7" class="sim-vapor v3"/>
                    </g>

                    <!-- Tablero de control -->
                    <g>
                        <rect x="372" y="130" width="60" height="150" rx="10" class="sim-tablero"/>
                        <rect x="380" y="142" width="44" height="26" rx="4" class="sim-display"/>
                        <text x="402" y="160" text-anchor="middle" id="simTempTxt" class="sim-display-txt">25°</text>
                        <circle cx="390" cy="186" r="5" id="ledCal" class="sim-led"/><text x="400" y="189" class="sim-mini">CAL</text>
                        <circle cx="390" cy="204" r="5" id="ledPren" class="sim-led"/><text x="400" y="207" class="sim-mini">PREN</text>
                        <circle cx="390" cy="222" r="5" id="ledFrio" class="sim-led"/><text x="400" y="225" class="sim-mini">FRÍO</text>
                        <rect x="382" y="236" width="40" height="8" rx="4" class="sim-termo-tubo"/>
                        <rect x="382" y="236" width="0" height="8" rx="4" id="simPresion" fill="#15b3a6"/>
                        <text x="402" y="262" text-anchor="middle" class="sim-mini">PRESIÓN</text>
                    </g>
                </svg>

                <div class="sim-lecturas">
                    <div><span>Temperatura</span><strong id="simLecTemp">25 °C</strong></div>
                    <div><span>Carga</span><strong id="simLecCarga">0 g</strong></div>
                    <div><span>Tiempo de ciclo</span><strong id="simLecTiempo">0:00</strong></div>
                </div>
                <ol class="sim-etapas" id="simEtapas"></ol>
            </div>

            <!-- ===== Controles ===== -->
            <div class="card sim-panel">
                <div class="sim-paso">
                    <div class="card-h">1. Elegí la pieza</div>
                    <div class="sim-opciones" id="simPiezas"></div>
                </div>
                <div class="sim-paso">
                    <div class="card-h">2. Material</div>
                    <div class="sim-opciones" id="simMateriales"></div>
                </div>
                <div class="sim-paso">
                    <div class="card-h">3. Color de las tapitas</div>
                    <div class="sim-colores" id="simColores"></div>
                    <div class="sim-acciones">
                        <button type="button" class="btn" id="simIngresar">+ Ingresar 10 tapitas</button>
                        <button type="button" class="btn btn-secondary" id="simLlenar">Completar carga</button>
                    </div>
                    <div class="sim-progreso" aria-hidden="true"><i id="simBarra"></i></div>
                    <p class="sim-nota" id="simCuenta" aria-live="polite">0 de 0 tapitas</p>
                </div>
                <div class="sim-paso">
                    <div class="card-h">4. Moldear</div>
                    <button type="button" class="btn sim-iniciar" id="simIniciar" disabled>Iniciar ciclo de moldeo</button>
                    <button type="button" class="btn btn-secondary sim-vaciar" id="simVaciar">Vaciar molde</button>
                </div>
                <p class="sim-nota">Simulación ilustrativa: los gramos por pieza, el peso de la tapita y el CO₂ son los mismos que usa el sistema; las temperaturas y los tiempos son aproximados.</p>
            </div>
        </div>

        <!-- ===== Resultado (modal) ===== -->
        <div class="sim-modal" id="simModal" hidden>
            <div class="sim-modal-caja card" role="dialog" aria-modal="true" aria-labelledby="simModalT">
                <div class="rowh">
                    <span class="sim-badge">✔ Pieza terminada</span>
                    <strong class="sim-co2" id="simResCo2"></strong>
                </div>
                <h3 id="simModalT"></h3>
                <p class="sim-nota" id="simResLote"></p>
                <div class="sim-res">
                    <svg viewBox="0 0 160 160" class="sim-res-pieza" id="simResPieza" aria-hidden="true"></svg>
                    <ul class="sim-res-datos" id="simResDatos"></ul>
                </div>
                <div class="sim-res-qr">
                    <div class="qr-box" id="simQr"></div>
                    <p class="sim-nota">Escaneá el QR para pedir esta pieza de verdad en TermoPlast.</p>
                </div>
                <div class="sim-acciones">
                    <a class="btn" href="<?php echo BASE_URL; ?>/pages/hacer_pedido.php">Hacer este pedido</a>
                    <button type="button" class="btn btn-secondary" id="simOtra">Moldear otra pieza</button>
                </div>
            </div>
        </div>
    </main>

    <script src="<?php echo BASE_URL; ?>/assets/js/vendor/qrcode.js"></script>
    <script src="<?php echo BASE_URL; ?>/assets/js/simulador.js?v=<?php echo ASSET_V; ?>"></script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
