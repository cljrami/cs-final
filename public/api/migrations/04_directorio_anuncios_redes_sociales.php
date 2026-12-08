<?php
// public/api/migrations/04_directorio_anuncios_redes_sociales.php
// Migración idempotente: agrega facebook, tiktok, x_twitter a directorio_anuncios
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    // Verificar si la tabla existe
    $check = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'directorio_anuncios'
    ");
    $check->execute();
    $exists = (int)$check->fetchColumn();

    if (!$exists) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => 'La tabla directorio_anuncios no existe'
        ]);
        exit;
    }

    // Obtener columnas existentes
    $cols = $pdo->query("
        SELECT COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'directorio_anuncios'
    ")->fetchAll(PDO::FETCH_COLUMN);

    $alterSql = [];
    if (!in_array('facebook', $cols)) {
        $alterSql[] = "ADD COLUMN facebook VARCHAR(255) NULL AFTER instagram";
    }
    if (!in_array('tiktok', $cols)) {
        $alterSql[] = "ADD COLUMN tiktok VARCHAR(255) NULL AFTER facebook";
    }
    if (!in_array('x_twitter', $cols)) {
        $alterSql[] = "ADD COLUMN x_twitter VARCHAR(255) NULL AFTER tiktok";
    }

    if (empty($alterSql)) {
        echo json_encode([
            'success' => true,
            'message' => 'Las columnas facebook, tiktok y x_twitter ya existen en directorio_anuncios'
        ]);
        exit;
    }

    $sql = "ALTER TABLE directorio_anuncios " . implode(', ', $alterSql);
    $pdo->exec($sql);

    echo json_encode([
        'success' => true,
        'message' => 'Columnas agregadas correctamente a directorio_anuncios',
        'columnas_agregadas' => $alterSql
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
