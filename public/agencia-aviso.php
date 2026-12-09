<?php
// public/agencia-aviso.php - Perfil de aviso de agencia para bots sociales (SEO/WhatsApp)
// Espejo de escort.php: lee la BD y la configuración SEO en vivo (sin build).
// URL canónica: /agencias/{slug}/escort-{id}. Los humanos reciben la versión Astro/React.
// Plantillas SEO editables en Admin > SEO > Plantillas (configuracion: seo_aviso_*).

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

// Foto para OG: portada del aviso o foto_principal, vía proxy og-image (igual que escort.php)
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

$servicios = $aviso['servicios'] ? json_decode($aviso['servicios'], true) : null;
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
<meta property="og:type" content="profile">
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
<body>
<main>
<h1><?= e(trim($nombre . ($edad ? " {$edad} años" : ''))) ?></h1>
<p>Escort en <?= e($ciudad) ?> — Agencia <a href="<?= e($baseURL . '/agencias/' . $slug) ?>"><?= e($aviso['agencia_nombre']) ?></a></p>
<?php if ($fotoRel !== ''): ?>
<p><img src="<?= e($ogImage !== '' ? $ogImage : $fotoRel) ?>" alt="<?= e($nombre) ?>"></p>
<?php endif; ?>
<?php if ($descCortaSEO !== ''): ?>
<p><?= e($descCortaSEO) ?></p>
<?php endif; ?>
<?php if (is_array($servicios) && $servicios): ?>
<ul>
<?php foreach ($servicios as $s): ?>
<li><?= e(is_array($s) ? ($s['nombre'] ?? json_encode($s)) : (string)$s) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<p><a href="<?= e($canonical) ?>">Ver perfil completo en <?= e($siteNombreSEO) ?></a></p>
</main>
</body>
</html>
