<?php
// public/api/migrations/agencias-agregar-audio-preview.php
// Migración idempotente: añade columna audio_preview a avisos_agencia
header('Content-Type: application/json');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $check = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'avisos_agencia' AND COLUMN_NAME = 'audio_preview'
    ");
    $check->execute();
    $exists = (int)$check->fetchColumn();

    if (!$exists) {
        $pdo->exec("ALTER TABLE avisos_agencia ADD COLUMN audio_preview VARCHAR(255) DEFAULT NULL AFTER foto_principal");
        echo json_encode(['success' => true, 'message' => 'Columna audio_preview agregada a avisos_agencia']);
    } else {
        echo json_encode(['success' => true, 'message' => 'Columna audio_preview ya existe en avisos_agencia']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
