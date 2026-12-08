<?php
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$payload = requireNegocioAuth();

$pdo = getDBConnection();
$stmt = $pdo->prepare("
    SELECT u.id, u.nombre, u.email, u.telefono, u.estado, u.email_verificado, u.creado_en, u.actualizado_en,
           da.direccion
    FROM usuarios_negocios u
    LEFT JOIN directorio_anuncios da ON da.usuario_negocio_id = u.id
    WHERE u.id = ?
    ORDER BY da.creado_en DESC
    LIMIT 1
");
$stmt->execute([$payload['id']]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Usuario no encontrado']);
    exit;
}

echo json_encode([
    'success' => true,
    'usuario' => [
        'id' => (int)$usuario['id'],
        'nombre' => $usuario['nombre'],
        'email' => $usuario['email'],
        'telefono' => $usuario['telefono'],
        'direccion' => $usuario['direccion'],
        'estado' => $usuario['estado'],
        'email_verificado' => (bool)$usuario['email_verificado'],
        'creado_en' => $usuario['creado_en'],
        'actualizado_en' => $usuario['actualizado_en'],
    ],
]);
