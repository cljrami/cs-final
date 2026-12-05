<?php
// public/api/agencias/datos/actualizar.php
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

    $check = $pdo->prepare("SELECT id FROM agencias WHERE id = ? AND eliminada = 0");
    $check->execute([$agenciaId]);
    if (!$check->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Agencia no encontrada']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = [];
    }

    $email = trim((string)($input['email'] ?? ''));
    $telefono = trim((string)($input['telefono'] ?? ''));
    $whatsapp = trim((string)($input['whatsapp'] ?? ''));

    $errors = [];

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Email inválido';
    } else {
        $checkEmail = $pdo->prepare("SELECT id FROM agencias WHERE email = ? AND id != ?");
        $checkEmail->execute([$email, $agenciaId]);
        if ($checkEmail->fetch()) {
            $errors['email'] = 'Este email ya está en uso';
        }
    }

    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'fieldErrors' => $errors]);
        exit;
    }

    $stmt = $pdo->prepare("
        UPDATE agencias
        SET email = ?, telefono = ?, whatsapp = ?, actualizado_en = NOW()
        WHERE id = ? AND eliminada = 0
    ");
    $stmt->execute([
        $email,
        $telefono !== '' ? $telefono : null,
        $whatsapp !== '' ? $whatsapp : null,
        $agenciaId,
    ]);

    echo json_encode(['success' => true, 'message' => 'Datos actualizados']);
} catch (Throwable $e) {
    error_log("Error agencias/datos/actualizar.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
