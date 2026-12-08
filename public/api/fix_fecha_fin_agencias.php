<?php
// public/api/fix_fecha_fin_agencias.php
// Script temporal de backfill: asigna fecha_fin a suscripciones de agencia
// activas que aún no la tienen. Borrar este archivo después de usarlo.
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

try {
    require_once __DIR__ . '/bootstrap.php';

    $secretKey = $_GET['key'] ?? '';
    if (!hash_equals('agencia_fecha_fin_fix_2026', $secretKey)) {
        try {
            $tokenData = requireAuth();
            $rol = $tokenData['rol'] ?? $tokenData['role'] ?? '';
            if (!in_array($rol, ['admin', 'superadmin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Acceso denegado']);
                exit;
            }
        } catch (Throwable $e) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Clave o autenticación requerida']);
            exit;
        }
    }

    $pdo = getDBConnection();

    // 1) Contar cuántas necesitan corrección (activas sin fecha_fin)
    $countStmt = $pdo->prepare("
        SELECT COUNT(*) as total
        FROM suscripciones_agencia s
        JOIN planes_agencia p ON p.id = s.plan_agencia_id
        WHERE s.estado = 'activa' AND s.fecha_fin IS NULL AND p.duracion_dias > 0
    ");
    $countStmt->execute();
    $total = (int)$countStmt->fetchColumn();

    // 2) Aplicar fecha_fin = fecha_aprobacion + duracion_dias (si tiene fecha_aprobacion)
    //    o fecha_inicio + duracion_dias (como fallback)
    $pdo->beginTransaction();
    try {
        $pdo->prepare("
            UPDATE suscripciones_agencia s
            JOIN planes_agencia p ON p.id = s.plan_agencia_id
            SET s.fecha_fin = DATE_ADD(
                COALESCE(s.fecha_aprobacion, s.fecha_inicio),
                INTERVAL p.duracion_dias DAY
            )
            WHERE s.estado = 'activa' AND s.fecha_fin IS NULL AND p.duracion_dias > 0
        ")->execute();
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    // 3) Contar cuántas quedaron sin fecha_fin
    $countStillNull = $pdo->prepare("
        SELECT COUNT(*) as total
        FROM suscripciones_agencia s
        JOIN planes_agencia p ON p.id = s.plan_agencia_id
        WHERE s.estado = 'activa' AND s.fecha_fin IS NULL
    ");
    $countStillNull->execute();
    $stillNull = (int)$countStillNull->fetchColumn();

    echo json_encode([
        'success' => true,
        'corregidas' => $total,
        'aun_sin_fecha_fin' => $stillNull,
        'mensaje' => $total > 0 ? 'Se asignó fecha_fin a ' . $total . ' suscripción(es) activa(s).' : 'No hubo suscripciones activas sin fecha_fin.'
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
}
