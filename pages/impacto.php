<?php
require __DIR__ . '/../includes/proteger.php';
require __DIR__ . '/../config/conexion.php';
require __DIR__ . '/../config/catalogo.php';
require __DIR__ . '/../includes/funciones.php';

$eid = $_SESSION["emprendedor_id"];

$stmt = $pdo->prepare("SELECT COALESCE(SUM(gramos_totales),0)/1000 FROM pedidos WHERE emprendedor_id = ? AND estado = 'finalizado'");
$stmt->execute([$eid]);
$kg_reciclados = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT p.cantidad, d.tipo_objeto FROM pedidos p INNER JOIN disenos d ON p.diseno_id = d.id WHERE p.emprendedor_id = ? AND p.estado = 'finalizado'");
$stmt->execute([$eid]);
$horas_trabajo = 0;
foreach ($stmt->fetchAll() as $fila) {
    $horas_trabajo += ($HORAS_POR_TIPO[$fila['tipo_objeto']] ?? 0) * $fila['cantidad'];
}
$horas_trabajo = round($horas_trabajo, 1);

$tapitas_recuperadas = $PESO_TAPITA_G > 0 ? round(($kg_reciclados * 1000) / $PESO_TAPITA_G) : 0;
$co2_evitado = co2_evitado_kg($pdo, (int)$eid);
// Factores de las equivalencias (estimaciones; se muestran en "¿Cómo se calcula?").
$KWH_POR_KG     = 5.2;   // energía que se evita al reciclar 1 kg en vez de producir plástico virgen
$LED_KW         = 0.01;  // lamparita LED de 10 W = 0,01 kWh por hora encendida
$CO2_ARBOL_ANIO = 21;    // kg de CO₂ que absorbe un árbol urbano por año
$LITROS_POR_KG  = 2;     // litros de petróleo por kg de plástico virgen
$energia_ahorrada_kwh = round($kg_reciclados * $KWH_POR_KG, 1);
$horas_led    = $LED_KW > 0 ? (int)round($energia_ahorrada_kwh / $LED_KW) : 0;
$arboles      = (int)ceil($co2_evitado / $CO2_ARBOL_ANIO);
$litros_petro = round($kg_reciclados * $LITROS_POR_KG, 1);

