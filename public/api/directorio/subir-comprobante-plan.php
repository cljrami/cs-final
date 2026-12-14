<?php
// public/api/directorio/subir-comprobante-plan.php
// POST: Subir comprobante de pago del plan seleccionado (negocio autenticado)
// Form-data: comprobante (archivo)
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

    if (!isset($_FILES['comprobante']) || $_FILES['comprobante']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Archivo de comprobante requerido']);
        exit;
    }

    $file = $_FILES['comprobante'];
    $tmp = $file['tmp_name'];
    $size = $file['size'];

    // Validar MIME real del contenido (no confiar en el nombre/extensión del cliente)
    $mimesPermitidos = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = (string)finfo_file($finfo, $tmp);
            finfo_close($finfo);
        }
    }
    if (!isset($mimesPermitidos[$mime])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Tipo de archivo no permitido (JPG, PNG, WEBP, PDF)']);
        exit;
    }
    $ext = $mimesPermitidos[$mime];

    $maxBytes = 5 * 1024 * 1024; // 5 MB
    if ($size > $maxBytes) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'El archivo no puede superar 5 MB']);
        exit;
    }

    // Validar que exista plan seleccionado y no aprobado (en anuncio o tabla auxiliar)
    $usuarioId = (int)$payload['id'];

    $stmtAnn = $pdo->prepare("SELECT id, plan_negocio_id, plan_estado_pago FROM directorio_anuncios WHERE usuario_negocio_id = ? ORDER BY creado_en DESC LIMIT 1");
    $stmtAnn->execute([$usuarioId]);
    $anuncio = $stmtAnn->fetch(PDO::FETCH_ASSOC);

    $stmtAux = $pdo->prepare("SELECT id, plan_negocio_id, estado_pago FROM directorio_plan_negocio_usuario WHERE usuario_negocio_id = ?");
    $stmtAux->execute([$usuarioId]);
    $aux = $stmtAux->fetch(PDO::FETCH_ASSOC);

    $tienePlan = false;
    if ($anuncio && (int)$anuncio['plan_negocio_id'] > 0 && ($anuncio['plan_estado_pago'] ?? null) !== 'aprobado') {
        $tienePlan = true;
        $targetTabla = 'anuncio';
        $targetId = (int)$anuncio['id'];
        $targetEstado = $anuncio['plan_estado_pago'];
    } elseif ($aux && (int)$aux['plan_negocio_id'] > 0 && $aux['estado_pago'] !== 'aprobado') {
        $tienePlan = true;
        $targetTabla = 'aux';
        $targetId = (int)$aux['id'];
        $targetEstado = $aux['estado_pago'];
    }

    if (!$tienePlan) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'No tienes un plan seleccionado pendiente de comprobante']);
        exit;
    }

    if ($targetEstado === 'comprobante_subido') {
        // permitir re-subir (actualizar)
    }

    // Guardar archivo
    $uploadDir = __DIR__ . '/uploads/comprobantes/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }
    $nombreUnico = date('Ymd_His') . '_comprobante_' . uniqid('', true) . '.' . $ext;
    $rutaDestino = $uploadDir . $nombreUnico;
    if (!move_uploaded_file($tmp, $rutaDestino)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'No se pudo guardar el archivo']);
        exit;
    }
    $comprobanteUrl = '/api/directorio/uploads/comprobantes/' . $nombreUnico;

    // Actualizar estado
    if ($targetTabla === 'anuncio') {
        $pdo->prepare("UPDATE directorio_anuncios SET plan_comprobante_url = ?, plan_estado_pago = 'comprobante_subido', plan_solicitado_en = COALESCE(plan_solicitado_en, NOW()), actualizado_en = NOW() WHERE id = ?")
            ->execute([$comprobanteUrl, $targetId]);
    } else {
        $pdo->prepare("UPDATE directorio_plan_negocio_usuario SET comprobante_url = ?, estado_pago = 'comprobante_subido', solicitado_en = COALESCE(solicitado_en, NOW()), actualizado_en = NOW() WHERE id = ?")
            ->execute([$comprobanteUrl, $targetId]);
    }

    // --- Sincronizar suscripción + pago (historial tipo agencias) ---
    $stmtSn = $pdo->prepare("
        SELECT s.id, s.plan_negocio_id
        FROM suscripciones_negocio s
        WHERE s.usuario_negocio_id = ? AND s.estado IN ('pendiente_comprobante','comprobante_subido')
        ORDER BY s.creado_en DESC LIMIT 1
    ");
    $stmtSn->execute([$usuarioId]);
    $sn = $stmtSn->fetch(PDO::FETCH_ASSOC);
    if ($sn) {
        $snId = (int)$sn['id'];
        $pdo->prepare("
            UPDATE suscripciones_negocio
            SET estado = 'comprobante_subido', comprobante_url = ?, actualizado_en = NOW()
            WHERE id = ?
        ")->execute([$comprobanteUrl, $snId]);
        $pdo->prepare("
            UPDATE pagos_negocio
            SET estado_pago = 'pendiente', comprobante_url = ?, actualizado_en = NOW()
            WHERE suscripcion_negocio_id = ?
            ORDER BY creado_en DESC LIMIT 1
        ")->execute([$comprobanteUrl, $snId]);
    }

    echo json_encode([
        'success' => true,
        'message' => 'Comprobante subido correctamente',
        'comprobante_url' => $comprobanteUrl,
        'estado_pago' => 'comprobante_subido',
    ]);
} catch (Throwable $e) {
    error_log("Error directorio/subir-comprobante-plan.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
