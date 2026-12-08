<?php
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$payload = requireNegocioAuth();
$pdo = getDBConnection();

$stmt = $pdo->prepare("UPDATE usuarios_negocios SET primer_login = 0 WHERE id = ?");
$stmt->execute([$payload['id']]);

$token = signToken([
    'id' => (int)$payload['id'],
    'tipo' => 'negocio',
    'email' => $payload['email'] ?? '',
    'primer_login' => 0,
    'exp' => time() + 7 * 24 * 60 * 60,
]);

echo json_encode([
    'success' => true,
    'message' => 'Onboarding completado',
    'token' => $token,
    'primerLogin' => 0,
]);
