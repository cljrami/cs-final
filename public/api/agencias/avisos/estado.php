<?php
// public/api/agencias/avisos/estado.php
// POST: cambiar estado de un aviso (pausar/reactivar)
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../../bootstrap.php';

try {
    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Se requiere autenticación de agencia']);
        exit;
    }
    $pdo = getDBConnection();
    $agenciaId = (int)($tokenData['id'] ?? 0);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $avisoId = isset($input['id']) ? intval($input['id']) : 0;
    $estado = isset($input['estado']) ? trim($input['estado']) : '';

    if ($avisoId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de aviso no válido']);
        exit;
    }
    if (!in_array($estado, ['activo','pausado'])) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Estado no válido']);
        exit;
    }

    $checkStmt = $pdo->prepare("SELECT id FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
    $checkStmt->execute([$avisoId, $agenciaId]);
    if (!$checkStmt->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }

    // Reactivar exige plan vigente (pausar siempre se permite)
    if ($estado === 'activo') {
        $planStmt = $pdo->prepare("SELECT id FROM suscripciones_agencia WHERE agencia_id = ? AND estado = 'activa' AND (fecha_fin IS NULL OR fecha_fin >= CURDATE()) ORDER BY creado_en DESC LIMIT 1");
        $planStmt->execute([$agenciaId]);
        if (!$planStmt->fetch()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Tu plan está vencido. Renueva tu plan para reactivar avisos.']);
            exit;
        }
    }

    $stmt = $pdo->prepare("UPDATE avisos_agencia SET estado = ?, actualizado_en = NOW() WHERE id = ? AND agencia_id = ?");
    $stmt->execute([$estado, $avisoId, $agenciaId]);

    echo json_encode(['success' => true, 'message' => 'Estado del aviso actualizado']);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
