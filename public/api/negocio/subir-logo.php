<?php
// public/api/negocio/subir-logo.php
// Subida del logo/foto del anuncio del negocio.
// Guarda en /uploads/negocios/ y devuelve una ruta relativa.

header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireNegocioAuth();

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        jsonError('Método no permitido', 405);
    }
    if (!isset($_FILES['logo']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
        jsonError('No se recibió una imagen válida', 422);
    }

    $file = $_FILES['logo'];
    if (!is_uploaded_file($file['tmp_name'])) {
        jsonError('No se recibió una imagen válida', 422);
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];
    $mime = function_exists('mime_content_type')
        ? mime_content_type($file['tmp_name'])
        : ($file['type'] ?? '');

    if (!isset($allowed[$mime])) {
        jsonError('Formato de imagen no permitido', 422);
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        jsonError('La imagen supera el tamaño máximo de 5MB', 422);
    }

    $imgInfo = @getimagesize($file['tmp_name']);
    if ($imgInfo === false) {
        jsonError('No es una imagen válida o está corrupta', 422);
    }
    if ($imgInfo[0] > 4096 || $imgInfo[1] > 4096) {
        jsonError('La imagen excede 4096 px en alguna dimensión', 422);
    }

    $usuarioId = (int)($tokenData['id'] ?? 0);
    if ($usuarioId <= 0) {
        jsonError('Cuenta no válida', 401);
    }

    $uploadDir = __DIR__ . '/../../uploads/negocios/';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        jsonError('No se pudo crear el directorio de imágenes', 500);
    }

    $filename = 'negocio_' . $usuarioId . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        jsonError('No se pudo guardar la imagen', 500);
    }

    $url = '/uploads/negocios/' . $filename;
    jsonResponse(true, ['url' => $url, 'path' => $url]);
} catch (Throwable $e) {
    error_log('Error negocio/subir-logo.php: ' . $e->getMessage());
    jsonError('Error del servidor', 500);
}
