<?php
// public/api/agencias/pagos.php
// GET: listar pagos de la agencia autenticada
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Se requiere autenticación de agencia']);
        exit;
    }
    $pdo = getDBConnection();
    $agenciaId = (int)($tokenData['id'] ?? 0);

    $stmt = $pdo->prepare("
        SELECT p.*, pa.nombre as plan_nombre, pa.moneda as plan_moneda
        FROM pagos_agencia p
        JOIN planes_agencia pa ON pa.id = p.plan_agencia_id
        WHERE p.agencia_id = ?
        ORDER BY p.creado_en DESC
    ");
    $stmt->execute([$agenciaId]);
    $pagos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'pagos' => $pagos]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
