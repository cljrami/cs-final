<?php
// public/home-bot.php
// Home server-side para crawlers sociales/IA (misma filosofía que escort.php y
// agencia-aviso.php): contenido real, enlaces internos y JSON-LD sin depender de JS.
// Los humanos siguen recibiendo la home Astro (ver .htaccess).
ini_set('display_errors', 0);
error_reporting(E_ALL);

function hbE($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function hbAbs(string $base, string $url): string
{
    if ($url === '') {
        return '';
    }
    if (str_starts_with($url, 'http')) {
        return $url;
    }
    return rtrim($base, '/') . (str_starts_with($url, '/') ? $url : '/' . $url);
}

function hbSeoTpl(string $tpl, array $vars): string
{
    $out = preg_replace_callback('/\{(\w+)\}/', static function (array $m) use ($vars): string {
        return isset($vars[$m[1]]) && $vars[$m[1]] !== '' ? (string)$vars[$m[1]] : $m[0];
    }, $tpl);
    $out = $out ?? '';
    return strpos($out, '{') === false ? $out : '';
}

$baseURL = 'https://www.consexvip.cl';
$siteNombre = 'Consexvip';
$titulo = 'Escorts y Damas de Compañía en Chile';
$desc = 'Directorio premium de escorts en Chile. Perfiles verificados, fotos, tarifas y contacto directo en todas las ciudades.';
$heroBadge = 'Perfiles reales';
$heroTitulo = 'Encuentra tu mejor experiencia ahora';
$heroSub = 'Escorts, Night Clubs, Moteles, Eventos, Privados, Sex Shop y mucho más';
$ogImage = '';
$cfg = [];
$escorts = [];
$ciudades = [];
$agencias = [];
$articulos = [];

try {
    require_once __DIR__ . '/api/bootstrap.php';
    $pdo = getDBConnection();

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

    $tituloCfg = (string)($cfg['seo_inicio_titulo'] ?? '');
    $titulo = $tituloCfg !== '' ? hbSeoTpl($tituloCfg, ['site_nombre' => $siteNombre, 'site' => $siteNombre]) : 'Escorts y Damas de Compañía en Chile';
    if ($titulo === '') {
        $titulo = 'Escorts y Damas de Compañía en Chile';
    }
    $descCfg = trim((string)($cfg['seo_inicio_description'] ?? ''));
    if ($descCfg !== '') {
        $desc = $descCfg;
    }
    $heroBadge = (string)($cfg['hero_badge'] ?? $heroBadge);
    $heroTitulo = (string)($cfg['hero_titulo'] ?? $heroTitulo);
    $heroSub = (string)($cfg['hero_subtitulo'] ?? $heroSub);

    if (!empty($cfg['og_imagen'])) {
        $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode(hbAbs($baseURL, (string)$cfg['og_imagen'])) . '&v=2';
    }
    if ($ogImage === '') {
        $ogImage = $baseURL . '/uploads/og/current-og.jpg';
    }

    try {
        $escorts = $pdo->query("
            SELECT e.id, e.nombre, e.edad, e.ciudad, e.vip, e.verificado,
                   (SELECT f.url FROM escort_fotos f
                     WHERE f.escort_id = e.id
                       AND (f.visibilidad = 'publica' OR f.visibilidad IS NULL)
                       AND f.tipo <> 'video'
                     ORDER BY f.es_portada DESC, f.orden ASC, f.id ASC
                     LIMIT 1) AS foto
            FROM escorts e
            WHERE e.activa = 1 AND e.eliminada = 0
              AND EXISTS (
                SELECT 1 FROM suscripciones s
                JOIN planes p ON p.id = s.plan_id AND p.extra_tipo IS NULL
                WHERE s.escort_id = e.id AND s.fecha_aprobacion IS NOT NULL
                  AND s.estado = 'activa' AND s.fecha_fin >= CURDATE()
              )
            ORDER BY e.vip DESC, e.verificado DESC, e.id DESC
            LIMIT 12
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
    }

    try {
        $ciudades = $pdo->query("
            SELECT c.nombre, c.slug,
                   ((SELECT COUNT(*) FROM escorts e WHERE e.ciudad = c.nombre AND e.activa = 1 AND e.eliminada = 0)
                  + (SELECT COUNT(*) FROM avisos_agencia av JOIN agencias a ON a.id = av.agencia_id
                      WHERE av.ciudad = c.nombre AND av.estado = 'activo' AND a.activa = 1 AND a.eliminada = 0 AND a.cuenta_aprobada = 1
                        AND EXISTS (SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = a.id AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE())))) AS total
            FROM ciudades c
            WHERE c.activa = 1
            ORDER BY total DESC, c.nombre ASC
            LIMIT 18
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
    }

    try {
        $agencias = $pdo->query("
            SELECT a.nombre, a.slug, a.logo_url, a.ciudad,
                   (SELECT COUNT(*) FROM avisos_agencia av WHERE av.agencia_id = a.id AND av.estado = 'activo') AS avisos
            FROM agencias a
            WHERE a.activa = 1 AND a.eliminada = 0 AND a.cuenta_aprobada = 1
              AND EXISTS (SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = a.id AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE()))
            ORDER BY avisos DESC, a.nombre ASC
            LIMIT 8
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
    }

    try {
        $articulos = $pdo->query("
            SELECT a.titulo, a.slug, a.imagen, a.extracto, a.published_at, c.nombre AS categoria_nombre
            FROM articulos a
            LEFT JOIN blog_categorias c ON c.id = a.categoria_id
            WHERE a.estado = 'publicado' AND a.published_at <= NOW()
            ORDER BY a.destacado DESC, a.published_at DESC, a.id DESC
            LIMIT 6
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
    }
} catch (Throwable $e) {
}

$canonical = $baseURL . '/';
$jsonLd = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Organization',
            'name' => $siteNombre,
            'url' => $canonical,
            'logo' => $baseURL . '/icon-512.png',
        ],
        [
            '@type' => 'WebSite',
            'name' => $siteNombre,
            'url' => $canonical,
            'inLanguage' => 'es-CL',
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => $baseURL . '/?q={search_term_string}'],
                'query-input' => 'required name=search_term_string',
            ],
        ],
        [
            '@type' => 'ItemList',
            'name' => 'Perfiles destacados',
            'itemListElement' => array_map(static function (array $e, int $i) use ($baseURL): array {
                return [
                    '@type' => 'ListItem',
                    'position' => $i + 1,
                    'name' => (string)$e['nombre'],
                    'url' => $baseURL . '/escort-' . (int)$e['id'],
                ];
            }, $escorts, array_keys($escorts)),
        ],
    ],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= hbE($titulo) ?></title>
