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
];


$stmt = $pdo->prepare("
    SELECT av.*, ag.nombre AS agencia_nombre, ag.slug AS agencia_slug,
           ag.logo_url AS agencia_logo, ag.descripcion AS agencia_descripcion,
           ag.telefono AS agencia_telefono, ag.whatsapp AS agencia_whatsapp,
           ag.ciudad AS agencia_ciudad
    FROM avisos_agencia av
    JOIN agencias ag ON av.agencia_id = ag.id
    WHERE av.id = ?
      AND ag.activa = 1 AND ag.eliminada = 0 AND ag.cuenta_aprobada = 1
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
if ($ogDesc === '') $ogDesc = $descCortaSEO !== '' ? $descCortaSEO : ("Perfil verificado de {$nombre} en {$ciudad} vía {$aviso['agencia_nombre']}");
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
<link rel="canonical" href="<?= e($canonical) ?>">
<meta property="og:title" content="<?= e($ogTitulo) ?>">
<meta property="og:description" content="<?= e($ogDesc) ?>">
<?php if ($ogImage !== ''): ?>
<meta property="og:image" content="<?= e($ogImage) ?>">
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
<link rel="stylesheet" href="/_astro/escort-profile.css?v=<?= $escortCssV ?>">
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
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
</script>
<?php endif; ?>
</head>
<body class="min-h-screen">
    <!-- NAVBAR -->
    <nav class="fixed top-0 left-0 right-0 z-50 bg-page/95 backdrop-blur-sm border-b border-white/5">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <a href="/" class="flex items-center gap-1 shrink-0">
                    <span class="text-red-500 font-bold text-xl"><?= e($nav['logo1']) ?></span>
                    <span class="text-ink font-semibold text-xl"><?= e($nav['logo2']) ?></span>
                </a>
                <div class="hidden md:flex items-center gap-2">
                    <a href="/" class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium bg-red-500/10 text-red-400 border border-red-500/20">
                        <i class="fas fa-home"></i> <?= e($nav['inicio']) ?>
                    </a>
                    <a href="/ciudades/" class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5 transition-all">
                        <i class="fas fa-map-marker-alt"></i> <?= e($nav['ciudades']) ?>
                    </a>
                    <a href="/agencias/" class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5 transition-all">
                        <i class="fas fa-building"></i> Agencias
                    </a>
                    <a href="/publicidad" class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5 transition-all">Publicidad</a>
                </div>
                <div class="hidden md:flex items-center gap-3">
                    <a href="/ingresar" class="px-4 py-2 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5 transition-all"><?= e($nav['ingresar']) ?></a>
                    <a href="/unirse" class="px-4 py-2 rounded-lg text-sm font-medium bg-red-600 hover:bg-red-500 text-white transition-colors"><?= e($nav['publicar']) ?></a>
                </div>
                <button id="menu-toggle-mobile" aria-label="Abrir menú" class="md:hidden p-2 rounded-lg text-muted hover:text-ink hover:bg-white/5">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
        </div>
        <div id="mobile-menu" class="md:hidden hidden bg-page border-t border-white/5 px-4 py-4 space-y-2">
            <a href="/" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium bg-red-500/10 text-red-400">
                <i class="fas fa-home w-5"></i> <?= e($nav['inicio']) ?>
            </a>
            <a href="/ciudades/" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5">
                <i class="fas fa-map-marker-alt w-5"></i> <?= e($nav['ciudades']) ?>
            </a>
            <a href="/agencias/" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5">
                <i class="fas fa-building w-5"></i> Agencias
            </a>
            <a href="/publicidad" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5">
                <i class="fas fa-bullhorn w-5"></i> Publicidad
            </a>
            <a href="/ingresar" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5">
                <i class="fas fa-sign-in-alt w-5"></i> <?= e($nav['ingresar']) ?>
            </a>
            <a href="/unirse" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium text-muted hover:text-ink hover:bg-white/5">
                <i class="fas fa-user-plus w-5"></i> <?= e($nav['publicar']) ?>
            </a>
        </div>
    </nav>
    <script>
    document.getElementById('menu-toggle-mobile')?.addEventListener('click', function () {
        document.getElementById('mobile-menu')?.classList.toggle('hidden');
    });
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
      <div class="absolute bottom-0 left-1/2 -translate-x-1/2 translate-y-1/2 flex gap-2 z-10">
        <span class="w-9 h-9 bg-blue-500 rounded-full border-2 border-[#0a0a0f] flex items-center justify-center text-white shadow-lg">
          <i class="fas fa-check text-xs"></i>
        </span>
      </div>
    </div>

    <div class="flex-1">
      <h1 class="text-2xl font-bold"><?= e($nombre) ?><?php if ($edad): ?> <span class="text-gray-400">, <?= $edad ?> Años</span><?php endif; ?></h1>
      <p class="text-green-400 text-sm mt-1">Agencia verificada</p>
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
          <button type="button" onclick="compartirAviso()" class="w-10 h-10 rounded-lg bg-red-600 flex items-center justify-center cursor-pointer" aria-label="Compartir perfil">
            <i class="fas fa-share-alt"></i>
          </button>
          <span class="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Compartir perfil</span>
        </div>
        <div class="relative group">
          <button type="button" onclick="document.getElementById('qr-aviso').classList.toggle('hidden')" class="w-10 h-10 rounded-lg bg-purple-600 flex items-center justify-center cursor-pointer" aria-label="Mostrar código QR">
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

      <div id="qr-aviso" class="hidden mt-4">
        <p class="text-white font-semibold mb-2">Código QR del perfil</p>
        <img src="https://api.qrserver.com/v1/create-qr-code/?size=260x260&amp;data=<?= urlencode($canonical) ?>" alt="Código QR de <?= e($nombre) ?>" class="rounded-lg bg-white p-2">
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
    <span class="inline-flex items-center gap-1.5 text-blue-400"><i class="fas fa-check-circle"></i> Agencia verificada</span>
    <?php if (!empty($aviso['creado_en'])): $meses = ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic']; $tsG = strtotime((string)$aviso['creado_en']); if ($tsG): ?>
    <span class="inline-flex items-center gap-1.5 text-gray-400"><i class="fas fa-calendar"></i> <?= $meses[(int)date('n', $tsG) - 1] ?> <?= date('Y', $tsG) ?></span>
    <?php endif; endif; ?>
    <?php if ($ciudad !== ''): ?>
    <span class="inline-flex items-center gap-1.5 text-gray-400"><i class="fas fa-map-marker-alt"></i> <?= e($ciudad) ?></span>
    <?php endif; ?>
  </div>
  <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
    <?php foreach ($galeria as $f): ?>
    <a data-fancybox="galeria-aviso-<?= $id ?>" href="<?= e($f['url']) ?>" class="aspect-[3/4] overflow-hidden rounded-lg bg-gray-800 relative group block">
      <img src="<?= e($f['url']) ?>" class="w-full h-full object-cover hover:scale-105 transition" alt="<?= e($nombre) ?>">
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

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

<script>
function compartirAviso() {
  var url = <?= json_encode($canonical) ?>;
  var titulo = <?= json_encode($titulo) ?>;
  if (navigator.share) {
    navigator.share({ title: titulo, url: url }).catch(function(){});
  } else if (navigator.clipboard) {
    navigator.clipboard.writeText(url).then(function(){ alert('Enlace copiado: ' + url); }).catch(function(){ prompt('Copiar enlace:', url); });
  } else {
    prompt('Copiar enlace:', url);
  }
}
</script>
<script src="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.umd.js"></script>
<script>
  if (window.Fancybox) {
    Fancybox.bind('[data-fancybox^="galeria-aviso-"]', {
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
