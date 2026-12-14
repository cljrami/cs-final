<?php
// Resolver canonico de ciudades: /escorts-{slug}
// Sirve la pagina estatica real si existe; si no, reutiliza el shell de /ciudad/
// ajustando titulo/meta/canonical/H1, siempre en la URL canonica.

function kmiCiudadSlugify(string $value): string
{
    $mapa = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u',
        'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'Ü' => 'U',
    ];
    $value = strtr($value, $mapa);
    $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = preg_replace('/-+/', '-', $value) ?? '';
    return trim($value, '-');
}

function kmiCiudad404(): void
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    $notFound = __DIR__ . '/404.html';
    if (is_file($notFound)) {
        readfile($notFound);
    } else {
        echo 'Ciudad no encontrada';
    }
    exit;
}

function kmiCiudadAplicarMetaCiudad(string $html, string $nombre, string $slug): string
{
    $canonical = 'https://www.consexvip.cl/escorts-' . $slug;
    $titulo = 'Escorts en ' . $nombre;
    $desc = 'Encuentra escorts verificadas en ' . $nombre . '. Perfiles con fotos, tarifas y contacto directo. Reserva con seguridad.';
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

    $html = preg_replace_callback(
        '/<title>.*?<\/title>/is',
        static fn(): string => '<title>' . $esc($titulo) . '</title>',
        $html,
        1
    ) ?? $html;

    $replaceAttr = static function (string $html, string $pattern, string $replacement): string {
        return preg_replace_callback(
            $pattern,
            static fn(): string => $replacement,
            $html,
            1
        ) ?? $html;
    };

    $html = $replaceAttr($html, '/<meta name="description" content="[^"]*"/i', '<meta name="description" content="' . $esc($desc) . '"/');
    $html = $replaceAttr($html, '/<link rel="canonical" href="[^"]*"/i', '<link rel="canonical" href="' . $esc($canonical) . '"/>');
    $html = $replaceAttr($html, '/<meta property="og:title" content="[^"]*"/i', '<meta property="og:title" content="' . $esc($titulo) . '"/>');
    $html = $replaceAttr($html, '/<meta property="og:description" content="[^"]*"/i', '<meta property="og:description" content="' . $esc($desc) . '"/>');
    $html = $replaceAttr($html, '/<meta property="og:url" content="[^"]*"/i', '<meta property="og:url" content="' . $esc($canonical) . '"/>');
    $html = $replaceAttr($html, '/<meta name="twitter:title" content="[^"]*"/i', '<meta name="twitter:title" content="' . $esc($titulo) . '"/>');
    $html = $replaceAttr($html, '/<meta name="twitter:description" content="[^"]*"/i', '<meta name="twitter:description" content="' . $esc($desc) . '"/>');

    $html = preg_replace_callback(
        '/<h1[^>]*>.*?<\/h1>/is',
        static function (array $m) use ($esc, $titulo): string {
            $opening = '<h1>';
            if (preg_match('/^<h1[^>]*>/i', $m[0], $om)) {
                $opening = $om[0];
            }
            return $opening . '<i class="fas fa-map-marker-alt text-red-400"></i>' . $esc($titulo) . '</h1>';
        },
        $html,
        1
    ) ?? $html;

    $breadcrumb = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Inicio', 'item' => 'https://www.consexvip.cl/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Ciudades', 'item' => 'https://www.consexvip.cl/ciudades/'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $nombre, 'item' => $canonical],
        ],
    ];
    $script = '<script type="application/ld+json">' . json_encode($breadcrumb, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>';
    $html = str_replace('</head>', $script . '</head>', $html);

    return $html;
}

$raw = trim((string)($_GET['slug'] ?? $_GET['ciudad'] ?? ''));
if ($raw === '') {
    header('Location: /ciudades/', true, 301);
    exit;
}

$requested = kmiCiudadSlugify(rawurldecode($raw));
if ($requested === '') {
    kmiCiudad404();
}

