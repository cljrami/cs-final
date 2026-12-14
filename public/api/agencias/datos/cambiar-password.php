<?php
// public/api/agencias/datos/cambiar-password.php
header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'PUT') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

try {
    require_once __DIR__ . '/../../bootstrap.php';

    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Se requiere autenticación de agencia']);
        exit;
    }

    $pdo = getDBConnection();
    $agenciaId = (int)($tokenData['id'] ?? 0);

    $stmt = $pdo->prepare("SELECT password_hash, email, nombre FROM agencias WHERE id = ? AND eliminada = 0");
    $stmt->execute([$agenciaId]);
    $agencia = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$agencia) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Agencia no encontrada']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = [];
    }

    $actual = (string)($input['actual'] ?? '');
    $nueva = (string)($input['nueva'] ?? '');

    $errors = [];

    if (strlen($nueva) < 8) {
        $errors['passNueva'] = 'Mínimo 8 caracteres';
    }

    if (!password_verify($actual, $agencia['password_hash'])) {
        $errors['passActual'] = 'Contraseña actual incorrecta';
    }

    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'fieldErrors' => $errors]);
        exit;
    }

    compatEnsureTokenVersion();
    $hashed = hashPassword($nueva);
    $update = $pdo->prepare("UPDATE agencias SET password_hash = ?, token_version = token_version + 1, actualizado_en = NOW() WHERE id = ? AND eliminada = 0");
    $update->execute([$hashed, $agenciaId]);

    try {
        require_once __DIR__ . '/../../mail.php';
        sendPasswordChanged((string)$agencia['email'], (string)($agencia['nombre'] ?? ''));
    } catch (Throwable $e) {
        error_log('agencias/datos/cambiar-password.php mail error: ' . $e->getMessage());
    }

    echo json_encode(['success' => true, 'message' => 'Contraseña cambiada']);
} catch (Throwable $e) {
    error_log("Error agencias/datos/cambiar-password.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
