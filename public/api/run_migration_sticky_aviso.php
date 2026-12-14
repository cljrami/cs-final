<?php
header('Content-Type: application/json');
require_once __DIR__ . '/bootstrap.php';

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData);
    $pdo = getDBConnection();
    $pdo->exec("CREATE TABLE IF NOT EXISTS sticky_aviso (
        id INT AUTO_INCREMENT PRIMARY KEY,
        aviso_id INT NOT NULL,
        ciudad_id INT NOT NULL,
        orden INT NOT NULL DEFAULT 0,
        creado_en DATETIME NOT NULL,
        UNIQUE KEY (aviso_id, ciudad_id),
        INDEX (ciudad_id, orden)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo json_encode(['success' => true, 'message' => 'Tabla sticky_aviso creada']);
} catch (Throwable $e) {
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error interno']);
}