$ciudadNombre = null;
$canonicalSlug = '';
$rows = [];

try {
    require_once __DIR__ . '/api/bootstrap.php';
    $pdo = getDBConnection();
    $rows = $pdo->query('SELECT nombre, slug FROM ciudades WHERE activa = 1')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $rows = [];
}

if (empty($rows)) {
    $context = stream_context_create(['http' => ['timeout' => 5]]);
    $rawList = @file_get_contents('https://www.consexvip.cl/api/ciudades/listado.php', false, $context);
    $decoded = $rawList ? json_decode($rawList, true) : null;
    if (isset($decoded['success'], $decoded['data']) && $decoded['success'] && is_array($decoded['data'])) {
        $rows = $decoded['data'];
    }
}

foreach ($rows as $row) {
    if (empty($row['nombre'])) {
        continue;
    }
    $dbSlug = isset($row['slug']) ? trim((string)$row['slug']) : '';
    $candidate = ($dbSlug !== '' && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $dbSlug))
        ? $dbSlug
        : kmiCiudadSlugify((string)$row['nombre']);
    if ($candidate === $requested) {
        $ciudadNombre = (string)$row['nombre'];
        $canonicalSlug = $candidate;
        break;
    }
    // Tambien aceptar el nombre completo como entrada legacy (?ciudad=Concepcion).
    if (kmiCiudadSlugify((string)$row['nombre']) === $requested) {
        $ciudadNombre = (string)$row['nombre'];
        $canonicalSlug = $candidate;
        break;
    }
}

if ($ciudadNombre === null || $canonicalSlug === '') {
    kmiCiudad404();
}

$canonicalPath = '/escorts-' . $canonicalSlug;
if ($requested !== $canonicalSlug) {
    header('Location: ' . $canonicalPath, true, 301);
    exit;
}

// Canonica: solo se sirve contenido en /escorts-{slug}.
// Cualquier entrada por /ciudad/* o por el propio endpoint redirige ahi.
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
if (!str_starts_with($requestPath, $canonicalPath)) {
    header('Location: ' . $canonicalPath, true, 301);
    exit;
}

// Bots sociales: página completa en vivo (igual que escort.php). Si falla, sigue el flujo estática/shell.
$esBotSocial = (bool)preg_match('/facebookexternalhit|Twitterbot|LinkedInBot|WhatsApp|Slackbot|Pinterest|TelegramBot|Discordbot|Googlebot|bingbot|msnbot|DuckDuckBot|YandexBot|Baiduspider|Applebot|GPTBot|OAI-SearchBot|ChatGPT-User|PerplexityBot|ClaudeBot|Claude-Web|anthropic-ai|CCBot|Bytespider|Amazonbot/i', $_SERVER['HTTP_USER_AGENT'] ?? '');
if ($esBotSocial) {
    require __DIR__ . '/ciudad-bot.php';
}

$staticFile = __DIR__ . '/ciudad/' . $canonicalSlug . '/index.html';
if (is_file($staticFile)) {
    $staticHtml = file_get_contents($staticFile);
    // Stubs viejos con redirect JS a la ruta legacy: ignorarlos y usar el shell.
    $esStub = $staticHtml !== false
        && strpos($staticHtml, "window.location.replace('/ciudad/?ciudad=") !== false;
    if ($staticHtml !== false && !$esStub) {
        header('Content-Type: text/html; charset=utf-8');
        echo $staticHtml;
        exit;
    }
}

$shellFile = __DIR__ . '/ciudad/index.html';
if (!is_file($shellFile)) {
    kmiCiudad404();
}

$html = file_get_contents($shellFile);
if ($html === false) {
    kmiCiudad404();
}

header('Content-Type: text/html; charset=utf-8');
echo kmiCiudadAplicarMetaCiudad($html, $ciudadNombre, $canonicalSlug);
