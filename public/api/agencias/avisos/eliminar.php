<?php
// public/api/agencias/avisos/eliminar.php
// DELETE: eliminar un aviso de la agencia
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

    if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $avisoId = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if ($avisoId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de aviso no válido']);
        exit;
    }

    $checkStmt = $pdo->prepare("SELECT id FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
    $checkStmt->execute([$avisoId, $agenciaId]);
    if (!$checkStmt->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }

    $stmt = $pdo->prepare("DELETE FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
    $stmt->execute([$avisoId, $agenciaId]);

    echo json_encode(['success' => true, 'message' => 'Aviso eliminado']);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
