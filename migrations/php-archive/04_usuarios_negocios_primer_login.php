<?php
// public/api/migrations/04_usuarios_negocios_primer_login.php
// Migración idempotente: agrega la columna primer_login a usuarios_negocios.
header('Content-Type: application/json');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $check = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'usuarios_negocios'
          AND COLUMN_NAME = 'primer_login'
    ");
    $check->execute();
    $exists = (int)$check->fetchColumn();

    if (!$exists) {
        $pdo->exec("
            ALTER TABLE usuarios_negocios
            ADD COLUMN primer_login TINYINT(1) NOT NULL DEFAULT 0
            AFTER email_verificado
        ");
        echo json_encode(['success' => true, 'message' => 'Columna primer_login agregada']);
    } else {
        echo json_encode(['success' => true, 'message' => 'La columna primer_login ya existe']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
