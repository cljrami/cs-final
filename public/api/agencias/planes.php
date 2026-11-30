<?php
// public/api/agencias/planes.php
// GET: listar planes activos de agencia
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Se requiere autenticación de agencia']);
        exit;
    }
    $pdo = getDBConnection();

    $stmt = $pdo->prepare("
        SELECT id, nombre, slug, descripcion, duracion_dias, precio, moneda,
               max_avisos, max_fotos_por_aviso, max_videos_por_aviso, permite_audio,
               badge, color_badge, orden, activo
        FROM planes_agencia
        WHERE activo = 1
        ORDER BY orden ASC, id ASC
    ");
    $stmt->execute();
    $planes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'planes' => $planes]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
