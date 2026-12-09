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

$stmt = $pdo->prepare("
    SELECT a.id, a.nombre_negocio AS nombre, a.slug, a.categoria, a.descripcion,
           a.direccion, a.telefono, a.whatsapp, a.web, a.logo_url,
           c.nombre AS ciudad_nombre
    FROM directorio_anuncios a
    LEFT JOIN ciudades c ON c.id = a.ciudad_id
    WHERE a.slug = ? AND a.estado = 'aprobado'
      AND (a.fecha_expiracion IS NULL OR a.fecha_expiracion >= CURDATE())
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
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
</script>
<?php endif; ?>
</head>
<body>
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
</body>
</html>
