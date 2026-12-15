<?php
// public/agencia-aviso.php - Perfil de aviso de agencia (PHP en vivo, igual que escort.php)
// Sirve a bots sociales y a humanos: lee la BD y la configuración SEO en cada request (sin build).
// URL canónica: /agencias/{slug}/escort-{id}.
// Plantillas SEO editables en Admin > SEO > SEO Aviso de Agencia (configuracion: seo_aviso_*).

ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/api/bootstrap.php';

if (!function_exists('e')) {
    function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

$slugReq = isset($_GET['slug']) ? trim((string)$_GET['slug']) : '';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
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

function normalizeUrlAgencia(string $u): string {
    if (!$u) return '';
    return str_replace(['kimi.zona8.cl', 'consxvip.xl'], 'www.consexvip.cl', $u);
}
function seoTplAgencia($tpl, $vars) {
    $out = preg_replace_callback('/\{(\w+)\}/', function ($m) use ($vars) {
        return isset($vars[$m[1]]) && $vars[$m[1]] !== '' ? $vars[$m[1]] : $m[0];
    }, (string)($tpl ?? ''));
    return strpos($out, '{') === false ? $out : '';
}

$baseURL = rtrim(normalizeUrlAgencia($cfg['seo_url'] ?? 'https://www.consexvip.cl/'), '/');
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
    SELECT av.*, ag.nombre AS agencia_nombre, ag.slug AS agencia_slug,
           ag.logo_url AS agencia_logo, ag.descripcion AS agencia_descripcion,
           ag.telefono AS agencia_telefono, ag.whatsapp AS agencia_whatsapp,
           ag.ciudad AS agencia_ciudad
    FROM avisos_agencia av
    JOIN agencias ag ON av.agencia_id = ag.id
    WHERE av.id = ?
      AND ag.activa = 1 AND ag.eliminada = 0 AND ag.cuenta_aprobada = 1
      AND EXISTS (SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = ag.id AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE()))
    LIMIT 1
");
$stmt->execute([$id]);
$aviso = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$aviso || $aviso['estado'] !== 'activo') {
    http_response_code(404);
    exit('Aviso no encontrado');
}

$slug = (string)$aviso['agencia_slug'];
if ($slugReq !== $slug) {
    header('Location: ' . $baseURL . '/agencias/' . $slug . '/escort-' . $id, true, 301);
    exit;
}

$canonical = $baseURL . '/agencias/' . $slug . '/escort-' . $id;
$nombre = (string)($aviso['nombre_artistico'] ?? '');
$edad = $aviso['edad'] ? (int)$aviso['edad'] : 0;
$ciudad = (string)($aviso['ciudad'] ?? '');
$descCortaSEO = trim(preg_replace('/\s+/', ' ', strip_tags((string)($aviso['descripcion_corta'] ?? ''))) ?? '');
if ($descCortaSEO === '') {
    $descCortaSEO = trim(preg_replace('/\s+/', ' ', strip_tags((string)($aviso['descripcion_larga'] ?? ''))) ?? '');
    $descCortaSEO = mb_substr($descCortaSEO, 0, 160);
}
$descCortaBody = trim(strip_tags((string)($aviso['descripcion_corta'] ?? '')));
$descLargaBody = trim(strip_tags((string)($aviso['descripcion_larga'] ?? '')));

$varsSEO = [
    'nombre' => $nombre,
    'edad' => $edad !== 0 ? (string)$edad : '',
    'ciudad' => $ciudad,
    'descripcion' => $descCortaSEO,
    'agencia' => (string)$aviso['agencia_nombre'],
    'site_nombre' => $siteNombreSEO,
    'site' => $siteNombreSEO,
];
$titulo = seoTplAgencia($cfg['seo_aviso_titulo'] ?? '', $varsSEO);
$descripcion = seoTplAgencia($cfg['seo_aviso_description'] ?? '', $varsSEO);
$ogTitulo = seoTplAgencia($cfg['seo_aviso_og_titulo'] ?? '', $varsSEO);
$ogDesc = seoTplAgencia($cfg['seo_aviso_og_description'] ?? '', $varsSEO);
if ($titulo === '') $titulo = trim($nombre . ($edad ? " {$edad} años" : '') . ($ciudad !== '' ? " - Escort en {$ciudad}" : '')) . ' | ' . $aviso['agencia_nombre'] . ' - ' . $siteNombreSEO;
if ($descripcion === '') $descripcion = $descCortaSEO !== '' ? $descCortaSEO : ("Perfil de {$nombre} en {$ciudad} vía {$aviso['agencia_nombre']}");
if ($ogTitulo === '') $ogTitulo = trim($nombre . ($edad ? ", {$edad} años" : '')) . ' - ' . $siteNombreSEO;
if ($ogDesc === '') $ogDesc = $descCortaSEO !== '' ? $descCortaSEO : ("Perfil de {$nombre} en {$ciudad} vía {$aviso['agencia_nombre']}");
$descripcion = mb_substr($descripcion, 0, 160);
$ogDesc = mb_substr($ogDesc, 0, 160);

