<?php
// public/api/admin/directorio-negocio-eliminar.php
// POST: elimina definitivamente un negocio del directorio por usuario_negocio_id.
// Se usa desde Suscripciones de Negocio para negocios sin aviso o con aviso eliminado.
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/directorio-negocio-purge.php';

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData, ['admin', 'superadmin']);
    $pdo = getDBConnection();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $usuarioId = isset($input['usuario_negocio_id']) ? intval($input['usuario_negocio_id']) : 0;

    if ($usuarioId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de negocio no válido']);
        exit;
    }

    // Verificar que exista algo asociado al negocio antes de purgar.
    $existe = false;

    $stmt = $pdo->prepare("SELECT id FROM usuarios_negocios WHERE id = ? LIMIT 1");
    $stmt->execute([$usuarioId]);
    if ($stmt->fetchColumn()) {
        $existe = true;
    }

    if (!$existe) {
        $stmt = $pdo->prepare("SELECT id FROM directorio_anuncios WHERE usuario_negocio_id = ? LIMIT 1");
        $stmt->execute([$usuarioId]);
        if ($stmt->fetchColumn()) {
            $existe = true;
        }
    }

    if (!$existe && directorioPurgeTablaExiste($pdo, 'suscripciones_negocio')) {
        $stmt = $pdo->prepare("SELECT id FROM suscripciones_negocio WHERE usuario_negocio_id = ? LIMIT 1");
        $stmt->execute([$usuarioId]);
        if ($stmt->fetchColumn()) {
            $existe = true;
        }
    }

    if (!$existe) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Negocio no encontrado']);
        exit;
    }

    $resultado = purgarNegocioDirectorioPorUsuario(
        $pdo,
        $usuarioId,
        (int)$tokenData['id'],
        $_SERVER['REMOTE_ADDR'] ?? null,
        'suscripcion'
    );

    unset($resultado['success']);

    echo json_encode(array_merge(['success' => true], $resultado));
} catch (Throwable $e) {
    error_log('Error directorio-negocio-eliminar.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
