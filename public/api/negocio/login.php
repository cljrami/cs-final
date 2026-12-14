<?php
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

try {
    $pdo = getDBConnection();
    $input = json_decode(file_get_contents('php://input'), true);

    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';

    if ($email === '' || $password === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Email y contraseña son requeridos']);
        exit;
    }

    compatEnsureTokenVersion();

    rateLimitLogin('login_negocio', 10, 15, strtolower($email));

    $stmt = $pdo->prepare("SELECT id, nombre, email, password_hash, telefono, estado, primer_login, token_version FROM usuarios_negocios WHERE email = ?");
    $stmt->execute([$email]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$usuario || !password_verify($password, $usuario['password_hash'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Credenciales inválidas']);
        exit;
    }

    if ($usuario['estado'] !== 'activo') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Usuario no activo']);
        exit;
    }

    rateLimitReset('login_negocio', strtolower($email));

    $token = signToken([
        'id' => (int)$usuario['id'],
        'tipo' => 'negocio',
        'email' => $usuario['email'],
        'primer_login' => (int)($usuario['primer_login'] ?? 0),
        'tv' => (int)($usuario['token_version'] ?? 0),
        'exp' => time() + 7 * 24 * 60 * 60,
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'Inicio de sesión exitoso',
        'token' => $token,
        'primerLogin' => (int)($usuario['primer_login'] ?? 0),
        'usuario' => [
            'id' => (int)$usuario['id'],
            'nombre' => $usuario['nombre'],
            'email' => $usuario['email'],
            'telefono' => $usuario['telefono'],
        ],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error interno']);
}