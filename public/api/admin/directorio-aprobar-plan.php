<?php
// public/api/admin/directorio-aprobar-plan.php
// POST: Aprueba/rechaza el plan de pago de un negocio (usuario_negocio_id)
// Body: { id: usuario_negocio_id, accion: 'aprobar'|'rechazar', motivo?: string }
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

require_once __DIR__ . '/../mail.php';

$payload = requireAuth();
requireAdminRole($payload, ['admin', 'superadmin']);
$pdo = getDBConnection();

$input = json_decode(file_get_contents('php://input'), true);
$usuarioId = (int)($input['id'] ?? 0);
$accion = trim($input['accion'] ?? '');
$motivo = trim($input['motivo'] ?? '');

if ($usuarioId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ID de negocio requerido']);
    exit;
}

if (!in_array($accion, ['aprobar','rechazar'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Acción debe ser "aprobar" o "rechazar"']);
    exit;
}

if ($accion === 'rechazar' && $motivo === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'El motivo es obligatorio al rechazar']);
    exit;
}

// Verificar que exista negocio
$stmtU = $pdo->prepare("SELECT id, nombre FROM usuarios_negocios WHERE id = ?");
$stmtU->execute([$usuarioId]);
$usuario = $stmtU->fetch(PDO::FETCH_ASSOC);
if (!$usuario) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Negocio no encontrado']);
    exit;
}

// Verificar que tenga plan seleccionado y no ya aprobado/rechazado (en anuncio o auxiliar)
$stmtAnn = $pdo->prepare("SELECT id, plan_negocio_id, plan_estado_pago FROM directorio_anuncios WHERE usuario_negocio_id = ? ORDER BY creado_en DESC LIMIT 1");
$stmtAnn->execute([$usuarioId]);
$anuncio = $stmtAnn->fetch(PDO::FETCH_ASSOC);

$stmtAux = $pdo->prepare("SELECT id, plan_negocio_id, estado_pago FROM directorio_plan_negocio_usuario WHERE usuario_negocio_id = ?");
$stmtAux->execute([$usuarioId]);
$aux = $stmtAux->fetch(PDO::FETCH_ASSOC);

$targetTabla = null; $targetId = 0; $targetEstado = null; $planId = null;
if ($anuncio && (int)$anuncio['plan_negocio_id'] > 0 && in_array(($anuncio['plan_estado_pago'] ?? null), ['pendiente_comprobante','comprobante_subido','rechazado'], true)) {
    $targetTabla = 'anuncio'; $targetId = (int)$anuncio['id']; $targetEstado = $anuncio['plan_estado_pago']; $planId = (int)$anuncio['plan_negocio_id'];
} elseif ($aux && (int)$aux['plan_negocio_id'] > 0 && in_array(($aux['estado_pago'] ?? null), ['pendiente_comprobante','comprobante_subido','rechazado'], true)) {
    $targetTabla = 'aux'; $targetId = (int)$aux['id']; $targetEstado = $aux['estado_pago']; $planId = (int)$aux['plan_negocio_id'];
}

if (!$targetTabla) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'El negocio no tiene un plan pendiente de aprobación']);
    exit;
}

$nuevoEstado = ($accion === 'aprobar') ? 'aprobado' : 'rechazado';
$aprobadoEn = ($accion === 'aprobar') ? 'NOW()' : 'NULL';

if ($targetTabla === 'anuncio') {
    $pdo->prepare("UPDATE directorio_anuncios SET plan_estado_pago = ?, plan_pago_nota = ?, plan_aprobado_en = IF(? = 'aprobado', NOW(), NULL), actualizado_en = NOW() WHERE id = ?")
        ->execute([$nuevoEstado, $accion === 'rechazar' ? $motivo : null, $nuevoEstado, $targetId]);
} else {
    $pdo->prepare("UPDATE directorio_plan_negocio_usuario SET estado_pago = ?, pago_nota = ?, aprobado_en = IF(? = 'aprobado', NOW(), NULL), actualizado_en = NOW() WHERE id = ?")
        ->execute([$nuevoEstado, $accion === 'rechazar' ? $motivo : null, $nuevoEstado, $targetId]);
}

