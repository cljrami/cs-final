<?php
// public/api/admin/agencia-aprobar.php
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

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $id = isset($input['id']) ? intval($input['id']) : 0;
    $aprobar = isset($input['aprobar']) ? (bool)$input['aprobar'] : true;
    $motivo = isset($input['motivo']) ? trim((string)$input['motivo']) : '';

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID no válido']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT id, cuenta_aprobada FROM agencias WHERE id = ? AND eliminada = 0 LIMIT 1");
    $stmt->execute([$id]);
    $agencia = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$agencia) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Agencia no encontrada']);
        exit;
    }

    $estadoAnterior = (int)$agencia['cuenta_aprobada'];
    $estadoNuevo = $aprobar ? 1 : 0;

    if ($estadoAnterior !== $estadoNuevo) {
        $stmt = $pdo->prepare("UPDATE agencias SET cuenta_aprobada = ?, actualizado_en = NOW() WHERE id = ?");
        $stmt->execute([$estadoNuevo, $id]);

        try {
            require_once __DIR__ . '/../mail.php';
            if ($estadoNuevo === 1) {
                sendCuentaAgenciaAprobada($id);
            } else {
                sendCuentaAgenciaRechazada($id, $motivo);
            }
        } catch (Throwable $e) {
            error_log('agencia-aprobar.php email error: ' . $e->getMessage());
        }
    }

    echo json_encode([
        'success' => true,
        'message' => $estadoAnterior === $estadoNuevo
            ? 'La agencia ya tenía ese estado'
            : ($aprobar ? 'Agencia aprobada correctamente' : 'Agencia rechazada correctamente'),
    ]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
