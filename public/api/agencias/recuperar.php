<?php
// public/api/agencias/recuperar.php

ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$json = file_get_contents('php://input');
$data = json_decode($json, true);

$email = trim($data['email'] ?? '');

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Email válido requerido']);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

rateLimitLogin('recuperar_agencia', 5, 60, strtolower($email));

$pdo = getDBConnection();
try {
    $stmt = $pdo->prepare("SELECT id, nombre FROM agencias WHERE email = ? AND eliminada = 0 LIMIT 1");
    $stmt->execute([$email]);
    $agencia = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$agencia) {
        echo json_encode(['success' => true, 'message' => 'Si el email existe, recibirás un enlace']);
        exit;
    }

    $resetToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $resetToken);
    $expira = date('Y-m-d H:i:s', time() + 3600);

    $clean = $pdo->prepare("DELETE FROM password_resets WHERE email = ? AND tipo = 'agencia'");
    $clean->execute([$email]);

    $insert = $pdo->prepare("INSERT INTO password_resets (email, token, tipo, expira_en) VALUES (?, ?, 'agencia', ?)");
    $insert->execute([$email, $tokenHash, $expira]);

    require_once __DIR__ . '/../mail.php';
    sendRecoveryAgencia((int)$agencia['id'], $resetToken);

    echo json_encode([
        'success' => true,
        'message' => 'Se ha enviado un enlace de recuperación a tu email'
    ]);
} catch (PDOException $e) {
    error_log('agencias/recuperar.php PDO error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error de base de datos']);
} catch (Throwable $e) {
    error_log('agencias/recuperar.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno']);
}
