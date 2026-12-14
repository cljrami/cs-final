<?php
// /api/escort/cercanas.php
// Devuelve escorts cercanas/relacionadas para la sección "Te podr├¡a gustar"
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/gira.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$ciudad = isset($_GET['ciudad']) ? trim($_GET['ciudad']) : '';
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 6;

if (!$id) {
    echo json_encode(['success' => false, 'error' => 'ID requerido']);
    exit;
}

try {
    $pdo = getDBConnection();

    $stmt = $pdo->prepare("
        SELECT 
            e.id,
            e.nombre,
            e.edad,
            e.ciudad,
            e.foto_principal,
            e.rating,
            e.total_valoraciones,
            c.nombre as categoria_nombre,
            gc.nombre as gira_ciudad,
            " . gira_activa() . " as gira_activa,
            " . efectiva_ciudad() . " as ciudad_efectiva
        FROM escorts e
        LEFT JOIN categorias c ON e.categoria_id = c.id
        LEFT JOIN ciudades gc ON gc.id = e.gira_ciudad_id
        LEFT JOIN suscripciones s ON s.escort_id = e.id AND s.id = (
            SELECT s2.id FROM suscripciones s2
            JOIN planes p2 ON p2.id = s2.plan_id AND p2.extra_tipo IS NULL
            WHERE s2.escort_id = e.id
            ORDER BY s2.id DESC LIMIT 1
        )
        WHERE e.id != :id
        AND e.activa = 1
        AND e.eliminada = 0
        AND s.fecha_aprobacion IS NOT NULL
        AND s.estado = 'activa'
        AND s.fecha_fin >= CURDATE()
        ORDER BY (e.total_valoraciones > 0) DESC, e.rating DESC, e.total_valoraciones DESC, e.id DESC
        LIMIT :limit
    ");
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $escorts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $result = [];
    foreach ($escorts as $e) {
        $result[] = [
            'id' => (int)$e['id'],
            'nombre' => $e['nombre'],
            'edad' => (int)$e['edad'],
            'ciudad' => $e['ciudad_efectiva'] ?? $e['ciudad'],
            'foto_principal' => $e['foto_principal'] ?? null,
            'rating' => (float)($e['rating'] ?? 0),
            'total_valoraciones' => (int)($e['total_valoraciones'] ?? 0),
            'categoria_nombre' => $e['categoria_nombre'] ?? null,
        ];
    }

    echo json_encode(['success' => true, 'escorts' => $result]);
} catch (Throwable $e) {
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error interno']);
}
