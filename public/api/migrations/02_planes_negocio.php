<?php
// public/api/migrations/02_planes_negocio.php
// Migración idempotente: crea tabla planes_negocio e inserta planes por defecto
header('Content-Type: application/json');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $check = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planes_negocio'
    ");
    $check->execute();
    $exists = (int)$check->fetchColumn();

    if (!$exists) {
        $pdo->exec("
            CREATE TABLE planes_negocio (
                id INT PRIMARY KEY AUTO_INCREMENT,
                nombre VARCHAR(100) NOT NULL,
                duracion_dias INT NOT NULL DEFAULT 30,
                precio DECIMAL(10,2) DEFAULT 0.00,
                destacada TINYINT(1) DEFAULT 0,
                activo TINYINT(1) DEFAULT 1,
                creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_planes_negocio_activo (activo),
                INDEX idx_planes_negocio_duracion (duracion_dias)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Insertar planes por defecto
        $pdo->exec("
            INSERT INTO planes_negocio (nombre, duracion_dias, precio, destacada) VALUES
            ('Gratis', 30, 0.00, 0),
            ('Destacado', 30, 15.00, 1),
            ('Premium', 60, 30.00, 1)
        ");

        echo json_encode(['success' => true, 'message' => 'Tabla planes_negocio creada y planes insertados']);
    } else {
        echo json_encode(['success' => true, 'message' => 'Tabla planes_negocio ya existe']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}