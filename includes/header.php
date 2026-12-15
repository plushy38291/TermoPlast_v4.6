<?php
// ============================================================
//  header.php - Barra de navegación compartida (emprendedor)
//  Se incluye en todas las páginas privadas con:
//<?php $pagina_activa = "..."; include __DIR__ . '/header.php';
//
//  La variable $pagina_activa marca qué ítem del menú resaltar.
// ============================================================

// Si la página que lo incluye no definió cuál está activa, usamos "".
$pagina_activa = $pagina_activa ?? '';

// Lista del menú: clave interna => [texto, archivo]

$MENU = [
    'inicio'      => ['Inicio',          'panel.php'],
    'pedido'      => ['Hacer Pedido',    'hacer_pedido.php'],
    'seguimiento' => ['Seguimiento',     'seguimiento.php'],
    'idea'        => ['¿Tenés una idea?', 'subir_diseno.php'],
    'disenos'     => ['Mis Diseños',     'mis_disenos.php'],
    'impacto'     => ['Impacto',         'impacto.php'],
    'simulador'   => ['Simulador',       'simulador.php'],
    'mapa'        => ['Puntos de retiro', 'mapa.php'],
];
?>
<header class="topbar sidebar-nav">
    <a href="<?php echo BASE_URL; ?>/pages/panel.php" class="topbar-brand">
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.5">
            <path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"></path>
        </svg>
        <span>TermoPlast</span>
    </a>
    <button type="button" class="nav-toggle" aria-label="Abrir menú" aria-expanded="false">☰</button>
    <nav class="nav-links" id="navLinks">
        <?php foreach ($MENU as $clave => $item): ?>
            <a href="<?php echo BASE_URL; ?>/pages/<?php echo $item[1]; ?>"
               class="nav-item <?php echo ($pagina_activa === $clave) ? 'active' : ''; ?>">
                <?php echo $item[0]; ?>
            </a>
        <?php endforeach; ?>
        <?php // "Mi perfil" también en el menú: en celular el saludo "Hola, …" se oculta para que la barra entre en una línea. ?>
        <a href="<?php echo BASE_URL; ?>/pages/perfil.php" class="nav-item <?php echo ($pagina_activa === 'perfil') ? 'active' : ''; ?>">Mi perfil</a>
    </nav>
    <div class="user-menu">
        <a href="<?php echo BASE_URL; ?>/pages/perfil.php" class="user-name" style="text-decoration:none; color:inherit;">Hola, <strong><?php echo htmlspecialchars($_SESSION["emprendedor_nombre"]); ?></strong></a>
        <?php
        // Campanita de avisos: cambios de estado de pedidos y revisión de diseños.
        $AVISOS = ['sin_leer' => 0, 'lista' => []];
        if (isset($pdo) && $pdo instanceof PDO) {
            require_once __DIR__ . '/avisos.php';
            $AVISOS = avisos_recientes($pdo, (int)$_SESSION['emprendedor_id']);
        }
        ?>
        <div class="avisos" data-api="<?php echo BASE_URL; ?>/api/avisos.php" data-csrf="<?php echo htmlspecialchars($_SESSION['csrf'] ?? ''); ?>">
            <button type="button" class="avisos-btn" aria-haspopup="true" aria-expanded="false"
                    aria-label="Avisos<?php echo $AVISOS['sin_leer'] ? ' (' . $AVISOS['sin_leer'] . ' sin leer)' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.7 21a2 2 0 0 1-3.4 0"></path></svg>
                <span class="avisos-txt">Avisos</span>
                <?php if ($AVISOS['sin_leer'] > 0): ?><span class="avisos-badge"><?php echo $AVISOS['sin_leer'] > 9 ? '9+' : $AVISOS['sin_leer']; ?></span><?php endif; ?>
            </button>
            <div class="avisos-panel" hidden>
                <div class="avisos-h">Avisos</div>
                <?php if (empty($AVISOS['lista'])): ?>
                    <p class="avisos-vacio">Todavía no tenés avisos. Te vamos a contar acá cuando tu pedido avance.</p>
                <?php else: ?>
                    <ul class="avisos-lista">
                        <?php foreach ($AVISOS['lista'] as $av): ?>
                            <li class="<?php echo $av['leida'] ? '' : 'nuevo'; ?>">
                                <a href="<?php echo BASE_URL . '/' . htmlspecialchars($av['enlace'] ?: 'pages/seguimiento.php'); ?>">
                                    <span class="av-t"><?php echo htmlspecialchars($av['texto']); ?></span>
                                    <span class="av-f"><?php echo avisos_hace($av['fecha']); ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <button type="button" class="tema-toggle" aria-label="Cambiar tema">🌙</button>
        <form method="post" action="<?php echo BASE_URL; ?>/auth/logout.php" style="display:inline; margin:0; padding:0; background:none; border:none; box-shadow:none;">
            <?php csrf_campo(); ?>
            <button type="submit" class="btn-logout">Salir</button>
        </form>
    </div>
</header>
<script src="<?php echo BASE_URL; ?>/assets/js/tema.js?v=<?php echo ASSET_V; ?>"></script>
<script src="<?php echo BASE_URL; ?>/assets/js/anim.js?v=<?php echo ASSET_V; ?>"></script>
<script src="<?php echo BASE_URL; ?>/assets/js/avisos.js?v=<?php echo ASSET_V; ?>"></script>
