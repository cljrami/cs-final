<?php
// public/api/migrations/avisos-agencia-comentarios.php
// Migración idempotente: crea tabla avisos_agencia_comentarios
header('Content-Type: application/json');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $tableExists = (int)$pdo->prepare("
        SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'avisos_agencia_comentarios'
    ")->fetchColumn();

    if (!$tableExists) {
        $pdo->exec("
            CREATE TABLE `avisos_agencia_comentarios` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `aviso_id` INT NOT NULL,
                `usuario_id` INT NULL,
                `comentario` TEXT NOT NULL,
                `puntuacion` TINYINT NULL,
                `aprobado` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_aviso` (`aviso_id`),
                INDEX `idx_aprobado` (`aprobado`),
                INDEX `idx_usuario` (`usuario_id`),
                FOREIGN KEY (`aviso_id`) REFERENCES `avisos_agencia`(`id`) ON DELETE CASCADE,
                FOREIGN KEY (`usuario_id`) REFERENCES `usuarios`(`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        echo json_encode(['success' => true, 'message' => 'Tabla avisos_agencia_comentarios creada']);
    } else {
        echo json_encode(['success' => true, 'message' => 'Tabla avisos_agencia_comentarios ya existe']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
