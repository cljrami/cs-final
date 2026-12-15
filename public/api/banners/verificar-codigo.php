<?php
// public/api/banners/verificar-codigo.php
// Endpoint público para consultar estadísticas de un banner por código de acceso.
// Parámetros GET: codigo (string)
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    require_once __DIR__ . '/../bootstrap.php';
    $pdo = getDBConnection();

    $codigo = isset($_GET['codigo']) ? trim($_GET['codigo']) : '';
    if ($codigo === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Código de acceso requerido']);
        exit;
    }

    // Buscar el banner por código de acceso
    $stmt = $pdo->prepare("
        SELECT id, titulo, imagen_url, enlace_url, ubicacion, ciudad_id,
               activo, fecha_inicio, fecha_fin, impresiones, clics,
               estado, estado_pago, forma_pago, referencia_pago,
               texto, anunciante, contacto, web, peso, orden, notas,
               codigo_acceso
        FROM banners
        WHERE codigo_acceso = ?
        LIMIT 1
    ");
    $stmt->execute([$codigo]);
    $banner = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$banner) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Código de acceso no encontrado']);
        exit;
    }

    // Calcular CTR
    $ctr = $banner['impresiones'] > 0 ? round(($banner['clics'] / $banner['impresiones']) * 100, 2) : 0;

    echo json_encode([
        'success' => true,
        'banner' => [
            'id' => (int)$banner['id'],
            'titulo' => $banner['titulo'],
            'imagen_url' => $banner['imagen_url'],
            'enlace_url' => $banner['enlace_url'],
            'ubicacion' => $banner['ubicacion'],
            'ciudad_id' => $banner['ciudad_id'],
            'activo' => (int)$banner['activo'],
            'fecha_inicio' => $banner['fecha_inicio'],
            'fecha_fin' => $banner['fecha_fin'],
            'impresiones' => (int)$banner['impresiones'],
            'clics' => (int)$banner['clics'],
            'ctr' => $ctr,
            'estado' => $banner['estado'],
            'estado_pago' => $banner['estado_pago'],
            'forma_pago' => $banner['forma_pago'],
            'referencia_pago' => $banner['referencia_pago'],
            'texto' => $banner['texto'],
            'anunciante' => $banner['anunciante'],
            'contacto' => $banner['contacto'],
            'web' => $banner['web'],
            'peso' => (int)$banner['peso'],
            'orden' => (int)$banner['orden'],
            'notas' => $banner['notas'],
            'codigo_acceso' => $banner['codigo_acceso'],
        ],
    ]);
} catch (Throwable $e) {
    error_log("Error verificar-codigo.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
