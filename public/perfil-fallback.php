<?php
// public/perfil-fallback.php
// Sirve el shell estático de /perfil con <title>, description, canonical y OG
// resueltos en servidor (mismo contenido que verá React al hidratar), para que
// la pestaña nunca muestre primero un título genérico ("flash").
// Los crawlers de la lista is_social_bot siguen yendo a escort.php (SSR completo).

ini_set('display_errors', 0);
error_reporting(E_ALL);

function pfE($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function pfNormalizeUrl(string $u): string
{
    if ($u === '') {
        return '';
    }
    return str_replace(['kimi.zona8.cl', 'consxvip.xl'], 'www.consexvip.cl', $u);
}

function pfSeoTpl(string $tpl, array $vars): string
{
    $out = preg_replace_callback('/\{(\w+)\}/', static function (array $m) use ($vars): string {
        return isset($vars[$m[1]]) && $vars[$m[1]] !== '' ? (string)$vars[$m[1]] : $m[0];
    }, $tpl);
    $out = $out ?? '';
    return strpos($out, '{') === false ? $out : '';
}

function pfReplace(string $html, string $pattern, string $replacement): string
{
    return preg_replace_callback($pattern, static fn(): string => $replacement, $html, 1) ?? $html;
}

function pfServeShell(string $html): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Vary: User-Agent');
    echo $html;
    exit;
}

$shellPath = __DIR__ . '/perfil/index.html';
$shell = is_file($shellPath) ? file_get_contents($shellPath) : false;
if ($shell === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Perfil no disponible';
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    $html = pfReplace($shell, '/<title>.*?<\/title>/is', '<title>Perfil no encontrado | Consexvip</title>');
    $html = pfReplace($html, '/<meta name="robots" content="[^"]*"/i', '<meta name="robots" content="noindex, nofollow"');
    pfServeShell($html);
}

$baseURL = 'https://www.consexvip.cl';
$titulo = 'Perfil de Escort | Consexvip';
$desc = 'Perfil de escort en Chile. Fotos, tarifas y contacto directo.';
$robots = 'noindex, follow';
$ogImage = '';
$escort = null;

