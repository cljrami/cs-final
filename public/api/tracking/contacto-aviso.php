<?php
// public/api/tracking/contacto-aviso.php
// POST: contar clics de contacto (whatsapp/llamar) en avisos de agencia
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

try {
    $pdo = getDBConnection();
    $input = json_decode(file_get_contents('php://input'), true);
    $avisoId = isset($input['aviso_id']) ? intval($input['aviso_id']) : 0;
    $tipo = isset($input['tipo']) ? $input['tipo'] : 'whatsapp';

    if ($avisoId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'aviso_id requerido']);
        exit;
    }

    if (!in_array($tipo, ['whatsapp', 'llamar'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'tipo debe ser whatsapp o llamar']);
        exit;
    }

    // Rate limiting: max 5 por aviso por minuto, max 50 por IP por hora
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM rate_limits
            WHERE ip = ? AND endpoint = CONCAT('aviso_', ?) AND contador >= 5
            AND ventana_inicio >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
        ");
        $stmt->execute([$ip, $avisoId]);
        if ($stmt->fetchColumn() > 0) {
            http_response_code(429);
            echo json_encode(['success' => false, 'error' => 'Demasiadas solicitudes. Inténtalo más tarde.']);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM rate_limits
            WHERE ip = ? AND endpoint = 'contacto_aviso_ip'
            AND ventana_inicio >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");
        $stmt->execute([$ip]);
        if ($stmt->fetchColumn() >= 50) {
            http_response_code(429);
            echo json_encode(['success' => false, 'error' => 'Límite de contactos alcanzado. Inténtalo más tarde.']);
            exit;
        }

        $stmt = $pdo->prepare("
            INSERT INTO rate_limits (ip, endpoint, contador, ventana_inicio)
            VALUES (?, CONCAT('aviso_', ?), 1, NOW())
            ON DUPLICATE KEY UPDATE
                contador = contador + 1,
                ventana_inicio = IF(ventana_inicio < DATE_SUB(NOW(), INTERVAL 1 MINUTE), NOW(), ventana_inicio)
        ");
        $stmt->execute([$ip, $avisoId]);

        $stmt = $pdo->prepare("
            INSERT INTO rate_limits (ip, endpoint, contador, ventana_inicio)
            VALUES (?, 'contacto_aviso_ip', 1, NOW())
            ON DUPLICATE KEY UPDATE contador = contador + 1
        ");
        $stmt->execute([$ip]);
    } catch (Throwable $e) {
        // Rate limiting is not critical, continue
    }

    $check = $pdo->prepare("
        SELECT av.id
        FROM avisos_agencia av
        JOIN agencias ag ON ag.id = av.agencia_id
        WHERE av.id = ? AND av.estado = 'activo' AND ag.activa = 1 AND ag.eliminada = 0
          AND EXISTS (SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = ag.id AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE()))
    ");
    $check->execute([$avisoId]);
    if (!$check->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }

    $col = $tipo === 'whatsapp' ? 'contactos_whatsapp' : 'contactos_llamar';
    try {
        $stmt = $pdo->prepare("UPDATE avisos_agencia SET {$col} = {$col} + 1 WHERE id = ?");
        $stmt->execute([$avisoId]);
    } catch (Throwable $e) {
        // columna no existe - ignorar
    }

    echo json_encode(['success' => true]);
    exit;
} catch (Throwable $e) {
    error_log("Error tracking/contacto-aviso.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
