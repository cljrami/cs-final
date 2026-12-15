<?php
// public/api/negocio/datos/eliminar-cuenta.php
// POST: el negocio autenticado elimina su cuenta y todos sus datos.
// Body: { password }
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../admin/directorio-negocio-purge.php';

try {
    $payload = requireNegocioAuth();
    $pdo = getDBConnection();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $password = (string)($input['password'] ?? '');

    if ($password === '') {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Debes confirmar tu contraseña']);
        exit;
    }

    $usuarioId = (int)$payload['id'];

    $stmt = $pdo->prepare("SELECT nombre, email, password_hash FROM usuarios_negocios WHERE id = ?");
    $stmt->execute([$usuarioId]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    // 400 (no 401) para no disparar el cierre de sesión automático de negocioFetch
    if (!$usuario || !password_verify($password, $usuario['password_hash'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Contraseña incorrecta']);
        exit;
    }

    $resultado = purgarNegocioDirectorioPorUsuario(
        $pdo,
        $usuarioId,
        0,
        $_SERVER['REMOTE_ADDR'] ?? null,
        'autogestion'
    );

    if (empty($resultado['success'])) {
        http_response_code((int)($resultado['status'] ?? 400));
        echo json_encode(['success' => false, 'error' => $resultado['error'] ?? 'No se pudo eliminar la cuenta']);
        exit;
    }

    try {
        require_once __DIR__ . '/../../mail.php';
        notificarAccionUsuario('negocios', null, 'Negocio eliminó su cuenta', [
            'ID' => (string)$usuarioId,
            'Nombre' => (string)($usuario['nombre'] ?? ''),
            'Email' => (string)($usuario['email'] ?? ''),
        ]);
    } catch (Throwable $e) {
        error_log('negocio/datos/eliminar-cuenta notificación: ' . $e->getMessage());
    }

    echo json_encode(['success' => true, 'message' => 'Cuenta y todos sus datos eliminados']);
} catch (Throwable $e) {
    error_log('Error negocio/datos/eliminar-cuenta.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
