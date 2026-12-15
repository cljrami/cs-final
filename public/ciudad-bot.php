<?php
// public/ciudad-bot.php - Página pública de ciudad para bots sociales (SEO/WhatsApp)
// Se incluye desde ciudad-fallback.php cuando el visitante es un bot social.
// Espejo de escort.php: lee la BD y la configuración SEO en vivo (sin build).
// URL canónica: /escorts-{slug}. Los humanos reciben la versión Astro/React.
// Plantillas SEO editables en Admin > SEO > Plantillas (configuracion: seo_ciudad_*).

if (!function_exists('e')) {
    function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

try {
    require_once __DIR__ . '/api/lib/gira.php';
    $pdoB = getDBConnection();

    // Configuración SEO configurable (igual que escort.php)
    $cfg = [];
    try {
        foreach ($pdoB->query("SELECT clave, valor FROM configuracion")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
            $cfg[$k] = $v;
        }
    } catch (Throwable $e) {}

    function normalizeUrlCiudadBot(string $u): string {
        if (!$u) return '';
        return str_replace(['kimi.zona8.cl', 'consxvip.xl'], 'www.consexvip.cl', $u);
    }
    function seoTplCiudadBot($tpl, $vars) {
        $out = preg_replace_callback('/\{(\w+)\}/', function ($m) use ($vars) {
            return isset($vars[$m[1]]) && $vars[$m[1]] !== '' ? $vars[$m[1]] : $m[0];
        }, (string)($tpl ?? ''));
        return strpos($out, '{') === false ? $out : '';
    }

    $baseURL = rtrim(normalizeUrlCiudadBot($cfg['seo_url'] ?? 'https://www.consexvip.cl/'), '/');
    if ($baseURL === '') $baseURL = 'https://www.consexvip.cl';
    $siteNombreSEO = $cfg['site_nombre'] ?? 'Consexvip';
    $nav = [
        'logo1'    => $cfg['nav_logo_1'] ?? 'CS',
        'logo2'    => $cfg['nav_logo_2'] ?? 'Escorts',
        'inicio'   => $cfg['nav_inicio'] ?? 'Inicio',
        'ciudades' => $cfg['nav_ciudades'] ?? 'Ciudades',
        'ingresar' => $cfg['nav_ingresar'] ?? 'Ingresar',
        'publicar' => $cfg['nav_publicar'] ?? 'Publicar',
        'entrar_usuario'     => $cfg['nav_entrar_usuario'] ?? 'Entrar como Usuario',
        'entrar_usuario_desc' => $cfg['nav_entrar_usuario_desc'] ?? 'Guarda favoritos, valora',
        'entrar_escort'       => $cfg['nav_entrar_escort'] ?? 'Entrar como Escort',
        'entrar_escort_desc'  => $cfg['nav_entrar_escort_desc'] ?? 'Administra tu perfil',
        'mi_panel'     => $cfg['nav_mi_panel'] ?? 'Mi Panel',
        'mi_cuenta'    => $cfg['nav_mi_cuenta'] ?? 'Mi Cuenta',
        'mis_favoritos' => $cfg['nav_mis_favoritos'] ?? 'Mis Favoritos',
        'mi_perfil'    => $cfg['nav_mi_perfil'] ?? 'Mi Perfil',
        'cerrar_sesion' => $cfg['nav_cerrar_sesion'] ?? 'Cerrar sesión',
    ];
    $navJS = json_encode($nav, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    $canonical = $baseURL . $canonicalPath;
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = 24;
    $offset = ($page - 1) * $limit;
    $q = trim((string)($_GET['q'] ?? ''));
    $vipOnly = ($_GET['vip'] ?? '') === '1';
    $verificadoOnly = ($_GET['verificado'] ?? '') === '1';

    $ciudadNorm = normalizar_ciudad($ciudadNombre);
    $ciudadId = 0;
    $stmtC = $pdoB->prepare("SELECT id FROM ciudades WHERE nombre = ? LIMIT 1");
    $stmtC->execute([$ciudadNombre]);
    $ciudadId = (int)$stmtC->fetchColumn();

    $joinGira = "LEFT JOIN ciudades gc ON gc.id = e.gira_ciudad_id";
    $joinCategorias = "LEFT JOIN categorias c ON e.categoria_id = c.id";
    $giraCond = gira_activa();
    $efectivaCond = "(({$giraCond} AND LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(gc.nombre, 'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u'),'ñ','n')) = ?) OR (NOT ({$giraCond}) AND LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(e.ciudad, 'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u'),'ñ','n')) = ?))";
    $baseWhere = "e.activa = 1 AND e.eliminada = 0 AND {$efectivaCond} AND EXISTS (SELECT 1 FROM suscripciones s JOIN planes p ON p.id = s.plan_id AND p.extra_tipo IS NULL WHERE s.escort_id = e.id AND s.fecha_aprobacion IS NOT NULL AND s.estado = 'activa' AND s.fecha_fin >= CURDATE())";
    $paramsBase = [$ciudadNorm, $ciudadNorm];

    if ($q !== '') {
        $words = preg_split('/\s+/', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $q)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $fieldsQ = ['e.nombre', 'e.usuario', 'e.ciudad', 'gc.nombre', 'e.descripcion_corta', 'e.descripcion_larga', 'e.nacionalidad', 'e.etnia', 'e.color_ojos', 'e.color_pelo', 'e.orientacion', 'e.estilo', 'e.telefono', 'e.whatsapp', 'e.medidas', 'e.altura', 'e.peso', 'c.nombre'];
        $conditions = [];
        foreach ($words as $word) {
            $term = '%' . $word . '%';
            $fieldConds = [];
            foreach ($fieldsQ as $f) {
                $fieldConds[] = "LOWER($f) LIKE ?";
                $paramsBase[] = $term;
            }
            $fieldConds[] = "EXISTS (SELECT 1 FROM escort_servicios es2 JOIN servicios s2 ON s2.id = es2.servicio_id WHERE es2.escort_id = e.id AND LOWER(s2.nombre) LIKE ?)";
            $paramsBase[] = $term;
            $fieldConds[] = "EXISTS (SELECT 1 FROM escort_idiomas ei2 JOIN idiomas i2 ON i2.id = ei2.idioma_id WHERE ei2.escort_id = e.id AND LOWER(i2.nombre) LIKE ?)";
            $paramsBase[] = $term;
            $conditions[] = '(' . implode(' OR ', $fieldConds) . ')';
        }
        if ($conditions) {
            $baseWhere .= ' AND ' . implode(' AND ', $conditions);
        }
    }
    if ($vipOnly) $baseWhere .= " AND e.vip = 1";
    if ($verificadoOnly) $baseWhere .= " AND e.verificado = 1";

    $stickySQL = "(COALESCE(sp.ciudad_id, 0) = {$ciudadId} AND COALESCE(sp.orden, 0) > 0)";
    $selectFields = "
        e.id, e.nombre, e.edad,
        " . efectiva_ciudad() . " as ciudad,
        COALESCE(NULLIF(e.foto_principal, ''), pf.url) as foto_principal,
        e.vip, e.verificado, e.destacado, e.disponible_ahora,
        e.rating, e.total_valoraciones, e.created_at,
        (CASE WHEN e.vip = 1 AND (e.fecha_vip_expira IS NULL OR e.fecha_vip_expira >= NOW()) THEN 1 ELSE 0 END) AS vip_vigente,
        (CASE WHEN (SELECT MIN(s2.fecha_aprobacion) FROM suscripciones s2 JOIN planes p2 ON p2.id = s2.plan_id WHERE s2.escort_id = e.id AND p2.tipo = 'base' AND s2.fecha_aprobacion IS NOT NULL) >= (CURDATE() - INTERVAL 5 DAY) THEN 1 ELSE 0 END) as es_nueva,
        COALESCE(sp.orden, 0) as sticky_orden,
        e.en_gira, gc.nombre AS gira_ciudad,
        " . gira_activa() . " as gira_activa
    ";

    // Sticky fijos en su orden (igual que por-ciudad.php, sin tocar sticky)
    $stmtFijos = $pdoB->prepare("
        SELECT $selectFields
        FROM escorts e
        $joinCategorias
        $joinGira
        LEFT JOIN escort_fotos pf ON pf.escort_id = e.id AND pf.es_portada = 1
        LEFT JOIN sticky_posiciones sp ON sp.escort_id = e.id AND sp.ciudad_id = ?
        WHERE $baseWhere AND {$stickySQL}
        ORDER BY sp.orden ASC
    ");
    $stmtFijos->execute(array_merge([$ciudadId], $paramsBase));
    $fijos = $stmtFijos->fetchAll(PDO::FETCH_ASSOC);

    // Resto: RAND() exacto como la API actual
    $stmtRand = $pdoB->prepare("
        SELECT $selectFields
        FROM escorts e
        $joinCategorias
        $joinGira
        LEFT JOIN escort_fotos pf ON pf.escort_id = e.id AND pf.es_portada = 1
        LEFT JOIN sticky_posiciones sp ON sp.escort_id = e.id AND sp.ciudad_id = ?
        WHERE $baseWhere AND NOT {$stickySQL}
        ORDER BY RAND()
    ");
    $stmtRand->execute(array_merge([$ciudadId], $paramsBase));
    $restoEscorts = $stmtRand->fetchAll(PDO::FETCH_ASSOC);

    // Avisos de agencia de la ciudad (igual que avisos/por-ciudad.php)
    $whereAv = ["av.estado = 'activo'", "a.eliminada = 0", "a.cuenta_aprobada = 1",
        "EXISTS (SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = a.id AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE()))",
        "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(av.ciudad, 'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u'),'ñ','n')) = ?"];
    $paramsAv = [$ciudadNorm];
    if ($q !== '') {
        $whereAv[] = "(av.nombre_artistico LIKE ? OR av.ciudad LIKE ? OR a.nombre LIKE ?)";
        $tQ = '%' . $q . '%';
        $paramsAv[] = $tQ; $paramsAv[] = $tQ; $paramsAv[] = $tQ;
    }
    $whereAvClause = implode(' AND ', $whereAv);
    $stmtAv = $pdoB->prepare("
        SELECT av.id, av.nombre_artistico, av.edad, av.ciudad, av.foto_principal,
               a.slug AS agencia_slug, COALESCE(sa.orden, 0) AS sticky_orden
        FROM avisos_agencia av
        JOIN agencias a ON a.id = av.agencia_id
        LEFT JOIN sticky_aviso sa ON sa.aviso_id = av.id AND sa.ciudad_id = ?
        WHERE $whereAvClause
    ");
    $stmtAv->execute(array_merge([$ciudadId], $paramsAv));
    $avisosAll = $stmtAv->fetchAll(PDO::FETCH_ASSOC);

    $stickyAvisos = array_values(array_filter($avisosAll, static fn($a) => (int)$a['sticky_orden'] > 0));
    usort($stickyAvisos, static fn($x, $y) => (int)$x['sticky_orden'] <=> (int)$y['sticky_orden']);
    $restoAvisos = array_values(array_filter($avisosAll, static fn($a) => (int)$a['sticky_orden'] <= 0));
    shuffle($restoAvisos);

    $combinado = array_merge($fijos, $stickyAvisos, $restoEscorts, $restoAvisos);
    $total = count($combinado);
    $slice = array_slice($combinado, $offset, $limit);
    $totalPaginas = max(1, (int)ceil($total / $limit));

    // SEO desde configuracion (Admin > SEO > Plantillas)
    $varsSEO = [
        'ciudad' => $ciudadNombre,
        'site_nombre' => $siteNombreSEO,
        'site' => $siteNombreSEO,
    ];
    $titulo = seoTplCiudadBot($cfg['seo_ciudad_titulo'] ?? '', $varsSEO);
    $descripcion = seoTplCiudadBot($cfg['seo_ciudad_description'] ?? '', $varsSEO);
    $keywords = seoTplCiudadBot($cfg['seo_ciudad_keywords'] ?? '', $varsSEO);
    if ($titulo === '') $titulo = "Escorts en {$ciudadNombre} | {$siteNombreSEO}";
    if ($descripcion === '') $descripcion = "Encuentra escorts verificadas en {$ciudadNombre}. Perfiles con fotos, tarifas y contacto directo en {$siteNombreSEO}.";
    $introTxt = $descripcion;

    // OG: primera foto disponible
    $ogImage = '';
    $firstFoto = '';
    foreach ($slice as $it) {
        if (!empty($it['foto_principal'])) { $firstFoto = (string)$it['foto_principal']; break; }
    }
    if ($firstFoto !== '') {
        $absF = (strpos($firstFoto, 'http') === 0) ? $firstFoto : $baseURL . (str_starts_with($firstFoto, '/') ? $firstFoto : '/' . $firstFoto);
        $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode($absF) . '&v=2';
    }
    if ($ogImage === '' && !empty($cfg['og_imagen'])) {
        $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode(normalizeUrlCiudadBot($cfg['og_imagen'])) . '&v=2';
    }
    $schemaHabilitado = ($cfg['schema_habilitado'] ?? '1') != '0';
    $escortCssV = @filemtime(__DIR__ . '/_astro/escort-profile.css');
    if (!$escortCssV) { $escortCssV = time(); }

    $itemList = [];
    foreach ($slice as $i => $it) {
        $isAviso = isset($it['agencia_slug']);
        $itemList[] = [
            '@type' => 'ListItem',
            'position' => $offset + $i + 1,
            'url' => $isAviso
                ? $baseURL . '/agencias/' . $it['agencia_slug'] . '/escort-' . (int)$it['id']
                : $baseURL . '/escort-' . (int)$it['id'],
            'name' => $isAviso ? ($it['nombre_artistico'] ?? 'Aviso') : ($it['nombre'] ?? ''),
        ];
    }
    $schemaJsonLd = [
        [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $titulo,
            'description' => $descripcion,
            'url' => $canonical,
            'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => $total, 'itemListElement' => $itemList],
        ],
        [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Inicio', 'item' => $baseURL . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Ciudades', 'item' => $baseURL . '/ciudades/'],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $ciudadNombre, 'item' => $canonical],
            ],
        ],
    ];

    $contadorTxt = str_replace('{cantidad}', (string)$total, (string)($cfg['ciudad_contador_resultados'] ?? '{cantidad} resultados'));
    $vacioTxt = str_replace('{ciudad}', $ciudadNombre, (string)($cfg['ciudad_sin_escorts'] ?? 'No hay escorts en {ciudad} por ahora'));
    $badgeGiraTpl = (string)($cfg['badge_gira_ciudad'] ?? 'En gira en {ciudad}');
    $badgeGira = (string)($cfg['badge_gira'] ?? 'En gira');
    $badgeNueva = (string)($cfg['badge_nueva'] ?? 'Nueva');
    $badgeAnos = (string)($cfg['badge_anios'] ?? '{edad} años');

    $qsBase = [];
    if ($q !== '') $qsBase['q'] = $q;
    if ($vipOnly) $qsBase['vip'] = '1';
    if ($verificadoOnly) $qsBase['verificado'] = '1';
    $linkPagina = static function (int $p) use ($canonical, $qsBase): string {
        $qs = $qsBase;
        if ($p > 1) $qs['page'] = (string)$p;
        return $canonical . ($qs ? '?' . http_build_query($qs) : '');
    };

    $cardFotoSrc = static function ($foto): string {
        $foto = (string)($foto ?? '');
        if ($foto === '') return '';
        $base = strtok($foto, '?');
        $ext = strtolower(pathinfo((string)$base, PATHINFO_EXTENSION));
        if ($ext === 'gif' || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) return $foto;
        $sep = (strpos($foto, '?') === false) ? '?' : '&';
        return $foto . $sep . 'w=640&q=65&fm=webp';
    };
} catch (Throwable $e) {
    error_log('ciudad-bot.php: ' . $e->getMessage());
    return;
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
    <script>
        (function () {
            var t, m;
            try { t = localStorage.getItem('theme'); } catch (e) {}
            if (t === 'light' || t === 'dark') {
                document.documentElement.dataset.theme = t;
            } else {
                document.documentElement.dataset.theme = 'dark';
            }
        })();
    </script>
    <title><?= e($titulo) ?></title>
<meta name="description" content="<?= e($descripcion) ?>">
<?php if ($keywords !== ''): ?>
<meta name="keywords" content="<?= e($keywords) ?>">
<?php endif; ?>
<link rel="canonical" href="<?= e($canonical) ?>">
<meta name="robots" content="index, follow">
<meta property="og:title" content="<?= e($titulo) ?>">
<meta property="og:description" content="<?= e($descripcion) ?>">
<?php if ($ogImage !== ''): ?>
<meta property="og:image" content="<?= e($ogImage) ?>">
<?php endif; ?>
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e($siteNombreSEO) ?>">
<meta property="og:locale" content="es_CL">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($titulo) ?>">
<meta name="twitter:description" content="<?= e($descripcion) ?>">
<?php if ($ogImage !== ''): ?>
<meta name="twitter:image" content="<?= e($ogImage) ?>">
<?php endif; ?>
<link rel="stylesheet" href="/_astro/escort-profile.css?v=<?= $escortCssV ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<?php if ($schemaHabilitado): ?>
<?php foreach ($schemaJsonLd as $schemaItem): ?>
<script type="application/ld+json">
<?= json_encode($schemaItem, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
</script>
<?php endforeach; ?>
<?php endif; ?>
</head>
<body class="min-h-screen">
    <!-- NAVBAR -->
    <nav class="fixed top-0 left-0 right-0 z-50 bg-page/95 backdrop-blur-sm border-b border-white/5">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <!-- Logo -->
                <a href="/" class="flex items-center gap-1 shrink-0">
                    <span class="text-red-500 font-bold text-xl"><?= htmlspecialchars($nav['logo1'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="text-ink font-semibold text-xl"><?= htmlspecialchars($nav['logo2'], ENT_QUOTES, 'UTF-8') ?></span>
                </a>

                <!-- Desktop Navigation -->
                <div class="hidden md:flex items-center gap-2">
                    <a href="/" class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium bg-red-500/10 text-red-400 border border-red-500/20">
                        <i class="fas fa-home"></i> <?= htmlspecialchars($nav['inicio'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                    <button id="btn-ciudades" class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5 transition-all">
                        <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($nav['ciudades'], ENT_QUOTES, 'UTF-8') ?>
                    </button>
                </div>

                <!-- Desktop Actions (filled by JS from localStorage) -->
                <div class="hidden md:flex items-center gap-3">
                    <button id="theme-toggle" aria-label="Cambiar tema" class="p-2 rounded-lg text-muted hover:text-ink hover:bg-white/5 transition-all shrink-0">
                        <i class="fas fa-sun text-base"></i>
                    </button>
                    <div id="navbar-actions" class="flex items-center gap-3"></div>
                </div>

                <!-- Mobile menu button + theme toggle -->
                <button id="menu-toggle-mobile" aria-label="Abrir men├║" class="md:hidden p-2 rounded-lg text-muted hover:text-ink hover:bg-white/5">
                    <i class="fas fa-bars"></i>
                </button>
                <button id="theme-toggle-mobile" aria-label="Cambiar tema" class="md:hidden p-2 rounded-lg text-muted hover:text-ink hover:bg-white/5">
                    <i class="fas fa-sun text-base"></i>
                </button>
            </div>
        </div>

        <!-- Mobile Menu -->
        <div id="mobile-menu" class="md:hidden hidden bg-page border-t border-white/5 px-4 py-4 space-y-2">
            <a href="/" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium bg-red-500/10 text-red-400">
                <i class="fas fa-home w-5"></i> <?= htmlspecialchars($nav['inicio'], ENT_QUOTES, 'UTF-8') ?>
            </a>
            <button id="btn-ciudades-mobile" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5">
                <i class="fas fa-map-marker-alt w-5"></i> <?= htmlspecialchars($nav['ciudades'], ENT_QUOTES, 'UTF-8') ?>
            </button>
            <div id="mobile-actions" class="pt-2 border-t border-white/5 space-y-2"></div>
        </div>
    </nav>

    <!-- CIUDADES MODAL -->
    <div id="ciudades-modal" class="fixed inset-0 z-50 hidden items-center justify-center px-4">
        <div class="absolute inset-0 bg-black/50 backdrop-blur-sm"></div>
        <div class="relative bg-surface border border-white/10 rounded-2xl max-w-md w-full max-h-[85vh] overflow-hidden flex flex-col">
            <div class="flex items-center justify-between px-5 py-3 border-b border-white/5">
                <h2 class="text-ink text-lg font-semibold flex items-center gap-2"><i class="fas fa-map-marker-alt text-red-400"></i> Seleccionar Ciudad</h2>
                <button id="close-ciudades-modal" class="text-muted hover:text-ink text-xl p-1"><i class="fas fa-times"></i></button>
            </div>
            <div class="px-5 py-3 border-b border-white/5">
                <input type="text" id="ciudades-search" placeholder="Buscar ciudad..." class="w-full bg-surface2 border border-edge rounded-lg px-4 py-3 text-ink text-sm outline-none focus:border-red-500/50 transition-colors placeholder-gray-600">
            </div>
            <div class="flex-1 overflow-y-auto px-5 py-3" id="ciudades-list">
                <div class="text-center text-muted py-8">Cargando...</div>
            </div>
            <div class="px-5 py-3 border-t border-white/5 text-center">
                <span class="text-muted text-xs" id="ciudades-count">0 ciudades</span>
            </div>
        </div>
    </div>

    <script>
    var NAV = <?= $navJS ?>;
    // Navbar actions from localStorage (matching Astro Navbar)
    (function() {
        var actions = document.getElementById('navbar-actions');
        var mobileActions = document.getElementById('mobile-actions');
        var escortData = (function() { try { return JSON.parse(localStorage.getItem('escort_data')); } catch(e) { return null; } })();
        var usuarioData = (function() { try { return JSON.parse(localStorage.getItem('usuario_data')); } catch(e) { return null; } })();

        function escapar(s) {
            var d = document.createElement('div');
            d.appendChild(document.createTextNode(s || ''));
            return d.innerHTML;
        }

        if (escortData) {
            if (actions) actions.innerHTML =
                '<span class="text-muted text-sm mr-1"><i class="fas fa-user-shield mr-1.5 text-amber-400"></i>' + escapar(escortData.nombre) + '</span>' +
                '<a href="/micuenta/resumen" class="px-3 py-2 rounded-lg text-sm text-muted hover:text-ink hover:bg-white/5 transition-all" title="' + NAV.mi_panel + '"><i class="fas fa-tachometer-alt"></i></a>' +
                '<button onclick="localStorage.removeItem(\'escort_token\');localStorage.removeItem(\'escort_data\');window.location.href=\'/\';" class="px-3 py-2 rounded-lg text-sm text-muted hover:text-red-400 hover:bg-white/5 transition-all" title="' + NAV.cerrar_sesion + '"><i class="fas fa-sign-out-alt"></i></button>';
            if (mobileActions) mobileActions.innerHTML =
                '<div class="flex items-center gap-3 px-4 py-2 text-amber-400 text-sm"><i class="fas fa-user-shield"></i> ' + escapar(escortData.nombre) + '</div>' +
                '<a href="/micuenta/resumen" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5"><i class="fas fa-tachometer-alt w-5 text-amber-400"></i> ' + NAV.mi_panel + '</a>' +
                '<button onclick="localStorage.removeItem(\'escort_token\');localStorage.removeItem(\'escort_data\');window.location.href=\'/\';" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-red-400 hover:bg-white/5"><i class="fas fa-sign-out-alt w-5"></i> ' + NAV.cerrar_sesion + '</button>';
        } else if (usuarioData) {
            if (actions) actions.innerHTML =
                '<span class="text-muted text-sm mr-1"><i class="fas fa-user mr-1.5 text-red-400"></i>' + escapar(usuarioData.nombre) + '</span>' +
                '<a href="/mi-cuenta" class="px-3 py-2 rounded-lg text-sm text-muted hover:text-ink hover:bg-white/5 transition-all" title="' + NAV.mi_cuenta + '"><i class="fas fa-tachometer-alt"></i></a>' +
                '<a href="/mis-favoritos" class="px-3 py-2 rounded-lg text-sm text-muted hover:text-ink hover:bg-white/5 transition-all" title="' + NAV.mis_favoritos + '"><i class="fas fa-heart"></i></a>' +
                '<a href="/mi-perfil" class="px-3 py-2 rounded-lg text-sm text-muted hover:text-ink hover:bg-white/5 transition-all" title="' + NAV.mi_perfil + '"><i class="fas fa-user-edit"></i></a>' +
                '<button onclick="localStorage.removeItem(\'usuario_token\');localStorage.removeItem(\'usuario_data\');window.location.href=\'/\';" class="px-3 py-2 rounded-lg text-sm text-muted hover:text-red-400 hover:bg-white/5 transition-all" title="' + NAV.cerrar_sesion + '"><i class="fas fa-sign-out-alt"></i></button>';
            if (mobileActions) mobileActions.innerHTML =
                '<div class="flex items-center gap-3 px-4 py-2 text-muted text-sm"><i class="fas fa-user text-red-400"></i> ' + escapar(usuarioData.nombre) + '</div>' +
                '<a href="/mi-cuenta" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5"><i class="fas fa-tachometer-alt w-5 text-red-400"></i> ' + NAV.mi_cuenta + '</a>' +
                '<a href="/mis-favoritos" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5"><i class="fas fa-heart w-5 text-red-400"></i> ' + NAV.mis_favoritos + '</a>' +
                '<a href="/mi-perfil" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5"><i class="fas fa-user-edit w-5 text-red-400"></i> ' + NAV.mi_perfil + '</a>' +
                '<button onclick="localStorage.removeItem(\'usuario_token\');localStorage.removeItem(\'usuario_data\');window.location.href=\'/\';" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-red-400 hover:bg-white/5"><i class="fas fa-sign-out-alt w-5"></i> ' + NAV.cerrar_sesion + '</button>';
        } else {
            if (actions) actions.innerHTML =
                '<div class="relative" id="login-dropdown">' +
                    '<button id="login-toggle" class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium text-muted hover:text-ink border border-white/10 hover:border-white/20 transition-all">' +
                        '<i class="fas fa-user"></i> ' + NAV.ingresar + ' <i class="fas fa-chevron-down text-xs transition-transform"></i>' +
                    '</button>' +
                    '<div id="login-menu" class="hidden absolute top-full right-0 mt-2 w-56 bg-surface border border-white/10 rounded-xl shadow-xl overflow-hidden z-50">' +
                        '<a href="/ingresar" class="flex items-center gap-3 px-4 py-3 text-sm text-muted hover:text-ink hover:bg-white/5 transition-colors">' +
                            '<i class="fas fa-user text-red-400 w-5"></i><div><div class="font-medium">' + NAV.entrar_usuario + '</div><div class="text-xs text-muted">' + NAV.entrar_usuario_desc + '</div></div>' +
                        '</a>' +
                        '<div class="border-t border-white/5"></div>' +
                        '<a href="/micuenta/login" class="flex items-center gap-3 px-4 py-3 text-sm text-muted hover:text-ink hover:bg-white/5 transition-colors">' +
                            '<i class="fas fa-user-shield text-amber-400 w-5"></i><div><div class="font-medium">' + NAV.entrar_escort + '</div><div class="text-xs text-muted">' + NAV.entrar_escort_desc + '</div></div>' +
                        '</a>' +
                    '</div>' +
                '</div>' +
                '<a href="/micuenta/registro" class="flex items-center gap-2 px-5 py-2 rounded-lg text-sm font-bold bg-red-500 hover:bg-red-600 text-white transition-all shadow-lg shadow-red-500/25"><i class="fas fa-plus"></i> ' + NAV.publicar + '</a>';
            if (mobileActions) mobileActions.innerHTML =
                '<div class="space-y-1">' +
                    '<a href="/ingresar" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5"><i class="fas fa-user w-5 text-red-400"></i> ' + NAV.entrar_usuario + '</a>' +
                    '<a href="/micuenta/login" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5"><i class="fas fa-user-shield w-5 text-amber-400"></i> ' + NAV.entrar_escort + '</a>' +
                    '<a href="/micuenta/registro" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-bold bg-red-500 text-white justify-center"><i class="fas fa-plus"></i> ' + NAV.publicar + '</a>' +
                '</div>';
        }
    })();

    // Login dropdown toggle + close on outside click
    (function() {
        var btn = document.getElementById('login-toggle');
        var menu = document.getElementById('login-menu');
        if (!btn || !menu) return;
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            menu.classList.toggle('hidden');
            var chevron = btn.querySelector('.fa-chevron-down');
            if (chevron) chevron.classList.toggle('rotate-180');
        });
        document.addEventListener('mousedown', function(e) {
            if (btn.contains(e.target) || menu.contains(e.target)) return;
            menu.classList.add('hidden');
        });
    })();

    // Mobile menu toggle
    (function() {
        var btn = document.getElementById('menu-toggle-mobile');
        var menu = document.getElementById('mobile-menu');
        if (!btn || !menu) return;
        btn.addEventListener('click', function() {
            menu.classList.toggle('hidden');
            var icon = btn.querySelector('i');
            if (icon) icon.className = 'fas ' + (menu.classList.contains('hidden') ? 'fa-bars' : 'fa-times');
        });
        menu.addEventListener('click', function(e) {
            if (e.target.closest('a, button')) {
                menu.classList.add('hidden');
                var icon = btn.querySelector('i');
                if (icon) icon.className = 'fas fa-bars';
            }
        });
    })();

    // Theme toggle
    (function() {
        function applyIcon(btn, theme) {
            if (!btn) return;
            btn.innerHTML = '<i class="fas ' + (theme === 'light' ? 'fa-moon' : 'fa-sun') + ' text-base"></i>';
        }
        var theme = document.documentElement.dataset.theme || 'dark';
        var btns = [document.getElementById('theme-toggle'), document.getElementById('theme-toggle-mobile')];
        btns.forEach(function(b) { applyIcon(b, theme); });
        btns.forEach(function(b) {
            if (!b) return;
            b.addEventListener('click', function() {
                var next = (document.documentElement.dataset.theme === 'light') ? 'dark' : 'light';
                document.documentElement.dataset.theme = next;
                try { localStorage.setItem('theme', next); } catch(e) {}
                btns.forEach(function(x) { applyIcon(x, next); });
            });
        });
    })();

    // Ciudades Modal
    (function() {
        var modal = document.getElementById('ciudades-modal');
        var btnOpen = document.getElementById('btn-ciudades');
        var btnOpenMobile = document.getElementById('btn-ciudades-mobile');
        var btnClose = document.getElementById('close-ciudades-modal');
        var search = document.getElementById('ciudades-search');
        var list = document.getElementById('ciudades-list');
        var countEl = document.getElementById('ciudades-count');
        var ciudadesCache = [];

        function openModal() { modal.classList.remove('hidden'); modal.classList.add('flex'); loadCiudades(); }
        function closeModal() { modal.classList.add('hidden'); modal.classList.remove('flex'); }

        btnOpen?.addEventListener('click', openModal);
        btnOpenMobile?.addEventListener('click', openModal);
        btnClose?.addEventListener('click', closeModal);
        modal?.addEventListener('click', function(e) { if (e.target === modal) closeModal(); });
        document.addEventListener('keydown', function(e) { if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeModal(); });

        async function loadCiudades() {
            if (ciudadesCache.length) { renderCiudades(ciudadesCache); return; }
            list.innerHTML = '<div class="text-center text-muted py-8">Cargando...</div>';
            try {
                var res = await fetch('/api/ciudades/listado.php');
                var data = await res.json();
                if (data.success && data.data) {
                    ciudadesCache = data.data;
                    renderCiudades(ciudadesCache);
                } else {
                    list.innerHTML = '<div class="text-center text-red-400 py-8">Error al cargar</div>';
                }
            } catch (e) {
                list.innerHTML = '<div class="text-center text-red-400 py-8">Error de conexi├│n</div>';
            }
        }

        function renderCiudades(ciudades) {
            var searchTerm = (search.value || '').toLowerCase();
            var filtered = ciudades.filter(function(c) {
                return c.nombre.toLowerCase().includes(searchTerm);
            });
            countEl.textContent = filtered.length + ' ciudad' + (filtered.length !== 1 ? 'es' : '');
            if (filtered.length === 0) {
                list.innerHTML = '<div class="text-center text-muted py-8">No hay coincidencias</div>';
                return;
            }
            list.innerHTML = filtered.map(function(c) {
                return '<a href="/escorts-' + slugify(c.nombre) + '" class="flex items-center justify-between px-5 py-3 hover:bg-white/5 transition-colors group">' +
                    '<div class="flex items-center gap-3">' +
                    '<div class="w-8 h-8 rounded-lg bg-red-500/10 flex items-center justify-center group-hover:bg-red-500/20 transition-colors"><i class="fas fa-city text-red-400 text-xs"></i></div>' +
                    '<span class="text-ink text-sm font-medium capitalize">' + escapar(c.nombre) + '</span>' +
                    '</div>' +
                    '<div class="flex items-center gap-2">' +
                    '<span class="text-xs bg-white/10 text-muted px-2 py-0.5 rounded-full">' + c.escorts_activas + ' escort' + (c.escorts_activas !== 1 ? 's' : '') + '</span>' +
                    '<i class="fas fa-chevron-right text-muted text-xs group-hover:text-red-400 transition-colors"></i>' +
                    '</div>' +
                    '</a>';
            }).join('');
        }

        search?.addEventListener('input', function() { renderCiudades(ciudadesCache); });

        function slugify(nombre) {
            return nombre
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '');
        }

        function escapar(s) {
            var d = document.createElement('div');
            d.appendChild(document.createTextNode(s || ''));
            return d.innerHTML;
        }
    })();

    </script>
    <div class="max-w-6xl mx-auto px-4 pt-24 pb-6">
        <nav class="flex items-center gap-2 text-sm mb-8 text-muted">
            <a href="/" class="hover:text-red-400 transition-colors">Inicio</a>
            <span>/</span>
            <a href="/ciudades/" class="hover:text-red-400 transition-colors">Ciudades</a>
            <span>/</span>
            <span class="text-muted"><?= e($ciudadNombre) ?></span>
        </nav>

        <h1 class="text-2xl md:text-3xl font-bold text-ink flex items-center gap-3">
            <i class="fas fa-map-marker-alt text-red-400"></i>Escorts en <?= e($ciudadNombre) ?>
        </h1>
        <?php if ($introTxt !== ''): ?>
        <p class="text-gray-300 mt-3 max-w-3xl"><?= nl2br(e($introTxt)) ?></p>
        <?php endif; ?>
        <?php if ($total > 0): ?>
        <p class="text-lg text-muted mt-2"><?= e($contadorTxt) ?></p>
        <?php endif; ?>

        <form method="get" action="<?= e($canonicalPath) ?>" class="max-w-xl mx-auto mb-6 mt-6">
            <div class="flex items-center bg-surface border border-white/10 rounded-xl px-4 py-3 focus-within:border-red-500/50 transition-all duration-300 shadow-lg shadow-black/20">
                <i class="fas fa-search text-muted mr-3"></i>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Buscar por nombre, servicio..." class="flex-1 bg-transparent text-ink text-sm outline-none placeholder-gray-600" autocomplete="off">
                <button type="submit" class="bg-red-500 hover:bg-red-600 text-white text-xs font-semibold px-4 py-1.5 rounded-lg transition-all duration-200 flex items-center gap-1.5 shadow-lg shadow-red-500/20">
                    <i class="fas fa-search"></i>Buscar
                </button>
            </div>
            <div class="flex flex-wrap items-center gap-2 justify-center mt-4">
                <label class="px-3 py-1.5 text-xs font-semibold rounded-lg border transition-all duration-200 cursor-pointer <?= $vipOnly ? 'bg-red-500/20 text-red-400 border-red-500/40' : 'bg-surface text-muted border-white/10 hover:border-white/20' ?>">
                    <input type="checkbox" name="vip" value="1" class="accent-red-500 mr-1" <?= $vipOnly ? 'checked' : '' ?>> VIP
                </label>
                <label class="px-3 py-1.5 text-xs font-semibold rounded-lg border transition-all duration-200 cursor-pointer <?= $verificadoOnly ? 'bg-red-500/20 text-red-400 border-red-500/40' : 'bg-surface text-muted border-white/10 hover:border-white/20' ?>">
                    <input type="checkbox" name="verificado" value="1" class="accent-red-500 mr-1" <?= $verificadoOnly ? 'checked' : '' ?>> Verificado
                </label>
                <?php if ($q !== '' || $vipOnly || $verificadoOnly): ?>
                <a href="<?= e($canonicalPath) ?>" class="px-3 py-1.5 text-xs font-semibold rounded-lg border bg-surface text-muted border-white/10 hover:border-white/20">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (!$slice): ?>
        <div class="text-center py-16">
            <div class="w-16 h-16 mx-auto rounded-2xl bg-surface border border-white/5 flex items-center justify-center mb-4">
                <i class="fas fa-search text-red-400 text-xl"></i>
            </div>
            <p class="text-muted font-medium"><?= e($vacioTxt) ?></p>
        </div>
        <?php else: ?>
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-4">
            <?php foreach ($slice as $it): $esAviso = isset($it['agencia_slug']); $hrefIt = $esAviso ? '/agencias/' . $it['agencia_slug'] . '/escort-' . (int)$it['id'] : '/escort-' . (int)$it['id']; $imgIt = $cardFotoSrc($it['foto_principal'] ?? ''); $nombreIt = $esAviso ? ($it['nombre_artistico'] ?? 'Aviso') : ($it['nombre'] ?? ''); ?>
            <a href="<?= e($hrefIt) ?>" class="group block bg-surface rounded-xl overflow-hidden border border-white/5 hover:border-red-500/30 transition-all duration-300 hover:-translate-y-1 hover:shadow-xl hover:shadow-red-500/5">
                <div class="relative aspect-[3/4] bg-gradient-to-b from-raised to-surface overflow-hidden">
                    <?php if ($imgIt !== ''): ?>
                    <img src="<?= e($imgIt) ?>" alt="<?= e($nombreIt) ?>" width="320" height="427" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" loading="lazy" decoding="async">
                    <?php else: ?>
                    <div class="w-full h-full flex items-center justify-center" aria-hidden="true">
                        <div class="w-20 h-20 rounded-full bg-raised flex items-center justify-center">
                            <i class="fas fa-user text-3xl text-muted"></i>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if (!$esAviso && (int)($it['disponible_ahora'] ?? 0) === 1): ?>
                    <span class="absolute top-2 left-2 z-10 flex items-center justify-center w-4 h-4 rounded-full bg-green-500 shadow-lg shadow-green-600/50 animate-pulse"></span>
                    <?php endif; ?>
                    <?php if (!$esAviso && (int)($it['gira_activa'] ?? 0) === 1): ?>
                    <span class="absolute bottom-2 left-2 z-10 bg-gradient-to-r from-purple-500 to-fuchsia-600 text-white text-[0.6rem] sm:text-xs font-semibold px-2 py-0.5 rounded-full flex items-center gap-1 shadow-md shadow-purple-500/30 border border-white/20">
                        <i class="fas fa-plane-departure text-[0.5rem]"></i><?= e(str_replace('{ciudad}', (string)($it['gira_ciudad'] ?? ''), $badgeGiraTpl !== '' ? $badgeGiraTpl : $badgeGira)) ?>
                    </span>
                    <?php endif; ?>
                    <?php if (!$esAviso && (int)($it['es_nueva'] ?? 0) === 1): ?>
                    <span class="absolute top-2 right-2 z-10 bg-red-600 text-white text-[0.6rem] sm:text-xs font-semibold px-2 py-0.5 rounded-full shadow-md"><?= e($badgeNueva) ?></span>
                    <?php endif; ?>
                </div>
                <div class="p-3">
                    <div class="text-white font-semibold truncate"><?= e($nombreIt) ?><?php if (!empty($it['edad'])): ?> <span class="text-gray-400 font-normal">, <?= e(str_replace('{edad}', (string)(int)$it['edad'], $badgeAnos)) ?></span><?php endif; ?></div>
                    <div class="text-gray-400 text-xs truncate"><?= e((string)($it['ciudad'] ?? '')) ?></div>
                    <?php if (!$esAviso && !empty($it['total_valoraciones']) && (int)$it['total_valoraciones'] > 0): ?>
                    <div class="text-yellow-400 text-xs mt-1"><i class="fas fa-star"></i> <?= e(number_format((float)($it['rating'] ?? 0), 1)) ?> (<?= (int)$it['total_valoraciones'] ?>)</div>
                    <?php endif; ?>
                </div>
            </a>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPaginas > 1): ?>
        <nav class="flex items-center justify-center gap-2 mt-8" aria-label="Paginación">
            <?php if ($page > 1): ?>
            <a href="<?= e($linkPagina($page - 1)) ?>" class="px-4 py-2 rounded-lg text-sm bg-gray-700 hover:bg-gray-600">Anterior</a>
            <?php endif; ?>
            <span class="text-gray-400 text-sm">Página <?= $page ?> de <?= $totalPaginas ?></span>
            <?php if ($page < $totalPaginas): ?>
            <a href="<?= e($linkPagina($page + 1)) ?>" class="px-4 py-2 rounded-lg text-sm bg-red-600 hover:bg-red-500">Siguiente</a>
            <?php endif; ?>
        </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>

<!-- FOOTER -->
    <footer class="bg-page border-t border-white/5 mt-12">
        <div class="max-w-7xl mx-auto px-4 py-8 text-center">
            <div class="flex items-center justify-center gap-1 mb-2">
                <span class="text-red-500 font-bold"><?= e($cfg['footer_logo_1'] ?? 'CS') ?></span>
                <span class="text-ink font-semibold"><?= e($cfg['footer_logo_2'] ?? 'ESCORTS') ?></span>
            </div>
            <p class="text-muted text-xs"><?= e($cfg['footer_copy'] ?? ('© ' . date('Y') . ' ' . $siteNombreSEO . ' - Todos los derechos reservados.')) ?></p>
            <p class="text-muted text-xs mt-1"><?= e($cfg['footer_mayores18'] ?? 'Solo para mayores de 18 años.') ?></p>
        </div>
    </footer>
</body>
</html>
<?php
exit;
