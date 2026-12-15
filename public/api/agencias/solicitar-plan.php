<?php
// public/api/agencias/solicitar-plan.php
// POST: solicitar un plan de agencia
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

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $planId = isset($input['plan_id']) ? intval($input['plan_id']) : 0;
    $metodoPago = isset($input['metodo_pago']) ? trim((string)$input['metodo_pago']) : 'transferencia';
    $notas = isset($input['notas']) ? trim((string)$input['notas']) : '';
    $comprobante = isset($input['comprobante']) ? $input['comprobante'] : ($input['comprobante_pago'] ?? '');

    if ($planId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Plan no válido']);
        exit;
    }

    $planStmt = $pdo->prepare("SELECT * FROM planes_agencia WHERE id = ? AND activo = 1");
    $planStmt->execute([$planId]);
    $plan = $planStmt->fetch(PDO::FETCH_ASSOC);
    if (!$plan) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Plan no encontrado']);
        exit;
    }

    // Verificar si ya tiene suscripción activa o pendiente
    $susStmt = $pdo->prepare("SELECT id, estado FROM suscripciones_agencia WHERE agencia_id = ? AND estado IN ('pendiente','pendiente_aprobacion','activa','pausada') ORDER BY creado_en DESC LIMIT 1");
    $susStmt->execute([$agenciaId]);
    $existing = $susStmt->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        http_response_code(409);
        $mensaje = $existing['estado'] === 'activa' ? 'Ya tienes un plan activo' : 'Ya tienes una solicitud de plan pendiente';
        echo json_encode(['success' => false, 'error' => $mensaje]);
        exit;
    }

    $pdo->beginTransaction();

    $estadoNueva = 'pendiente_aprobacion';
    $duracionDias = (int)($plan['duracion_dias'] ?? 0);
    // Duración 0 = permanente: se guarda sin fecha de vencimiento
    $fechaFinSql = $duracionDias > 0 ? "DATE_ADD(NOW(), INTERVAL ? DAY)" : "NULL";
    $insertStmt = $pdo->prepare("
        INSERT INTO suscripciones_agencia (agencia_id, plan_agencia_id, fecha_inicio, fecha_fin, estado, creado_en, actualizado_en)
        VALUES (?, ?, NOW(), $fechaFinSql, ?, NOW(), NOW())
    ");
    $paramsInsert = [$agenciaId, $planId];
    if ($duracionDias > 0) {
        $paramsInsert[] = $duracionDias;
    }
    $paramsInsert[] = $estadoNueva;
    $insertStmt->execute($paramsInsert);
    $newId = (int)$pdo->lastInsertId();

    $comprobantePath = '';
    if (is_string($comprobante)) {
        $comprobantePath = trim($comprobante);
        if (!preg_match('#^(?:/|uploads/|https?://)#i', $comprobantePath)) {
            $comprobantePath = '';
        }
    }

    $pagoStmt = $pdo->prepare("
        INSERT INTO pagos_agencia
        (agencia_id, suscripcion_id, plan_agencia_id, concepto, monto, moneda, metodo_pago, estado_pago, comprobante_url, notas, creado_en, actualizado_en)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'pendiente', ?, ?, NOW(), NOW())
    ");
    $pagoStmt->execute([
        $agenciaId,
        $newId,
        $planId,
        'Plan ' . $plan['nombre'],
        $plan['precio'],
        $plan['moneda'] ?: 'CLP',
        $metodoPago,
        $comprobantePath !== '' ? $comprobantePath : null,
        $notas !== '' ? $notas : null,
    ]);

    // Notificación al admin
    $notif = $pdo->prepare("INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, url) VALUES (NULL, 'sistema', ?, ?, '/admin/suscripciones-agencia')");
    $notif->execute([
        'Nueva solicitud de plan de agencia: ' . $plan['nombre'],
        'Agencia ID ' . $agenciaId . '. Plan: ' . $plan['nombre']
    ]);

    $pdo->commit();

    try {
        require_once __DIR__ . '/../mail.php';
        $agenciaInfo = [];
        try {
            $infoStmt = $pdo->prepare("SELECT nombre, email FROM agencias WHERE id = ? LIMIT 1");
            $infoStmt->execute([$agenciaId]);
            $agenciaInfo = $infoStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('solicitar-plan.php info agencia error: ' . $e->getMessage());
        }
        notificarAccionAgencia('pagos_agencia', $agenciaId, 'Nueva solicitud de plan de agencia', [
            'Agencia' => $agenciaInfo['nombre'] ?? ('ID ' . $agenciaId),
            'Email' => $agenciaInfo['email'] ?? 'No disponible',
            'Plan' => $plan['nombre'],
            'Monto' => number_format((float)$plan['precio'], 0, ',', '.') . ' ' . ($plan['moneda'] ?: 'CLP'),
            'Método de pago' => $metodoPago !== '' ? $metodoPago : 'No informado',
            'Comprobante' => $comprobantePath !== '' ? 'Sí' : 'No',
            'Notas' => $notas !== '' ? $notas : 'Sin notas',
            'Panel' => SITE_URL . '/admin/suscripciones-agencia',
        ]);
    } catch (Throwable $e) {
        error_log('solicitar-plan.php email admin error: ' . $e->getMessage());
    }

    echo json_encode([
        'success' => true,
        'message' => 'Solicitud de plan enviada. Está pendiente de aprobación por el administrador.',
        'suscripcion' => [
            'id' => $newId,
            'plan_id' => $planId,
            'plan_nombre' => $plan['nombre'],
            'estado' => $estadoNueva
        ]
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
