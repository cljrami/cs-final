<?php
// public/api/agencias/subir-comprobante.php
// POST: subir archivo de comprobante de pago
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

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    if (!isset($_FILES['comprobante']) || $_FILES['comprobante']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'No se recibió un archivo válido']);
        exit;
    }

    $file = $_FILES['comprobante'];
    $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
    if (!in_array($file['type'], $allowed)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Tipo de archivo no permitido']);
        exit;
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'El archivo es demasiado grande (máx. 5MB)']);
        exit;
    }

    $uploadDir = __DIR__ . '/../../comprobantes_agencia/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $filename = 'comp_' . $tokenData['id'] . '_' . uniqid() . '_' . basename($file['name']);
    $dest = $uploadDir . $filename;

    if (move_uploaded_file($file['tmp_name'], $dest)) {
        $url = '/comprobantes_agencia/' . $filename;
        echo json_encode(['success' => true, 'path' => $url]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'No se pudo guardar el archivo']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
