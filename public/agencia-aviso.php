<?php
// public/agencia-aviso.php - Perfil de aviso de agencia para bots sociales (SEO/WhatsApp)
// Espejo de escort.php: lee la BD en vivo y devuelve HTML con OG completo.
// URL canónica: /agencias/{slug}/escort-{id}. Los humanos reciben la versión Astro/React.

ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/api/bootstrap.php';

if (!function_exists('e')) {
    function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

$baseURL = 'https://www.consexvip.cl';
$siteName = 'ConsexVIP';

$slugReq = isset($_GET['slug']) ? trim((string)$_GET['slug']) : '';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    http_response_code(400);
    exit('Bad Request');
}

$pdo = getDBConnection();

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
$descCorta = trim(preg_replace('/\s+/', ' ', strip_tags((string)($aviso['descripcion_corta'] ?? ''))) ?? '');
if ($descCorta === '') {
    $descCorta = trim(preg_replace('/\s+/', ' ', strip_tags((string)($aviso['descripcion_larga'] ?? ''))) ?? '');
}
$titulo = trim($nombre . ($edad ? " {$edad} años" : '') . ($ciudad !== '' ? " - Escort en {$ciudad}" : ''));
$titulo = ($titulo !== '' ? $titulo : 'Escort') . ' | ' . $aviso['agencia_nombre'] . ' - ' . $siteName;
$descripcion = $descCorta !== '' ? mb_substr($descCorta, 0, 160) : "{$nombre}, escort en {$ciudad} vía {$aviso['agencia_nombre']} en {$siteName}.";

// Foto para OG: portada del aviso o foto_principal, vía proxy og-image (igual que escort.php)
$fotoRel = '';
try {
    $fStmt = $pdo->prepare("SELECT url FROM avisos_agencia_fotos WHERE aviso_id = ? ORDER BY es_portada DESC, orden ASC, id ASC LIMIT 1");
    $fStmt->execute([$id]);
    $fStmt->bindColumn(1, $fotoRel);
    $fStmt->fetch(PDO::FETCH_BOUND);
} catch (Throwable $e) {}
if ($fotoRel === '' || $fotoRel === null) {
    $fotoRel = (string)($aviso['foto_principal'] ?? '');
}
$ogImage = '';
if ($fotoRel !== '') {
    $abs = (strpos($fotoRel, 'http') === 0) ? $fotoRel : $baseURL . (str_starts_with($fotoRel, '/') ? $fotoRel : '/' . $fotoRel);
    $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode($abs) . '&v=2';
}

$servicios = $aviso['servicios'] ? json_decode($aviso['servicios'], true) : null;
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
<meta property="og:type" content="profile">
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
    '@type' => 'Person',
    'name' => $nombre,
    'description' => $descripcion,
    'url' => $canonical,
    'image' => $ogImage,
    'address' => ['@type' => 'PostalAddress', 'addressLocality' => $ciudad, 'addressCountry' => 'CL'],
    'memberOf' => ['@type' => 'Organization', 'name' => $aviso['agencia_nombre'], 'url' => $baseURL . '/agencias/' . $slug],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
</script>
</head>
<body>
<main>
<h1><?= e(trim($nombre . ($edad ? " {$edad} años" : ''))) ?></h1>
<p>Escort en <?= e($ciudad) ?> — Agencia <a href="<?= e($baseURL . '/agencias/' . $slug) ?>"><?= e($aviso['agencia_nombre']) ?></a></p>
<?php if ($fotoRel !== ''): ?>
<p><img src="<?= e($ogImage !== '' ? $ogImage : $fotoRel) ?>" alt="<?= e($nombre) ?>"></p>
<?php endif; ?>
<?php if ($descCorta !== ''): ?>
<p><?= e($descCorta) ?></p>
<?php endif; ?>
<?php if (is_array($servicios) && $servicios): ?>
<ul>
<?php foreach ($servicios as $s): ?>
<li><?= e(is_array($s) ? ($s['nombre'] ?? json_encode($s)) : (string)$s) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<p><a href="<?= e($canonical) ?>">Ver perfil completo en <?= e($siteName) ?></a></p>
</main>
</body>
</html>
