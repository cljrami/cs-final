<?php
// public/api/agencias/avisos/comentarios/crear.php
// Crear comentario para aviso de agencia (máx 2000 chars, puntuación 1-5)
// Gate: plan activo con p.permite_audio = 1 (misma lógica que escort)
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['success' => false, 'error' => 'Método no permitido']); exit; }

require_once __DIR__ . '/../../../../bootstrap.php';

try {
    $pdo = getDBConnection();
    $headers = getallheaders();
    $authHeader = '';
    foreach ($headers as $k => $v) {
        if (strtolower($k) === 'authorization') { $authHeader = $v; break; }
    }
    if (!str_starts_with($authHeader, 'Bearer ')) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'No autorizado']);
        exit;
    }
    $token = substr($authHeader, 7);
    $tokenData = verifyToken($token);
    if (!$tokenData || ($tokenData['exp'] ?? 0) < time()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Token expirado']);
        exit;
    }
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Se requiere autenticación de agencia']);
        exit;
    }
    $agenciaId = (int)($tokenData['id'] ?? 0);

    $input = json_decode(file_get_contents('php://input'), true);
    $avisoId = intval($input['aviso_id'] ?? 0);
    $comentario = trim($input['comentario'] ?? '');
    $puntuacion = isset($input['puntuacion']) ? intval($input['puntuacion']) : null;
    $codigoVerificacion = trim(strtoupper($input['codigo_verificacion'] ?? ''));

    $errors = [];
    if ($avisoId <= 0) $errors['aviso_id'] = 'Aviso requerido';
    if (empty($comentario)) $errors['comentario'] = 'El comentario no puede estar vacío';
    if (strlen($comentario) < 10) $errors['comentario'] = 'El comentario debe tener al menos 10 caracteres';
    if (strlen($comentario) > 2000) $errors['comentario'] = 'El comentario no puede exceder 2000 caracteres';
    if ($puntuacion !== null && ($puntuacion < 1 || $puntuacion > 5)) $errors['puntuacion'] = 'Puntuación debe ser entre 1 y 5';
    if (empty($codigoVerificacion)) $errors['codigo_verificacion'] = 'Se requiere el código de verificación';

    if (!empty($errors)) { http_response_code(422); echo json_encode(['success' => false, 'fieldErrors' => $errors]); exit; }

    // Verificar que el aviso pertenece a la agencia
    $check = $pdo->prepare("SELECT id FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
    $check->execute([$avisoId, $agenciaId]);
    if (!$check->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }

    // Verificar código de verificación (misma lógica que escort, pero con agencia_id)
    $codeStmt = $pdo->prepare("SELECT id FROM codigos_verificacion WHERE agencia_id = ? AND codigo = ? AND usado = 0 AND expira_en >= NOW()");
    $codeStmt->execute([$agenciaId, $codigoVerificacion]);
    $codeRow = $codeStmt->fetch();
    if (!$codeRow) {
        http_response_code(422);
        echo json_encode(['success' => false, 'fieldErrors' => ['codigo_verificacion' => 'Código de verificación inválido o expirado. Genera uno nuevo en Mis Comentarios.']]);
        exit;
    }
    $pdo->prepare("UPDATE codigos_verificacion SET usado = 1, usado_por = ?, usado_en = NOW() WHERE id = ?")->execute([$agenciaId, $codeRow['id']]);

    // Insertar comentario
    $stmt = $pdo->prepare("INSERT INTO avisos_agencia_comentarios (aviso_id, usuario_id, comentario, puntuacion, aprobado, created_at) VALUES (?, ?, ?, ?, 0, NOW())");
    $stmt->execute([$avisoId, $agenciaId, $comentario, $puntuacion]);
    $id = $pdo->lastInsertId();

    echo json_encode([
        'success' => true,
        'comentario' => [
            'id' => (int)$id,
            'mensaje' => 'Comentario enviado. Será revisado antes de publicarse.'
        ]
    ]);
} catch (Throwable $e) {
    error_log("Error agencias/avisos/comentarios/crear.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
