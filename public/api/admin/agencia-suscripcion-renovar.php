<?php
// public/api/admin/agencia-suscripcion-renovar.php
// POST: extiende o hace permanente la suscripción de una agencia.
// Body: { suscripcion_id, dias?, permanente? }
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

    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $suscripcionId = (int)($input['suscripcion_id'] ?? 0);
    $permanente = !empty($input['permanente']);
    $dias = (int)($input['dias'] ?? 0);

    if ($suscripcionId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de suscripción no válido']);
        exit;
    }
    if (!$permanente && ($dias < 1 || $dias > 3650)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Indica una cantidad de días entre 1 y 3650']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT id, agencia_id, plan_agencia_id, estado, fecha_fin FROM suscripciones_agencia WHERE id = ? LIMIT 1");
    $stmt->execute([$suscripcionId]);
    $sn = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$sn) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Suscripción no encontrada']);
        exit;
    }

    if ($permanente) {
        $pdo->prepare("UPDATE suscripciones_agencia SET estado = 'activa', fecha_fin = NULL, actualizado_en = NOW() WHERE id = ?")
            ->execute([$suscripcionId]);
    } else {
        // Suma días desde el vencimiento actual (o desde hoy si ya venció)
        $pdo->prepare("
            UPDATE suscripciones_agencia
            SET estado = 'activa',
                fecha_fin = DATE_ADD(GREATEST(COALESCE(fecha_fin, CURDATE()), CURDATE()), INTERVAL ? DAY),
                actualizado_en = NOW()
            WHERE id = ?
        ")->execute([$dias, $suscripcionId]);
    }

    $stmt = $pdo->prepare("SELECT estado, fecha_fin FROM suscripciones_agencia WHERE id = ?");
    $stmt->execute([$suscripcionId]);
    $nueva = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    // Auditoría (best-effort)
    try {
        $pdo->prepare("
            INSERT INTO logs_auditoria (usuario_id, escort_id, accion, tabla_afectada, registro_id, datos_anteriores, datos_nuevos, ip_address)
            VALUES (?, NULL, 'renovar_suscripcion_agencia', 'suscripciones_agencia', ?, ?, ?, ?)
        ")->execute([
            (int)($tokenData['id'] ?? 0),
            $suscripcionId,
            json_encode(['estado' => $sn['estado'], 'fecha_fin' => $sn['fecha_fin']]),
            json_encode([
                'agencia_id' => (int)$sn['agencia_id'],
                'estado' => $nueva['estado'] ?? 'activa',
                'fecha_fin' => $nueva['fecha_fin'] ?? null,
                'permanente' => $permanente,
                'dias' => $permanente ? null : $dias,
            ]),
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        error_log('renovar suscripción agencia auditoría: ' . $e->getMessage());
    }

    echo json_encode([
        'success' => true,
        'message' => $permanente ? 'Suscripción marcada como permanente' : 'Suscripción extendida ' . $dias . ' días',
        'suscripcion_id' => $suscripcionId,
        'estado' => $nueva['estado'] ?? 'activa',
        'fecha_fin' => $nueva['fecha_fin'] ?? null,
    ]);
    exit;
} catch (Throwable $e) {
    error_log('Error agencia-suscripcion-renovar.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
