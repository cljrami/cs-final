<?php
// public/api/agencias/registro.php
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();
    $input = json_decode(file_get_contents('php://input'), true);

    $nombre = trim($input['nombre'] ?? '');
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $passwordConfirm = $input['password_confirm'] ?? '';
    $whatsapp = trim($input['whatsapp'] ?? '');
    $telefono = trim($input['telefono'] ?? '');

    $errors = [];

    if (empty($nombre)) $errors['nombre'] = 'El nombre es obligatorio';
    elseif (strlen($nombre) < 3) $errors['nombre'] = 'Mínimo 3 caracteres';
    elseif (strlen($nombre) > 100) $errors['nombre'] = 'Máximo 100 caracteres';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Email inválido';
    if (strlen($password) < 8) $errors['password'] = 'Mínimo 8 caracteres';
    if ($password !== $passwordConfirm) $errors['confirmPassword'] = 'Las contraseñas no coinciden';

    // Generar slug del nombre
    $slug = strtolower(trim($nombre));
    $slug = str_replace(['á','é','í','ó','ú','ñ','ü','Á','É','Í','Ó','Ú','Ñ','Ü'], ['a','e','i','o','u','n','u','A','E','I','O','U','N','U'], $slug);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');

    if (empty($slug)) $errors['slug'] = 'Nombre inválido para generar URL';

    // Verificar email duplicado
    $checkEmail = $pdo->prepare("SELECT id FROM agencias WHERE email = ?");
    $checkEmail->execute([$email]);
    if ($checkEmail->fetch()) { $errors['email'] = 'Email ya registrado'; }

    // Verificar slug duplicado
    $checkSlug = $pdo->prepare("SELECT id FROM agencias WHERE slug = ?");
    $checkSlug->execute([$slug]);
    if ($checkSlug->fetch()) { $errors['slug'] = 'Ya existe una agencia con ese nombre'; }

    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'fieldErrors' => $errors]);
        exit;
    }

    $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

    $stmt = $pdo->prepare("
        INSERT INTO agencias (nombre, slug, email, password_hash, telefono, whatsapp, descripcion, activa, eliminada, cuenta_aprobada, creado_en, actualizado_en)
        VALUES (?, ?, ?, ?, ?, ?, '', 0, 0, 0, NOW(), NOW())
    ");
    $stmt->execute([$nombre, $slug, $email, $hashedPassword, $telefono ?: null, $whatsapp ?: null]);
    $newId = (int)$pdo->lastInsertId();

    require_once __DIR__ . '/../mail.php';
    try {
        sendWelcomeAgencia($newId);
        notificarAccionAgencia('agencias', $newId, 'Nueva agencia registrada', [
            'Nombre' => $nombre,
            'Email' => $email,
            'WhatsApp' => $whatsapp !== '' ? $whatsapp : 'No informado',
            'Teléfono' => $telefono !== '' ? $telefono : 'No informado',
            'Panel' => SITE_URL . '/admin/agencias',
        ]);
    } catch (Throwable $e) {
        error_log('agencias/registro.php notificaciones error: ' . $e->getMessage());
    }

    // Generar token de agencia
    require_once __DIR__ . '/../bootstrap.php';
    $tokenData = [
        'id' => $newId,
        'email' => $email,
        'tipo' => 'agencia',
        'rol' => 'agencia',
        'exp' => time() + (7 * 24 * 60 * 60)
    ];
    $token = signToken($tokenData);

    echo json_encode([
        'success' => true,
        'token' => $token,
        'agencia' => [
            'id' => $newId,
            'nombre' => $nombre,
            'email' => $email,
            'slug' => $slug
        ],
        'message' => 'Cuenta de agencia creada. Está pendiente de aprobación por el administrador.'
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
