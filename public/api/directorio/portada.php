<?php
// public/api/directorio/portada.php
// POST JSON/form: aviso_id + foto_id. Marca la foto como portada del aviso.
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        jsonError('Método no permitido', 405);
    }

    $payload = requireNegocioAuth();
    $pdo = getDBConnection();

    // Acepta JSON (fetch) o form-data
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = [];
    }
    $avisoId = (int)($input['aviso_id'] ?? $_POST['aviso_id'] ?? 0);
    $fotoId = (int)($input['foto_id'] ?? $_POST['foto_id'] ?? 0);

    if ($avisoId <= 0 || $fotoId <= 0) {
        jsonError('IDs requeridos', 400);
    }

    // Verificar que el aviso pertenece a este usuario
    $stmt = $pdo->prepare("SELECT id FROM directorio_anuncios WHERE id = ? AND usuario_negocio_id = ?");
    $stmt->execute([$avisoId, $payload['id']]);
    if (!$stmt->fetch()) {
        jsonError('Aviso no encontrado o no te pertenece', 403);
    }

    // Verificar que la foto existe y pertenece al aviso
    $stmt = $pdo->prepare("SELECT * FROM directorio_fotos WHERE id = ? AND aviso_id = ?");
    $stmt->execute([$fotoId, $avisoId]);
    $foto = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$foto) {
        jsonError('Foto no encontrada', 404);
    }

    $pdo->prepare("UPDATE directorio_fotos SET es_portada = 0 WHERE aviso_id = ?")->execute([$avisoId]);
    $pdo->prepare("UPDATE directorio_fotos SET es_portada = 1 WHERE id = ?")->execute([$fotoId]);

    jsonResponse(true, [
        'mensaje' => 'Portada cambiada correctamente',
        'url' => $foto['url'] ?? '',
        'tipo' => $foto['tipo'] ?? 'imagen',
        'gif_url' => $foto['gif_url'] ?? null,
    ]);
} catch (Throwable $e) {
    jsonError('Error del servidor', 500);
}
