<?php
// public/api/admin/agencia-plan-aprobar.php
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData, ['admin', 'superadmin']);
    $pdo = getDBConnection();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $id = isset($input['id']) ? intval($input['id']) : 0;
    $aprobar = isset($input['aprobar']) ? (bool)$input['aprobar'] : true;

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de suscripción no válido']);
        exit;
    }

    $estadoNuevo = $aprobar ? 'activa' : 'rechazada';

    $stmt = $pdo->prepare("UPDATE suscripciones_agencia SET estado = ?, actualizado_en = NOW() WHERE id = ?");
    $stmt->execute([$estadoNuevo, $id]);

    $pagoEstado = $aprobar ? 'verificado' : 'rechazado';
    $pagoStmt = $pdo->prepare("UPDATE pagos_agencia SET estado_pago = ?, actualizado_en = NOW() WHERE suscripcion_id = ?");
    $pagoStmt->execute([$pagoEstado, $id]);
    if ($aprobar) {
        $pdo->prepare("UPDATE suscripciones_agencia SET fecha_aprobacion = NOW(), aprobado_por = ? WHERE id = ?")
            ->execute([(int)($tokenData['id'] ?? 0), $id]);
        // Asignar fecha_fin si no existe, basada en fecha_aprobacion + duracion_dias del plan
        $pdo->prepare("
            UPDATE suscripciones_agencia s
            JOIN planes_agencia p ON p.id = s.plan_agencia_id
            SET s.fecha_fin = DATE_ADD(NOW(), INTERVAL p.duracion_dias DAY)
            WHERE s.id = ? AND s.fecha_fin IS NULL AND p.duracion_dias > 0
        ")->execute([$id]);
    }

    echo json_encode([
        'success' => true,
        'message' => $aprobar ? 'Plan de agencia aprobado correctamente' : 'Plan de agencia rechazado',
    ]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