// Foto para OG y hero: portada del aviso o foto_principal, vía proxy og-image (igual que escort.php)
$fotoRel = '';
try {
    $fStmt = $pdo->prepare("SELECT url FROM avisos_agencia_fotos WHERE aviso_id = ? ORDER BY es_portada DESC, orden ASC, id ASC LIMIT 1");
    $fStmt->execute([$id]);
    $fotoRel = (string)($fStmt->fetchColumn() ?: '');
} catch (Throwable $e) {}
if ($fotoRel === '') {
    $fotoRel = (string)($aviso['foto_principal'] ?? '');
}
$ogImage = '';
if ($fotoRel !== '') {
    $abs = (strpos($fotoRel, 'http') === 0) ? $fotoRel : $baseURL . (str_starts_with($fotoRel, '/') ? $fotoRel : '/' . $fotoRel);
    $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode($abs) . '&v=2';
}
if ($ogImage === '' && !empty($cfg['og_imagen'])) {
    $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode(normalizeUrlAgencia($cfg['og_imagen'])) . '&v=2';
}
$schemaHabilitado = ($cfg['schema_habilitado'] ?? '1') != '0';
$escortCssV = @filemtime(__DIR__ . '/_astro/escort-profile.css');
if (!$escortCssV) { $escortCssV = time(); }

