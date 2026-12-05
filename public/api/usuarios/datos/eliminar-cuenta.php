<?php
// public/api/usuarios/datos/eliminar-cuenta.php

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    require_once __DIR__ . '/../../bootstrap.php';

    $pdo = getDBConnection();
    $headers = getallheaders();
    $authHeader = $headers['Authorization'] ?? '';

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

    // Solo tokens de tipo 'usuario'
    $tipo = (string)($tokenData['tipo'] ?? '');
    if ($tipo !== 'usuario') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Acceso denegado: token de otro tipo']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $usuarioId = (int)($tokenData['id'] ?? 0);
    $password = $input['password'] ?? '';

    if ($password === '') {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Debes confirmar tu contrasena']);
        exit;
    }

    // Obtener datos del usuario para validar y notificar
    $stmt = $pdo->prepare("SELECT id, nombre, email, password_hash FROM usuarios WHERE id = ?");
    $stmt->execute([$usuarioId]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$usuario || !password_verify($password, $usuario['password_hash'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Contrasena incorrecta']);
        exit;
    }

    $usuarioNombre = $usuario['nombre'];
    $usuarioEmail = $usuario['email'];

    // Revocar sesiones activas incrementando token_version antes del borrado
    $pdo->prepare("UPDATE usuarios SET token_version = token_version + 1 WHERE id = ?")->execute([$usuarioId]);

    $pdo->beginTransaction();

    // Eliminar datos relacionados con cascada (FK ON DELETE CASCADE)
    $pdo->prepare("DELETE FROM comentarios WHERE usuario_id = ?")->execute([$usuarioId]);
    $pdo->prepare("DELETE FROM favoritos WHERE usuario_id = ?")->execute([$usuarioId]);
    $pdo->prepare("DELETE FROM notificaciones WHERE usuario_id = ?")->execute([$usuarioId]);
    $pdo->prepare("DELETE FROM valoraciones WHERE usuario_id = ?")->execute([$usuarioId]);

    // Tablas sin FK: anonimizar usuario_id en vez de borrar
    $pdo->prepare("UPDATE reportes SET usuario_id = NULL WHERE usuario_id = ?")->execute([$usuarioId]);
    $pdo->prepare("UPDATE logs_auditoria SET usuario_id = NULL WHERE usuario_id = ?")->execute([$usuarioId]);

    // Borrado definitivo del usuario
    $pdo->prepare("DELETE FROM usuarios WHERE id = ?")->execute([$usuarioId]);

    $pdo->commit();

    // Borrar archivo avatar del servidor si existe
    $avatarPath = __DIR__ . '/../../../uploads/usuarios/avatars/' . $usuarioId;
    if (is_file($avatarPath)) {
        @unlink($avatarPath);
    }

    // Notificar a administradores
    require_once __DIR__ . '/../../mail.php';
    notificarAccionUsuario('usuarios', null, 'Usuario eliminó su cuenta', [
        'ID' => (string)$usuarioId,
        'Nombre' => $usuarioNombre,
        'Email' => $usuarioEmail,
    ]);

    echo json_encode(['success' => true, 'message' => 'Cuenta y todos sus datos eliminados']);
} catch (Throwable $e) {
    error_log("Error usuarios/datos/eliminar-cuenta.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
