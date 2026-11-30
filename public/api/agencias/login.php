<?php
// public/api/agencias/login.php
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();
    $input = json_decode(file_get_contents('php://input'), true);

    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';

    if (empty($email) || empty($password)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Email y contraseña requeridos']);
        exit;
    }

    // Rate limit básico para login de agencia
    require_once __DIR__ . '/../bootstrap.php';
    rateLimitLogin('login_agencia', 10, 15, strtolower($email));

    $stmt = $pdo->prepare("SELECT id, nombre, email, password_hash, telefono, whatsapp, descripcion, logo_url, sitio_web, redes_sociales, activa, eliminada, cuenta_aprobada, slug, token_version FROM agencias WHERE email = ?");
    $stmt->execute([$email]);
    $agencia = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$agencia) {
        password_verify($password, '$2y$12$cqBFJdbT1wCVHlckB1Mz.uA8UUor2HjyinboWpzHNSt6Qf4pWagD');
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Credenciales incorrectas']);
        exit;
    }

    if (!password_verify($password, $agencia['password_hash'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Credenciales incorrectas']);
        exit;
    }

    if ((int)$agencia['eliminada'] === 1) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error' => 'Cuenta eliminada',
            'eliminada' => true
        ]);
        exit;
    }

    rateLimitReset('login_agencia', strtolower($email));

    require_once __DIR__ . '/../bootstrap.php';
    $tokenData = [
        'id' => $agencia['id'],
        'email' => $agencia['email'],
        'tipo' => 'agencia',
        'rol' => 'agencia',
        'tv' => (int)($agencia['token_version'] ?? 0),
        'exp' => time() + (7 * 24 * 60 * 60)
    ];
    $token = signToken($tokenData);

    echo json_encode([
        'success' => true,
        'token' => $token,
        'agencia' => [
            'id' => (int)$agencia['id'],
            'nombre' => $agencia['nombre'],
            'email' => $agencia['email'],
            'slug' => $agencia['slug'],
            'logo_url' => $agencia['logo_url'],
            'descripcion' => $agencia['descripcion'],
            'telefono' => $agencia['telefono'],
            'whatsapp' => $agencia['whatsapp'],
            'sitio_web' => $agencia['sitio_web'],
            'redes_sociales' => $agencia['redes_sociales'],
            'activa' => (int)$agencia['activa'],
            'cuenta_aprobada' => (int)$agencia['cuenta_aprobada']
        ]
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
