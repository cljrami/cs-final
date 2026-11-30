<?php
// public/api/agencias/avisos/comentarios/codigo-verificacion.php
// Generar, listar y eliminar códigos de verificación para comentarios de agencia
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

require_once __DIR__ . '/../../../../bootstrap.php';

try {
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
    $agenciaId = (int)($tokenData['id'] ?? 0);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare("
            SELECT id, codigo, creado_en, expira_en, usado, usado_por, usado_en
            FROM codigos_verificacion
            WHERE agencia_id = ?
            ORDER BY creado_en DESC
            LIMIT 50
        ");
        $stmt->execute([$agenciaId]);
        $codigos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($codigos as &$c) {
            $c['expirado'] = strtotime($c['expira_en']) < time();
        }
        echo json_encode(['success' => true, 'codigos' => $codigos]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $codigo = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $expiraEn = date('Y-m-d H:i:s', time() + 48 * 3600);

        $stmt = $pdo->prepare("INSERT INTO codigos_verificacion (agencia_id, codigo, creado_en, expira_en) VALUES (?, ?, NOW(), ?)");
        $stmt->execute([$agenciaId, $codigo, $expiraEn]);

        echo json_encode([
            'success' => true,
            'codigo' => $codigo,
            'expira_en' => $expiraEn
        ]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        $input = json_decode(file_get_contents('php://input'), true);
        $id = isset($input['id']) ? intval($input['id']) : 0;
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'ID requerido']);
            exit;
        }
        $stmt = $pdo->prepare("SELECT id FROM codigos_verificacion WHERE id = ? AND agencia_id = ?");
        $stmt->execute([$id, $agenciaId]);
        if (!$stmt->fetch()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Código no encontrado']);
            exit;
        }
        $pdo->prepare("DELETE FROM codigos_verificacion WHERE id = ? AND agencia_id = ?")->execute([$id, $agenciaId]);
        echo json_encode(['success' => true, 'message' => 'Código eliminado']);
        exit;
    }

    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
} catch (Throwable $e) {
    error_log("Error agencias/avisos/comentarios/codigo-verificacion.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
