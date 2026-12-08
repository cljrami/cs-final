<?php
// public/api/admin/directorio-eliminar.php
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData, ['admin', 'superadmin']);
    $pdo = getDBConnection();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $id = isset($input['id']) ? intval($input['id']) : 0;
    $permanente = isset($input['permanente']) ? (bool)$input['permanente'] : false;

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID no válido']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT id, estado, nombre_negocio FROM directorio_anuncios WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $anuncio = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$anuncio) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Anuncio no encontrado']);
        exit;
    }

    if ($permanente) {
        require_once __DIR__ . '/directorio-negocio-purge.php';
        $resultado = purgarNegocioDirectorio($pdo, $id, (int)$tokenData['id'], $_SERVER['REMOTE_ADDR'] ?? null);

        if (!$resultado['success']) {
            http_response_code($resultado['status'] ?? 400);
            echo json_encode(['success' => false, 'error' => $resultado['error'] ?? 'No se pudo eliminar el negocio']);
            exit;
        }

        echo json_encode([
            'success' => true,
            'message' => $resultado['message'],
            'avisos_eliminados' => $resultado['avisos_eliminados'] ?? 0,
            'fotos_eliminadas' => $resultado['fotos_eliminadas'] ?? 0,
        ]);
        exit;
    }

    if ($anuncio['estado'] === 'eliminado') {
        echo json_encode([
            'success' => true,
            'message' => 'El anuncio ya está en la papelera',
        ]);
        exit;
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE directorio_anuncios SET estado = 'eliminado', actualizado_en = NOW() WHERE id = ?")->execute([$id]);
        $pdo->prepare("
            INSERT INTO logs_auditoria (usuario_id, escort_id, accion, tabla_afectada, registro_id, datos_anteriores, datos_nuevos, ip_address)
            VALUES (?, NULL, 'eliminar_anuncio', 'directorio_anuncios', ?, ?, ?, ?)
        ")->execute([
            $tokenData['id'],
            $id,
            json_encode(['estado' => $anuncio['estado'], 'nombre_negocio' => $anuncio['nombre_negocio']]),
            json_encode(['estado' => 'eliminado', 'nombre_negocio' => $anuncio['nombre_negocio']]),
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
        $pdo->commit();
    } catch (Throwable $txe) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $txe;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Anuncio enviado a la papelera',
    ]);
    exit;
} catch (Throwable $e) {
    error_log('Error directorio-eliminar.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
