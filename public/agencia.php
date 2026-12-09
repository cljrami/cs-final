<?php
// public/agencia.php - Perfil público de agencia para bots sociales (SEO/WhatsApp)
// Espejo de escort.php: lee la BD y la configuración SEO en vivo (sin build).
// URL canónica: /agencias/{slug}. Los humanos reciben la versión Astro/React.
// Plantillas SEO editables en Admin > SEO > Plantillas (configuracion: seo_agencia_*).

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
    SELECT id, nombre_artistico, foto_principal, ciudad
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

// Foto para OG: logo de la agencia o primera foto de un aviso, vía proxy og-image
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
<meta property="og:type" content="organization">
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
<body>
<main>
<h1><?= e($nombre) ?></h1>
<?php if ($ciudad !== ''): ?>
<p>Agencia de escorts en <?= e($ciudad) ?></p>
<?php endif; ?>
<?php if ($descRaw !== ''): ?>
<p><?= e($descRaw) ?></p>
<?php endif; ?>
<?php if ($avisos): ?>
<ul>
<?php foreach ($avisos as $a): ?>
<li><a href="<?= e($baseURL . '/agencias/' . $slug . '/escort-' . (int)$a['id']) ?>"><?= e($a['nombre_artistico']) ?></a> — <?= e($a['ciudad'] ?? '') ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<p><a href="<?= e($canonical) ?>">Ver agencia completa en <?= e($siteNombreSEO) ?></a></p>
</main>
</body>
</html>
