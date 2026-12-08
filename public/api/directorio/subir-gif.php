<?php
// public/api/directorio/subir-gif.php
// POST multipart: gif_portada + foto_id + aviso_id. Guarda el preview de un video.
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

    $tieneGif = $pdo->query("SHOW COLUMNS FROM directorio_fotos LIKE 'gif_url'")->fetch();
    if (!$tieneGif) {
        $pdo->exec("ALTER TABLE directorio_fotos ADD COLUMN gif_url VARCHAR(255) DEFAULT NULL AFTER url");
    }

    $fotoId = (int)($_POST['foto_id'] ?? $_POST['fotoId'] ?? 0);
    $avisoId = (int)($_POST['aviso_id'] ?? 0);

    if ($fotoId <= 0) {
        jsonError('ID de foto requerido', 400);
    }

    $stmt = $pdo->prepare("
        SELECT f.*, da.usuario_negocio_id
        FROM directorio_fotos f
        JOIN directorio_anuncios da ON da.id = f.aviso_id
        WHERE f.id = ?
        LIMIT 1
    ");
    $stmt->execute([$fotoId]);
    $foto = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$foto || (int)$foto['usuario_negocio_id'] !== (int)$payload['id']) {
        jsonError('Foto no encontrada o no te pertenece', 403);
    }
    if ($avisoId > 0 && (int)$foto['aviso_id'] !== $avisoId) {
        jsonError('La foto no pertenece a este aviso', 403);
    }
    if (($foto['tipo'] ?? 'imagen') !== 'video') {
        jsonError('La vista previa solo aplica a videos', 400);
    }

    if (!isset($_FILES['gif_portada']) || $_FILES['gif_portada']['error'] !== UPLOAD_ERR_OK) {
        jsonError('No se recibió la vista previa', 400);
    }

    $file = $_FILES['gif_portada'];
    $allowed = [
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/jpeg' => 'jpg',
    ];
    $mime = function_exists('mime_content_type') ? mime_content_type($file['tmp_name']) : ($file['type'] ?? '');
    if (!isset($allowed[$mime])) {
        jsonError('Formato de vista previa no permitido (GIF, WEBP o JPG)', 400);
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        jsonError('La vista previa supera los 2 MB', 400);
    }

    $uploadDir = __DIR__ . '/uploads/';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        jsonError('No se pudo preparar el directorio de subidas', 500);
    }

    $extension = $allowed[$mime];
    $nombreUnico = 'gif_' . (int)$foto['aviso_id'] . '_' . $fotoId . '_' . bin2hex(random_bytes(6)) . '.' . $extension;
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $nombreUnico)) {
        jsonError('No se pudo guardar la vista previa', 500);
    }

    $url = '/api/directorio/uploads/' . $nombreUnico;

    $pdo->prepare("UPDATE directorio_fotos SET gif_url = ? WHERE id = ?")
        ->execute([$url, $fotoId]);

    $oldGif = $foto['gif_url'] ?? null;
    if (!empty($oldGif) && str_starts_with($oldGif, '/api/directorio/uploads/')) {
        $oldPath = $uploadDir . basename($oldGif);
        if (is_file($oldPath)) {
            @unlink($oldPath);
        }
    }

    jsonResponse(true, [
        'url' => $url,
        'foto_id' => $fotoId,
        'mensaje' => 'Vista previa guardada correctamente',
    ]);
} catch (Throwable $e) {
    error_log('Error directorio/subir-gif.php: ' . $e->getMessage());
    jsonError('Error del servidor', 500);
}
