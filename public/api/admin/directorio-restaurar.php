<?php
// public/api/admin/directorio-restaurar.php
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

    if ($anuncio['estado'] !== 'eliminado') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'El anuncio no está en la papelera']);
        exit;
    }

    $logStmt = $pdo->prepare("
        SELECT datos_anteriores
        FROM logs_auditoria
        WHERE accion = 'eliminar_anuncio' AND tabla_afectada = 'directorio_anuncios' AND registro_id = ?
        ORDER BY id DESC LIMIT 1
    ");
    $logStmt->execute([$id]);
    $log = $logStmt->fetch(PDO::FETCH_ASSOC);

    $estadoPrevio = 'pendiente';
    if ($log) {
        $anteriores = json_decode($log['datos_anteriores'] ?? '', true);
        if (is_array($anteriores) && !empty($anteriores['estado'])) {
            $estadoLog = (string)$anteriores['estado'];
            if (in_array($estadoLog, ['pendiente', 'aprobado', 'rechazado', 'expirado'], true)) {
                $estadoPrevio = $estadoLog;
            }
        }
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE directorio_anuncios SET estado = ?, actualizado_en = NOW() WHERE id = ?")
            ->execute([$estadoPrevio, $id]);
        $pdo->prepare("
            INSERT INTO logs_auditoria (usuario_id, escort_id, accion, tabla_afectada, registro_id, datos_anteriores, datos_nuevos, ip_address)
            VALUES (?, NULL, 'restaurar_anuncio', 'directorio_anuncios', ?, ?, ?, ?)
        ")->execute([
            $tokenData['id'],
            $id,
            json_encode(['estado' => 'eliminado']),
            json_encode(['estado' => $estadoPrevio, 'nombre_negocio' => $anuncio['nombre_negocio']]),
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
        $pdo->commit();
    } catch (Throwable $txe) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $txe;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Anuncio restaurado correctamente',
        'estado' => $estadoPrevio,
    ]);
    exit;
} catch (Throwable $e) {
    error_log('Error directorio-restaurar.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
