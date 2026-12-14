<?php
// public/api/migrations/agencias-agregar-agencia-id-codigos-verificacion.php
// Migración idempotente: añade columna agencia_id a codigos_verificacion
header('Content-Type: application/json');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $check = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'codigos_verificacion' AND COLUMN_NAME = 'agencia_id'
    ");
    $check->execute();
    $exists = (int)$check->fetchColumn();

    if (!$exists) {
        $pdo->exec("ALTER TABLE codigos_verificacion ADD COLUMN agencia_id INT DEFAULT NULL AFTER escort_id");
        $pdo->exec("CREATE INDEX idx_codigos_verificacion_agencia_id ON codigos_verificacion (agencia_id)");
        echo json_encode(['success' => true, 'message' => 'Columna agencia_id agregada a codigos_verificacion']);
    } else {
        echo json_encode(['success' => true, 'message' => 'Columna agencia_id ya existe en codigos_verificacion']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
