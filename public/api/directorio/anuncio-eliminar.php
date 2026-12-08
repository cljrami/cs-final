<?php
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$payload = requireNegocioAuth();
$pdo = getDBConnection();

$input = json_decode(file_get_contents('php://input'), true);
$id = (int)($input['id'] ?? 0);

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ID de anuncio requerido']);
    exit;
}

// Verificar que el anuncio pertenezca al usuario
$stmt = $pdo->prepare("SELECT id, estado FROM directorio_anuncios WHERE id = ? AND usuario_negocio_id = ?");
$stmt->execute([$id, $payload['id']]);
$anuncio = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$anuncio) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Anuncio no encontrado o no te pertenece']);
    exit;
}

// Solo permitir eliminar si está pendiente o rechazado (no aprobado activo)
if ($anuncio['estado'] === 'aprobado') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'No puedes eliminar un anuncio aprobado. Contacta con administración.',
    ]);
    exit;
}

$stmt = $pdo->prepare("DELETE FROM directorio_anuncios WHERE id = ? AND usuario_negocio_id = ?");
$stmt->execute([$id, $payload['id']]);

echo json_encode([
    'success' => true,
    'message' => 'Anuncio eliminado correctamente',
]);