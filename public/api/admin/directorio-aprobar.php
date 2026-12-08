<?php
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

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
$id    = (int)($input['id'] ?? 0);
$estado= trim($input['estado'] ?? ''); // 'aprobado' o 'rechazado'
$motivo= trim($input['motivo_rechazo'] ?? '');

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ID de anuncio requerido']);
    exit;
}

if (!in_array($estado, ['aprobado', 'rechazado'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Estado debe ser "aprobado" o "rechazado"']);
    exit;
}

if ($estado === 'rechazado' && $motivo === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'El motivo es obligatorio al rechazar']);
    exit;
}

$stmt = $pdo->prepare("SELECT id, estado, plan_negocio_id, plan_estado_pago FROM directorio_anuncios WHERE id = ?");
$stmt->execute([$id]);
$anuncio = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$anuncio) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Anuncio no encontrado']);
    exit;
}

if ($anuncio['estado'] !== 'pendiente') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'El anuncio ya tiene estado: ' . $anuncio['estado'],
    ]);
    exit;
}

// Exigir que el plan del negocio esté aprobado (todos los planes requieren aprobación de pago)
$planEstadoPago = $anuncio['plan_estado_pago'] ?? null;
if (empty($planEstadoPago) && !empty($anuncio['plan_negocio_id'])) {
    // fallback: tabla auxiliar de selección de plan
    $stmtAux = $pdo->prepare("SELECT estado_pago FROM directorio_plan_negocio_usuario WHERE usuario_negocio_id = (SELECT usuario_negocio_id FROM directorio_anuncios WHERE id = ?) LIMIT 1");
    $stmtAux->execute([$id]);
    $rowAux = $stmtAux->fetch(PDO::FETCH_ASSOC);
    $planEstadoPago = $rowAux['estado_pago'] ?? null;
}
if ($planEstadoPago !== 'aprobado') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'El plan del negocio aún no está aprobado. El negocio debe seleccionar plan y subir comprobante para que un administrador lo apruebe.',
    ]);
    exit;
}

// Calcular nueva fecha de expiración si se aprueba
$fechaExpiracion = null;
if ($estado === 'aprobado') {
    $stmt = $pdo->prepare("SELECT da.plan_negocio_id FROM directorio_anuncios da WHERE da.id = ?");
    $stmt->execute([$id]);
    $planRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$planRow || !$planRow['plan_negocio_id']) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'El anuncio no tiene un plan seleccionado. No se puede aprobar.',
        ]);
        exit;
    }
    $stmt2 = $pdo->prepare("SELECT duracion_dias FROM planes_negocio WHERE id = ? AND activo = 1");
    $stmt2->execute([$planRow['plan_negocio_id']]);
    $plan = $stmt2->fetch(PDO::FETCH_ASSOC);
    if (!$plan) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'El plan seleccionado no es válido o está inactivo.',
        ]);
        exit;
    }
    $fechaExpiracion = (new DateTime())->modify("+{$plan['duracion_dias']} days")->format('Y-m-d');
}

$stmt = $pdo->prepare("UPDATE directorio_anuncios SET estado = ?, motivo_rechazo = ?, fecha_expiracion = COALESCE(?, fecha_expiracion), actualizado_en = NOW() WHERE id = ?");
$stmt->execute([$estado, $estado === 'rechazado' ? $motivo : null, $fechaExpiracion, $id]);

// Correo al negocio (no bloquea la respuesta si falla el SMTP)
try {
    if ($estado === 'aprobado') {
        sendNegocioAprobado($id);
    } else {
        sendNegocioRechazado($id, $motivo);
    }
} catch (Throwable $e) {
    error_log('directorio-aprobar email: ' . $e->getMessage());
}

echo json_encode([
    'success' => true,
    'message' => 'Anuncio ' . ($estado === 'aprobado' ? 'aprobado' : 'rechazado') . ' correctamente',
    'anuncio' => [
        'id' => $id,
        'estado' => $estado,
        'fecha_expiracion' => $fechaExpiracion,
    ],
]);