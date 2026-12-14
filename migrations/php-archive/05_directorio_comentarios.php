<?php
// public/api/migrations/05_directorio_comentarios.php
// Migración idempotente: crea tabla directorio_comentarios
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $check = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'directorio_comentarios'
    ");
    $check->execute();
    $exists = (int)$check->fetchColumn();

    if (!$exists) {
        $pdo->exec("
            CREATE TABLE directorio_comentarios (
                id INT PRIMARY KEY AUTO_INCREMENT,
                aviso_id INT NOT NULL,
                usuario_id INT,
                usuario_nombre VARCHAR(100) NOT NULL,
                usuario_foto VARCHAR(500),
                puntuacion INT NOT NULL DEFAULT 5,
                comentario TEXT NOT NULL,
                aprobado TINYINT(1) DEFAULT 0,
                creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_directorio_comentarios_aviso (aviso_id),
                INDEX idx_directorio_comentarios_aprobado (aprobado),
                FOREIGN KEY (aviso_id) REFERENCES directorio_anuncios(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        echo json_encode([
            'success' => true,
            'message' => 'Tabla directorio_comentarios creada'
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'message' => 'Tabla directorio_comentarios ya existe'
        ]);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
