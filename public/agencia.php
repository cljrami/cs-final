<?php
// public/agencia.php - Perfil público de agencia (PHP en vivo, igual que escort.php)
// Sirve a bots sociales y a humanos: lee la BD y la configuración SEO en cada request (sin build).
// URL canónica: /agencias/{slug}.
// Plantillas SEO editables en Admin > SEO > SEO Agencia (configuracion: seo_agencia_*).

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
    SELECT * FROM agencias
    WHERE slug = ? AND activa = 1 AND eliminada = 0 AND cuenta_aprobada = 1
    LIMIT 1
");
$stmt->execute([$slug]);
$agencia = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$agencia) {
    http_response_code(404);
    exit('Agencia no encontrada');
}

$avisosStmt = $pdo->prepare("
    SELECT id, nombre_artistico, edad, foto_principal, ciudad
    FROM avisos_agencia
    WHERE agencia_id = ? AND estado = 'activo'
    ORDER BY creado_en DESC
");
$avisosStmt->execute([(int)$agencia['id']]);
$avisos = $avisosStmt->fetchAll(PDO::FETCH_ASSOC);

$canonical = $baseURL . '/agencias/' . $slug;
$nombre = (string)$agencia['nombre'];
$ciudad = (string)($agencia['ciudad'] ?? '');
$descRaw = trim(preg_replace('/\s+/', ' ', strip_tags((string)($agencia['descripcion'] ?? ''))) ?? '');

$varsSEO = [
    'nombre' => $nombre,
    'ciudad' => $ciudad,
    'descripcion' => mb_substr($descRaw, 0, 160),
    'site_nombre' => $siteNombreSEO,
    'site' => $siteNombreSEO,
];
$titulo = seoTplAgencia($cfg['seo_agencia_titulo'] ?? '', $varsSEO);
$descripcion = seoTplAgencia($cfg['seo_agencia_description'] ?? '', $varsSEO);
$ogTitulo = seoTplAgencia($cfg['seo_agencia_og_titulo'] ?? '', $varsSEO);
$ogDesc = seoTplAgencia($cfg['seo_agencia_og_description'] ?? '', $varsSEO);
if ($titulo === '') $titulo = $nombre . ($ciudad !== '' ? " - Agencia de escorts en {$ciudad}" : ' - Agencia de escorts') . ' | ' . $siteNombreSEO;
if ($descripcion === '') $descripcion = $descRaw !== '' ? mb_substr($descRaw, 0, 160) : "{$nombre}, agencia de escorts en {$ciudad} en {$siteNombreSEO}.";
if ($ogTitulo === '') $ogTitulo = $nombre . ' - Agencia de Escorts | ' . $siteNombreSEO;
if ($ogDesc === '') $ogDesc = $descRaw !== '' ? mb_substr($descRaw, 0, 160) : ("Agencia verificada {$nombre} en {$ciudad}");
$descripcion = mb_substr($descripcion, 0, 160);
$ogDesc = mb_substr($ogDesc, 0, 160);

// Foto para OG y hero: logo de la agencia o primera foto de un aviso, vía proxy og-image
$fotoRel = (string)($agencia['logo_url'] ?? '');
if ($fotoRel === '' && $avisos) {
    $fotoRel = (string)($avisos[0]['foto_principal'] ?? '');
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

// Teléfonos normalizados (igual que el perfil React)
$normPhone = static function ($raw): string {
    if (!$raw) return '';
    $digits = preg_replace('/\D/', '', (string)$raw) ?? '';
    if ($digits === '') return '';
    if (str_starts_with($digits, '56')) return $digits;
    if (str_starts_with($digits, '9')) return '56' . $digits;
    return $digits;
};
$waDigits = $normPhone($agencia['whatsapp'] ?? '');
$telDigits = $normPhone($agencia['telefono'] ?? '');
$waHref = $waDigits !== '' ? 'https://api.whatsapp.com/send?phone=' . $waDigits . '&text=' . urlencode("Hola {$nombre}!, vi tu agencia en {$siteNombreSEO} y me gustaría contactarte.") : '';
$telHref = $telDigits !== '' ? 'tel:+' . $telDigits : '';

// Redes sociales (JSON en la agencia)
$redes = [];
if (!empty($agencia['redes_sociales'])) {
    $decoded = json_decode((string)$agencia['redes_sociales'], true);
    if (is_array($decoded)) $redes = $decoded;
}
$redHref = static function ($val, $domain) {
    $val = trim((string)($val ?? ''));
    if ($val === '') return '';
    if (preg_match('#^https?://#i', $val)) return $val;
    return 'https://' . $domain . '/' . ltrim($val, '@');
};
$instagramHref = $redHref($redes['instagram'] ?? '', 'instagram.com');
$facebookHref = $redHref($redes['facebook'] ?? '', 'facebook.com');
$tiktokHref = $redHref($redes['tiktok'] ?? '', 'tiktok.com/@');
$xHref = $redHref($redes['x'] ?? ($redes['twitter'] ?? ''), 'x.com');

$cuentaAprobada = (int)($agencia['cuenta_aprobada'] ?? 0) === 1;
$detalles = array_values(array_filter([
    ['k' => 'CIUDAD', 'v' => $ciudad],
    ['k' => 'SITIO WEB', 'v' => (string)($agencia['sitio_web'] ?? '')],
    ['k' => 'TELÉFONO', 'v' => (string)($agencia['telefono'] ?? '')],
    ['k' => 'WHATSAPP', 'v' => (string)($agencia['whatsapp'] ?? '')],
    ['k' => 'ESTADO', 'v' => $cuentaAprobada ? 'Cuenta aprobada' : 'En revisión'],
    ['k' => 'AVISOS ACTIVOS', 'v' => (string)count($avisos)],
], static fn($it) => trim((string)$it['v']) !== ''));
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
<meta property="og:type" content="organization">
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
    '@type' => 'Organization',
    'name' => $nombre,
    'description' => $descripcion,
    'url' => $canonical,
    'image' => $ogImage,
    'logo' => $ogImage,
    'address' => ['@type' => 'PostalAddress', 'addressLocality' => $ciudad, 'addressCountry' => 'CL'],
    'telephone' => $agencia['telefono'] ?? null,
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
    <?php if ($ciudad !== ''): ?> / <span><?= e($ciudad) ?></span><?php endif; ?>
    /
    <span class="text-gray-300"><?= e($nombre) ?></span>
  </nav>

  <div class="flex flex-col md:flex-row gap-8">
    <div class="relative mx-auto md:mx-0 flex-shrink-0">
      <div class="w-48 h-48 rounded-full overflow-hidden bg-gray-800 flex items-center justify-center">
        <?php if ($fotoRel !== ''): ?>
        <img src="<?= e($ogImage !== '' ? $ogImage : $fotoRel) ?>" class="w-full h-full object-cover" alt="<?= e($nombre) ?>">
        <?php else: ?>
        <i class="fas fa-building text-gray-500 text-5xl"></i>
        <?php endif; ?>
      </div>
      <?php if ($cuentaAprobada): ?>
      <div class="absolute bottom-0 left-1/2 -translate-x-1/2 translate-y-1/2 flex gap-2 z-10">
        <span class="w-9 h-9 bg-blue-500 rounded-full border-2 border-[#0a0a0f] flex items-center justify-center text-white shadow-lg">
          <i class="fas fa-check text-xs"></i>
        </span>
      </div>
      <?php endif; ?>
    </div>

    <div class="flex-1">
      <h1 class="text-2xl font-bold"><?= e($nombre) ?></h1>
      <?php if ($cuentaAprobada): ?>
      <p class="text-green-400 text-sm mt-1">Agencia verificada</p>
      <?php else: ?>
      <p class="text-yellow-400 text-sm mt-1">Agencia en revisión</p>
      <?php endif; ?>
      <?php if ($ciudad !== ''): ?>
      <p class="text-gray-400 text-sm mt-1"><?= e($ciudad) ?></p>
      <?php endif; ?>
      <?php if (!empty($agencia['telefono'])): ?>
      <p class="text-green-400 mt-2"><?= e($agencia['telefono']) ?></p>
      <?php endif; ?>
      <?php if (!empty($agencia['sitio_web'])): ?>
      <a href="<?= e($agencia['sitio_web']) ?>" target="_blank" rel="noopener" class="text-red-400 hover:text-red-300 text-sm font-semibold flex items-center gap-1 mt-2">
        <i class="fas fa-globe"></i> Sitio web
      </a>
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
          <button type="button" onclick="compartirAgencia()" class="w-10 h-10 rounded-lg bg-red-600 flex items-center justify-center cursor-pointer" aria-label="Compartir perfil">
            <i class="fas fa-share-alt"></i>
          </button>
          <span class="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Compartir perfil</span>
        </div>
        <div class="relative group">
          <button type="button" onclick="document.getElementById('qr-agencia').classList.toggle('hidden')" class="w-10 h-10 rounded-lg bg-purple-600 flex items-center justify-center cursor-pointer" aria-label="Mostrar código QR">
            <i class="fas fa-qrcode"></i>
          </button>
          <span class="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Mostrar código QR</span>
        </div>
        <?php if ($avisos): ?>
        <div class="relative group">
          <a href="#avisos" class="px-4 py-2 rounded-lg text-sm bg-gray-700 flex items-center gap-1">
            <i class="fas fa-images"></i> Ver avisos
          </a>
          <span class="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Ver todos los avisos</span>
        </div>
        <?php endif; ?>
      </div>

      <div id="qr-agencia" class="hidden mt-4">
        <p class="text-white font-semibold mb-2">Código QR del perfil</p>
        <img src="https://api.qrserver.com/v1/create-qr-code/?size=260x260&amp;data=<?= urlencode($canonical) ?>" alt="Código QR de <?= e($nombre) ?>" class="rounded-lg bg-white p-2">
      </div>

      <?php if ($instagramHref || $facebookHref || $tiktokHref || $xHref): ?>
      <div class="flex gap-2 mt-4">
        <?php if ($instagramHref): ?>
        <a href="<?= e($instagramHref) ?>" target="_blank" rel="noopener" class="w-9 h-9 rounded-lg bg-gray-800 hover:bg-gray-700 flex items-center justify-center" aria-label="Instagram">
          <i class="fab fa-instagram"></i>
        </a>
        <?php endif; ?>
        <?php if ($facebookHref): ?>
        <a href="<?= e($facebookHref) ?>" target="_blank" rel="noopener" class="w-9 h-9 rounded-lg bg-gray-800 hover:bg-gray-700 flex items-center justify-center" aria-label="Facebook">
          <i class="fab fa-facebook"></i>
        </a>
        <?php endif; ?>
        <?php if ($tiktokHref): ?>
        <a href="<?= e($tiktokHref) ?>" target="_blank" rel="noopener" class="w-9 h-9 rounded-lg bg-gray-800 hover:bg-gray-700 flex items-center justify-center" aria-label="TikTok">
          <i class="fab fa-tiktok"></i>
        </a>
        <?php endif; ?>
        <?php if ($xHref): ?>
        <a href="<?= e($xHref) ?>" target="_blank" rel="noopener" class="w-9 h-9 rounded-lg bg-gray-800 hover:bg-gray-700 flex items-center justify-center" aria-label="X / Twitter">
          <i class="fab fa-x-twitter"></i>
        </a>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($descRaw !== ''): ?>
  <div class="mt-8 text-gray-200"><?= nl2br(e($descRaw)) ?></div>
  <?php endif; ?>

  <h2 class="mt-8 mb-4 font-bold flex items-center gap-2"><i class="fas fa-clipboard-list text-red-500"></i> Detalles</h2>
  <div class="grid grid-cols-2 md:grid-cols-3 gap-4 text-sm">
    <?php foreach ($detalles as $it): ?>
    <div class="bg-gray-900/40 rounded p-3">
      <div class="text-gray-400 text-xs"><?= e($it['k']) ?></div>
      <div class="text-white"><?= e($it['v']) ?></div>
    </div>
    <?php endforeach; ?>
  </div>

  <h2 id="avisos" class="mt-8 mb-2 font-bold flex items-center gap-2"><i class="fas fa-images text-red-500"></i> Avisos de <?= e($nombre) ?></h2>
  <div class="flex flex-wrap items-center gap-3 mb-4 text-sm">
    <?php if ((int)($agencia['activa'] ?? 0) === 1): ?>
    <span class="inline-flex items-center gap-1.5 text-green-400">
      <i class="fas fa-check-circle"></i> Activa
    </span>
    <?php endif; ?>
    <?php if ($cuentaAprobada): ?>
    <span class="inline-flex items-center text-amber-400">Cuenta aprobada</span>
    <?php endif; ?>
    <?php if ($ciudad !== ''): ?>
    <span class="inline-flex items-center gap-1.5 text-gray-400">
      <i class="fas fa-map-marker-alt"></i> <?= e($ciudad) ?>
    </span>
    <?php endif; ?>
    <span class="inline-flex items-center gap-1.5 text-gray-400">
      <i class="fas fa-user"></i> <?= count($avisos) ?> <?= count($avisos) === 1 ? 'aviso' : 'avisos' ?>
    </span>
  </div>

  <?php if (!$avisos): ?>
  <div class="bg-gray-900/40 rounded-xl p-6 text-gray-400">Esta agencia aún no tiene avisos publicados.</div>
  <?php else: ?>
  <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
    <?php foreach ($avisos as $a): ?>
    <a href="<?= e($baseURL . '/agencias/' . $slug . '/escort-' . (int)$a['id']) ?>" class="aspect-[3/4] overflow-hidden rounded-lg bg-gray-800 relative group block">
      <?php if (!empty($a['foto_principal'])): ?>
      <img src="<?= e($a['foto_principal']) ?>" class="w-full h-full object-cover hover:scale-105 transition" alt="<?= e($a['nombre_artistico'] ?? 'Aviso') ?>">
      <?php else: ?>
      <div class="w-full h-full flex items-center justify-center"><i class="fas fa-user text-gray-500 text-4xl"></i></div>
      <?php endif; ?>
      <div class="absolute inset-0 bg-black/40 flex items-end p-3 group-hover:bg-black/60 transition-colors">
        <div class="min-w-0 w-full">
          <span class="text-white text-sm font-semibold truncate block"><?= e($a['nombre_artistico'] ?? 'Aviso') ?></span>
          <?php if (!empty($a['edad']) || !empty($a['ciudad'])): ?>
          <span class="text-gray-300 text-xs truncate block"><?= e(trim((!empty($a['edad']) ? (int)$a['edad'] . ' años' : '') . (!empty($a['edad']) && !empty($a['ciudad']) ? ' · ' : '') . (string)($a['ciudad'] ?? ''))) ?></span>
          <?php endif; ?>
        </div>
      </div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<script>
function compartirAgencia() {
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
