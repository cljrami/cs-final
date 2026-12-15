<?php
// public/api/banners.php
// API pública: devuelve todos los banners activos vigentes de un placement/carril.
// GET ?placement=home_top&ciudad=Santiago o ?ciudad_slug=santiago&lane=1
// Sin autenticación. Cache-Control: no-store (los banners cambian seguido).

ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/lib/banners.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$placement = isset($_GET['placement']) ? (string)$_GET['placement'] : '';
$ciudad = isset($_GET['ciudad']) ? trim((string)$_GET['ciudad']) : null;
$ciudadSlug = isset($_GET['ciudad_slug']) ? trim((string)$_GET['ciudad_slug']) : '';
$lane = isset($_GET['lane']) ? max(1, intval($_GET['lane'])) : 1;

if (!banners_placement_valido($placement)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Placement inválido']);
    exit;
}

if ($lane > banners_lanes($placement)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Carril inválido para esa ubicación']);
    exit;
}

if (($ciudad === null || $ciudad === '') && $ciudadSlug !== '') {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT nombre FROM ciudades WHERE slug = ? LIMIT 1");
        $stmt->execute([$ciudadSlug]);
        $nombre = $stmt->fetchColumn();
        if ($nombre !== false) $ciudad = (string)$nombre;
    } catch (Throwable $e) {
        error_log('banners.php ciudad_slug: ' . $e->getMessage());
    }
}

$filas = banners_obtener_grupo($placement, $ciudad, $lane);
$etiqueta = banners_etiqueta_publicidad();
$banners = [];
foreach ($filas as $b) {
    $banners[] = [
        'id'        => (int)$b['id'],
        'titulo'    => $b['titulo'],
        'anunciante'=> $b['anunciante'],
        'categoria' => $b['categoria'],
        'texto'     => $b['texto'],
        'imagen_url'=> $b['imagen_url'],
        'placement' => $b['placement'],
        'lane'      => (int)$b['lane'],
        'ciudad'    => $b['ciudad_nombre'],
        'url'       => '/api/banners/click.php?id=' . (int)$b['id'] . '&p=' . rawurlencode((string)$b['placement']),
        'etiqueta'  => $etiqueta,
        'enlace_url'=> banners_url_segura((string)$b['enlace_url']),
    ];
}

echo json_encode([
    'success' => true,
    'banners' => $banners,
    'banner'  => $banners[0] ?? null,
    'intervalo' => 5,
]);
