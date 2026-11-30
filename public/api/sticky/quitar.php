<?php
// public/api/sticky/quitar.php
// POST: Quita sticky de un elemento (solo admin)
// Body: { tipo: 'escort'|'aviso', elemento_id, ciudad_id }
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
    $tipo = $input['tipo'] ?? '';
    $elementoId = intval($input['elemento_id'] ?? 0);
    $ciudadId = intval($input['ciudad_id'] ?? 0);

    if (!in_array($tipo, ['escort', 'aviso']) || $elementoId <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
        exit;
    }

    if ($tipo === 'escort') {
        $stmt = $pdo->prepare("DELETE FROM sticky_posiciones WHERE escort_id = ? AND ciudad_id = ?");
        $stmt->execute([$elementoId, $ciudadId]);
    } elseif ($tipo === 'aviso') {
        $stmt = $pdo->prepare("DELETE FROM sticky_aviso WHERE aviso_id = ? AND ciudad_id = ?");
        $stmt->execute([$elementoId, $ciudadId]);
    }

    echo json_encode(['success' => true, 'message' => 'Sticky quitado']);
} catch (Throwable $e) {
    error_log("Error sticky/quitar.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
