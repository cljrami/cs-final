<?php
// public/agencia.php - Perfil público de agencia para bots sociales (SEO/WhatsApp)
// Espejo de escort.php: lee la BD en vivo y devuelve HTML con OG completo.
// URL canónica: /agencias/{slug}. Los humanos reciben la versión Astro/React.

ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/api/bootstrap.php';

if (!function_exists('e')) {
    function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

$baseURL = 'https://www.consexvip.cl';
$siteName = 'ConsexVIP';

$slug = isset($_GET['slug']) ? trim((string)$_GET['slug']) : '';
if ($slug === '') {
    http_response_code(400);
    exit('Bad Request');
}

$pdo = getDBConnection();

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
$titulo = $nombre . ($ciudad !== '' ? " - Agencia de escorts en {$ciudad}" : ' - Agencia de escorts') . ' | ' . $siteName;
$descripcion = $descRaw !== '' ? mb_substr($descRaw, 0, 160) : "{$nombre}, agencia de escorts en {$ciudad} en {$siteName}.";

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
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title><?= e($titulo) ?></title>
<meta name="description" content="<?= e($descripcion) ?>">
<link rel="canonical" href="<?= e($canonical) ?>">
<meta property="og:title" content="<?= e($titulo) ?>">
<meta property="og:description" content="<?= e($descripcion) ?>">
<?php if ($ogImage !== ''): ?>
<meta property="og:image" content="<?= e($ogImage) ?>">
<?php endif; ?>
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:type" content="organization">
<meta property="og:site_name" content="<?= e($siteName) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($titulo) ?>">
<meta name="twitter:description" content="<?= e($descripcion) ?>">
<?php if ($ogImage !== ''): ?>
<meta name="twitter:image" content="<?= e($ogImage) ?>">
<?php endif; ?>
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
<p><a href="<?= e($canonical) ?>">Ver agencia completa en <?= e($siteName) ?></a></p>
</main>
</body>
</html>
