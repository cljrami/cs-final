<?php
// public/api/directorio/mi-plan.php
// GET: Estado del plan del negocio autenticado (suscripción principal o fallback anuncio/aux)
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $payload = requireNegocioAuth();
    $pdo = getDBConnection();

    $usuarioId = (int)$payload['id'];

    // Fuente principal: suscripción más reciente (modelo tipo agencias)
    $stmtSn = $pdo->prepare("
        SELECT s.id, s.plan_negocio_id, s.estado, s.comprobante_url, s.motivo_rechazo, s.notas_admin,
               s.fecha_solicitud, s.fecha_aprobacion, s.fecha_fin, s.aprobado_por, s.rechazado_por,
               s.creado_en, s.actualizado_en, s.anuncio_id,
               p.nombre AS plan_nombre, p.duracion_dias, p.precio, p.destacada, p.max_fotos, p.max_videos
        FROM suscripciones_negocio s
        LEFT JOIN planes_negocio p ON p.id = s.plan_negocio_id
        WHERE s.usuario_negocio_id = ?
        ORDER BY s.creado_en DESC
        LIMIT 1
    ");
    $stmtSn->execute([$usuarioId]);
    $sn = $stmtSn->fetch(PDO::FETCH_ASSOC);

    // Fallback: anuncio del usuario (compat)
    $stmtAnn = $pdo->prepare("
        SELECT da.id, da.nombre_negocio, da.estado, da.plan_negocio_id, da.fecha_expiracion,
               da.plan_estado_pago, da.plan_comprobante_url, da.plan_solicitado_en, da.plan_aprobado_en,
               p.nombre AS plan_nombre, p.duracion_dias, p.precio, p.destacada, p.max_fotos, p.max_videos
        FROM directorio_anuncios da
        LEFT JOIN planes_negocio p ON p.id = da.plan_negocio_id
        WHERE da.usuario_negocio_id = ?
        ORDER BY da.creado_en DESC
        LIMIT 1
    ");
    $stmtAnn->execute([$usuarioId]);
    $anuncio = $stmtAnn->fetch(PDO::FETCH_ASSOC);

    // Fallback: tabla auxiliar (compat, cuando no hay anuncio ni suscripción)
    $stmtAux = $pdo->prepare("
        SELECT plan_negocio_id, estado_pago, comprobante_url, solicitado_en, aprobado_en,
               p.nombre AS plan_nombre, p.duracion_dias, p.precio, p.destacada, p.max_fotos, p.max_videos
        FROM directorio_plan_negocio_usuario u
        LEFT JOIN planes_negocio p ON p.id = u.plan_negocio_id
        WHERE u.usuario_negocio_id = ?
    ");
    $stmtAux->execute([$usuarioId]);
    $aux = $stmtAux->fetch(PDO::FETCH_ASSOC);

    // Sin nada: negocio nuevo sin plan
    if (!$sn && !$anuncio && !$aux) {
        echo json_encode([
            'success' => true,
            'tiene_anuncio' => false,
            'tiene_plan' => false,
            'expirado' => false,
            'puede_cambiar_plan' => true,
            'puede_gestionar_anuncio' => false,
            'plan_estado_pago' => null,
            'plan_comprobante_url' => null,
            'plan_solicitado_en' => null,
            'plan_aprobado_en' => null,
            'anuncio_id' => null,
            'nombre_negocio' => null,
            'estado' => null,
            'plan' => [
                'id' => null,
                'nombre' => null,
                'duracion_dias' => null,
                'precio' => null,
                'destacada' => 0,
            ],
            'fecha_expiracion' => null,
            'max_fotos_por_aviso' => null,
            'max_videos_por_aviso' => null,
            'mensaje' => 'No tienes un anuncio registrado ni plan seleccionado',
        ]);
        exit;
    }

    // Determinar fuente: suscripción > anuncio > aux
    $useSn = (bool)$sn;
    $row = $useSn ? $sn : (($anuncio) ? $anuncio : $aux);

    $planIdRow = (int)($row['plan_negocio_id'] ?? 0);

    // Estado de pago: prioriza suscripción, luego anuncio, luego aux
    if ($useSn) {
        $planEstadoPago = $row['estado'] ?? null;
        $planComprobanteUrl = $row['comprobante_url'] ?? null;
        $planSolicitadoEn = $row['fecha_solicitud'] ?? null;
        $planAprobadoEn = $row['fecha_aprobacion'] ?? null;
    } elseif ($anuncio && !$useSn) {
        $planEstadoPago = $row['plan_estado_pago'] ?? null;
        $planComprobanteUrl = $row['plan_comprobante_url'] ?? null;
        $planSolicitadoEn = $row['plan_solicitado_en'] ?? null;
        $planAprobadoEn = $row['plan_aprobado_en'] ?? null;
    } else {
        $planEstadoPago = $row['estado_pago'] ?? null;
        $planComprobanteUrl = $row['comprobante_url'] ?? null;
        $planSolicitadoEn = $row['solicitado_en'] ?? null;
        $planAprobadoEn = $row['aprobado_en'] ?? null;
    }

    // Vencimiento: usa fecha_fin de suscripción si existe, si no fecha_expiracion del anuncio
    $expirado = false;
    $fechaFin = null;
    if (!empty($row['fecha_fin'])) {
        $fechaFin = $row['fecha_fin'];
        $ahora = new DateTime();
        $fechaFinDt = new DateTime($row['fecha_fin']);
        $expirado = $ahora > $fechaFinDt && $planEstadoPago === 'aprobado';
    } elseif ($anuncio && !empty($row['fecha_expiracion'])) {
        $fechaFin = $row['fecha_expiracion'];
        $ahora = new DateTime();
        $fechaFinDt = new DateTime($row['fecha_expiracion']);
        $expirado = $ahora > $fechaFinDt && $row['estado'] === 'aprobado';
    }

    // Gate: se puede cambiar plan si NO hay plan aprobado vigente.
    // Bloqueado solo cuando estado === 'aprobado' y NO expirado.
    // Permitido cuando: sin plan, rechazado, expirado, pendiente_comprobante/comprobante_subido.
    $puedeCambiar = ($planIdRow === 0) || $expirado
        || in_array($planEstadoPago, ['rechazado', 'cancelado', 'pendiente_comprobante', 'comprobante_subido'], true);
    $puedeGestionarAnuncio = ($planIdRow > 0 && $planEstadoPago === 'aprobado') && !$expirado;

    echo json_encode([
        'success' => true,
        'tiene_anuncio' => ($useSn ? (($row['anuncio_id'] ?? 0) ? true : false) : (($anuncio && !$useSn) ? true : false)),
        'tiene_plan' => $planIdRow > 0,
        'anuncio_id' => ($useSn ? (int)($row['anuncio_id'] ?? 0) : (($anuncio && !$useSn) ? (int)$row['id'] : null)),
        'nombre_negocio' => ($useSn ? null : (($anuncio && !$useSn) ? $row['nombre_negocio'] : null)),
        'estado' => ($useSn ? null : (($anuncio && !$useSn) ? $row['estado'] : null)),
        'expirado' => $expirado,
        'puede_cambiar_plan' => $puedeCambiar,
        'puede_gestionar_anuncio' => $puedeGestionarAnuncio,
        'plan_estado_pago' => $planEstadoPago,
        'plan_comprobante_url' => $planComprobanteUrl,
        'plan_solicitado_en' => $planSolicitadoEn,
        'plan_aprobado_en' => $planAprobadoEn,
        'plan' => [
            'id' => $planIdRow ? $planIdRow : null,
            'nombre' => $row['plan_nombre'] ?: null,
            'duracion_dias' => $row['duracion_dias'] ? (int)$row['duracion_dias'] : null,
            'precio' => $row['precio'] ? (float)$row['precio'] : null,
            'destacada' => (int)$row['destacada'],
        ],
        'fecha_expiracion' => $fechaFin,
        'suscripcion_id' => $useSn ? (int)$row['id'] : null,
        'max_fotos_por_aviso' => isset($row['max_fotos']) ? (int)$row['max_fotos'] : null,
        'max_videos_por_aviso' => isset($row['max_videos']) ? (int)$row['max_videos'] : null,
        'mensaje' => null,
    ]);
} catch (Throwable $e) {
    error_log("Error directorio/mi-plan.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
