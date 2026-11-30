<?php
header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        jsonError('Se requiere autenticación de agencia', 401);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        jsonError('Método no permitido', 405);
    }
    if (!isset($_FILES['logo']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
        jsonError('No se recibió un logo válido', 422);
    }

    $file = $_FILES['logo'];
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];
    $mime = function_exists('mime_content_type') ? mime_content_type($file['tmp_name']) : ($file['type'] ?? '');
    if (!isset($allowed[$mime])) {
        jsonError('Formato de imagen no permitido', 422);
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        jsonError('El logo supera el tamaño máximo de 5MB', 422);
    }

    $agenciaId = (int)($tokenData['id'] ?? 0);
    $uploadDir = __DIR__ . '/../../uploads/agencias/logos/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $filename = 'agencia_' . $agenciaId . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        jsonError('No se pudo guardar el logo', 500);
    }

    $url = '/uploads/agencias/logos/' . $filename;
    jsonResponse(true, ['success' => true, 'url' => $url, 'path' => $url]);
} catch (Throwable $e) {
    jsonError('Error del servidor', 500);
}
