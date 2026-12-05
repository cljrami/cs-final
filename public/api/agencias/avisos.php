<?php
// public/api/agencias/avisos.php
// GET: listar avisos de la agencia autenticada
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Se requiere autenticación de agencia']);
        exit;
    }
    $pdo = getDBConnection();
    $agenciaId = (int)($tokenData['id'] ?? 0);

    $stmt = $pdo->prepare("
        SELECT id, nombre_artistico, edad, altura, peso, medidas, ciudad, whatsapp, telefono,
               descripcion_corta, descripcion_larga, servicios, foto_principal, precio,
               estado, creado_en, actualizado_en
        FROM avisos_agencia
        WHERE agencia_id = ? AND eliminada = 0
        ORDER BY creado_en DESC
    ");
    $stmt->execute([$agenciaId]);
    $avisos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'avisos' => $avisos]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
