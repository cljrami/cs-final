<?php
// public/api/migrations/03_directorio_anuncios.php
// Migración idempotente: crea tabla directorio_anuncios con FKs a usuarios_negocios, planes_negocio y ciudades
header('Content-Type: application/json');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $check = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'directorio_anuncios'
    ");
    $check->execute();
    $exists = (int)$check->fetchColumn();

    if (!$exists) {
        $pdo->exec("
            CREATE TABLE directorio_anuncios (
                id INT PRIMARY KEY AUTO_INCREMENT,
                usuario_negocio_id INT NOT NULL,
                plan_negocio_id INT NOT NULL DEFAULT 1,
                nombre_negocio VARCHAR(255) NOT NULL,
                slug VARCHAR(255) NOT NULL UNIQUE,
                categoria VARCHAR(100) NOT NULL,
                ciudad_id INT,
                descripcion TEXT,
                telefono VARCHAR(50),
                whatsapp VARCHAR(50),
                web VARCHAR(255),
                instagram VARCHAR(255),
                logo_url VARCHAR(500),
                estado ENUM('pendiente','aprobado','rechazado','expirado','eliminado') DEFAULT 'pendiente',
                motivo_rechazo TEXT NULL,
                fecha_expiracion DATE NULL,
                creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_directorio_anuncios_usuario (usuario_negocio_id),
                INDEX idx_directorio_anuncios_estado (estado),
                INDEX idx_directorio_anuncios_slug (slug),
                INDEX idx_directorio_anuncios_fecha_fin (fecha_expiracion),
                INDEX idx_directorio_anuncios_categoria (categoria),
                INDEX idx_directorio_anuncios_ciudad (ciudad_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        echo json_encode(['success' => true, 'message' => 'Tabla directorio_anuncios creada']);
    } else {
        echo json_encode(['success' => true, 'message' => 'Tabla directorio_anuncios ya existe']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}