try {
    require_once __DIR__ . '/api/bootstrap.php';
    require_once __DIR__ . '/api/lib/gira.php';

    $pdo = getDBConnection();
    limpiar_gira_vencida($pdo);

    $cfg = [];
    try {
        $cStmt = $pdo->query("SELECT clave, valor FROM configuracion");
        foreach ($cStmt->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
            $cfg[$k] = $v;
        }
    } catch (Throwable $e) {
    }

    $stmt = $pdo->prepare("
        SELECT e.*, c.nombre AS categoria_nombre, gc.nombre AS gira_ciudad,
               " . gira_activa() . " AS gira_activa
        FROM escorts e
        LEFT JOIN categorias c ON e.categoria_id = c.id
        LEFT JOIN ciudades gc ON gc.id = e.gira_ciudad_id
        WHERE e.id = ? LIMIT 1
    ");
    $stmt->execute([$id]);
    $escort = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($escort) {
        $subEstado = $pdo->prepare("SELECT COALESCE(s.estado,'') FROM suscripciones s JOIN planes p ON p.id = s.plan_id AND p.extra_tipo IS NULL WHERE s.escort_id = ? ORDER BY s.id DESC LIMIT 1");
        $subEstado->execute([$id]);
        $ultimoEstadoSub = (string)$subEstado->fetchColumn();

        $activa = ((int)($escort['activa'] ?? 0) === 1) && $ultimoEstadoSub !== 'pausada';
        $robots = $activa ? 'index, follow' : 'noindex, follow';

        $stmtFotos = $pdo->prepare("
            SELECT url, tipo, gif_url, es_portada FROM escort_fotos
            WHERE escort_id = ? AND (visibilidad = 'publica' OR visibilidad IS NULL)
            ORDER BY orden ASC, created_at ASC
        ");
        $stmtFotos->execute([$id]);
        $fotos = $stmtFotos->fetchAll(PDO::FETCH_ASSOC);

        $baseURL = rtrim(pfNormalizeUrl((string)($cfg['seo_url'] ?? 'https://www.consexvip.cl/')), '/');
        $siteNombre = (string)($cfg['site_nombre'] ?? 'Consexvip');
        $ciudadEfectiva = ((string)($escort['gira_activa'] ?? '0') === '1' && !empty($escort['gira_ciudad']))
            ? (string)$escort['gira_ciudad']
            : (string)($escort['ciudad'] ?? '');

        $descCorta = trim((string)($escort['descripcion_corta'] ?? ''));
        if ($descCorta === '') {
            $descLarga = strip_tags((string)($escort['descripcion_larga'] ?? ''));
            $descCorta = function_exists('mb_substr') ? mb_substr($descLarga, 0, 160) : substr($descLarga, 0, 160);
        }
        $descCortaPlain = trim(strip_tags($descCorta));

        $vars = [
            'nombre' => (string)($escort['nombre'] ?? ''),
            'edad' => (string)($escort['edad'] ?? ''),
            'ciudad' => $ciudadEfectiva,
            'descripcion' => $descCortaPlain,
            'site_nombre' => $siteNombre,
        ];

        $tplTitulo = (string)($cfg['seo_escort_titulo'] ?? '{nombre}, {edad} años | {site_nombre}');
        $titulo = pfSeoTpl($tplTitulo, $vars);
        if ($titulo === '') {
            $titulo = $vars['nombre'] . ($vars['edad'] !== '' ? ', ' . $vars['edad'] . ' años' : '');
        }
        if ($titulo === '') {
            $titulo = 'Perfil de Escort | ' . $siteNombre;
        }

        $desc = $activa && $descCortaPlain !== ''
            ? (function_exists('mb_substr') ? mb_substr($descCortaPlain, 0, 160) : substr($descCortaPlain, 0, 160))
            : trim($vars['nombre'] . ', ' . $vars['edad'] . ' años, escort en ' . $ciudadEfectiva . '. ' . $siteNombre);

        $ogImageRel = '';
        foreach ($fotos as $f) {
            $url = (string)($f['url'] ?? '');
            if (!empty($f['es_portada']) && $url !== '' && ($f['tipo'] ?? '') !== 'video' && preg_match('/\.(jpg|jpeg|png|webp)$/i', $url)) {
                $ogImageRel = $url;
                break;
            }
        }
        if ($ogImageRel === '') {
            foreach ($fotos as $f) {
                $url = (string)($f['url'] ?? '');
                if (($f['tipo'] ?? '') !== 'video' && $url !== '' && preg_match('/\.(jpg|jpeg|png|webp)$/i', $url)) {
                    $ogImageRel = $url;
                    break;
                }
            }
        }
        if ($ogImageRel !== '') {
            $abs = str_starts_with($ogImageRel, 'http') ? $ogImageRel : $baseURL . (str_starts_with($ogImageRel, '/') ? $ogImageRel : '/' . $ogImageRel);
            $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode($abs) . '&v=2';
        }
        if ($ogImage === '' && !empty($cfg['og_imagen'])) {
            $cfgImg = pfNormalizeUrl((string)$cfg['og_imagen']);
            $abs = str_starts_with($cfgImg, 'http') ? $cfgImg : $baseURL . (str_starts_with($cfgImg, '/') ? $cfgImg : '/' . $cfgImg);
            $ogImage = $baseURL . '/api/og-image.php?src=' . urlencode($abs) . '&v=2';
        }
    }
} catch (Throwable $e) {
    pfServeShell($shell);
}

$canonical = $baseURL . '/escort-' . $id;

if (!$escort) {
    $titulo = 'Perfil no encontrado | Consexvip';
    $desc = 'El perfil que buscas no existe o fue removido.';
    $robots = 'noindex, nofollow';
    http_response_code(404);
}

$html = $shell;
$html = pfReplace($html, '/<title>.*?<\/title>/is', '<title>' . pfE($titulo) . '</title>');
$html = pfReplace($html, '/<meta name="description" content="[^"]*"/i', '<meta name="description" content="' . pfE($desc) . '"');
$html = pfReplace($html, '/<meta name="robots" content="[^"]*"/i', '<meta name="robots" content="' . pfE($robots) . '"');
$html = pfReplace($html, '/<link rel="canonical" href="[^"]*"/i', '<link rel="canonical" href="' . pfE($canonical) . '"');
$html = pfReplace($html, '/<meta property="og:title" content="[^"]*"/i', '<meta property="og:title" content="' . pfE($titulo) . '"');
$html = pfReplace($html, '/<meta property="og:description" content="[^"]*"/i', '<meta property="og:description" content="' . pfE($desc) . '"');
$html = pfReplace($html, '/<meta property="og:url" content="[^"]*"/i', '<meta property="og:url" content="' . pfE($canonical) . '"');
$html = pfReplace($html, '/<meta property="og:type" content="[^"]*"/i', '<meta property="og:type" content="profile"');
$html = pfReplace($html, '/<meta name="twitter:title" content="[^"]*"/i', '<meta name="twitter:title" content="' . pfE($titulo) . '"');
$html = pfReplace($html, '/<meta name="twitter:description" content="[^"]*"/i', '<meta name="twitter:description" content="' . pfE($desc) . '"');

if ($ogImage !== '') {
    $html = pfReplace($html, '/<meta property="og:image" content="[^"]*"/i', '<meta property="og:image" content="' . pfE($ogImage) . '"');
    $html = pfReplace($html, '/<meta property="og:image:width" content="[^"]*"/i', '<meta property="og:image:width" content="1200"');
    $html = pfReplace($html, '/<meta property="og:image:height" content="[^"]*"/i', '<meta property="og:image:height" content="630"');
    $html = pfReplace($html, '/<meta name="twitter:image" content="[^"]*"/i', '<meta name="twitter:image" content="' . pfE($ogImage) . '"');
}

pfServeShell($html);
