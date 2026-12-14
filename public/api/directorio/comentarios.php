<?php
// public/api/directorio/comentarios.php
// GET: listar comentarios aprobados de un aviso
// POST: crear un nuevo comentario
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'OPTIONS') {
        http_response_code(200);
        exit;
    }

    if ($method === 'GET') {
        $avisoId = isset($_GET['aviso_id']) ? intval($_GET['aviso_id']) : 0;
        if ($avisoId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'aviso_id requerido']);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT id, puntuacion, comentario, usuario_nombre, usuario_foto, verificado, creado_en
            FROM directorio_comentarios
            WHERE aviso_id = ? AND aprobado = 1
            ORDER BY creado_en DESC
        ");
        $stmt->execute([$avisoId]);
        $comentarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'comentarios' => array_map(function ($c) {
                return [
                    'id' => (int)$c['id'],
                    'usuario_nombre' => $c['usuario_nombre'],
                    'usuario_foto' => $c['usuario_foto'],
                    'puntuacion' => (int)$c['puntuacion'],
                    'comentario' => $c['comentario'],
                    'verificado' => (int)$c['verificado'],
                    'creado_en' => $c['creado_en'],
                ];
            }, $comentarios),
        ]);
        exit;
    }

    if ($method === 'POST') {
        $tokenData = requireUsuarioAuth();
        $usuarioId = intval($tokenData['id'] ?? 0);
        if ($usuarioId <= 0) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = [];
        }

        $avisoId = isset($input['aviso_id']) ? intval($input['aviso_id']) : 0;
        $puntuacion = isset($input['puntuacion']) ? intval($input['puntuacion']) : 5;
        $comentario = trim($input['comentario'] ?? '');

        if ($avisoId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'aviso_id requerido']);
            exit;
        }
        if ($puntuacion < 1 || $puntuacion > 5) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Puntuación inválida']);
            exit;
        }
        if ($comentario === '' || strlen($comentario) < 3) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Comentario demasiado corto']);
            exit;
        }

        // Obtener nombre real del usuario autenticado
        $stmtUser = $pdo->prepare("SELECT nombre FROM usuarios WHERE id = ?");
        $stmtUser->execute([$usuarioId]);
        $usuarioRow = $stmtUser->fetch(PDO::FETCH_ASSOC);
        $usuarioNombre = $usuarioRow ? trim($usuarioRow['nombre']) : 'Usuario';

        // Verificar que el aviso existe
        $stmtCheck = $pdo->prepare("SELECT id FROM directorio_anuncios WHERE id = ?");
        $stmtCheck->execute([$avisoId]);
        if (!$stmtCheck->fetch()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Anuncio no encontrado']);
            exit;
        }

        $stmt = $pdo->prepare("
            INSERT INTO directorio_comentarios (aviso_id, usuario_id, usuario_nombre, usuario_foto, puntuacion, comentario, aprobado, verificado)
            VALUES (?, ?, ?, NULL, ?, ?, 0, 0)
        ");
        $stmt->execute([$avisoId, $usuarioId, $usuarioNombre, $puntuacion, $comentario]);
        $newId = (int)$pdo->lastInsertId();

        echo json_encode([
            'success' => true,
            'message' => 'Comentario enviado. Queda pendiente de aprobación.',
            'id' => $newId,
        ]);
        exit;
    }

    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
} catch (Throwable $e) {
    error_log("Error directorio/comentarios.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
