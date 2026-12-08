<?php
// public/api/migrations/09_directorio_plan_negocio_usuario.php
// Migración idempotente: crea tabla directorio_plan_negocio_usuario (selección de plan antes de crear anuncio).
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS directorio_plan_negocio_usuario (
            id INT AUTO_INCREMENT PRIMARY KEY,
            usuario_negocio_id INT NOT NULL,
            plan_negocio_id INT NULL,
            estado_pago VARCHAR(40) NOT NULL DEFAULT 'sin_plan',
            comprobante_url VARCHAR(500) NULL,
            pago_nota TEXT NULL,
            solicitado_en DATETIME NULL,
            aprobado_en DATETIME NULL,
            creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_usuario_plan (usuario_negocio_id),
            INDEX idx_usuario (usuario_negocio_id),
            INDEX idx_plan (plan_negocio_id),
            INDEX idx_estado (estado_pago)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "Tabla directorio_plan_negocio_usuario creada/verificada.\n";

    echo json_encode(['success' => true, 'message' => 'Migración 09 ejecutada']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
