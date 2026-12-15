<?php
// public/api/banners/impresion.php
// Incrementa el contador de impresiones de un banner.
// Acepta JSON {banner_id, placement} (o POST id/banner_id).
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    require_once __DIR__ . '/../bootstrap.php';
    require_once __DIR__ . '/../lib/banners.php';
    $pdo = getDBConnection();

    // Asegurar que la tabla exista (idempotente)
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

    $raw = file_get_contents('php://input');
    $json = $raw !== '' ? json_decode($raw, true) : null;
    $bannerId = 0;
    $placement = '';
    if (is_array($json)) {
        $bannerId = (int)($json['banner_id'] ?? $json['id'] ?? 0);
        $placement = trim((string)($json['placement'] ?? ''));
    }
    if ($bannerId <= 0 && isset($_POST['banner_id'])) {
        $bannerId = intval($_POST['banner_id']);
    }
    if ($bannerId <= 0 && isset($_POST['id'])) {
        $bannerId = intval($_POST['id']);
    }
    if ($placement === '' && isset($_POST['placement'])) {
        $placement = trim((string)$_POST['placement']);
    }
    if ($bannerId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'id requerido']);
        exit;
    }

    $stmt = $pdo->prepare("UPDATE banners SET impresiones = impresiones + 1 WHERE id = ?");
    $stmt->execute([$bannerId]);

    banners_registrar_impresion($bannerId, $placement !== '' ? $placement : 'desconocido');

    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    error_log("Error banners/impresion.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
