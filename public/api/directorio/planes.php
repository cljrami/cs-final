<?php
// public/api/directorio/planes.php
// GET: Listar planes de negocio activos (para seleccionar en Mi Plan)
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        SELECT id, nombre, duracion_dias, precio, destacada, activo, creado_en
        FROM planes_negocio
        WHERE activo = 1
        ORDER BY duracion_dias ASC, precio ASC, id ASC
    ");
    $stmt->execute();
    $planes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'planes' => array_map(function($p) {
            return [
                'id' => (int)$p['id'],
                'nombre' => $p['nombre'],
                'duracion_dias' => (int)$p['duracion_dias'],
                'precio' => (float)$p['precio'],
                'destacada' => (int)$p['destacada'],
                'activo' => (int)$p['activo'],
                'creado_en' => $p['creado_en'],
            ];
        }, $planes),
    ]);
} catch (Throwable $e) {
    error_log("Error directorio/planes.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