// Sincronizar modelo nuevo (suscripciones_negocio + pagos_negocio) para que
// mi-plan.php y la pantalla admin de Suscripciones Negocio queden consistentes.
try {
    $stmtDur = $pdo->prepare("SELECT duracion_dias FROM planes_negocio WHERE id = ?");
    $stmtDur->execute([$planId]);
    $duracion = (int)($stmtDur->fetchColumn() ?: 0);
    $adminId = (int)($payload['id'] ?? 0);
    $anuncioIdSync = $anuncio ? (int)$anuncio['id'] : 0;

    $stmtSn = $pdo->prepare("
        SELECT id FROM suscripciones_negocio
        WHERE usuario_negocio_id = ? AND plan_negocio_id = ?
        ORDER BY creado_en DESC, id DESC LIMIT 1
    ");
    $stmtSn->execute([$usuarioId, $planId]);
    $snRow = $stmtSn->fetch(PDO::FETCH_ASSOC);

    if ($snRow) {
        $snId = (int)$snRow['id'];
        if ($accion === 'aprobar') {
            $pdo->prepare("
                UPDATE suscripciones_negocio
                SET estado = 'aprobado', motivo_rechazo = NULL, fecha_aprobacion = NOW(),
                    fecha_fin = DATE_ADD(NOW(), INTERVAL ? DAY), aprobado_por = ?, rechazado_por = NULL,
                    anuncio_id = COALESCE(anuncio_id, NULLIF(?, 0)), actualizado_en = NOW()
                WHERE id = ?
            ")->execute([$duracion, $adminId, $anuncioIdSync, $snId]);
        } else {
            $pdo->prepare("
                UPDATE suscripciones_negocio
                SET estado = 'rechazado', motivo_rechazo = ?, fecha_aprobacion = NULL,
                    fecha_fin = NULL, rechazado_por = ?, actualizado_en = NOW()
                WHERE id = ?
            ")->execute([$motivo, $adminId, $snId]);
        }

        $stmtPago = $pdo->prepare("SELECT id FROM pagos_negocio WHERE suscripcion_negocio_id = ? ORDER BY creado_en DESC, id DESC LIMIT 1");
        $stmtPago->execute([$snId]);
        $pagoRow = $stmtPago->fetch(PDO::FETCH_ASSOC);
        if ($pagoRow) {
            $pdo->prepare("UPDATE pagos_negocio SET estado_pago = ?, notas = ?, actualizado_en = NOW() WHERE id = ?")
                ->execute([$accion === 'aprobar' ? 'verificado' : 'rechazado', $accion === 'rechazar' ? $motivo : null, (int)$pagoRow['id']]);
        }
    }
} catch (Throwable $e) {
    error_log('directorio-aprobar-plan sync suscripciones_negocio: ' . $e->getMessage());
}

// Correo al negocio (no bloquea)
try {
    if ($accion === 'aprobar') {
        if (function_exists('sendNegocioPlanAprobado')) sendNegocioPlanAprobado($usuarioId);
    } else {
        if (function_exists('sendNegocioPlanRechazado')) sendNegocioPlanRechazado($usuarioId, $motivo);
    }
} catch (Throwable $e) {
    error_log('directorio-aprobar-plan email: ' . $e->getMessage());
}

echo json_encode([
    'success' => true,
    'message' => 'Plan ' . ($accion === 'aprobar' ? 'aprobado' : 'rechazado') . ' correctamente',
    'negocio' => [
        'id' => $usuarioId,
        'nombre' => $usuario['nombre'],
        'plan_negocio_id' => $planId,
        'plan_estado_pago' => $nuevoEstado,
    ],
]);
