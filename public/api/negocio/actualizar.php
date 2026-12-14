<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../directorio/validar.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$payload = requireNegocioAuth();
$pdo = getDBConnection();

$input = json_decode(file_get_contents('php://input'), true);

$nombre     = trim($input['nombre'] ?? '');
$email      = trim($input['email'] ?? '');
$telefono   = trim($input['telefono'] ?? '');
$direccion  = trim($input['direccion'] ?? '');
$password   = $input['password'] ?? '';

$errores = [];

if ($nombre !== '') {
    $err = validarRequerido($nombre, 'nombre');
    if ($err) $errores[] = $err;
}

if ($email !== '') {
    $err = validarEmail($email);
    if ($err) $errores[] = $err;
    else {
        // validar unicidad de email excluyendo el usuario actual
        $stmtCheckEmail = $pdo->prepare("SELECT id FROM usuarios_negocios WHERE email = ? AND id != ?");
        $stmtCheckEmail->execute([$email, $payload['id']]);
        if ((int)$stmtCheckEmail->fetchColumn() > 0) {
            $errores[] = 'El correo ya está registrado';
        }
    }
}

if ($telefono !== '') {
    $err = validarTelefono($telefono);
    if ($err) $errores[] = $err;
}

if ($direccion !== '') {
    if (strlen($direccion) > 255) {
        $errores[] = 'La dirección no debe exceder los 255 caracteres';
    }
}

if ($password !== '') {
    if (strlen($password) < 6) {
        $errores[] = 'La contraseña debe tener al menos 6 caracteres';
    }
}

if (count($errores) > 0) {
    responderErrorValidacion($errores);
}

$pdo->beginTransaction();
try {
    // Actualizar cuenta (usuarios_negocios)
    $updates = [];
    $params = [];

    if ($nombre !== '') {
        $updates[] = 'nombre = ?';
        $params[] = $nombre;
    }
    if (array_key_exists('email', $input)) {
        $updates[] = 'email = ?';
        $params[] = $email;
    }
    if (array_key_exists('telefono', $input)) {
        $updates[] = 'telefono = ?';
        $params[] = $telefono;
    }
    if ($password !== '') {
        compatEnsureTokenVersion();
        $updates[] = 'password_hash = ?';
        $params[] = hashPassword($password);
        $updates[] = 'token_version = token_version + 1';
    }

    if (count($updates) > 0) {
        $params[] = $payload['id'];
        $sql = "UPDATE usuarios_negocios SET " . implode(', ', $updates) . " WHERE id = ?";
        $pdo->prepare($sql)->execute($params);
    }

    // Sincronizar con el anuncio del usuario (directorio_anuncios)
    $stmtAnuncio = $pdo->prepare("SELECT id FROM directorio_anuncios WHERE usuario_negocio_id = ? ORDER BY creado_en DESC LIMIT 1");
    $stmtAnuncio->execute([$payload['id']]);
    $anuncio = $stmtAnuncio->fetch(PDO::FETCH_ASSOC);

    if ($anuncio) {
        $anuncioId = (int)$anuncio['id'];
        $anuncioUpdates = [];
        $anuncioParams = [];

        if ($nombre !== '') {
            $anuncioUpdates[] = 'nombre_negocio = ?';
            $anuncioParams[] = $nombre;
        }
        if (array_key_exists('telefono', $input)) {
            $anuncioUpdates[] = 'telefono = ?';
            $anuncioParams[] = $telefono;
        }
        if (array_key_exists('direccion', $input)) {
            $anuncioUpdates[] = 'direccion = ?';
            $anuncioParams[] = $direccion ?: null;
        }

        if (count($anuncioUpdates) > 0) {
            $anuncioParams[] = $anuncioId;
            $sql = "UPDATE directorio_anuncios SET " . implode(', ', $anuncioUpdates) . " WHERE id = ? AND usuario_negocio_id = ?";
            $anuncioParams[] = $payload['id'];
            $pdo->prepare($sql)->execute($anuncioParams);
        }
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

echo json_encode([
    'success' => true,
    'message' => 'Perfil actualizado correctamente',
]);
