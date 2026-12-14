<?php
// public/api/admin/aviso-agencia-aprobar.php
// POST: Aprobar o rechazar un aviso de agencia
// Body JSON: { id: 123, accion: 'aprobar'|'rechazar', motivo?: 'texto opcional' }
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData);
    $pdo = getDBConnection();

    $input = json_decode(file_get_contents('php://input'), true);
    $id = isset($input['id']) ? intval($input['id']) : 0;
    $accion = isset($input['accion']) ? trim($input['accion']) : '';
    $motivo = isset($input['motivo']) ? trim($input['motivo']) : '';

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de aviso no válido']);
        exit;
    }

    if (!in_array($accion, ['aprobar', 'rechazar', 'pausar'])) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Acción no válida']);
        exit;
    }

    // Verificar que el aviso existe y pertenece a una agencia
    $checkStmt = $pdo->prepare("SELECT av.*, a.nombre, a.cuenta_aprobada, a.activa FROM avisos_agencia av JOIN agencias a ON av.agencia_id = a.id WHERE av.id = ?");
    $checkStmt->execute([$id]);
    $aviso = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if (!$aviso) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }

    // Si la agencia no tiene cuenta aprobada, no permitir aprobación
    if ((int)$aviso['cuenta_aprobada'] === 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'La cuenta de la agencia no está aprobada']);
        exit;
    }

    $now = date('Y-m-d H:i:s');
    $adminId = (int)($tokenData['id'] ?? 0);

    if ($accion === 'aprobar') {
        try {
            $stmt = $pdo->prepare("
                UPDATE avisos_agencia 
                SET estado = 'activo', aprobado_en = ?, aprobado_por = ?, actualizado_en = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$now, $adminId, $id]);
        } catch (Throwable $e) {
            error_log("aviso-agencia-aprobar aprobar full UPDATE failed: " . $e->getMessage());
            // Fallback: solo actualizar estado (sin columnas de moderación)
            $stmt = $pdo->prepare("UPDATE avisos_agencia SET estado = 'activo' WHERE id = ?");
            $stmt->execute([$id]);
        }
        $message = 'Aviso de agencia aprobado correctamente';
    } elseif ($accion === 'pausar') {
        try {
            $stmt = $pdo->prepare("
                UPDATE avisos_agencia 
                SET estado = 'pausado', actualizado_en = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$id]);
        } catch (Throwable $e) {
            error_log("aviso-agencia-aprobar pausar full UPDATE failed: " . $e->getMessage());
            $stmt = $pdo->prepare("UPDATE avisos_agencia SET estado = 'pausado' WHERE id = ?");
            $stmt->execute([$id]);
        }
        $message = 'Aviso de agencia pausado correctamente';
    } else {
        // Rechazar: setear estado a 'rechazada' y motivo
        try {
            $stmt = $pdo->prepare("
                UPDATE avisos_agencia 
                SET estado = 'rechazada', motivo_rechazo = ?, aprobado_en = NULL, aprobado_por = NULL, actualizado_en = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$motivo, $id]);
        } catch (Throwable $e) {
            error_log("aviso-agencia-aprobar rechazar full UPDATE failed: " . $e->getMessage());
            $stmt = $pdo->prepare("UPDATE avisos_agencia SET estado = 'rechazada' WHERE id = ?");
            $stmt->execute([$id]);
        }
        $message = 'Aviso de agencia rechazado';
    }

    echo json_encode(['success' => true, 'message' => $message]);
    exit;
} catch (Throwable $e) {
    error_log("aviso-agencia-aprobar.php ERROR: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}