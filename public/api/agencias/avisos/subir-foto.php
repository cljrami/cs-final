<?php
header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../../bootstrap.php';

try {
    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        jsonError('Se requiere autenticación de agencia', 401);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        jsonError('Método no permitido', 405);
    }
    if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        jsonError('No se recibió una foto válida', 422);
    }

    $avisoId = (int)($_POST['aviso_id'] ?? 0);
    if ($avisoId <= 0) {
        jsonError('ID de aviso no válido', 422);
    }

    $pdo = getDBConnection();
    $agenciaId = (int)($tokenData['id'] ?? 0);
    $check = $pdo->prepare('SELECT id FROM avisos_agencia WHERE id = ? AND agencia_id = ?');
    $check->execute([$avisoId, $agenciaId]);
    if (!$check->fetch()) {
        jsonError('Aviso no encontrado', 404);
    }

    $planStmt = $pdo->prepare("
        SELECT p.max_fotos_por_aviso
        FROM suscripciones_agencia s
        JOIN planes_agencia p ON p.id = s.plan_agencia_id
        WHERE s.agencia_id = ? AND s.estado = 'activa' AND (s.fecha_fin IS NULL OR s.fecha_fin >= CURDATE())
        ORDER BY s.creado_en DESC LIMIT 1
    ");
    $planStmt->execute([$agenciaId]);
    $maxFotos = (int)($planStmt->fetchColumn() ?: 5);
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM avisos_agencia_fotos WHERE aviso_id = ?');
    $countStmt->execute([$avisoId]);
    if ($maxFotos > 0 && (int)$countStmt->fetchColumn() >= $maxFotos) {
        jsonError('Has alcanzado el límite de fotos de tu plan', 403);
    }

    $file = $_FILES['foto'];
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
    ];
    $mime = function_exists('mime_content_type') ? mime_content_type($file['tmp_name']) : ($file['type'] ?? '');
    if (!isset($allowed[$mime])) {
        jsonError('Formato de imagen no permitido', 422);
    }
    if (($file['size'] ?? 0) > 10 * 1024 * 1024) {
        jsonError('La foto supera el tamaño máximo de 10MB', 422);
    }

    // Calcular hash MD5 para detectar duplicados
    $hash = md5_file($file['tmp_name']);

    // Verificar si ya existe una foto con el mismo hash en este aviso
    $dupStmt = $pdo->prepare("SELECT id FROM avisos_agencia_fotos WHERE aviso_id = ? AND hash = ?");
    $dupStmt->execute([$avisoId, $hash]);
    if ($dupStmt->fetchColumn() > 0) {
        jsonResponse(true, ['success' => true, 'url' => null, 'path' => null, 'duplicados' => 1]);
    }

    $uploadDir = __DIR__ . '/../../../uploads/agencias/avisos/' . $agenciaId . '/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $filename = 'aviso_' . $avisoId . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        jsonError('No se pudo guardar la foto', 500);
    }

    $url = '/uploads/agencias/avisos/' . $agenciaId . '/' . $filename;

    // Guardar con hash para futuras detecciones de duplicados
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM avisos_agencia_fotos WHERE aviso_id = ?");
        $countStmt->execute([$avisoId]);
        $orden = (int)$countStmt->fetchColumn();

    $esPortada = $orden === 0 ? 1 : 0;

    $pdo->prepare("INSERT INTO avisos_agencia_fotos (aviso_id, url, hash, es_portada, orden, creado_en) VALUES (?, ?, ?, ?, ?, NOW())")
        ->execute([$avisoId, $url, $hash, $esPortada, $orden]);

    // Si es la primera foto, establecerla como foto_principal del aviso
    if ($esPortada === 1) {
        $pdo->prepare("UPDATE avisos_agencia SET foto_principal = ?, actualizado_en = NOW() WHERE id = ? AND agencia_id = ?")
            ->execute([$url, $avisoId, $agenciaId]);
    }

    jsonResponse(true, ['success' => true, 'url' => $url, 'path' => $url, 'duplicados' => 0]);
} catch (Throwable $e) {
    jsonError('Error del servidor', 500);
}
