<?php
// public/api/migrations/12_directorio_fotos_gif_url.php
// Migración idempotente: agrega gif_url a directorio_fotos para previews de video.
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $tieneTabla = $pdo->query("SHOW TABLES LIKE 'directorio_fotos'")->fetchColumn();
    if (!$tieneTabla) {
        echo json_encode([
            'success' => true,
            'message' => 'La tabla directorio_fotos se creará en la primera subida'
        ]);
        exit;
    }

    $tieneGif = $pdo->query("SHOW COLUMNS FROM directorio_fotos LIKE 'gif_url'")->fetch();
    if ($tieneGif) {
        echo json_encode([
            'success' => true,
            'message' => 'La columna gif_url ya existe en directorio_fotos'
        ]);
        exit;
    }

    $pdo->exec("ALTER TABLE directorio_fotos ADD COLUMN gif_url VARCHAR(255) DEFAULT NULL AFTER url");

    echo json_encode([
        'success' => true,
        'message' => 'Columna gif_url agregada a directorio_fotos'
    ]);
} catch (Throwable $e) {
    error_log('Error 12_directorio_fotos_gif_url.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
