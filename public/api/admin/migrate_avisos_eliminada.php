<?php
// public/api/admin/migrate_avisos_eliminada.php
// Script para agregar la columna 'eliminada' a la tabla avisos_agencia
header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    // Verificar si la columna ya existe
    $chk = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'avisos_agencia' AND COLUMN_NAME = 'eliminada'");
    $chk->execute();
    $exists = (int)$chk->fetchColumn() > 0;

    if ($exists) {
        echo "La columna 'eliminada' ya existe en la tabla avisos_agencia.\n";
    } else {
        // Agregar la columna
        $pdo->exec("ALTER TABLE avisos_agencia ADD COLUMN eliminada TINYINT(1) DEFAULT 0 AFTER estado");
        echo "Columna 'eliminada' agregada exitosamente a la tabla avisos_agencia.\n";
    }

    echo "Migración completada.\n";
} catch (Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
    http_response_code(500);
}
