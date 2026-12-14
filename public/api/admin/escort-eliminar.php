<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

$tokenData = requireAuth();
requireAdminRole($tokenData, ['admin', 'superadmin']);

$input = json_decode(file_get_contents('php://input'), true);
$id = intval($input['id'] ?? 0);

if (!$id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ID requerido']);
    exit;
}

try {
    $pdo = getDBConnection();
    $pdo->beginTransaction();

    $check = $pdo->prepare("SELECT id, nombre, email, activa, estado, eliminada FROM escorts WHERE id = ?");
    $check->execute([$id]);
    $escort = $check->fetch(PDO::FETCH_ASSOC);

    if (!$escort) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => 'Escort no encontrada']);
        exit;
    }

    if ((int)$escort['eliminada'] === 1) {
        $pdo->rollBack();
        echo json_encode(['success' => true, 'message' => 'La escort ya está en la papelera']);
        exit;
    }

    // Guardar suscripciones que se cancelan para poder reactivarlas al restaurar
    $subsStmt = $pdo->prepare("SELECT id, estado FROM suscripciones WHERE escort_id = ? AND estado IN ('activa', 'pendiente_aprobacion')");
    $subsStmt->execute([$id]);
    $suscripcionesCanceladas = $subsStmt->fetchAll(PDO::FETCH_ASSOC);

    // Solo marcar como eliminada: NO se borran datos, fotos, sticky ni archivos.
    // El borrado real se hace en escort-eliminar-definitivo.php.
    $stmt = $pdo->prepare("UPDATE escorts SET eliminada = 1, activa = 0, estado = 'eliminada', updated_at = NOW() WHERE id = ?");
    $stmt->execute([$id]);

    if (!empty($suscripcionesCanceladas)) {
        $pdo->prepare("UPDATE suscripciones SET estado = 'cancelada', actualizado_en = NOW() WHERE escort_id = ? AND estado IN ('activa', 'pendiente_aprobacion')")->execute([$id]);
    }

    $pdo->prepare("
        INSERT INTO logs_auditoria (usuario_id, escort_id, accion, tabla_afectada, registro_id, datos_anteriores, datos_nuevos, ip_address)
        VALUES (?, ?, 'eliminar_escort', 'escorts', ?, ?, ?, ?)
    ")->execute([
        $tokenData['id'],
        $id,
        $id,
        json_encode($escort),
        json_encode([
            'eliminada' => 1,
            'estado' => 'eliminada',
            'suscripciones_canceladas' => $suscripcionesCanceladas,
        ]),
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);

    $pdo->commit();

    echo json_encode(['success' => true, 'message' => 'Escort enviada a la papelera']);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log("Error escort-eliminar.php: " . $e->getMessage());
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error de base de datos']);
}
