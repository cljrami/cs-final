<?php
// public/api/agencias/avisos/historias/listar.php
header('Content-Type: application/json');
ini_set('display_errors', 0);
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

try {
    require_once __DIR__ . '/../../../bootstrap.php';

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

    $avisoId = isset($_GET['aviso_id']) ? intval($_GET['aviso_id']) : 0;
    if ($avisoId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de aviso requerido']);
        exit;
    }

    // Verificar que el aviso pertenece a la agencia
    $check = $pdo->prepare("SELECT id FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
    $check->execute([$avisoId, $agenciaId]);
    if (!$check->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }

    // Limpiar historias expiradas
    $pdo->prepare("DELETE FROM avisos_agencia_historias WHERE expira_en < NOW()")->execute();

    $stmt = $pdo->prepare("
        SELECT id, url, tipo, expira_en, vistas
        FROM avisos_agencia_historias
        WHERE aviso_id = ? AND expira_en > NOW()
        ORDER BY creado_en DESC
    ");
    $stmt->execute([$avisoId]);
    $historias = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Proxy URLs through serve-upload.php
    foreach ($historias as &$h) {
        if (!str_starts_with($h['url'], '/api/serve-upload.php')) {
            $h['url'] = '/api/serve-upload.php?path=/' . ltrim($h['url'], '/');
        }
        $h['id'] = (int)$h['id'];
        $h['vistas'] = (int)$h['vistas'];
    }
    unset($h);

    // Plan activo y permiso de Historias 24h
    $planStmt = $pdo->prepare("
        SELECT p.max_videos_por_aviso AS max_videos, p.permite_historias
        FROM suscripciones_agencia s
        JOIN planes_agencia p ON p.id = s.plan_agencia_id
        WHERE s.agencia_id = ? AND s.estado = 'activa' AND (s.fecha_fin IS NULL OR s.fecha_fin >= CURDATE())
        ORDER BY s.creado_en DESC LIMIT 1
    ");
    $planStmt->execute([$agenciaId]);
    $plan = $planStmt->fetch(PDO::FETCH_ASSOC);
    $maxVideos = $plan ? (int)$plan['max_videos'] : 0;
    $permiteHistorias = $plan ? ((int)$plan['permite_historias'] === 1) : false;

    echo json_encode(['success' => true, 'historias' => $historias, 'maxVideos' => $maxVideos, 'permiteHistorias' => $permiteHistorias]);
} catch (Throwable $e) {
    error_log("Error agencias/avisos/historias/listar.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
