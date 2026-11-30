<?php
// public/api/agencias/avisos/comentarios/listar.php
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

    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $perPage = isset($_GET['per_page']) ? max(1, min(50, intval($_GET['per_page']))) : 20;
    $offset = ($page - 1) * $perPage;

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM avisos_agencia_comentarios WHERE aviso_id = ?");
    $countStmt->execute([$avisoId]);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT c.id, c.comentario, c.puntuacion, c.aprobado, c.created_at,
               COALESCE(u.nombre, '(usuario eliminado)') as usuario_nombre
        FROM avisos_agencia_comentarios c
        LEFT JOIN usuarios u ON u.id = c.usuario_id
        WHERE c.aviso_id = ?
        ORDER BY c.created_at DESC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute([$avisoId]);
    $comentarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'comentarios' => array_map(function($c) {
            return [
                'id' => (int)$c['id'],
                'comentario' => $c['comentario'],
                'puntuacion' => $c['puntuacion'] ? (int)$c['puntuacion'] : null,
                'aprobado' => (bool)$c['aprobado'],
                'usuario_nombre' => $c['usuario_nombre'],
                'created_at' => $c['created_at'],
            ];
        }, $comentarios),
        'pagination' => [
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, ceil($total / $perPage)),
        ],
    ]);
} catch (Throwable $e) {
    error_log("Error agencias/avisos/comentarios/listar.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
