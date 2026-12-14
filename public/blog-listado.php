<?php
// public/blog-listado.php
// Listado del blog server-side para crawlers sociales/IA, con enlaces reales,
// extractos y JSON-LD. Los humanos siguen recibiendo el listado Astro (ver .htaccess).
ini_set('display_errors', 0);
error_reporting(E_ALL);

function blE($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function blAbs(string $base, string $url): string
{
    if ($url === '') {
        return '';
    }
    if (str_starts_with($url, 'http')) {
        return $url;
    }
    return rtrim($base, '/') . (str_starts_with($url, '/') ? $url : '/' . $url);
}

$baseURL = 'https://www.consexvip.cl';
$siteNombre = 'Consexvip';
$titulo = 'Artículos & Consejos | Consexvip';
$desc = 'Artículos, guías y consejos sobre escorts y acompañantes en Chile: historias, experiencias y recomendaciones de la comunidad Consexvip.';
$ogImage = '';
$articulos = [];

try {
    require_once __DIR__ . '/api/bootstrap.php';
    $pdo = getDBConnection();

    $cfg = [];
    try {
        foreach ($pdo->query("SELECT clave, valor FROM configuracion")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
            $cfg[$k] = $v;
        }
    } catch (Throwable $e) {
    }

    $baseURL = rtrim(str_replace(['kimi.zona8.cl', 'consxvip.xl'], 'www.consexvip.cl', (string)($cfg['seo_url'] ?? 'https://www.consexvip.cl/')), '/');
    if ($baseURL === '') {
        $baseURL = 'https://www.consexvip.cl';
    }
    $siteNombre = (string)($cfg['site_nombre'] ?? 'Consexvip');

    $tplTitulo = trim((string)($cfg['seo_blog_titulo'] ?? ''));
    if ($tplTitulo !== '') {
        $tplTitulo = str_replace(['{site_nombre}', '{site}'], $siteNombre, $tplTitulo);
        if (strpos($tplTitulo, '{') === false) {
            $titulo = $tplTitulo;
        }
    }
    $descCfg = trim((string)($cfg['seo_blog_description'] ?? ''));
    if ($descCfg !== '') {
        $desc = $descCfg;
    }

    if (!empty($cfg['og_imagen'])) {
        $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode(blAbs($baseURL, (string)$cfg['og_imagen'])) . '&v=2';
    }
    if ($ogImage === '') {
        $ogImage = $baseURL . '/uploads/og/current-og.jpg';
    }

    $articulos = $pdo->query("
        SELECT a.id, a.titulo, a.slug, a.imagen, a.extracto, a.autor, a.published_at,
               c.nombre AS categoria_nombre
        FROM articulos a
        LEFT JOIN blog_categorias c ON c.id = a.categoria_id
        WHERE a.estado = 'publicado' AND a.published_at <= NOW()
        ORDER BY a.destacado DESC, a.published_at DESC, a.id DESC
        LIMIT 50
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
}

$canonical = $baseURL . '/blog/';
$crumbs = [
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Inicio', 'item' => $baseURL . '/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => $canonical],
    ],
];
$itemList = [
    '@context' => 'https://schema.org',
    '@type' => 'ItemList',
    'name' => 'Artículos y consejos',
    'itemListElement' => array_map(static function (array $a, int $i) use ($baseURL): array {
        return [
            '@type' => 'ListItem',
            'position' => $i + 1,
            'name' => (string)$a['titulo'],
            'url' => $baseURL . '/blog/' . $a['slug'],
        ];
    }, $articulos, array_keys($articulos)),
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= blE($titulo) ?></title>
<meta name="description" content="<?= blE($desc) ?>">
<meta name="robots" content="index, follow">
<link rel="canonical" href="<?= blE($canonical) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= blE($siteNombre) ?>">
<meta property="og:title" content="<?= blE($titulo) ?>">
<meta property="og:description" content="<?= blE($desc) ?>">
<meta property="og:url" content="<?= blE($canonical) ?>">
<meta property="og:image" content="<?= blE($ogImage) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= blE($titulo) ?>">
<meta name="twitter:description" content="<?= blE($desc) ?>">
<meta name="twitter:image" content="<?= blE($ogImage) ?>">
<link rel="icon" type="image/svg+xml" href="/favicon.svg" sizes="any">
<script type="application/ld+json"><?= json_encode($crumbs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script type="application/ld+json"><?= json_encode($itemList, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<style>
:root{color-scheme:dark}
*{box-sizing:border-box}
body{margin:0;background:#0a0a0f;color:#e5e7eb;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;line-height:1.55}
a{color:#f87171;text-decoration:none}
a:hover{text-decoration:underline}
img{max-width:100%;display:block}
.wrap{max-width:1100px;margin:0 auto;padding:0 16px}
header{border-bottom:1px solid #1f2937;position:sticky;top:0;background:rgba(10,10,15,.95);backdrop-filter:blur(6px);z-index:10}
.nav{display:flex;gap:18px;align-items:center;min-height:60px;flex-wrap:wrap}
.logo{font-weight:800;font-size:20px;color:#ef4444}
.logo span{color:#fff}
nav a{color:#9ca3af;font-size:14px}
nav a:hover{color:#fff}
.intro{padding:40px 0 8px}
.intro h1{font-size:32px;margin:0 0 8px;color:#fff}
.intro p{color:#9ca3af;margin:0;max-width:720px}
.grid{display:grid;gap:16px;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));padding:26px 0 50px}
article{background:#111118;border:1px solid #232334;border-radius:12px;overflow:hidden;display:flex;flex-direction:column}
article img{width:100%;height:170px;object-fit:cover}
article .pad{padding:14px 16px;display:flex;flex-direction:column;gap:8px;flex:1}
article h2{font-size:17px;margin:0;color:#fff;line-height:1.35}
article p{margin:0;color:#9ca3af;font-size:14px;flex:1}
article small{color:#6b7280;font-size:12px}
.more{font-size:14px;font-weight:600}
.empty{color:#9ca3af;padding:40px 0 60px}
footer{padding:26px 0 40px;color:#6b7280;font-size:13px;border-top:1px solid #171720}
footer a{color:#9ca3af;margin-right:14px}
</style>
</head>
<body>
<header>
  <div class="wrap nav">
    <a class="logo" href="/">CS<span>Escorts</span></a>
    <nav>
      <a href="/">Inicio</a>
      <a href="/ciudades/">Ciudades</a>
      <a href="/agencias/">Agencias</a>
      <a href="/blog/">Blog</a>
      <a href="/directorio/">Directorio</a>
      <a href="/micuenta/registro">Publicar</a>
    </nav>
  </div>
</header>
<main class="wrap">
  <div class="intro">
    <h1>Artículos &amp; Consejos</h1>
    <p>Lecturas, consejos y experiencias de nuestra comunidad.</p>
  </div>
  <?php if ($articulos): ?>
  <div class="grid">
    <?php foreach ($articulos as $a): ?>
    <article>
      <?php if (!empty($a['imagen'])): ?>
      <img src="<?= blE($a['imagen']) ?>" alt="<?= blE($a['titulo']) ?>" loading="lazy" width="560" height="170">
      <?php endif; ?>
      <div class="pad">
        <small><?= blE($a['categoria_nombre'] ?: 'Blog') ?><?= !empty($a['published_at']) ? ' · ' . date('d/m/Y', strtotime((string)$a['published_at'])) : '' ?></small>
        <h2><a href="<?= blE($baseURL . '/blog/' . $a['slug']) ?>" style="color:inherit"><?= blE($a['titulo']) ?></a></h2>
        <?php if (!empty($a['extracto'])): ?>
        <p><?= blE(mb_substr(strip_tags((string)$a['extracto']), 0, 180)) ?><?= mb_strlen(strip_tags((string)$a['extracto'])) > 180 ? '…' : '' ?></p>
        <?php endif; ?>
        <a class="more" href="<?= blE($baseURL . '/blog/' . $a['slug']) ?>">Leer artículo →</a>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <p class="empty">Todavía no hay artículos publicados.</p>
  <?php endif; ?>
</main>
<footer>
  <div class="wrap">
    <a href="/">Inicio</a>
    <a href="/ciudades/">Ciudades</a>
    <a href="/agencias/">Agencias</a>
    <a href="/blog/">Blog</a>
    <a href="/sitemap.xml">Sitemap</a>
    <p>Sitio exclusivo para mayores de 18 años. <?= blE($siteNombre) ?> © <?= date('Y') ?></p>
  </div>
</footer>
</body>
</html>
