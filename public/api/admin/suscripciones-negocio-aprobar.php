<?php
// public/api/admin/suscripciones-negocio-aprobar.php
// POST: Aprueba/rechaza la suscripción de plan de un negocio
// Body: { id: suscripcion_id, accion: 'aprobar'|'rechazar', motivo?: string }
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../mail.php';

try {
    $payload = requireAuth();
    requireAdminRole($payload, ['admin', 'superadmin']);
    $pdo = getDBConnection();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $id = (int)($input['id'] ?? 0);
    $accion = trim($input['accion'] ?? '');
    $motivo = trim($input['motivo'] ?? '');

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de suscripción no válido']);
        exit;
    }

    if (!in_array($accion, ['aprobar', 'rechazar'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Acción debe ser "aprobar" o "rechazar"']);
        exit;
    }

    if ($accion === 'rechazar' && $motivo === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'El motivo es obligatorio al rechazar']);
        exit;
    }

    // Verificar que exista la suscripción y su estado actual
    $stmt = $pdo->prepare("
        SELECT s.id, s.usuario_negocio_id, s.plan_negocio_id, s.anuncio_id, s.estado, s.fecha_aprobacion, p.duracion_dias,
               u.nombre AS negocio_nombre, u.email AS negocio_email
        FROM suscripciones_negocio s
        LEFT JOIN usuarios_negocios u ON u.id = s.usuario_negocio_id
        LEFT JOIN planes_negocio p ON p.id = s.plan_negocio_id
        WHERE s.id = ?
    ");
    $stmt->execute([$id]);
    $sn = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$sn) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Suscripción de negocio no encontrada']);
        exit;
    }

    if ($sn['fecha_aprobacion'] !== null && $sn['estado'] === 'aprobado') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Esta suscripción ya fue aprobada']);
        exit;
    }

    $adminId = (int)($payload['id'] ?? 0);
    $nuevoEstado = ($accion === 'aprobar') ? 'aprobado' : 'rechazado';
    $fechaAprobacion = ($accion === 'aprobar') ? 'NOW()' : 'NULL';
    $fechaFin = ($accion === 'aprobar') ? "DATE_ADD(NOW(), INTERVAL " . (int)($sn['duracion_dias'] ?? 0) . " DAY)" : 'NULL';

    $pdo->beginTransaction();

    // Actualizar suscripción
    $pdo->prepare("
        UPDATE suscripciones_negocio
        SET estado = ?, motivo_rechazo = ?, notas_admin = ?,
            fecha_aprobacion = IF(? = 'aprobar', NOW(), NULL),
            fecha_fin = IF(? = 'aprobar', " . $fechaFin . ", NULL),
            aprobado_por = IF(? = 'aprobar', ?, NULL),
            rechazado_por = IF(? = 'rechazar', ?, NULL),
            actualizado_en = NOW()
        WHERE id = ?
    ")->execute([
        $nuevoEstado,
        $accion === 'rechazar' ? $motivo : null,
        $accion === 'rechazar' ? $motivo : null,
        $accion,
        $accion,
        $accion,
        $adminId,
        $accion,
        $adminId,
        $id,
    ]);

    // Actualizar el último pago de la suscripción o crearlo si no existe
    $pagoEstado = $accion === 'aprobar' ? 'verificado' : 'rechazado';
    $stmtPago = $pdo->prepare("
        SELECT id FROM pagos_negocio
        WHERE suscripcion_negocio_id = ?
        ORDER BY creado_en DESC, id DESC LIMIT 1
    ");
    $stmtPago->execute([$id]);
    $pagoRow = $stmtPago->fetch(PDO::FETCH_ASSOC);
    if ($pagoRow) {
        $pdo->prepare("
            UPDATE pagos_negocio
            SET estado_pago = ?, notas = ?, actualizado_en = NOW()
            WHERE id = ?
        ")->execute([$pagoEstado, $accion === 'rechazar' ? $motivo : null, (int)$pagoRow['id']]);
    } else {
        $pdo->prepare("
            INSERT INTO pagos_negocio (
                suscripcion_negocio_id, usuario_negocio_id, monto, moneda, metodo_pago,
                estado_pago, comprobante_url, notas, creado_en, actualizado_en
            )
            SELECT s.id, s.usuario_negocio_id, COALESCE(p.precio,0), 'CLP', 'transferencia',
                   ?, s.comprobante_url, ?, NOW(), NOW()
            FROM suscripciones_negocio s
            LEFT JOIN planes_negocio p ON p.id = s.plan_negocio_id
            WHERE s.id = ?
        ")->execute([$pagoEstado, $accion === 'rechazar' ? $motivo : null, $id]);
    }

    // Espejo de compatibilidad en tabla auxiliar y columnas del anuncio (si existe)
    if ($sn['usuario_negocio_id']) {
        $pdo->prepare("
            UPDATE directorio_plan_negocio_usuario
            SET estado_pago = ?, pago_nota = ?, aprobado_en = IF(? = 'aprobar', NOW(), NULL), actualizado_en = NOW()
            WHERE usuario_negocio_id = ?
        ")->execute([
            $nuevoEstado,
            $accion === 'rechazar' ? $motivo : null,
            $accion,
            (int)$sn['usuario_negocio_id'],
        ]);
    }

    $anuncioId = (int)($sn['anuncio_id'] ?? 0);
    if ($anuncioId <= 0 && $sn['usuario_negocio_id']) {
        $pdo->prepare("
            INSERT INTO directorio_anuncios (usuario_negocio_id, plan_negocio_id, nombre_negocio, slug, categoria, ciudad_id, estado, creado_en, actualizado_en)
            VALUES (?, ?, (SELECT nombre FROM usuarios_negocios WHERE id = ?),
                    (SELECT slug FROM usuarios_negocios WHERE id = ?), 'otro', NULL, 'pendiente', NOW(), NOW())
        ")->execute([(int)$sn['usuario_negocio_id'], (int)($sn['plan_negocio_id'] ?? 0), (int)$sn['usuario_negocio_id'], (int)$sn['usuario_negocio_id']]);
        $anuncioId = $pdo->lastInsertId();
        $pdo->prepare("UPDATE suscripciones_negocio SET anuncio_id = ?, actualizado_en = NOW() WHERE id = ?")
            ->execute([$anuncioId, $id]);
    } elseif ($anuncioId <= 0) {
        $anuncioId = 0;
    }

    if ($anuncioId > 0) {
        $pdo->prepare("
            UPDATE directorio_anuncios
            SET plan_estado_pago = ?, plan_pago_nota = ?, plan_aprobado_en = IF(? = 'aprobar', NOW(), NULL),
                fecha_expiracion = IF(? = 'aprobar', DATE_ADD(CURDATE(), INTERVAL ? DAY), fecha_expiracion),
                actualizado_en = NOW()
            WHERE id = ?
        ")->execute([
            $nuevoEstado,
            $accion === 'rechazar' ? $motivo : null,
            $accion,
            $accion,
            (int)($sn['duracion_dias'] ?? 0),
            $anuncioId,
        ]);
    }

    // Correo al negocio (no bloquea)
    try {
        if ($accion === 'aprobar') {
            if (function_exists('sendNegocioPlanAprobado')) sendNegocioPlanAprobado((int)$sn['usuario_negocio_id']);
        } else {
            if (function_exists('sendNegocioPlanRechazado')) sendNegocioPlanRechazado((int)$sn['usuario_negocio_id'], $motivo);
        }
    } catch (Throwable $e) {
        error_log('suscripciones-negocio-aprobar email: ' . $e->getMessage());
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Suscripción de negocio ' . ($accion === 'aprobar' ? 'aprobada' : 'rechazada') . ' correctamente',
        'suscripcion' => [
            'id' => $id,
            'estado' => $nuevoEstado,
            'negocio' => [
                'id' => (int)$sn['usuario_negocio_id'],
                'nombre' => $sn['negocio_nombre'],
                'email' => $sn['negocio_email'],
            ],
        ],
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error suscripciones-negocio-aprobar.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
