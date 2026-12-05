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

    // Verificar que la escort está en la papelera
    $check = $pdo->prepare("SELECT id, nombre, email, activa, estado, eliminada FROM escorts WHERE id = ?");
    $check->execute([$id]);
    $escort = $check->fetch(PDO::FETCH_ASSOC);

    if (!$escort) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => 'Escort no encontrada']);
        exit;
    }

    if ((int)$escort['eliminada'] !== 1) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => 'La escort no está en la papelera']);
        exit;
    }

    // Recuperar estado previo y suscripciones canceladas desde el log de papelera
    $logStmt = $pdo->prepare("
        SELECT datos_anteriores, datos_nuevos
        FROM logs_auditoria
        WHERE escort_id = ? AND accion = 'eliminar_escort'
        ORDER BY id DESC LIMIT 1
    ");
    $logStmt->execute([$id]);
    $log = $logStmt->fetch(PDO::FETCH_ASSOC);

    $estadoPrevio = 'pendiente';
    $activaPrevio = 0;
    $nombrePrevio = !empty($escort['nombre']) ? $escort['nombre'] : 'Escort';
    $suscripcionesCanceladas = [];

    if ($log) {
        $anteriores = json_decode($log['datos_anteriores'] ?? '[]', true);
        if (is_array($anteriores)) {
            if (!empty($anteriores['estado']) && $anteriores['estado'] !== 'eliminada') {
                $estadoPrevio = $anteriores['estado'];
            }
            if (isset($anteriores['activa'])) {
                $activaPrevio = (int)$anteriores['activa'];
            }
            if (!empty($anteriores['nombre'])) {
                $nombrePrevio = $anteriores['nombre'];
            }
        }

        $nuevos = json_decode($log['datos_nuevos'] ?? '[]', true);
        if (is_array($nuevos) && !empty($nuevos['suscripciones_canceladas']) && is_array($nuevos['suscripciones_canceladas'])) {
            $suscripcionesCanceladas = $nuevos['suscripciones_canceladas'];
        }
    }

    // Restaurar la escort conservando todos sus datos y su estado previo
    $stmt = $pdo->prepare("UPDATE escorts SET eliminada = 0, activa = ?, estado = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$activaPrevio, $estadoPrevio, $id]);

    // Reactivar las suscripciones canceladas al enviar a la papelera
    if (!empty($suscripcionesCanceladas)) {
        foreach ($suscripcionesCanceladas as $s) {
            $sid = (int)($s['id'] ?? 0);
            if ($sid <= 0) continue;
            $nuevoEstado = in_array($s['estado'] ?? '', ['activa', 'pendiente_aprobacion'], true) ? $s['estado'] : 'activa';
            $pdo->prepare("UPDATE suscripciones SET estado = ?, actualizado_en = NOW() WHERE id = ? AND escort_id = ? AND estado = 'cancelada'")
                ->execute([$nuevoEstado, $sid, $id]);
        }
    } else {
        // Compatibilidad con escorts enviadas a papelera antes de este cambio:
        // reactivar suscripciones canceladas que sigan vigentes
        $pdo->prepare("UPDATE suscripciones SET estado = 'activa', actualizado_en = NOW() WHERE escort_id = ? AND estado = 'cancelada' AND fecha_fin >= CURDATE()")->execute([$id]);
    }

    // Log de auditoria
    $pdo->prepare("
        INSERT INTO logs_auditoria (usuario_id, escort_id, accion, tabla_afectada, registro_id, datos_nuevos, ip_address)
        VALUES (?, ?, 'restaurar_escort', 'escorts', ?, ?, ?)
    ")->execute([
        $tokenData['id'],
        $id,
        $id,
        json_encode($escort),
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);

    // Notificar a administradores
    $pdo->prepare("
        INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, url, escort_id)
        VALUES (NULL, 'sistema', 'Escort restaurada', ?, '/admin/escorts', ?)
    ")->execute([
        "{$nombrePrevio} (ID {$id}) fue restaurada desde la papelera.",
        $id
    ]);

    $pdo->commit();

    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log("Error escort-restaurar.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error de base de datos']);
}
