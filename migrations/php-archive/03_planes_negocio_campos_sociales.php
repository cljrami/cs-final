<?php
// public/api/migrations/03_planes_negocio_campos_sociales.php
// Migración idempotente: agrega max_fotos y max_videos a planes_negocio
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    // Verificar si la tabla existe
    $check = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planes_negocio'
    ");
    $check->execute();
    $exists = (int)$check->fetchColumn();

    if (!$exists) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => 'La tabla planes_negocio no existe. Ejecuta primero la migración 02_planes_negocio.php'
        ]);
        exit;
    }

    // Obtener columnas existentes
    $cols = $pdo->query("
        SELECT COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planes_negocio'
    ")->fetchAll(PDO::FETCH_COLUMN);

    $alterSql = [];
    if (!in_array('max_fotos', $cols)) {
        $alterSql[] = "ADD COLUMN max_fotos INT NOT NULL DEFAULT 5 AFTER duracion_dias";
    }
    if (!in_array('max_videos', $cols)) {
        $alterSql[] = "ADD COLUMN max_videos INT NOT NULL DEFAULT 0 AFTER max_fotos";
    }

    if (empty($alterSql)) {
        echo json_encode([
            'success' => true,
            'message' => 'Las columnas max_fotos y max_videos ya existen en planes_negocio'
        ]);
        exit;
    }

    $sql = "ALTER TABLE planes_negocio " . implode(', ', $alterSql);
    $pdo->exec($sql);

    echo json_encode([
        'success' => true,
        'message' => 'Columnas agregadas correctamente a planes_negocio',
        'columnas_agregadas' => $alterSql
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
