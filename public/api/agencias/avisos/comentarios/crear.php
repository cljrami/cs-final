<?php
// public/api/agencias/avisos/comentarios/crear.php
// Crear comentario para aviso de agencia (usuario/cliente, con código de verificación)
// Gate: usuario autenticado; aviso activo; código válido de la agencia dueña del aviso
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['success' => false, 'error' => 'Método no permitido']); exit; }

require_once __DIR__ . '/../../../bootstrap.php';

try {
    $tokenData = requireUsuarioAuth();
    $usuarioId = (int)($tokenData['id'] ?? 0);
    if ($usuarioId <= 0) { http_response_code(401); echo json_encode(['success' => false, 'error' => 'No autorizado']); exit; }

    $pdo = getDBConnection();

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

    // El aviso debe existir y estar activo
    $aviso = $pdo->prepare("SELECT id, agencia_id FROM avisos_agencia WHERE id = ? AND estado = 'activo'");
    $aviso->execute([$avisoId]);
    $avisoRow = $aviso->fetch(PDO::FETCH_ASSOC);
    if (!$avisoRow) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }
    $agenciaId = (int)$avisoRow['agencia_id'];

    // Validar código de verificación de la agencia dueña del aviso
    $codeStmt = $pdo->prepare("SELECT id FROM codigos_verificacion WHERE agencia_id = ? AND codigo = ? AND usado = 0 AND expira_en >= NOW()");
    $codeStmt->execute([$agenciaId, $codigoVerificacion]);
    $codeRow = $codeStmt->fetch();
    if (!$codeRow) {
        http_response_code(422);
        echo json_encode(['success' => false, 'fieldErrors' => ['codigo_verificacion' => 'Código de verificación inválido o expirado. Pídelo a la agencia.']]);
        exit;
    }
    $pdo->prepare("UPDATE codigos_verificacion SET usado = 1, usado_por = ?, usado_en = NOW() WHERE id = ?")->execute([$usuarioId, $codeRow['id']]);

    // Insertar comentario (pendiente de aprobación)
    $stmt = $pdo->prepare("INSERT INTO avisos_agencia_comentarios (aviso_id, usuario_id, comentario, puntuacion, aprobado, created_at) VALUES (?, ?, ?, ?, 0, NOW())");
    $stmt->execute([$avisoId, $usuarioId, $comentario, $puntuacion]);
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
