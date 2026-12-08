<?php
// public/api/migrations/01_usuarios_negocios.php
// Migración idempotente: crea tabla usuarios_negocios (autenticación separada para directorio)
header('Content-Type: application/json');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $check = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios_negocios'
    ");
    $check->execute();
    $exists = (int)$check->fetchColumn();

    if (!$exists) {
        $pdo->exec("
            CREATE TABLE usuarios_negocios (
                id INT PRIMARY KEY AUTO_INCREMENT,
                nombre VARCHAR(255) NOT NULL,
                email VARCHAR(255) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                telefono VARCHAR(50),
                estado ENUM('activo','inactivo','baneado') DEFAULT 'activo',
                email_verificado TINYINT(1) DEFAULT 0,
                creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_usuarios_negocios_email (email),
                INDEX idx_usuarios_negocios_estado (estado)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        echo json_encode(['success' => true, 'message' => 'Tabla usuarios_negocios creada']);
    } else {
        echo json_encode(['success' => true, 'message' => 'Tabla usuarios_negocios ya existe']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}