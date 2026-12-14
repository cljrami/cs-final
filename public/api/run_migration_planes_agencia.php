<?php
// public/api/run_migration_planes_agencia.php
// Migracion idempotente: agrega a planes_agencia los campos de planes de escort.
// Llamar por GET/POST con token de admin: /api/run_migration_planes_agencia.php

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/bootstrap.php';

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData);
    $pdo = getDBConnection();

    $results = [];

    // Helper: agrega columna solo si no existe
    $addColumn = function (string $tabla, string $columna, string $definicion) use ($pdo, &$results): void {
        $chk = $pdo->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
        );
        $chk->execute([$tabla, $columna]);
        if ((int)$chk->fetchColumn() > 0) {
            $results[] = ['columna' => $columna, 'status' => 'ya_existe'];
            return;
        }
        try {
            // definicion es interna (no viene del request), seguro de concatenar
            $pdo->exec("ALTER TABLE `$tabla` ADD COLUMN `$columna` $definicion");
            $results[] = ['columna' => $columna, 'status' => 'ok'];
        } catch (Throwable $e) {
            $results[] = ['columna' => $columna, 'status' => 'error', 'error' => $e->getMessage()];
        }
    };

    // Verificar que la tabla base exista
    $chkTabla = $pdo->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planes_agencia'"
    );
    $chkTabla->execute();
    if ((int)$chkTabla->fetchColumn() === 0) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => 'La tabla planes_agencia no existe. Corre primero run_migration_agencias.php'
        ]);
        exit;
    }

    // Tipo base / extra (igual que en `planes`)
    $addColumn('planes_agencia', 'tipo', "ENUM('base','extra') NOT NULL DEFAULT 'base' AFTER `slug`");

    // Permisos y opciones
    $addColumn('planes_agencia', 'permite_vip', "TINYINT(1) DEFAULT 0 AFTER `permite_audio`");
    $addColumn('planes_agencia', 'permite_destacado', "TINYINT(1) DEFAULT 0 AFTER `permite_vip`");
    $addColumn('planes_agencia', 'permite_historias', "TINYINT(1) DEFAULT 0 AFTER `permite_destacado`");
    $addColumn('planes_agencia', 'permite_verificacion', "TINYINT(1) DEFAULT 0 AFTER `permite_historias`");
    $addColumn('planes_agencia', 'uso_unico', "TINYINT(1) DEFAULT 0 AFTER `permite_verificacion`");

    // Pausas
    $addColumn('planes_agencia', 'max_pausas_permitidas', "INT DEFAULT 3 AFTER `uso_unico`");

    // Plan gratis y color propio
    $addColumn('planes_agencia', 'es_gratis', "TINYINT(1) NOT NULL DEFAULT 0 AFTER `max_pausas_permitidas`");
    $addColumn('planes_agencia', 'color', "VARCHAR(7) DEFAULT '#3b82f6' AFTER `es_gratis`");

    // Indice sobre tipo (solo si no existe)
    try {
        $chkIdx = $pdo->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planes_agencia'
               AND INDEX_NAME = 'idx_planes_agencia_tipo'"
        );
        $chkIdx->execute();
        if ((int)$chkIdx->fetchColumn() === 0) {
            $pdo->exec("CREATE INDEX `idx_planes_agencia_tipo` ON `planes_agencia` (`tipo`)");
            $results[] = ['indice' => 'idx_planes_agencia_tipo', 'status' => 'ok'];
        } else {
            $results[] = ['indice' => 'idx_planes_agencia_tipo', 'status' => 'ya_existe'];
        }
    } catch (Throwable $e) {
        $results[] = ['indice' => 'idx_planes_agencia_tipo', 'status' => 'error', 'error' => $e->getMessage()];
    }

    // Verificacion final de columnas
    $cols = $pdo->query(
        "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planes_agencia'
         ORDER BY ORDINAL_POSITION"
    )->fetchAll(PDO::FETCH_COLUMN);

    $hayErrores = false;
    foreach ($results as $r) {
        if (($r['status'] ?? '') === 'error') { $hayErrores = true; break; }
    }

    echo json_encode([
        'success' => !$hayErrores,
        'mensaje' => $hayErrores ? 'Migracion con errores parciales' : 'Migracion completada',
        'resultados' => $results,
        'columnas_finales' => $cols,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error interno']);
}
