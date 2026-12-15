<?php
// public/agencia-aviso-fallback.php
// Sirve el shell estático de /agencia-aviso con <title>, description, canonical y OG
// resueltos en servidor (mismo contenido que verá React al hidratar), para que
// la pestaña nunca muestre primero el título genérico ("flash").
// Los crawlers de la lista is_social_bot siguen yendo a agencia-aviso.php (SSR completo).

ini_set('display_errors', 0);
error_reporting(E_ALL);

function aaE($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function aaNormalizeUrl(string $u): string
{
    if ($u === '') {
        return '';
    }
    return str_replace(['kimi.zona8.cl', 'consxvip.xl'], 'www.consexvip.cl', $u);
}

function aaSeoTpl(string $tpl, array $vars): string
{
    $out = preg_replace_callback('/\{(\w+)\}/', static function (array $m) use ($vars): string {
        return isset($vars[$m[1]]) && $vars[$m[1]] !== '' ? (string)$vars[$m[1]] : $m[0];
    }, $tpl);
    $out = $out ?? '';
    return strpos($out, '{') === false ? $out : '';
}

function aaReplace(string $html, string $pattern, string $replacement): string
{
    return preg_replace_callback($pattern, static fn(): string => $replacement, $html, 1) ?? $html;
}

function aaServeShell(string $html): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Vary: User-Agent');
    echo $html;
    exit;
}

