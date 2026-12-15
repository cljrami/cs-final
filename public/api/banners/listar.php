<?php
// public/api/banners/listar.php
// Devuelve banners activos para una ubicación y ciudad (o globales).
// Parámetros GET: ubicacion (requerido; valor es la clave de placement), ciudad_id (opcional), ciudad_slug (opcional)
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    require_once __DIR__ . '/../bootstrap.php';
    $pdo = getDBConnection();

    // Asegurar que la tabla exista y tenga las columnas necesarias (idempotente)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS banners (
            id INT PRIMARY KEY AUTO_INCREMENT,
            titulo VARCHAR(100) NOT NULL,
            imagen_url VARCHAR(500) NOT NULL,
            enlace_url VARCHAR(500) NOT NULL,
            ubicacion VARCHAR(50) NOT NULL,
            ciudad_id INT NULL,
            activo TINYINT(1) NOT NULL DEFAULT 1,
            fecha_inicio DATE NOT NULL DEFAULT (CURDATE()),
            fecha_fin DATE NULL DEFAULT NULL,
            impresiones INT NOT NULL DEFAULT 0,
            clics INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ubicacion (ubicacion),
            INDEX idx_ciudad (ciudad_id),
            INDEX idx_activo (activo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Agregar columnas faltantes si la tabla ya existía sin ellas
    $cols = [
        'ubicacion' => "VARCHAR(50) NOT NULL",
        'ciudad_id' => "INT NULL",
        'activo' => "TINYINT(1) NOT NULL DEFAULT 1",
        'fecha_inicio' => "DATE NOT NULL DEFAULT (CURDATE())",
        'fecha_fin' => "DATE NULL DEFAULT NULL",
        'impresiones' => "INT NOT NULL DEFAULT 0",
        'clics' => "INT NOT NULL DEFAULT 0",
    ];
    foreach ($cols as $col => $def) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'banners' AND COLUMN_NAME = ?");
        $chk->execute([$col]);
        if ((int)$chk->fetchColumn() === 0) {
            try {
                $pdo->exec("ALTER TABLE banners ADD COLUMN `$col` $def");
            } catch (Throwable $e) {
                error_log("banners/add column $col: " . $e->getMessage());
            }
        }
    }

    $ubicacion = isset($_GET['ubicacion']) ? trim($_GET['ubicacion']) : '';
    $ciudadId = isset($_GET['ciudad_id']) ? intval($_GET['ciudad_id']) : null;
    $slugCiudad = isset($_GET['ciudad_slug']) ? trim($_GET['ciudad_slug']) : '';

    if ($ubicacion === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ubicacion requerido']);
        exit;
    }

    $sql = "
        SELECT id, titulo, imagen_url, enlace_url, placement AS ubicacion, ciudad_id
        FROM banners
        WHERE estado = 'activo'
          AND placement = ?
          AND fecha_inicio <= CURDATE()
          AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())
    ";
    $params = [$ubicacion];

    // Filtro por ciudad: específica o global (NULL)
    if ($slugCiudad !== '') {
        $sql .= " AND (ciudad_id IS NULL OR ciudad_id = (SELECT id FROM ciudades WHERE slug = ?))";
        $params[] = $slugCiudad;
    } elseif ($ciudadId !== null) {
        $sql .= " AND (ciudad_id IS NULL OR ciudad_id = ?)";
        $params[] = $ciudadId;
    } else {
        // Sin ciudad especificada: solo globales
        $sql .= " AND ciudad_id IS NULL";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $banners = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'banners' => $banners]);
} catch (Throwable $e) {
    error_log("Error banners/listar.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
}
