<?php
// public/api/agencias/datos/eliminar-cuenta.php
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    require_once __DIR__ . '/../../bootstrap.php';

    $pdo = getDBConnection();
    $headers = getallheaders();
    $authHeader = '';
    foreach ($headers as $k => $v) {
        if (strtolower($k) === 'authorization') { $authHeader = $v; break; }
    }

    if (!str_starts_with($authHeader, 'Bearer ')) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'No autorizado']);
        exit;
    }

    $token = substr($authHeader, 7);
    $tokenData = verifyToken($token);

    if (!$tokenData || ($tokenData['exp'] ?? 0) < time()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Token expirado']);
        exit;
    }

    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Se requiere autenticación de agencia']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $agenciaId = (int)($tokenData['id'] ?? 0);
    $password = $input['password'] ?? '';

    if ($password === '') {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Debes confirmar tu contraseña']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT password_hash, email, nombre FROM agencias WHERE id = ?");
    $stmt->execute([$agenciaId]);
    $agencia = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$agencia || !password_verify($password, $agencia['password_hash'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Contraseña incorrecta']);
        exit;
    }

    function eliminarDirectorioRecursivoAgencia(string $ruta): void {
        if (!is_dir($ruta)) return;
        $items = scandir($ruta);
        if ($items === false) return;
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $rutaItem = $ruta . DIRECTORY_SEPARATOR . $item;
            if (is_dir($rutaItem)) {
                eliminarDirectorioRecursivoAgencia($rutaItem);
            } else {
                @unlink($rutaItem);
            }
        }
        @rmdir($ruta);
    }

    $pdo->beginTransaction();

    // Eliminar datos relacionados
    try { $pdo->prepare("DELETE FROM pagos_agencia WHERE agencia_id = ?")->execute([$agenciaId]); } catch (Throwable $e) {}
    try { $pdo->prepare("DELETE FROM suscripciones_agencia WHERE agencia_id = ?")->execute([$agenciaId]); } catch (Throwable $e) {}

    // Borrado definitivo: DELETE de agencias activa cascade en avisos_agencia (y fotos/historias/comentarios)
    $pdo->prepare("DELETE FROM agencias WHERE id = ?")->execute([$agenciaId]);

    $pdo->commit();

    try {
        $pdo->prepare("DELETE FROM password_resets WHERE email = ? AND tipo = 'agencia'")->execute([$agencia['email']]);
    } catch (Throwable $e) {
        error_log('eliminar-cuenta.php password_resets error: ' . $e->getMessage());
    }

    // Borrar archivos del servidor fuera de la transacción
    $uploadBase = __DIR__ . '/../../uploads';
    $carpetas = [
        $uploadBase . '/agencias/logos/' . $agenciaId,
        $uploadBase . '/agencias/avisos/' . $agenciaId,
    ];
    foreach ($carpetas as $carpeta) {
        eliminarDirectorioRecursivoAgencia($carpeta);
    }

    // Notificación por email (best-effort)
    try {
        require_once __DIR__ . '/../../mail.php';
        sendCuentaAgenciaEliminada((string)$agencia['email'], (string)$agencia['nombre']);
        notificarAccionAgencia('agencias', $agenciaId, 'Agencia eliminó su cuenta', [
            'Nombre' => $agencia['nombre'],
            'Email' => $agencia['email'],
            'Panel' => SITE_URL . '/admin/agencias',
        ]);
    } catch (Throwable $e) {
        error_log("Error notificación eliminación agencia: " . $e->getMessage());
    }

    echo json_encode(['success' => true, 'message' => 'Cuenta y todos sus datos eliminados']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Error agencias/datos/eliminar-cuenta.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
