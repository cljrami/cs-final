<?php
// public/negocio.php - Ficha pública de negocio (directorio) para bots sociales (SEO/WhatsApp)
// Espejo de escort.php: lee la BD y la configuración SEO en vivo (sin build).
// URL canónica: /directorio/negocio/{slug}. Los humanos reciben la versión Astro/React.
// Plantillas SEO editables en Admin > SEO > Plantillas (configuracion: seo_negocio_*).

ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/api/bootstrap.php';

if (!function_exists('e')) {
    function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

$slug = isset($_GET['slug']) ? trim((string)$_GET['slug']) : '';
if ($slug === '') {
    http_response_code(400);
    exit('Bad Request');
}

$pdo = getDBConnection();

// Configuración SEO configurable (igual que escort.php)
$cfg = [];
try {
    foreach ($pdo->query("SELECT clave, valor FROM configuracion")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
        $cfg[$k] = $v;
    }
} catch (Throwable $e) {}

function normalizeUrlNegocio(string $u): string {
    if (!$u) return '';
    return str_replace(['kimi.zona8.cl', 'consxvip.xl'], 'www.consexvip.cl', $u);
}
function seoTplNegocio($tpl, $vars) {
    $out = preg_replace_callback('/\{(\w+)\}/', function ($m) use ($vars) {
        return isset($vars[$m[1]]) && $vars[$m[1]] !== '' ? $vars[$m[1]] : $m[0];
    }, (string)($tpl ?? ''));
    return strpos($out, '{') === false ? $out : '';
}

$baseURL = rtrim(normalizeUrlNegocio($cfg['seo_url'] ?? 'https://www.consexvip.cl/'), '/');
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
        'cerrar_sesion' => $cfg['nav_cerrar_sesion'] ?? 'Cerrar sesi├│n',
    ];
    $navJS = json_encode($nav, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$stmt = $pdo->prepare("
    SELECT a.id, a.nombre_negocio AS nombre, a.slug, a.categoria, a.descripcion,
           a.direccion, a.telefono, a.whatsapp, a.web, a.logo_url,
           c.nombre AS ciudad_nombre
    FROM directorio_anuncios a
    LEFT JOIN ciudades c ON c.id = a.ciudad_id
    WHERE a.slug = ? AND a.estado = 'aprobado'
      AND (a.fecha_expiracion IS NULL OR a.fecha_expiracion >= CURDATE())
      AND EXISTS (SELECT 1 FROM suscripciones_negocio sn WHERE sn.usuario_negocio_id = a.usuario_negocio_id AND sn.estado = 'aprobado' AND (sn.fecha_fin IS NULL OR sn.fecha_fin >= CURDATE()))
    LIMIT 1
");
$stmt->execute([$slug]);
$negocio = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$negocio) {
    http_response_code(404);
    exit('Negocio no encontrado');
}

$canonical = $baseURL . '/directorio/negocio/' . $slug;
$nombre = (string)$negocio['nombre'];
$ciudad = (string)($negocio['ciudad_nombre'] ?? '');
$categoria = (string)($negocio['categoria'] ?? '');
$descRaw = trim(preg_replace('/\s+/', ' ', strip_tags((string)($negocio['descripcion'] ?? ''))) ?? '');

$varsSEO = [
    'nombre' => $nombre,
    'ciudad' => $ciudad,
    'categoria' => $categoria,
    'descripcion' => mb_substr($descRaw, 0, 160),
    'site_nombre' => $siteNombreSEO,
    'site' => $siteNombreSEO,
];
$titulo = seoTplNegocio($cfg['seo_negocio_titulo'] ?? '', $varsSEO);
$descripcion = seoTplNegocio($cfg['seo_negocio_description'] ?? '', $varsSEO);
$ogTitulo = seoTplNegocio($cfg['seo_negocio_og_titulo'] ?? '', $varsSEO);
$ogDesc = seoTplNegocio($cfg['seo_negocio_og_description'] ?? '', $varsSEO);
if ($titulo === '') $titulo = $nombre . ($ciudad !== '' ? " en {$ciudad}" : '') . ' | ' . $siteNombreSEO;
if ($descripcion === '') $descripcion = $descRaw !== '' ? mb_substr($descRaw, 0, 160) : "{$nombre} en {$ciudad}.";
if ($ogTitulo === '') $ogTitulo = $nombre . ' | ' . $siteNombreSEO;
if ($ogDesc === '') $ogDesc = $descRaw !== '' ? mb_substr($descRaw, 0, 160) : ("{$nombre} en {$ciudad}");
$descripcion = mb_substr($descripcion, 0, 160);
$ogDesc = mb_substr($ogDesc, 0, 160);

// Foto para OG: logo o primera foto de la galería, vía proxy og-image
$fotoRel = (string)($negocio['logo_url'] ?? '');
if ($fotoRel === '') {
    try {
        $fStmt = $pdo->prepare("SELECT url FROM directorio_fotos WHERE aviso_id = ? ORDER BY es_portada DESC, orden ASC, id ASC LIMIT 1");
        $fStmt->execute([(int)$negocio['id']]);
        $fotoRel = (string)($fStmt->fetchColumn() ?: '');
    } catch (Throwable $e) {}
}
$ogImage = '';
if ($fotoRel !== '') {
    $abs = (strpos($fotoRel, 'http') === 0) ? $fotoRel : $baseURL . (str_starts_with($fotoRel, '/') ? $fotoRel : '/' . $fotoRel);
    $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode($abs) . '&v=2';
}
if ($ogImage === '' && !empty($cfg['og_imagen'])) {
    $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode(normalizeUrlNegocio($cfg['og_imagen'])) . '&v=2';
}
$schemaHabilitado = ($cfg['schema_habilitado'] ?? '1') != '0';
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title><?= e($titulo) ?></title>
<meta name="description" content="<?= e($descripcion) ?>">
<link rel="canonical" href="<?= e($canonical) ?>">
<meta property="og:title" content="<?= e($ogTitulo) ?>">
<meta property="og:description" content="<?= e($ogDesc) ?>">
<?php if ($ogImage !== ''): ?>
<meta property="og:image" content="<?= e($ogImage) ?>">
<?php endif; ?>
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:type" content="business.business">
<meta property="og:site_name" content="<?= e($siteNombreSEO) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($ogTitulo) ?>">
<meta name="twitter:description" content="<?= e($ogDesc) ?>">
<?php if ($ogImage !== ''): ?>
<meta name="twitter:image" content="<?= e($ogImage) ?>">
<?php endif; ?>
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
    <link rel="stylesheet" href="/_astro/escort-profile.css?v=<?= @filemtime(__DIR__ . '/_astro/escort-profile.css') ?: time() ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.css">
<style>
/* Overrides Fancybox identicos a src/styles/global.css (pagina publica de escort) */
html.fancybox-active, html.fancybox-active body { overflow: hidden !important; }
.fancybox__container, .fancybox-container { overflow: hidden !important; max-width: 100vw !important; max-height: 100vh !important; }
.fancybox__stage { max-width: 100vw !important; max-height: 100vh !important; display: flex !important; align-items: center !important; justify-content: center !important; }
.fancybox__content, .fancybox__slide { max-width: 100vw !important; max-height: 100vh !important; padding: 0 !important; display: flex !important; align-items: center !important; justify-content: center !important; }
.fancybox__content img, .fancybox__slide img, .fancybox__image, .fancybox__content iframe, .fancybox__slide iframe { max-height: 100vh !important; max-width: 100vw !important; width: auto !important; height: auto !important; object-fit: contain !important; object-position: center !important; display: block !important; margin: auto !important; }
html.fancybox-active, html.fancybox-active body, body:has(.fancybox__container) { overflow: hidden !important; }
.fancybox__toolbar, .fancybox__infobar, .fancybox__thumbs, .fancybox__carousel__thumbs { display: none !important; }
</style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<?php if ($schemaHabilitado): ?>
<script type="application/ld+json">
<?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'LocalBusiness',
    'name' => $nombre,
    'description' => $descripcion,
    'url' => $canonical,
    'image' => $ogImage,
    'logo' => $ogImage,
    'telephone' => $negocio['telefono'] ?? null,
    'address' => [
        '@type' => 'PostalAddress',
        'streetAddress' => $negocio['direccion'] ?? null,
        'addressLocality' => $ciudad,
        'addressCountry' => 'CL',
    ],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
</script>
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
<main>
<h1><?= e($nombre) ?></h1>
<?php if ($categoria !== ''): ?>
<p><?= e($categoria) ?><?= $ciudad !== '' ? ' en ' . e($ciudad) : '' ?></p>
<?php endif; ?>
<?php if ($fotoRel !== ''): ?>
<p><img src="<?= e($ogImage !== '' ? $ogImage : $fotoRel) ?>" alt="<?= e($nombre) ?>"></p>
<?php endif; ?>
<?php if ($descRaw !== ''): ?>
<p><?= e($descRaw) ?></p>
<?php endif; ?>
<?php if (!empty($negocio['direccion'])): ?>
<p><?= e($negocio['direccion']) ?></p>
<?php endif; ?>
<p><a href="<?= e($canonical) ?>">Ver ficha completa en <?= e($siteNombreSEO) ?></a></p>
</main>
</div>

    <script src="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.umd.js"></script>
<script>
  if (window.Fancybox) {
    Fancybox.bind('[data-fancybox]', {
      animated: false,
      showClass: '',
      hideClass: '',
      dragToClose: true,
      Toolbar: false,
      Thumbs: false,
      Image: { zoom: false, fit: 'contain' }
    });
  }
</script>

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
