<?php
// public/api/migrations/06_directorio_categorias.php
// Migración idempotente: crea tabla directorio_categorias y seed inicial
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $check = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'directorio_categorias'
    ");
    $check->execute();
    $exists = (int)$check->fetchColumn();

    if (!$exists) {
        $pdo->exec("
            CREATE TABLE directorio_categorias (
                id INT PRIMARY KEY AUTO_INCREMENT,
                nombre VARCHAR(100) NOT NULL,
                slug VARCHAR(100) NOT NULL UNIQUE,
                descripcion VARCHAR(255) DEFAULT NULL,
                icono VARCHAR(50) NOT NULL DEFAULT 'fa-tag',
                color VARCHAR(20) NOT NULL DEFAULT '#6366f1',
                orden INT NOT NULL DEFAULT 0,
                activa TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_directorio_categorias_slug (slug),
                INDEX idx_directorio_categorias_activa (activa),
                INDEX idx_directorio_categorias_orden (orden)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    $seed = [
        ['nombre'=>'Motel','slug'=>'motel','icono'=>'fa-bed','color'=>'#ff3b30','orden'=>1,'activa'=>1],
        ['nombre'=>'Sauna','slug'=>'sauna','icono'=>'fa-hot-tub','color'=>'#64d2ff','orden'=>2,'activa'=>1],
        ['nombre'=>'Night Club','slug'=>'night_club','icono'=>'fa-glass-cheers','color'=>'#ff9500','orden'=>3,'activa'=>1],
        ['nombre'=>'Discoteca','slug'=>'discoteca','icono'=>'fa-music','color'=>'#ff9500','orden'=>4,'activa'=>1],
        ['nombre'=>'Sex Shop','slug'=>'sex_shop','icono'=>'fa-heart','color'=>'#ff2d55','orden'=>5,'activa'=>1],
        ['nombre'=>'Bar','slug'=>'bar','icono'=>'fa-beer','color'=>'#0a84ff','orden'=>6,'activa'=>1],
        ['nombre'=>'Masaje','slug'=>'masaje','icono'=>'fa-hands','color'=>'#64d2ff','orden'=>7,'activa'=>1],
        ['nombre'=>'Otro','slug'=>'otro','icono'=>'fa-store','color'=>'#64748b','orden'=>8,'activa'=>1],
    ];

    $insertados = 0;
    foreach ($seed as $cat) {
        $ins = $pdo->prepare("
            INSERT IGNORE INTO directorio_categorias (nombre, slug, descripcion, icono, color, orden, activa)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([$cat['nombre'], $cat['slug'], '', $cat['icono'], $cat['color'], $cat['orden'], $cat['activa']]);
        $insertados += (int)$ins->rowCount();
    }

    echo json_encode([
        'success' => true,
        'message' => $exists ? 'Tabla directorio_categorias ya existe' : 'Tabla directorio_categorias creada',
        'tabla_creada' => !$exists,
        'categorias_insertadas' => $insertados,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
    ]);
}