$shellPath = __DIR__ . '/agencia-aviso/index.html';
$shell = is_file($shellPath) ? file_get_contents($shellPath) : false;
if ($shell === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Aviso no disponible';
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$slugReq = isset($_GET['slug']) ? trim((string)$_GET['slug']) : '';

if ($id <= 0) {
    $html = aaReplace($shell, '/<title>.*?<\/title>/is', '<title>Aviso no encontrado | Consexvip</title>');
    $html = aaReplace($html, '/<meta name="robots" content="[^"]*"/i', '<meta name="robots" content="noindex, nofollow"');
    http_response_code(404);
    aaServeShell($html);
}

$baseURL = 'https://www.consexvip.cl';
$titulo = 'Perfil de Escort | Consexvip';
$desc = 'Perfil verificado de escort publicado por una agencia en Chile. Fotos, tarifas, servicios y contacto directo.';
$robots = 'noindex, follow';
$canonical = $baseURL . '/agencias/';
$ogImage = '';
$aviso = null;

try {
    require_once __DIR__ . '/api/bootstrap.php';

    $pdo = getDBConnection();

    $cfg = [];
    try {
        $cStmt = $pdo->query("SELECT clave, valor FROM configuracion");
        foreach ($cStmt->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
            $cfg[$k] = $v;
        }
    } catch (Throwable $e) {
    }

    $stmt = $pdo->prepare("
        SELECT av.*, ag.nombre AS agencia_nombre, ag.slug AS agencia_slug
        FROM avisos_agencia av
        JOIN agencias ag ON av.agencia_id = ag.id
        WHERE av.id = ?
          AND ag.activa = 1 AND ag.eliminada = 0 AND ag.cuenta_aprobada = 1
          AND EXISTS (SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = ag.id AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE()))
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $aviso = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($aviso && $aviso['estado'] !== 'activo') {
        $aviso = null;
    }

    if ($aviso) {
        $slug = (string)$aviso['agencia_slug'];

        if ($slugReq !== $slug) {
            header('Location: ' . $baseURL . '/agencias/' . $slug . '/escort-' . $id, true, 301);
            exit;
        }

        $canonical = $baseURL . '/agencias/' . $slug . '/escort-' . $id;
        $robots = 'index, follow';

        $nombre = (string)($aviso['nombre_artistico'] ?? '');
        $edad = $aviso['edad'] ? (int)$aviso['edad'] : 0;
        $ciudad = (string)($aviso['ciudad'] ?? '');
        $descCortaSEO = trim(preg_replace('/\s+/', ' ', strip_tags((string)($aviso['descripcion_corta'] ?? ''))) ?? '');
        if ($descCortaSEO === '') {
            $descCortaSEO = trim(preg_replace('/\s+/', ' ', strip_tags((string)($aviso['descripcion_larga'] ?? ''))) ?? '');
            $descCortaSEO = function_exists('mb_substr') ? mb_substr($descCortaSEO, 0, 160) : substr($descCortaSEO, 0, 160);
        }

        $baseURL = rtrim(aaNormalizeUrl((string)($cfg['seo_url'] ?? 'https://www.consexvip.cl/')), '/');
        if ($baseURL === '') {
            $baseURL = 'https://www.consexvip.cl';
        }
        $canonical = $baseURL . '/agencias/' . $slug . '/escort-' . $id;
        $siteNombre = (string)($cfg['site_nombre'] ?? 'Consexvip');

        $vars = [
            'nombre' => $nombre,
            'edad' => $edad !== 0 ? (string)$edad : '',
            'ciudad' => $ciudad,
            'descripcion' => $descCortaSEO,
            'agencia' => (string)$aviso['agencia_nombre'],
            'site_nombre' => $siteNombre,
            'site' => $siteNombre,
        ];

        $titulo = aaSeoTpl((string)($cfg['seo_aviso_titulo'] ?? ''), $vars);
        if ($titulo === '') {
            $titulo = trim($nombre . ($edad ? " {$edad} años" : '') . ($ciudad !== '' ? " - Escort en {$ciudad}" : '')) . ' | ' . $aviso['agencia_nombre'] . ' - ' . $siteNombre;
        }

        $desc = aaSeoTpl((string)($cfg['seo_aviso_description'] ?? ''), $vars);
        if ($desc === '') {
            $desc = $descCortaSEO !== '' ? $descCortaSEO : ("Perfil de {$nombre} en {$ciudad} vía {$aviso['agencia_nombre']}");
        }
        $desc = function_exists('mb_substr') ? mb_substr($desc, 0, 160) : substr($desc, 0, 160);

        $fotoRel = '';
        try {
            $fStmt = $pdo->prepare("SELECT url FROM avisos_agencia_fotos WHERE aviso_id = ? ORDER BY es_portada DESC, orden ASC, id ASC LIMIT 1");
            $fStmt->execute([$id]);
            $fotoRel = (string)($fStmt->fetchColumn() ?: '');
        } catch (Throwable $e) {
        }
        if ($fotoRel === '') {
            $fotoRel = (string)($aviso['foto_principal'] ?? '');
        }
        if ($fotoRel !== '') {
            $abs = str_starts_with($fotoRel, 'http') ? $fotoRel : $baseURL . (str_starts_with($fotoRel, '/') ? $fotoRel : '/' . $fotoRel);
            $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode($abs) . '&v=2';
        }
        if ($ogImage === '' && !empty($cfg['og_imagen'])) {
            $cfgImg = aaNormalizeUrl((string)$cfg['og_imagen']);
            $abs = str_starts_with($cfgImg, 'http') ? $cfgImg : $baseURL . (str_starts_with($cfgImg, '/') ? $cfgImg : '/' . $cfgImg);
            $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode($abs) . '&v=2';
        }
    }
} catch (Throwable $e) {
    aaServeShell($shell);
}

if (!$aviso) {
    $titulo = 'Aviso no encontrado | Consexvip';
    $desc = 'El aviso solicitado no existe o no está disponible.';
    $robots = 'noindex, nofollow';
    $canonical = $baseURL . '/agencias/';
    http_response_code(404);
}

$html = $shell;
$html = aaReplace($html, '/<title>.*?<\/title>/is', '<title>' . aaE($titulo) . '</title>');
$html = aaReplace($html, '/<meta name="description" content="[^"]*"/i', '<meta name="description" content="' . aaE($desc) . '"');
$html = aaReplace($html, '/<meta name="robots" content="[^"]*"/i', '<meta name="robots" content="' . aaE($robots) . '"');
$html = aaReplace($html, '/<link rel="canonical" href="[^"]*"/i', '<link rel="canonical" href="' . aaE($canonical) . '"');
$html = aaReplace($html, '/<link rel="alternate" hreflang="es-CL" href="[^"]*"/i', '<link rel="alternate" hreflang="es-CL" href="' . aaE($canonical) . '"');
$html = aaReplace($html, '/<meta property="og:title" content="[^"]*"/i', '<meta property="og:title" content="' . aaE($titulo) . '"');
$html = aaReplace($html, '/<meta property="og:description" content="[^"]*"/i', '<meta property="og:description" content="' . aaE($desc) . '"');
$html = aaReplace($html, '/<meta property="og:url" content="[^"]*"/i', '<meta property="og:url" content="' . aaE($canonical) . '"');
$html = aaReplace($html, '/<meta property="og:type" content="[^"]*"/i', '<meta property="og:type" content="profile"');
$html = aaReplace($html, '/<meta name="twitter:title" content="[^"]*"/i', '<meta name="twitter:title" content="' . aaE($titulo) . '"');
$html = aaReplace($html, '/<meta name="twitter:description" content="[^"]*"/i', '<meta name="twitter:description" content="' . aaE($desc) . '"');

if ($ogImage !== '') {
    $html = aaReplace($html, '/<meta property="og:image" content="[^"]*"/i', '<meta property="og:image" content="' . aaE($ogImage) . '"');
    $html = aaReplace($html, '/<meta property="og:image:width" content="[^"]*"/i', '<meta property="og:image:width" content="1200"');
    $html = aaReplace($html, '/<meta property="og:image:height" content="[^"]*"/i', '<meta property="og:image:height" content="630"');
    $html = aaReplace($html, '/<meta name="twitter:image" content="[^"]*"/i', '<meta name="twitter:image" content="' . aaE($ogImage) . '"');
}

aaServeShell($html);
