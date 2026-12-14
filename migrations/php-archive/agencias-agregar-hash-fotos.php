<?php
// public/api/migrations/agencias-agregar-hash-fotos.php
// Migración idempotente: añade columna hash a avisos_agencia_fotos para detección de duplicados
header('Content-Type: application/json');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $check = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'avisos_agencia_fotos' AND COLUMN_NAME = 'hash'
    ");
    $check->execute();
    $exists = (int)$check->fetchColumn();

    if (!$exists) {
        $pdo->exec("ALTER TABLE avisos_agencia_fotos ADD COLUMN hash VARCHAR(255) DEFAULT NULL AFTER url");
        $pdo->exec("CREATE INDEX idx_avisos_agencia_fotos_hash ON avisos_agencia_fotos (hash)");
        echo json_encode(['success' => true, 'message' => 'Columna hash agregada a avisos_agencia_fotos']);
    } else {
        echo json_encode(['success' => true, 'message' => 'Columna hash ya existe en avisos_agencia_fotos']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