// Otros avisos activos de la misma agencia
$otros = [];
try {
    $otrosStmt = $pdo->prepare("
        SELECT id, nombre_artistico, edad, foto_principal, ciudad
        FROM avisos_agencia
        WHERE agencia_id = ? AND id != ? AND estado = 'activo'
        ORDER BY creado_en DESC LIMIT 8
    ");
    $otrosStmt->execute([(int)$aviso['agencia_id'], $id]);
    $otros = $otrosStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Teléfonos normalizados (igual que el perfil React)

// Comentarios aprobados del aviso (igual que listar-publico.php)
$comentariosAviso = [];
try {
    $comStmt = $pdo->prepare("
        SELECT c.comentario, c.puntuacion, c.created_at,
               COALESCE(u.nombre, '(usuario eliminado)') AS usuario_nombre
        FROM avisos_agencia_comentarios c
        LEFT JOIN usuarios u ON u.id = c.usuario_id
        WHERE c.aviso_id = ? AND c.aprobado = 1
        ORDER BY c.created_at DESC LIMIT 200
    ");
    $comStmt->execute([$id]);
    $comentariosAviso = $comStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
$mesesLargos = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];

$normPhone = static function ($raw): string {
    if (!$raw) return '';
    $digits = preg_replace('/\D/', '', (string)$raw) ?? '';
    if ($digits === '') return '';
    if (str_starts_with($digits, '56')) return $digits;
    if (str_starts_with($digits, '9')) return '56' . $digits;
    return $digits;
};
$telRaw = (string)($aviso['telefono'] ?: ($aviso['agencia_telefono'] ?? ''));
$waRaw = (string)($aviso['whatsapp'] ?: ($aviso['agencia_whatsapp'] ?? ''));
$waDigits = $normPhone($waRaw);
$telDigits = $normPhone($telRaw);
$waHref = $waDigits !== '' ? 'https://api.whatsapp.com/send?phone=' . $waDigits . '&text=' . urlencode("Hola {$nombre}!, vi tu perfil en {$siteNombreSEO} y me gustaría contactarte.") : '';
$telHref = $telDigits !== '' ? 'tel:+' . $telDigits : '';

$idiomasArr = $aviso['idiomas'] ? json_decode((string)$aviso['idiomas'], true) : null;
$idiomasTxt = is_array($idiomasArr) ? implode(', ', array_map('strval', $idiomasArr)) : (string)($aviso['idiomas'] ?? '');
$detalles = array_values(array_filter([
    ['k' => 'EDAD', 'v' => $edad ? $edad . ' Años' : ''],
    ['k' => 'ALTURA', 'v' => !empty($aviso['altura']) ? $aviso['altura'] . ' Cm' : ''],
    ['k' => 'PESO', 'v' => !empty($aviso['peso']) ? $aviso['peso'] . ' Kg' : ''],
    ['k' => 'MEDIDAS', 'v' => (string)($aviso['medidas'] ?? '')],
    ['k' => 'NACIONALIDAD', 'v' => (string)($aviso['nacionalidad'] ?? '')],
    ['k' => 'ETNIA', 'v' => (string)($aviso['etnia'] ?? '')],
    ['k' => 'COLOR DE PELO', 'v' => (string)($aviso['color_pelo'] ?? '')],
    ['k' => 'COLOR DE OJOS', 'v' => (string)($aviso['color_ojos'] ?? '')],
    ['k' => 'ORIENTACION', 'v' => (string)($aviso['orientacion'] ?? '')],
    ['k' => 'ESTILO', 'v' => (string)($aviso['estilo'] ?? '')],
    ['k' => 'CIUDAD', 'v' => $ciudad],
    ['k' => 'IDIOMAS', 'v' => $idiomasTxt],
], static fn($it) => trim((string)$it['v']) !== ''));

$servicios = $aviso['servicios'] ? json_decode($aviso['servicios'], true) : null;
$serviciosInc = [];
$serviciosAd = [];
if (is_array($servicios) && $servicios) {
    $catalogo = [];
    try {
        $catStmt = $pdo->query("SELECT id, nombre FROM servicios");
        foreach ($catStmt->fetchAll(PDO::FETCH_ASSOC) as $cs) {
            $catalogo[(int)$cs['id']] = (string)$cs['nombre'];
        }
    } catch (Throwable $e) {}
    foreach ($servicios as $s) {
        if (is_array($s)) {
            $nombreServ = (string)($s['nombre'] ?? ($catalogo[(int)($s['id'] ?? 0)] ?? ''));
            $incluido = (int)($s['incluido'] ?? 1) === 1;
        } else {
            $nombreServ = (string)$s;
            $incluido = true;
        }
        if ($nombreServ === '') continue;
        if ($incluido) $serviciosInc[] = $nombreServ; else $serviciosAd[] = $nombreServ;
    }
}

// Galería completa del aviso (igual que el perfil React de escort)
$galeria = [];
try {
    $gStmt = $pdo->prepare("SELECT url, tipo FROM avisos_agencia_fotos WHERE aviso_id = ? ORDER BY es_portada DESC, orden ASC, id ASC");
    $gStmt->execute([$id]);
    $galeria = $gStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
if (!$galeria && $fotoRel !== '') {
    $galeria = [['url' => $fotoRel]];
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?></title>
<meta name="description" content="<?= e($descripcion) ?>">
<meta name="robots" content="index, follow">
<link rel="canonical" href="<?= e($canonical) ?>">
<meta property="og:title" content="<?= e($ogTitulo) ?>">
<meta property="og:description" content="<?= e($ogDesc) ?>">
<?php if ($ogImage !== ''): ?>
<meta property="og:image" content="<?= e($ogImage) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<?php endif; ?>
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:type" content="profile">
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
    <link rel="stylesheet" href="/_astro/escort-profile.css?v=<?= $escortCssV ?>">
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
    '@type' => 'Person',
    'name' => $nombre,
    'description' => $descripcion,
    'url' => $canonical,
    'image' => $ogImage,
    'address' => ['@type' => 'PostalAddress', 'addressLocality' => $ciudad, 'addressCountry' => 'CL'],
    'memberOf' => ['@type' => 'Organization', 'name' => $aviso['agencia_nombre'], 'url' => $baseURL . '/agencias/' . $slug],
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
  <nav class="text-sm text-gray-400 mb-6">
    <a href="/" class="hover:text-red-400 transition-colors">Inicio</a>
    /
    <a href="/agencias/" class="hover:text-red-400 transition-colors">Agencias</a>
    /
    <a href="<?= e($baseURL . '/agencias/' . $slug) ?>" class="hover:text-red-400 transition-colors"><?= e($aviso['agencia_nombre']) ?></a>
    /
    <span class="text-gray-300"><?= e($nombre) ?></span>
  </nav>

  <div class="flex flex-col md:flex-row gap-8">
    <div class="relative mx-auto md:mx-0 flex-shrink-0">
      <div class="w-48 h-48 rounded-full overflow-hidden bg-gray-800">
        <?php if ($fotoRel !== ''): ?>
        <img src="<?= e($ogImage !== '' ? $ogImage : $fotoRel) ?>" class="w-full h-full object-cover" alt="<?= e($nombre) ?>">
        <?php endif; ?>
      </div>
    </div>

    <div class="flex-1">
      <h1 class="text-2xl font-bold"><?= e($nombre) ?><?php if ($edad): ?> <span class="text-gray-400">, <?= $edad ?> Años</span><?php endif; ?></h1>
      <p class="text-orange-400 text-sm mt-1 flex items-center gap-1">
        <i class="fas fa-building text-red-400 text-xs"></i>
        <a href="<?= e($baseURL . '/agencias/' . $slug) ?>" class="hover:text-orange-300"><?= e($aviso['agencia_nombre']) ?></a>
      </p>
      <?php if ($telRaw !== ''): ?>
      <p class="text-green-400 mt-2"><?= e($telRaw) ?></p>
      <?php endif; ?>

      <div class="flex gap-2 mt-4 flex-wrap">
        <?php if ($telHref !== ''): ?>
        <div class="relative group">
          <a href="<?= e($telHref) ?>" target="_blank" class="w-10 h-10 rounded-lg bg-red-600 flex items-center justify-center cursor-pointer" aria-label="Llamar por teléfono">
            <i class="fas fa-phone"></i>
          </a>
          <span class="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Llamar por teléfono</span>
        </div>
        <?php endif; ?>
        <?php if ($waHref !== ''): ?>
        <div class="relative group">
          <a href="<?= e($waHref) ?>" target="_blank" class="w-10 h-10 rounded-lg bg-[#25D366] flex items-center justify-center cursor-pointer" aria-label="Contactar por WhatsApp">
            <i class="fab fa-whatsapp"></i>
          </a>
          <span class="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Contactar por WhatsApp</span>
        </div>
        <?php endif; ?>
        <div class="relative group">
          <button type="button" onclick="openShareModal()" class="w-10 h-10 rounded-lg bg-red-600 flex items-center justify-center cursor-pointer" aria-label="Compartir perfil">
            <i class="fas fa-share-alt"></i>
          </button>
          <span class="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Compartir perfil</span>
        </div>
        <div class="relative group">
          <button type="button" onclick="openQR()" class="w-10 h-10 rounded-lg bg-purple-600 flex items-center justify-center cursor-pointer" aria-label="Mostrar código QR">
            <i class="fas fa-qrcode"></i>
          </button>
          <span class="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Mostrar código QR</span>
        </div>
        <div class="relative group">
          <a href="<?= e($baseURL . '/agencias/' . $slug) ?>" class="px-4 py-2 rounded-lg text-sm bg-gray-700 flex items-center gap-1">
            <i class="fas fa-building"></i> Ver agencia
          </a>
          <span class="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Ver todos los avisos de la agencia</span>
        </div>
      </div>
</div>
  </div>

  <?php if ($descCortaBody !== ''): ?>
  <div class="mt-8 text-gray-200"><?= nl2br(e($descCortaBody)) ?></div>
  <?php endif; ?>
  <?php if ($descLargaBody !== '' && $descLargaBody !== $descCortaBody): ?>
  <div class="mt-8 text-gray-200"><?= nl2br(e($descLargaBody)) ?></div>
  <?php endif; ?>

  <?php if ($detalles): ?>
  <h2 class="mt-8 mb-4 font-bold flex items-center gap-2"><i class="fas fa-clipboard-list text-red-500"></i> Detalles</h2>
  <div class="grid grid-cols-2 md:grid-cols-3 gap-4 text-sm">
    <?php foreach ($detalles as $it): ?>
    <div class="bg-gray-900/40 rounded p-3">
      <div class="text-gray-400 text-xs"><?= e($it['k']) ?></div>
      <div class="text-white"><?= e($it['v']) ?></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($serviciosInc || $serviciosAd): ?>
  <div class="mt-6">
    <?php if ($serviciosInc): ?>
    <div class="text-gray-400 text-xs mb-2">SERVICIOS INCLUIDOS</div>
    <div class="flex gap-2 flex-wrap"><?php foreach ($serviciosInc as $s): ?><span class="px-3 py-1 bg-red-600 rounded text-xs"><?= e($s) ?></span><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ($serviciosAd): ?>
    <div class="text-gray-400 text-xs mt-4 mb-2">SERVICIOS ADICIONALES</div>
    <div class="flex gap-2 flex-wrap"><?php foreach ($serviciosAd as $s): ?><span class="px-3 py-1 bg-red-900/50 rounded text-xs border border-red-700"><?= e($s) ?></span><?php endforeach; ?></div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($galeria): ?>
  <h2 class="mt-8 mb-2 font-bold flex items-center gap-2"><i class="fas fa-images text-red-500"></i> Galería</h2>
  <div class="flex flex-wrap items-center gap-3 mb-4 text-sm">
    <?php if (!empty($aviso['creado_en'])): $meses = ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic']; $tsG = strtotime((string)$aviso['creado_en']); if ($tsG): ?>
    <span class="inline-flex items-center gap-1.5 text-gray-400"><i class="fas fa-calendar"></i> <?= $meses[(int)date('n', $tsG) - 1] ?> <?= date('Y', $tsG) ?></span>
    <?php endif; endif; ?>
    <?php if ($ciudad !== ''): ?>
    <span class="inline-flex items-center gap-1.5 text-gray-400"><i class="fas fa-map-marker-alt"></i> <?= e($ciudad) ?></span>
    <?php endif; ?>
  </div>
  <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
    <?php foreach ($galeria as $i => $f): ?>
    <a href="<?= e($f['url']) ?>" data-fancybox="gallery" data-type="image" class="gallery-item aspect-[3/4] bg-surface border border-white/10 hover:border-red-500/50 hover:shadow-lg hover:shadow-red-500/10 transition-all rounded-xl overflow-hidden group relative">
      <img src="<?= e($f['url']) ?>" alt="<?= e($nombre) ?> - <?= $i + 1 ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" loading="<?= $i < 4 ? 'eager' : 'lazy' ?>" decoding="async">
      <div class="absolute inset-0 bg-black/0 group-hover:bg-black/20 transition-all flex items-center justify-center">
        <i class="fas fa-expand-alt text-white/0 group-hover:text-white/80 text-xl transition-all"></i>
      </div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>


  <h2 class="mt-10 mb-4 font-bold">Comentarios<?php if ($comentariosAviso): ?> (<?= count($comentariosAviso) ?>)<?php endif; ?></h2>
  <div class="space-y-4">
    <?php if (!$comentariosAviso): ?>
    <div class="bg-gray-900/40 rounded-xl p-6 text-gray-400">No hay comentarios aún.</div>
    <?php else: foreach ($comentariosAviso as $c): ?>
    <div class="bg-gray-900/40 border border-white/10 rounded-xl p-4">
      <div class="flex items-center gap-2 mb-1">
        <div class="w-7 h-7 rounded-full bg-red-500/10 flex items-center justify-center text-red-400 text-xs font-bold"><?= e(strtoupper(mb_substr((string)($c['usuario_nombre'] ?? '?'), 0, 1))) ?></div>
        <span class="text-gray-300 text-sm font-medium"><?= e($c['usuario_nombre']) ?></span>
      </div>
      <div class="flex items-center gap-2 mb-2 pl-9">
        <?php if (!empty($c['puntuacion'])): ?><span class="text-yellow-400"><?php for ($k = 0; $k < (int)$c['puntuacion']; $k++): ?><i class="fas fa-star text-[10px]"></i><?php endfor; ?></span><?php endif; ?>
        <?php $tsC = strtotime((string)$c['created_at']); if ($tsC): ?><span class="text-gray-500 text-xs"><?= date('d', $tsC) ?> de <?= $mesesLargos[(int)date('n', $tsC) - 1] ?> de <?= date('Y', $tsC) ?></span><?php endif; ?>
      </div>
      <p class="text-gray-300 text-sm"><?= e($c['comentario']) ?></p>
    </div>
    <?php endforeach; endif; ?>
  </div>

  <div class="mt-6">
    <div id="com-aviso-login" class="bg-gray-900/40 border border-white/10 rounded-xl p-6 mb-6 text-center hidden">
      <p class="text-gray-400 text-sm mb-3">Inicia sesión para dejar un comentario</p>
      <a href="/ingresar" class="px-4 py-2 bg-red-600 rounded-lg text-sm inline-block">Ingresar</a>
    </div>
    <div id="com-aviso-form" class="bg-gray-900/40 border border-white/10 rounded-xl p-5 mb-6 hidden">
      <h3 class="text-white text-sm font-semibold mb-3">Deja tu comentario</h3>
      <textarea id="com-aviso-texto" rows="3" placeholder="Escribe tu experiencia con <?= e($nombre) ?>..." class="w-full bg-gray-800 border border-white/10 rounded-lg px-4 py-3 text-white text-sm outline-none focus:border-red-500/50 mb-3"></textarea>
      <div class="flex items-center gap-2 mb-3">
        <span class="text-gray-400 text-xs">Puntuación:</span>
        <div class="flex gap-1" id="com-aviso-stars">
          <?php for ($n = 1; $n <= 5; $n++): ?><button type="button" data-n="<?= $n ?>" onclick="setPuntuacionAviso(<?= $n ?>)" class="text-sm text-gray-600"><i class="fas fa-star"></i></button><?php endfor; ?>
        </div>
      </div>
      <input id="com-aviso-codigo" maxlength="6" placeholder="Código de verificación" class="w-full bg-gray-800 border border-white/10 rounded-lg px-4 py-2.5 text-white text-sm uppercase tracking-widest mb-3" oninput="this.value=this.value.toUpperCase()">
      <button type="button" id="com-aviso-btn" onclick="enviarComentarioAviso()" class="px-4 py-2 bg-red-600 rounded-lg text-sm">Enviar comentario</button>
      <p id="com-aviso-msg" class="text-sm mt-3 hidden"></p>
    </div>
  </div>
  <script>
  var puntuacionAviso = 0;
  function setPuntuacionAviso(n) {
    puntuacionAviso = n;
    document.querySelectorAll('#com-aviso-stars button').forEach(function(b) {
      b.className = 'text-sm ' + ((+b.dataset.n) <= n ? 'text-yellow-400' : 'text-gray-600');
    });
  }
  function avisoComMsg(txt, ok) {
    var m = document.getElementById('com-aviso-msg');
    m.textContent = txt;
    m.className = 'text-sm mt-3 ' + (ok ? 'text-green-400' : 'text-red-400');
  }
  function enviarComentarioAviso() {
    var token = localStorage.getItem('usuario_token');
    if (!token) { window.location.href = '/ingresar'; return; }
    var texto = document.getElementById('com-aviso-texto').value.trim();
    var codigo = document.getElementById('com-aviso-codigo').value.trim().toUpperCase();
    if (texto.length < 10) { avisoComMsg('El comentario debe tener al menos 10 caracteres', false); return; }
    if (!codigo) { avisoComMsg('Código de verificación requerido', false); return; }
    if (!puntuacionAviso) { avisoComMsg('Selecciona una puntuación de 1 a 5 estrellas', false); return; }
    var btn = document.getElementById('com-aviso-btn');
    btn.disabled = true; btn.textContent = 'Enviando...';
    fetch('/api/agencias/avisos/comentarios/crear.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
      body: JSON.stringify({ aviso_id: <?= $id ?>, comentario: texto, puntuacion: puntuacionAviso, codigo_verificacion: codigo })
    }).then(function(r) { return r.json(); }).then(function(d) {
      if (d.success) {
        document.getElementById('com-aviso-texto').value = '';
        document.getElementById('com-aviso-codigo').value = '';
        setPuntuacionAviso(5);
        avisoComMsg('¡Gracias por dejar tu comentario! Será revisado antes de publicarse.', true);
      } else {
        avisoComMsg((d.fieldErrors && d.fieldErrors.codigo_verificacion) || d.error || 'Error al enviar el comentario', false);
      }
    }).catch(function() { avisoComMsg('Error de conexión', false); })
    .finally(function() { btn.disabled = false; btn.textContent = 'Enviar comentario'; });
  }
  (function() {
    if (localStorage.getItem('usuario_token')) {
      document.getElementById('com-aviso-form')?.classList.remove('hidden');
    } else {
      document.getElementById('com-aviso-login')?.classList.remove('hidden');
    }
  })();
  </script>

  <?php if ($otros): ?>
  <h2 class="mt-8 mb-2 font-bold flex items-center gap-2"><i class="fas fa-images text-red-500"></i> Otros avisos de <?= e($aviso['agencia_nombre']) ?></h2>
  <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-4">
    <?php foreach ($otros as $o): ?>
    <a href="<?= e($baseURL . '/agencias/' . $slug . '/escort-' . (int)$o['id']) ?>" class="aspect-[3/4] overflow-hidden rounded-lg bg-gray-800 relative group block">
      <?php if (!empty($o['foto_principal'])): ?>
      <img src="<?= e($o['foto_principal']) ?>" class="w-full h-full object-cover hover:scale-105 transition" alt="<?= e($o['nombre_artistico'] ?? 'Aviso') ?>">
      <?php else: ?>
      <div class="w-full h-full flex items-center justify-center"><i class="fas fa-user text-gray-500 text-4xl"></i></div>
      <?php endif; ?>
      <div class="absolute inset-0 bg-black/40 flex items-end p-3 group-hover:bg-black/60 transition-colors">
        <div class="min-w-0 w-full">
          <span class="text-white text-sm font-semibold truncate block"><?= e($o['nombre_artistico'] ?? 'Aviso') ?></span>
          <?php if (!empty($o['edad']) || !empty($o['ciudad'])): ?>
          <span class="text-gray-300 text-xs truncate block"><?= e(trim((!empty($o['edad']) ? (int)$o['edad'] . ' años' : '') . (!empty($o['edad']) && !empty($o['ciudad']) ? ' · ' : '') . (string)($o['ciudad'] ?? ''))) ?></span>
          <?php endif; ?>
        </div>
      </div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<!-- QR CODE MODAL -->
    <div id="qr-modal" class="fixed inset-0 z-50 hidden items-center justify-center px-4">
        <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeQR()"></div>
        <div class="relative bg-surface border border-white/10 rounded-2xl max-w-sm w-full p-6 text-center">
            <button onclick="closeQR()" class="absolute top-3 right-3 text-muted hover:text-ink text-xl p-1"><i class="fas fa-times"></i></button>
            <h3 class="text-ink font-bold text-lg mb-4 flex items-center justify-center gap-2">
                <i class="fas fa-qrcode text-red-400"></i> QR de <?= e($nombre) ?>
            </h3>
            <div id="qr-container" class="flex justify-center mb-4">
                <canvas id="qr-canvas" width="200" height="200"></canvas>
            </div>
            <p class="text-muted text-xs mb-4">Escanea para ver el perfil</p>
            <button onclick="downloadQR()" class="px-5 py-2.5 bg-red-500 hover:bg-red-600 text-white text-sm font-medium rounded-xl transition-all flex items-center gap-2 mx-auto">
                <i class="fas fa-download"></i> Descargar QR
            </button>
        </div>
    </div>

    <!-- SHARE MODAL -->
    <div id="share-modal" class="fixed inset-0 z-50 hidden items-center justify-center overflow-y-auto px-4">
        <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeShareModal()"></div>
        <div class="relative bg-surface border border-white/10 rounded-2xl max-w-md w-full p-6 my-auto max-h-[90vh] overflow-y-auto">
            <button onclick="closeShareModal()" class="absolute top-3 right-3 text-muted hover:text-ink text-xl p-1"><i class="fas fa-times"></i></button>
            <h3 class="text-ink font-bold text-lg mb-1 flex items-center gap-2">
                <i class="fas fa-share-alt text-red-400"></i> Compartir aviso
            </h3>
            <p class="text-muted text-sm mb-5">Comparte el aviso de <?= e($nombre) ?> con quien quieras</p>
            <div class="grid grid-cols-3 gap-3">
                <a id="share-wa" href="#" target="_blank" rel="noopener noreferrer" class="flex flex-col items-center gap-2 p-3 bg-surface2 hover:bg-raised rounded-xl transition-all">
                    <span class="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style="background:#25D366"><i class="fab fa-whatsapp"></i></span>
                    <span class="text-ink text-xs font-medium">WhatsApp</span>
                </a>
                <a id="share-x" href="#" target="_blank" rel="noopener noreferrer" class="flex flex-col items-center gap-2 p-3 bg-surface2 hover:bg-raised rounded-xl transition-all">
                    <span class="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style="background:#000"><i class="fab fa-twitter"></i></span>
                    <span class="text-ink text-xs font-medium">X / Twitter</span>
                </a>
                <a id="share-fb" href="#" target="_blank" rel="noopener noreferrer" class="flex flex-col items-center gap-2 p-3 bg-surface2 hover:bg-raised rounded-xl transition-all">
                    <span class="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style="background:#1877F2"><i class="fab fa-facebook-f"></i></span>
                    <span class="text-ink text-xs font-medium">Facebook</span>
                </a>
                <a id="share-tg" href="#" target="_blank" rel="noopener noreferrer" class="flex flex-col items-center gap-2 p-3 bg-surface2 hover:bg-raised rounded-xl transition-all">
                    <span class="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style="background:#229ED9"><i class="fab fa-telegram-plane"></i></span>
                    <span class="text-ink text-xs font-medium">Telegram</span>
                </a>
                <a id="share-em" href="#" class="flex flex-col items-center gap-2 p-3 bg-surface2 hover:bg-raised rounded-xl transition-all">
                    <span class="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style="background:#6b7280"><i class="fas fa-envelope"></i></span>
                    <span class="text-ink text-xs font-medium">Email</span>
                </a>
            </div>
            <button id="share-copiar" onclick="copiarEnlace(this)" class="mt-4 w-full flex items-center justify-center gap-2 px-4 py-2.5 bg-red-500 hover:bg-red-600 text-white font-medium rounded-lg text-sm transition-all">
                <i class="fas fa-link"></i> Copiar enlace
            </button>
            </div>
    </div>

    <!-- VOLVER ARRIBA -->
    <button id="btn-volver-arriba" onclick="volverArriba()" class="fixed bottom-6 right-6 z-40 hidden items-center justify-center w-12 h-12 rounded-full bg-red-500 hover:bg-red-600 text-white shadow-lg shadow-red-500/30 transition-all" aria-label="Volver arriba">
        <i class="fas fa-arrow-up"></i>
    </button>

    <script src="https://cdn.jsdelivr.net/npm/qrcode@1/build/qrcode.min.js"></script>
    <script>
        function openShareModal() {
            var ts = new Date().getTime();
            var u = encodeURIComponent(window.location.href + (window.location.href.indexOf('?') === -1 ? '?' : '&') + '_og=' + ts);
            var t = encodeURIComponent('Te recomiendo el aviso de ' + <?= json_encode($nombre) ?> + ' en ' + <?= json_encode($siteNombreSEO) ?>);
            document.getElementById('share-wa').href = 'https://wa.me/?text=' + t + '%0A' + u;
            document.getElementById('share-x').href = 'https://twitter.com/intent/tweet?text=' + t + '&url=' + u;
            document.getElementById('share-fb').href = 'https://www.facebook.com/sharer/sharer.php?u=' + u;
            document.getElementById('share-tg').href = 'https://t.me/share/url?url=' + u + '&text=' + t;
            document.getElementById('share-em').href = 'mailto:?subject=' + t + '&body=' + t + '%0A' + u;
            var modal = document.getElementById('share-modal');
            modal.classList.remove('hidden'); modal.classList.add('flex');
            document.addEventListener('keydown', function escShare(e) {
                if (e.key === 'Escape') { closeShareModal(); document.removeEventListener('keydown', escShare); }
            });
        }

        function closeShareModal() {
            var modal = document.getElementById('share-modal');
            modal.classList.add('hidden'); modal.classList.remove('flex');
        }

        function copiarEnlace(btn) {
            navigator.clipboard.writeText(window.location.href).then(function() {
                var orig = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check"></i> ¡Enlace copiado!';
                setTimeout(function() { btn.innerHTML = orig; }, 2000);
            }).catch(function(e) {});
        }

        function openQR() {
            var modal = document.getElementById('qr-modal');
            modal.classList.remove('hidden'); modal.classList.add('flex');
            if (window.QRCode) {
                QRCode.toCanvas(document.getElementById('qr-canvas'), window.location.href, { width: 200, margin: 2 }, function(){});
            }
        }

        function closeQR() {
            var modal = document.getElementById('qr-modal');
            modal.classList.add('hidden'); modal.classList.remove('flex');
        }

        function downloadQR() {
            var c = document.getElementById('qr-canvas');
            if (!c) return;
            var a = document.createElement('a');
            a.href = c.toDataURL('image/png');
            a.download = 'qr.png';
            a.click();
        }

        function volverArriba() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        (function() {
            var btn = document.getElementById('btn-volver-arriba');
            if (!btn) return;
            function toggle() {
                if (window.scrollY > 400) {
                    btn.classList.remove('hidden'); btn.classList.add('flex');
                } else {
                    btn.classList.add('hidden'); btn.classList.remove('flex');
                }
            }
            window.addEventListener('scroll', toggle, { passive: true });
            toggle();
        })();
    </script>
<script src="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.umd.js"></script>
<script>
  if (window.Fancybox) {
    Fancybox.bind('[data-fancybox="gallery"]', {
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
