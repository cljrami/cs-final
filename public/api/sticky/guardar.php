<?php
// public/api/sticky/guardar.php
// POST: Guarda el orden de elementos sticky (solo admin)
// Body: { ciudad_id, items: [{tipo, elemento_id, orden}] }
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData);
    $pdo = getDBConnection();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $ciudadId = intval($input['ciudad_id'] ?? 0);
    $items = $input['items'] ?? [];

    if (empty($items)) {
        echo json_encode(['success' => true, 'message' => 'Nada que guardar']);
        exit;
    }

    $pdo->beginTransaction();

    foreach ($items as $item) {
        $tipo = $item['tipo'] ?? '';
        $elementoId = intval($item['elemento_id'] ?? 0);
        $orden = intval($item['orden'] ?? 0);

        if ($tipo === 'escort') {
            // Actualizar en sticky_posiciones
            $stmt = $pdo->prepare("UPDATE sticky_posiciones SET orden = ? WHERE escort_id = ? AND ciudad_id = ?");
            $stmt->execute([$orden, $elementoId, $ciudadId]);
        } elseif ($tipo === 'aviso') {
            // Actualizar en sticky_aviso
            $stmt = $pdo->prepare("UPDATE sticky_aviso SET orden = ? WHERE aviso_id = ? AND ciudad_id = ?");
            $stmt->execute([$orden, $elementoId, $ciudadId]);
        }
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Orden guardado']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Error sticky/guardar.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
