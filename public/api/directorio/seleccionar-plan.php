<?php
// public/api/directorio/seleccionar-plan.php
// POST: Seleccionar plan del negocio autenticado (antes o después de crear anuncio)
// Body: { plan_id }
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $payload = requireNegocioAuth();
    $pdo = getDBConnection();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $planId = (int)($input['plan_id'] ?? null);

    if (!$planId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'plan_id requerido']);
        exit;
    }

    // Validar plan activo
    $stmtPlan = $pdo->prepare("SELECT id, nombre, duracion_dias, precio FROM planes_negocio WHERE id = ? AND activo = 1");
    $stmtPlan->execute([$planId]);
    $plan = $stmtPlan->fetch(PDO::FETCH_ASSOC);
    if (!$plan) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Plan no válido']);
        exit;
    }

    // Buscar anuncio del usuario (si existe)
    $stmtAnn = $pdo->prepare("SELECT id, estado, plan_negocio_id, fecha_expiracion FROM directorio_anuncios WHERE usuario_negocio_id = ? ORDER BY creado_en DESC LIMIT 1");
    $stmtAnn->execute([$payload['id']]);
    $anuncio = $stmtAnn->fetch(PDO::FETCH_ASSOC);
    $tieneAnuncio = (bool)$anuncio;
    // NULL (no 0): anuncio_id tiene FK a directorio_anuncios y 0 viola la constraint
    $anuncioId = $tieneAnuncio ? (int)$anuncio['id'] : null;
    $estadoActual = $tieneAnuncio ? $anuncio['estado'] : null;
    $planIdActual = $tieneAnuncio ? (int)($anuncio['plan_negocio_id'] ?? 0) : 0;
    $fechaExp = $tieneAnuncio ? ($anuncio['fecha_expiracion'] ?? null) : null;

    // Si hay anuncio: bloquear si ya hay un plan asignado y no ha vencido
    if ($tieneAnuncio) {
        $expirado = false;
        if (!empty($fechaExp)) {
            $ahora = new DateTime();
            $fechaFin = new DateTime($fechaExp);
            $expirado = $ahora > $fechaFin && $estadoActual === 'aprobado';
        }
        if ($planIdActual > 0 && !$expirado) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Ya tienes un plan activo. Podrás seleccionar otro cuando venza.']);
            exit;
        }
    } else {
        // Sin anuncio: consultar tabla auxiliar de selección de plan
        $stmtAux = $pdo->prepare("SELECT id, plan_negocio_id, estado_pago FROM directorio_plan_negocio_usuario WHERE usuario_negocio_id = ?");
        $stmtAux->execute([$payload['id']]);
        $aux = $stmtAux->fetch(PDO::FETCH_ASSOC);
        if ($aux && $aux['estado_pago'] === 'aprobado' && (int)$aux['plan_negocio_id'] > 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Ya tienes un plan aprobado. Ve a Crear Anuncio para continuar.']);
            exit;
        }
    }

    // Al seleccionar plan sobre un anuncio existente, mantener su estado actual
    // (no despublicar). El plan de pago se actualiza a pendiente_comprobante y
    // requiere aprobación de administrador, pero el anuncio aprobado sigue visible.
    $nuevoEstadoAnuncio = $tieneAnuncio ? $estadoActual : null;

    // Todo o nada: evita dejar el plan a medias en la tabla auxiliar si falla
    // la suscripción o el pago.
    $pdo->beginTransaction();

    if ($tieneAnuncio) {
        // Guardar en columnas del anuncio (compatibilidad) y en tabla auxiliar
        $pdo->prepare("UPDATE directorio_anuncios SET plan_negocio_id = ?, estado = ?, plan_estado_pago = 'pendiente_comprobante', plan_comprobante_url = NULL, plan_pago_nota = NULL, plan_solicitado_en = NOW(), plan_aprobado_en = NULL, actualizado_en = NOW() WHERE id = ? AND usuario_negocio_id = ?")
            ->execute([$planId, $nuevoEstadoAnuncio, $anuncioId, $payload['id']]);
    }

    // Upsert en tabla auxiliar de selección de plan
    $pdo->prepare("
        INSERT INTO directorio_plan_negocio_usuario (usuario_negocio_id, plan_negocio_id, estado_pago, comprobante_url, pago_nota, solicitado_en, aprobado_en, actualizado_en)
        VALUES (?, ?, 'pendiente_comprobante', NULL, NULL, NOW(), NULL, NOW())
        ON DUPLICATE KEY UPDATE plan_negocio_id = VALUES(plan_negocio_id), estado_pago = 'pendiente_comprobante', comprobante_url = NULL, pago_nota = NULL, solicitado_en = NOW(), aprobado_en = NULL, actualizado_en = NOW()
    ")->execute([$payload['id'], $planId]);

    // --- Modelo suscripción + pago (historial tipo agencias) ---
    $usuarioId = (int)$payload['id'];

    // Obtener id de fila auxiliar actual para vincular anuncio si aplica
    $stmtAuxId = $pdo->prepare("SELECT id FROM directorio_plan_negocio_usuario WHERE usuario_negocio_id = ?");
    $stmtAuxId->execute([$usuarioId]);
    $auxIdRow = $stmtAuxId->fetch(PDO::FETCH_ASSOC);
    $auxId = $auxIdRow ? (int)($auxIdRow['id'] ?? 0) : 0;

    // Mantener una sola suscripción pendiente/comprobante_subido por negocio:
    // si existe una vigente, la reutiliza (cambia plan); si no, crea nueva.
    $stmtSn = $pdo->prepare("
        SELECT id FROM suscripciones_negocio
        WHERE usuario_negocio_id = ? AND estado IN ('pendiente_comprobante','comprobante_subido')
        ORDER BY creado_en DESC LIMIT 1
    ");
    $stmtSn->execute([$usuarioId]);
    $snExist = $stmtSn->fetch(PDO::FETCH_ASSOC);

    if ($snExist) {
        $snId = (int)$snExist['id'];
        $pdo->prepare("
            UPDATE suscripciones_negocio
            SET plan_negocio_id = ?, estado = 'pendiente_comprobante', comprobante_url = NULL,
                motivo_rechazo = NULL, notas_admin = NULL, fecha_aprobacion = NULL,
                fecha_fin = NULL, aprobado_por = NULL, rechazado_por = NULL,
                anuncio_id = COALESCE(anuncio_id, ?), actualizado_en = NOW()
            WHERE id = ?
        ")->execute([$planId, $anuncioId, $snId]);
    } else {
        $pdo->prepare("
            INSERT INTO suscripciones_negocio (
                usuario_negocio_id, plan_negocio_id, anuncio_id, estado, comprobante_url,
                fecha_solicitud, fecha_aprobacion, fecha_fin, aprobado_por, rechazado_por, actualizado_en
            ) VALUES (?, ?, ?, 'pendiente_comprobante', NULL, NOW(), NULL, NULL, NULL, NULL, NOW())
        ")->execute([$usuarioId, $planId, $anuncioId]);
        $snId = (int)$pdo->lastInsertId();
    }

    // Pago asociado a la suscripción (pendiente). Reutiliza el pago pendiente
    // existente para no duplicar filas al cambiar de plan repetidamente.
    $stmtPago = $pdo->prepare("
        SELECT id FROM pagos_negocio
        WHERE suscripcion_negocio_id = ? AND estado_pago = 'pendiente'
        ORDER BY creado_en DESC, id DESC LIMIT 1
    ");
    $stmtPago->execute([$snId]);
    $pagoExist = $stmtPago->fetch(PDO::FETCH_ASSOC);
    if ($pagoExist) {
        $pdo->prepare("
            UPDATE pagos_negocio
            SET monto = ?, comprobante_url = NULL, notas = NULL, actualizado_en = NOW()
            WHERE id = ?
        ")->execute([(float)$plan['precio'], (int)$pagoExist['id']]);
    } else {
        $pdo->prepare("
            INSERT INTO pagos_negocio (
                suscripcion_negocio_id, usuario_negocio_id, monto, moneda, metodo_pago,
                estado_pago, comprobante_url, notas, creado_en, actualizado_en
            ) VALUES (?, ?, ?, 'CLP', 'transferencia', 'pendiente', NULL, NULL, NOW(), NOW())
        ")->execute([$snId, $usuarioId, (float)$plan['precio']]);
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Plan seleccionado correctamente',
        'anuncio' => [
            'id' => $anuncioId,
            'plan_negocio_id' => $planId,
            'plan_nombre' => $plan['nombre'],
            'duracion_dias' => (int)$plan['duracion_dias'],
            'precio' => (float)$plan['precio'],
            'estado' => $nuevoEstadoAnuncio,
            'plan_estado_pago' => 'pendiente_comprobante',
        ],
        'suscripcion_id' => $snId,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Error directorio/seleccionar-plan.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