<meta name="description" content="<?= hbE($desc) ?>">
<meta name="robots" content="index, follow">
<link rel="canonical" href="<?= hbE($canonical) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= hbE($siteNombre) ?>">
<meta property="og:title" content="<?= hbE($titulo) ?>">
<meta property="og:description" content="<?= hbE($desc) ?>">
<meta property="og:url" content="<?= hbE($canonical) ?>">
<meta property="og:image" content="<?= hbE($ogImage) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= hbE($titulo) ?>">
<meta name="twitter:description" content="<?= hbE($desc) ?>">
<meta name="twitter:image" content="<?= hbE($ogImage) ?>">
<link rel="icon" type="image/svg+xml" href="/favicon.svg" sizes="any">
<script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<style>
:root{color-scheme:dark}
*{box-sizing:border-box}
body{margin:0;background:#0a0a0f;color:#e5e7eb;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;line-height:1.55}
a{color:#f87171;text-decoration:none}
a:hover{text-decoration:underline}
img{max-width:100%;display:block}
.wrap{max-width:1100px;margin:0 auto;padding:0 16px}
header{border-bottom:1px solid #1f2937;position:sticky;top:0;background:rgba(10,10,15,.95);backdrop-filter:blur(6px);z-index:10}
.nav{display:flex;gap:18px;align-items:center;height:60px;flex-wrap:wrap}
.logo{font-weight:800;font-size:20px;color:#ef4444}
.logo span{color:#fff}
nav a{color:#9ca3af;font-size:14px}
nav a:hover{color:#fff}
.hero{padding:56px 0 40px;text-align:center;background:radial-gradient(600px 300px at 50% 0,rgba(239,68,68,.12),transparent)}
.hero h1{font-size:38px;margin:10px 0 8px;color:#fff}
.hero p{color:#9ca3af;max-width:640px;margin:0 auto}
.badge{display:inline-block;font-size:12px;color:#f87171;border:1px solid rgba(239,68,68,.35);background:rgba(239,68,68,.1);padding:4px 12px;border-radius:999px}
section{padding:28px 0;border-top:1px solid #171720}
h2{font-size:22px;margin:0 0 14px;color:#fff}
.grid{display:grid;gap:14px;grid-template-columns:repeat(auto-fill,minmax(160px,1fr))}
.card{background:#111118;border:1px solid #232334;border-radius:12px;overflow:hidden}
.card img{width:100%;height:190px;object-fit:cover}
.card .pad{padding:10px 12px}
.card strong{display:block;color:#fff;font-size:14px}
.card small{color:#9ca3af;font-size:12px}
.list{display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(240px,1fr))}
.pill{display:flex;justify-content:space-between;gap:10px;background:#111118;border:1px solid #232334;border-radius:10px;padding:10px 12px;font-size:14px}
.pill span{color:#9ca3af;font-size:12px}
.post{display:flex;gap:12px;background:#111118;border:1px solid #232334;border-radius:10px;padding:10px;align-items:center}
.post img{width:96px;height:72px;object-fit:cover;border-radius:8px;flex:0 0 auto}
.post strong{color:#fff;font-size:14px;display:block}
.post small{color:#9ca3af;font-size:12px}
footer{padding:28px 0 40px;color:#6b7280;font-size:13px;border-top:1px solid #171720;margin-top:20px}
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
<main>
  <div class="hero">
    <div class="wrap">
      <span class="badge"><?= hbE($heroBadge) ?></span>
      <h1><?= hbE($heroTitulo) ?></h1>
      <p><?= hbE($heroSub) ?></p>
    </div>
  </div>

  <?php if ($escorts): ?>
  <section class="wrap">
    <h2>Escorts destacadas</h2>
    <div class="grid">
      <?php foreach ($escorts as $e): ?>
      <a class="card" href="<?= hbE($baseURL . '/escort-' . (int)$e['id']) ?>">
        <?php if (!empty($e['foto'])): ?>
        <img src="<?= hbE($e['foto']) ?>" alt="<?= hbE($e['nombre']) ?>, escort en <?= hbE($e['ciudad']) ?>" loading="lazy" width="320" height="190">
        <?php endif; ?>
        <span class="pad">
          <strong><?= hbE($e['nombre']) ?><?= !empty($e['edad']) ? ', ' . (int)$e['edad'] . ' años' : '' ?></strong>
          <small><?= hbE($e['ciudad']) ?></small>
        </span>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($ciudades): ?>
  <section class="wrap">
    <h2>Escorts por ciudad</h2>
    <div class="list">
      <?php foreach ($ciudades as $c): ?>
      <a class="pill" href="<?= hbE($baseURL . '/escorts-' . $c['slug']) ?>">
        <strong><?= hbE($c['nombre']) ?></strong>
        <span><?= (int)$c['total'] ?> perfiles</span>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($agencias): ?>
  <section class="wrap">
    <h2>Agencias con avisos activos</h2>
    <div class="list">
      <?php foreach ($agencias as $a): ?>
      <a class="pill" href="<?= hbE($baseURL . '/agencias/' . $a['slug']) ?>">
        <strong><?= hbE($a['nombre']) ?></strong>
        <span><?= (int)$a['avisos'] ?> avisos<?= !empty($a['ciudad']) ? ' · ' . hbE($a['ciudad']) : '' ?></span>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($articulos): ?>
  <section class="wrap">
    <h2>Artículos y consejos</h2>
    <div class="list">
      <?php foreach ($articulos as $a): ?>
      <a class="post" href="<?= hbE($baseURL . '/blog/' . $a['slug']) ?>">
        <?php if (!empty($a['imagen'])): ?>
        <img src="<?= hbE($a['imagen']) ?>" alt="<?= hbE($a['titulo']) ?>" loading="lazy" width="96" height="72">
        <?php endif; ?>
        <span>
          <strong><?= hbE($a['titulo']) ?></strong>
          <small><?= hbE($a['categoria_nombre'] ?: 'Blog') ?><?= !empty($a['published_at']) ? ' · ' . date('d/m/Y', strtotime((string)$a['published_at'])) : '' ?></small>
        </span>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
</main>

<footer>
  <div class="wrap">
    <a href="/">Inicio</a>
    <a href="/ciudades/">Ciudades</a>
    <a href="/agencias/">Agencias</a>
    <a href="/blog/">Blog</a>
    <a href="/directorio/">Directorio</a>
    <a href="/publicidad">Publicidad</a>
    <a href="/sitemap.xml">Sitemap</a>
    <p>Sitio exclusivo para mayores de 18 años. <?= hbE($siteNombre) ?> © <?= date('Y') ?></p>
  </div>
</footer>
</body>
</html>
