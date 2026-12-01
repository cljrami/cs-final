<?php
// public/api/agencias/avisos/comentarios/listar-publico.php
// Listar comentarios APROBADOS de un aviso de agencia (público, sin auth)
header('Content-Type: application/json');
ini_set('display_errors', 0);
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(405); echo json_encode(['success' => false, 'error' => 'Método no permitido']); exit; }

require_once __DIR__ . '/../../../bootstrap.php';

try {
    $pdo = getDBConnection();
    $avisoId = isset($_GET['aviso_id']) ? intval($_GET['aviso_id']) : 0;
    if ($avisoId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de aviso requerido']);
        exit;
    }

    // El aviso debe existir
    $chk = $pdo->prepare("SELECT id FROM avisos_agencia WHERE id = ? LIMIT 1");
    $chk->execute([$avisoId]);
    if (!$chk->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT c.id, c.comentario, c.puntuacion, c.created_at,
               COALESCE(u.nombre, '(usuario eliminado)') as usuario_nombre
        FROM avisos_agencia_comentarios c
        LEFT JOIN usuarios u ON u.id = c.usuario_id
        WHERE c.aviso_id = ? AND c.aprobado = 1
        ORDER BY c.created_at DESC
        LIMIT 200
    ");
    $stmt->execute([$avisoId]);
    $comentarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total = count($comentarios);
    $promedio = 0;
    if ($total > 0) {
        $sum = array_sum(array_column($comentarios, 'puntuacion'));
        $promedio = $total > 0 ? round($sum / $total, 1) : 0;
    }

    echo json_encode([
        'success' => true,
        'comentarios' => array_map(function($c) {
            return [
                'id' => (int)$c['id'],
                'comentario' => $c['comentario'],
                'puntuacion' => $c['puntuacion'] ? (int)$c['puntuacion'] : null,
                'usuario' => $c['usuario_nombre'],
                'created_at' => $c['created_at'],
                'cita_verificada' => 1,
            ];
        }, $comentarios),
        'promedio' => (float)$promedio,
        'total' => $total,
    ]);
} catch (Throwable $e) {
    error_log("Error agencias/avisos/comentarios/listar-publico.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
