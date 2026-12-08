<?php
// public/api/migrations/07_directorio_direccion_plan.php
// Migraci��n idempotente: agrega columna direccion y permite plan_negocio_id NULL
header('Content-Type: application/json');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Agregar columna direccion si no existe
    $columns = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'directorio_anuncios'")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('direccion', $columns)) {
        $pdo->exec("ALTER TABLE directorio_anuncios ADD COLUMN direccion VARCHAR(255) NULL AFTER descripcion");
        echo "Columna direccion agregada.\n";
    } else {
        echo "Columna direccion ya existe.\n";
    }

    // Permitir plan_negocio_id NULL (sin plan seleccionado) sin romper existentes
    $col = $pdo->prepare("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'directorio_anuncios' AND COLUMN_NAME = 'plan_negocio_id'");
    $col->execute();
    $nullable = $col->fetchColumn();
    if ($nullable === 'NO') {
        $pdo->exec("ALTER TABLE directorio_anuncios MODIFY COLUMN plan_negocio_id INT NULL DEFAULT NULL");
        echo "Columna plan_negocio_id ahora permite NULL.\n";
    } else {
        echo "Columna plan_negocio_id ya permite NULL.\n";
    }

    echo json_encode(['success' => true, 'message' => 'Migraci��n 07 ejecutada']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
