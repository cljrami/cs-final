<?php
// public/api/migrations/08_directorio_plan_pago.php
// Migración idempotente: agrega columnas de plan/pago para directorio_anuncios (comprobante y aprobación de plan).
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $columns = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'directorio_anuncios'")->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('plan_estado_pago', $columns)) {
        $pdo->exec("ALTER TABLE directorio_anuncios ADD COLUMN plan_estado_pago VARCHAR(40) NULL DEFAULT NULL COMMENT 'sin_plan|pendiente_comprobante|comprobante_subido|aprobado|rechazado'");
        echo "Columna plan_estado_pago agregada.\n";
    } else {
        echo "Columna plan_estado_pago ya existe.\n";
    }

    if (!in_array('plan_comprobante_url', $columns)) {
        $pdo->exec("ALTER TABLE directorio_anuncios ADD COLUMN plan_comprobante_url VARCHAR(500) NULL");
        echo "Columna plan_comprobante_url agregada.\n";
    } else {
        echo "Columna plan_comprobante_url ya existe.\n";
    }

    if (!in_array('plan_pago_nota', $columns)) {
        $pdo->exec("ALTER TABLE directorio_anuncios ADD COLUMN plan_pago_nota TEXT NULL");
        echo "Columna plan_pago_nota agregada.\n";
    } else {
        echo "Columna plan_pago_nota ya existe.\n";
    }

    if (!in_array('plan_solicitado_en', $columns)) {
        $pdo->exec("ALTER TABLE directorio_anuncios ADD COLUMN plan_solicitado_en DATETIME NULL");
        echo "Columna plan_solicitado_en agregada.\n";
    } else {
        echo "Columna plan_solicitado_en ya existe.\n";
    }

    if (!in_array('plan_aprobado_en', $columns)) {
        $pdo->exec("ALTER TABLE directorio_anuncios ADD COLUMN plan_aprobado_en DATETIME NULL");
        echo "Columna plan_aprobado_en agregada.\n";
    } else {
        echo "Columna plan_aprobado_en ya existe.\n";
    }

    // Backfill: anuncios que ya tienen plan aprobado quedan con plan_estado_pago = aprobado
    $pdo->exec("UPDATE directorio_anuncios SET plan_estado_pago = 'aprobado', plan_aprobado_en = COALESCE(plan_aprobado_en, actualizado_en) WHERE plan_negocio_id IS NOT NULL AND estado = 'aprobado'");

    echo json_encode(['success' => true, 'message' => 'Migración 08 ejecutada']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
