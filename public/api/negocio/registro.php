<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../directorio/validar.php';
require_once __DIR__ . '/../mail.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

try {
    $pdo = getDBConnection();
    $input = json_decode(file_get_contents('php://input'), true);

    // Validar campos requeridos
    $nombre     = trim($input['nombre'] ?? '');
    $email      = trim($input['email'] ?? '');
    $password   = $input['password'] ?? '';
    $telefono   = trim($input['telefono'] ?? '');

    $errores = [];

    $err = validarRequerido($nombre, 'nombre');
    if ($err) $errores[] = $err;
    $err = validarRequerido($email, 'email');
    if ($err) $errores[] = $err;
    else {
        $err = validarEmail($email);
        if ($err) $errores[] = $err;
    }
    $err = validarRequerido($password, 'contraseña');
    if ($err) $errores[] = $err;
    elseif (strlen($password) < 6) {
        $errores[] = 'La contraseña debe tener al menos 6 caracteres';
    }
    $err = validarTelefono($telefono);
    if ($err) $errores[] = $err;

    if (count($errores) > 0) {
        responderErrorValidacion($errores);
    }

    // Verificar si el email ya existe
    $stmt = $pdo->prepare("SELECT id FROM usuarios_negocios WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetchColumn() > 0) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'El correo ya está registrado']);
        exit;
    }

    // Insertar usuario negocio (primer_login = 1 para disparar el onboarding)
    $hash = hashPassword($password);
    $stmt = $pdo->prepare("INSERT INTO usuarios_negocios (nombre, email, password_hash, telefono, primer_login) VALUES (?, ?, ?, ?, 1)");
    $stmt->execute([$nombre, $email, $hash, $telefono]);
    $usuarioId = (int)$pdo->lastInsertId();

    // Correo de bienvenida (no bloquea el registro si falla)
    sendWelcomeNegocio($email, $nombre);
    sendAdminNotification(
        'inscripciones',
        'Nuevo negocio registrado',
        '<p>Se registró un nuevo usuario de negocio en el directorio.</p>'
        . '<table class="info"><tr><td>Nombre:</td><td>' . htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') . '</td></tr>'
        . '<tr><td>Email:</td><td>' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '</td></tr>'
        . '<tr><td>Teléfono:</td><td>' . htmlspecialchars($telefono, ENT_QUOTES, 'UTF-8') . '</td></tr></table>'
    );

    // Crear token (7 días)
    $token = signToken([
        'id' => $usuarioId,
        'tipo' => 'negocio',
        'email' => $email,
        'primer_login' => 1,
        'exp' => time() + 7 * 24 * 60 * 60,
    ]);

    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => 'Usuario negocio registrado exitosamente',
        'token' => $token,
        'primerLogin' => 1,
        'usuario' => [
            'id' => $usuarioId,
            'nombre' => $nombre,
            'email' => $email,
            'telefono' => $telefono,
        ],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error interno']);
}