// ---- Datos para los GRÁFICOS del emprendedor ----
// 1) Piezas finalizadas por tipo de objeto (doughnut).
$piezas_tipo = [];
$st = $pdo->prepare(
    "SELECT d.tipo_objeto AS tipo, COALESCE(SUM(p.cantidad),0) AS u
     FROM pedidos p INNER JOIN disenos d ON p.diseno_id = d.id
     WHERE p.emprendedor_id = ? AND p.estado = 'finalizado'
     GROUP BY d.tipo_objeto ORDER BY u DESC");
$st->execute([$eid]);
foreach ($st->fetchAll() as $r) {
    $piezas_tipo[] = ['lbl' => ($NOMBRE_LINDO[$r['tipo']] ?? $r['tipo']), 'u' => (int)$r['u']];
}
// 2) Evolución mensual de kg reciclados (últimos 12 meses, línea).
$kg_mes = [];
$st = $pdo->prepare(
    "SELECT DATE_FORMAT(fecha, '%Y-%m') AS mes, ROUND(SUM(gramos_totales)/1000, 2) AS kg
     FROM pedidos WHERE emprendedor_id = ? AND estado = 'finalizado'
       AND fecha >= (CURRENT_DATE - INTERVAL 12 MONTH)
     GROUP BY mes ORDER BY mes ASC");
$st->execute([$eid]);
foreach ($st->fetchAll() as $r) { $kg_mes[] = ['mes' => tp_mes_corto($r['mes']), 'kg' => (float)$r['kg']]; }

$GRAF = [
    'tipos'  => ['labels' => array_column($piezas_tipo, 'lbl'), 'data' => array_column($piezas_tipo, 'u')],
    'meses'  => ['labels' => array_column($kg_mes, 'mes'),      'data' => array_column($kg_mes, 'kg')],
];
$hay_datos_graf = !empty($piezas_tipo) || !empty($kg_mes);

// Progreso hacia la meta de 50 kg (anillo tipo gauge, forma mockup).
$gMeta = (int)round(min(100, $kg_reciclados / 50 * 100));
// Colores de leyenda del doughnut (coherentes con la paleta turquesa).
$paletaLeg = ['#0e8f86','#15b3a6','#2bc0b0','#57d6c6','#73e8cd'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Impacto Ambiental - TermoPlast</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/estilos.css?v=<?php echo ASSET_V; ?>">
    <link rel="icon" type="image/svg+xml" href="<?php echo BASE_URL; ?>/assets/img/favicon.svg">
    <meta name="theme-color" content="#15b3a6">
</head>
<body>

    <?php $pagina_activa = "impacto"; include __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Panel de Impacto Ecológico ♻️</h1>
            <p>Métricas consolidadas del material desviado de basurales a través de tus pedidos finalizados.</p>
            <div class="cert-acciones">
                <?php if ($kg_reciclados > 0): ?>
                    <a class="btn" href="<?php echo BASE_URL; ?>/pages/certificado.php" target="_blank" rel="noopener">📄 Descargar certificado de impacto (PDF)</a>
                    <span class="cert-nota">Incluye un QR para que cualquiera pueda verificarlo.</span>
                <?php else: ?>
                    <button type="button" class="btn" disabled>📄 Certificado de impacto (PDF)</button>
                    <span class="cert-nota">Se habilita cuando tengas tu primer pedido finalizado.</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="dash12 dash-eq">
            <!-- Stat-tiles con íconos (forma mockup) -->
            <div class="card reveal" style="grid-column:span 8;">
                <div class="card-h">Tus números de impacto</div>
                <div class="stat3">
                    <div class="stat">
                        <div class="ico">♻</div>
                        <div class="big-num"><span class="count" data-to="<?php echo $kg_reciclados; ?>" data-dec="1"><?php echo number_format($kg_reciclados, 1, ',', '.'); ?></span><small> kg</small></div>
                        <div class="l">Plástico recuperado</div>
                    </div>
                    <div class="stat">
                        <div class="ico">🧴</div>
                        <div class="big-num"><span class="count" data-to="<?php echo $tapitas_recuperadas; ?>"><?php echo number_format($tapitas_recuperadas, 0, ',', '.'); ?></span></div>
                        <div class="l">Tapitas desviadas</div>
                    </div>
                    <div class="stat">
                        <div class="ico">🌱</div>
                        <div class="big-num"><span class="count" data-to="<?php echo $co2_evitado; ?>" data-dec="1"><?php echo number_format((float)$co2_evitado, 1, ',', '.'); ?></span><small> kg</small></div>
                        <div class="l">CO₂ evitado</div>
                    </div>
                </div>
                <div class="rowh" style="margin-top:12px;border-top:1px solid var(--border);padding-top:12px;">
                    <div class="stat" style="flex:1;">
                        <div class="ico">⏱️</div>
                        <div class="big-num" style="font-size:1.5rem;"><span class="count" data-to="<?php echo $horas_trabajo; ?>" data-dec="1"><?php echo number_format((float)$horas_trabajo, 1, ',', '.'); ?></span><small> hs</small></div>
                        <div class="l">Horas de trabajo inclusivo generadas</div>
                    </div>
                </div>
            </div>

            <!-- Anillo de progreso hacia la meta (gauge) -->
            <div class="card reveal d1" style="grid-column:span 4;">
                <div class="card-h">Meta: Semilla Eco 🌿</div>
                <div class="gauges" style="justify-content:center;">
                    <div class="gauge"><div class="gwrap" style="width:150px;height:150px;">
                        <canvas id="gMeta" height="150"></canvas>
                        <div class="gtxt"><div class="gv"><?php echo $gMeta; ?>%</div><div class="gl">de 50 kg</div></div>
                    </div></div>
                </div>
                <p style="text-align:center;color:var(--text-muted);font-size:.8rem;margin:6px 0 0;">
                    <?php echo number_format($kg_reciclados, 1, ',', '.'); ?> kg de 50 kg para el sello circular.
                </p>
            </div>

            <?php if ($hay_datos_graf): ?>
            <!-- Doughnut: piezas por tipo + leyenda vertical -->
            <div class="card reveal d2" style="grid-column:span 5;">
                <div class="card-h">Piezas fabricadas por tipo</div>
                <div class="rowh" style="flex:1;align-items:center;justify-content:space-around;">
                    <div style="width:160px;height:160px;"><canvas id="chTipos" height="160"></canvas></div>
                    <div class="legv">
                        <?php foreach ($GRAF['tipos']['labels'] as $i => $lb): ?>
                            <span><i class="dotv" style="background:<?php echo $paletaLeg[$i % count($paletaLeg)]; ?>"></i> <?php echo htmlspecialchars($lb); ?> · <?php echo $GRAF['tipos']['data'][$i]; ?></span>
                        <?php endforeach; ?>
                        <?php if (empty($GRAF['tipos']['labels'])): ?><span>Aún sin piezas finalizadas</span><?php endif; ?>
                    </div>
                </div>
            </div>
            <!-- Área: kg por mes -->
            <div class="card reveal d3" style="grid-column:span 7;">
                <div class="rowh"><div class="card-h">Plástico reciclado por mes (kg)</div><span style="font-size:12px;color:var(--text-muted)">últimos 12 meses</span></div>
                <div class="ch-sm ch-meses"><canvas id="chMeses"></canvas></div>
            </div>
            <?php else: ?>
            <div class="card reveal d2" style="grid-column:span 12;">
                <p style="margin:0;">Cuando tengas pedidos <strong>finalizados</strong>, acá vas a ver tus gráficos de piezas por tipo y de plástico reciclado por mes. 📈</p>
            </div>
            <?php endif; ?>
        </div>

        <h2 class="section-title" style="margin-top: 36px;">Equivalencias Ecológicas Directas</h2>
        <div class="modules-grid">
            <div class="card module-card impact-card fade-in">
                <div class="impact-icon">🌳</div>
                <h3>Árboles Preservados</h3>
                <p class="impact-number">~<?php echo number_format($arboles, 0, ',', '.'); ?> <?php echo $arboles === 1 ? 'árbol' : 'árboles'; ?></p>
                <p>Capacidad de absorción anual de CO₂ de arbolado urbano.</p>
            </div>
            <div class="card module-card impact-card fade-in">
                <div class="impact-icon">💡</div>
                <h3>Consumo Eléctrico</h3>
                <p class="impact-number">~<?php echo number_format($horas_led, 0, ',', '.'); ?> horas</p>
                <p>De una lamparita LED de 10 W encendida con la energía ahorrada (<?php echo number_format($energia_ahorrada_kwh, 1, ',', '.'); ?> kWh).</p>
            </div>
            <div class="card module-card impact-card fade-in">
                <div class="impact-icon">🛢️</div>
                <h3>Petróleo Mitigado</h3>
                <p class="impact-number">~<?php echo number_format($litros_petro, 1, ',', '.'); ?> litros</p>
                <p>De petróleo crudo sin extraer gracias al reciclaje mecánico.</p>
            </div>
        </div>
        <details class="card como-calcula" id="como-calcula">
            <summary>¿Cómo se calcula?</summary>
            <p class="cc-intro">Solo cuentan tus pedidos <strong>finalizados</strong>. Todo parte de los gramos de plástico de cada pedido, que el sistema calcula al pedir: <em>gramos por pieza × cantidad</em>.</p>
            <div class="cc-tabla">
                <div class="cc-fila"><span>Peso de cada pieza</span><span>volumen según sus medidas × <?php echo number_format($DENSIDAD_HDPE, 2, ',', '.'); ?> g/cm³ (densidad del HDPE)</span></div>
                <div class="cc-fila"><span>Gramos por pieza</span><span><?php $tmp=[]; foreach ($GRAMOS_POR_TIPO as $t => $g) { $tmp[] = htmlspecialchars($NOMBRE_LINDO[$t] ?? $t) . ' ' . number_format($g, 0, ',', '.') . ' g'; } echo implode(' · ', $tmp); ?></span></div>
                <div class="cc-fila"><span>Plástico reciclado</span><span>suma de gramos ÷ 1000 = <strong><?php echo number_format($kg_reciclados, 1, ',', '.'); ?> kg</strong></span></div>
                <div class="cc-fila"><span>Tapitas desviadas</span><span>gramos ÷ <?php echo number_format($PESO_TAPITA_G, 2, ',', '.'); ?> g por tapita (tapa de gaseosa 28 mm) = <strong><?php echo number_format($tapitas_recuperadas, 0, ',', '.'); ?></strong></span></div>
                <div class="cc-fila"><span>CO₂ evitado</span><span>gramos × factor del material (<?php $tmp=[]; foreach ($pdo->query("SELECT nombre, co2_por_gramo FROM materiales ORDER BY id") as $m) { $tmp[] = htmlspecialchars($m['nombre']) . ' ' . number_format($m['co2_por_gramo'] * 1000, 1, ',', '.') . ' kg por kg'; } echo implode(' · ', $tmp); ?>) = <strong><?php echo number_format((float)$co2_evitado, 1, ',', '.'); ?> kg</strong></span></div>
                <div class="cc-fila"><span>Horas de trabajo inclusivo</span><span>piezas × horas por pieza (<?php $tmp=[]; foreach ($HORAS_POR_TIPO as $t => $h) { $tmp[] = htmlspecialchars($NOMBRE_LINDO[$t] ?? $t) . ' ' . number_format($h, 1, ',', '.') . ' h'; } echo implode(' · ', $tmp); ?>) = <strong><?php echo number_format((float)$horas_trabajo, 1, ',', '.'); ?> h</strong></span></div>
                <div class="cc-fila"><span>Meta Semilla Eco</span><span>kg reciclados ÷ 50 kg = <strong><?php echo $gMeta; ?> %</strong></span></div>
                <div class="cc-fila"><span>Árboles</span><span>CO₂ ÷ <?php echo $CO2_ARBOL_ANIO; ?> kg (absorción anual de un árbol urbano) = <strong>~<?php echo $arboles; ?></strong></span></div>
                <div class="cc-fila"><span>Horas de LED</span><span>kg × <?php echo number_format($KWH_POR_KG, 1, ',', '.'); ?> kWh ahorrados ÷ 0,01 kWh por hora (LED de 10 W) = <strong>~<?php echo number_format($horas_led, 0, ',', '.'); ?> h</strong></span></div>
                <div class="cc-fila"><span>Petróleo</span><span>kg × <?php echo $LITROS_POR_KG; ?> litros = <strong>~<?php echo number_format($litros_petro, 1, ',', '.'); ?> l</strong></span></div>
            </div>
            <p class="cc-nota">Los factores de CO₂, energía, árboles y petróleo son estimaciones de referencia para plástico reciclado mecánicamente; sirven para dimensionar el impacto, no son una medición certificada.</p>
        </details>
    </main>

    <script src="<?php echo BASE_URL; ?>/assets/js/vendor/chart.umd.js"></script>
    <script nonce="<?php echo csp_nonce(); ?>">
    (function () {
        var G = <?php echo json_encode($GRAF); ?>;
        if (typeof Chart === 'undefined') return;
        var VERDE = '#15b3a6', TEAL = '#0e8f86';
        var paleta = ['#0e8f86','#15b3a6','#2bc0b0','#57d6c6','#73e8cd'];
        var gridc = 'rgba(127,160,152,.18)';
        Chart.defaults.color = getComputedStyle(document.body).color;
        Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
        Chart.defaults.plugins.legend.display = false;
        // Mutar subpropiedades en vez de reasignar el objeto (ver dashboard.php):
        // reemplazarlo rompe la estructura interna de Chart.js 4 y no dibuja.
        Chart.defaults.animation.duration = 1100;
        Chart.defaults.animation.easing = 'easeOutQuart';
        var surface = getComputedStyle(document.body).getPropertyValue('--surface').trim() || '#fff';
        function grad(c,a,b){ var ar=c.chart.chartArea; if(!ar) return a; var g=c.chart.ctx.createLinearGradient(0,ar.top,0,ar.bottom); g.addColorStop(0,a); g.addColorStop(1,b); return g; }
        function mk(id,cfg){ try{ var el=document.getElementById(id); if(el) return new Chart(el,cfg); }catch(e){} return null; }

        if (G.tipos.data.length) mk('chTipos',{
            type: 'doughnut',
            data: { labels: G.tipos.labels, datasets: [{ data: G.tipos.data, backgroundColor: paleta, borderWidth: 3, borderColor: surface }] },
            options: { cutout: '64%', plugins: { legend: { display:false } } }
        });

        if (G.meses.data.length) mk('chMeses',{
            type: 'line',
            data: { labels: G.meses.labels, datasets: [{ data: G.meses.data,
                borderColor: VERDE, borderWidth:2.5, cubicInterpolationMode:'monotone', pointRadius:4, pointBackgroundColor:TEAL, fill: true,
                backgroundColor:function(c){return grad(c,'rgba(21,179,166,.28)','rgba(21,179,166,0)');} }] },
            options: { responsive:true, maintainAspectRatio:false, plugins: { legend: { display: false } }, scales: { x:{grid:{display:false},border:{display:false}}, y: { beginAtZero: true, grid:{color:gridc}, border:{display:false}, ticks:{maxTicksLimit:5} } } }
        });

        mk('gMeta',{type:'doughnut',
            data:{datasets:[{data:[<?php echo $gMeta; ?>, <?php echo 100 - $gMeta; ?>],backgroundColor:[VERDE, gridc],borderWidth:0}]},
            options:{cutout:'78%',plugins:{legend:{display:false},tooltip:{enabled:false}}}});
    })();
    </script>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
