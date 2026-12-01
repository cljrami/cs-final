<?php
// public/api/admin/comentarios-agencias.php
// Moderación de comentarios de avisos de agencia (panel admin, separado de escorts)
header('Content-Type: application/json');
ini_set('display_errors', 0);
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAdminAuth();
    $adminId = (int)($tokenData['id'] ?? 0);
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'PUT') {
        $input = json_decode(file_get_contents('php://input'), true);
        $id = isset($input['id']) ? intval($input['id']) : 0;
        $accion = $input['accion'] ?? '';
        $motivo = trim($input['motivo'] ?? '');
        if ($id <= 0 || !in_array($accion, ['aprobar', 'rechazar'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
            exit;
        }
        $aprobado = $accion === 'aprobar' ? 1 : 0;
        $previo = $pdo->prepare("SELECT c.id, c.aviso_id, c.usuario_id, c.comentario, c.aprobado, a.nombre_artistico, ag.nombre as agencia_nombre
            FROM avisos_agencia_comentarios c
            JOIN avisos_agencia a ON a.id = c.aviso_id
            JOIN agencias ag ON ag.id = a.agencia_id
            WHERE c.id = ?");
        $previo->execute([$id]);
        $row = $previo->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Comentario no encontrado']);
            exit;
        }
        $pdo->prepare("UPDATE avisos_agencia_comentarios SET aprobado = ? WHERE id = ?")->execute([$aprobado, $id]);

        // Auditoría
        $pdo->prepare("INSERT INTO logs_auditoria (usuario_id, escort_id, accion, tabla_afectada, registro_id, datos_anteriores, datos_nuevos, ip_address, user_agent, created_at) VALUES (?, ?, ?, 'avisos_agencia_comentarios', ?, ?, ?, ?, ?, NOW())")
            ->execute([
                $adminId,
                null,
                $accion === 'aprobar' ? 'aprobar_comentario_aviso' : 'rechazar_comentario_aviso',
                $id,
                json_encode(['aprobado_previo' => (bool)$row['aprobado']]),
                json_encode(['aprobado' => $aprobado, 'motivo_rechazo' => $motivo !== '' ? $motivo : null, 'aviso' => $row['nombre_artistico'], 'agencia' => $row['agencia_nombre']]),
                $_SERVER['REMOTE_ADDR'] ?? null,
                $_SERVER['HTTP_USER_AGENT'] ?? null,
            ]);

        // Notificar al autor (usuario) cuando se rechaza, con motivo
        if ($accion === 'rechazar' && isset($row['usuario_id']) && $row['usuario_id'] > 0) {
            $mensaje = $motivo !== ''
                ? "Tu comentario para el aviso \"{$row['nombre_artistico']}\" fue rechazado: {$motivo}"
                : "Tu comentario para el aviso \"{$row['nombre_artistico']}\" fue rechazado por el moderador.";
            $pdo->prepare("INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, url, created_at) VALUES (?, 'sistema', 'Comentario rechazado', ?, '/agencia-aviso/{$row['aviso_id']}', NOW())")
                ->execute([(int)$row['usuario_id'], $mensaje]);
        }

        echo json_encode(['success' => true]);
        exit;
    }

    if ($method === 'DELETE') {
        requireAdminRole($tokenData, ['admin', 'superadmin']);
        $input = json_decode(file_get_contents('php://input'), true);
        $id = isset($input['id']) ? intval($input['id']) : 0;
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'ID requerido']);
            exit;
        }
        $check = $pdo->prepare("SELECT id FROM avisos_agencia_comentarios WHERE id = ?");
        $check->execute([$id]);
        if (!$check->fetch()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Comentario no encontrado']);
            exit;
        }
        $pdo->prepare("DELETE FROM avisos_agencia_comentarios WHERE id = ?")->execute([$id]);
        $pdo->prepare("INSERT INTO logs_auditoria (usuario_id, escort_id, accion, tabla_afectada, registro_id, ip_address, user_agent, created_at) VALUES (?, ?, 'eliminar_comentario_aviso', 'avisos_agencia_comentarios', ?, ?, ?, NOW())")
            ->execute([$adminId, null, $id, $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null]);
        echo json_encode(['success' => true, 'message' => 'Comentario eliminado']);
        exit;
    }

    // GET: listar comentarios de avisos de agencia
    $search = trim($_GET['search'] ?? '');
    $estado = trim($_GET['estado'] ?? ''); // pendientes, aprobados, todos
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $perPage = isset($_GET['per_page']) ? max(1, min(50, intval($_GET['per_page']))) : 20;
    $offset = ($page - 1) * $perPage;

    $where = "WHERE 1=1";
    $params = [];
    if ($estado === 'pendientes') {
        $where .= " AND c.aprobado = 0";
    } elseif ($estado === 'aprobados') {
        $where .= " AND c.aprobado = 1";
    }
    if ($search !== '') {
        $where .= " AND (c.id LIKE ? OR c.comentario LIKE ? OR u.nombre LIKE ? OR a.nombre_artistico LIKE ? OR ag.nombre LIKE ?)";
        $s = "%{$search}%";
        $params = [$s, $s, $s, $s, $s];
    }

    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM avisos_agencia_comentarios c
        LEFT JOIN usuarios u ON u.id = c.usuario_id
        LEFT JOIN avisos_agencia a ON a.id = c.aviso_id
        LEFT JOIN agencias ag ON ag.id = a.agencia_id $where");
    $stmtCount->execute($params);
    $total = (int)$stmtCount->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT c.id, c.comentario, c.puntuacion, c.aprobado, c.created_at,
               COALESCE(u.nombre, '(usuario eliminado)') as usuario_nombre,
               a.nombre_artistico as aviso_nombre,
               ag.nombre as agencia_nombre,
               c.aviso_id, c.usuario_id
        FROM avisos_agencia_comentarios c
        LEFT JOIN usuarios u ON u.id = c.usuario_id
        LEFT JOIN avisos_agencia a ON a.id = c.aviso_id
        LEFT JOIN agencias ag ON ag.id = a.agencia_id
        $where
        ORDER BY c.created_at DESC
        LIMIT $perPage OFFSET $offset");
    $stmt->execute($params);
    $comentarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmtPend = $pdo->query("SELECT COUNT(*) FROM avisos_agencia_comentarios WHERE aprobado = 0");
    $pendientes = (int)$stmtPend->fetchColumn();
    $stmtAprob = $pdo->query("SELECT COUNT(*) FROM avisos_agencia_comentarios WHERE aprobado = 1");
    $aprobados = (int)$stmtAprob->fetchColumn();

    echo json_encode([
        'success' => true,
        'comentarios' => array_map(function($c) {
            return [
                'id' => (int)$c['id'],
                'comentario' => $c['comentario'],
                'puntuacion' => $c['puntuacion'] ? (int)$c['puntuacion'] : null,
                'aprobado' => (bool)$c['aprobado'],
                'usuario' => $c['usuario_nombre'],
                'aviso' => $c['aviso_nombre'],
                'agencia' => $c['agencia_nombre'],
                'aviso_id' => (int)$c['aviso_id'],
                'created_at' => $c['created_at'],
            ];
        }, $comentarios),
        'stats' => ['pendientes' => $pendientes, 'aprobados' => $aprobados, 'total' => $total],
        'pagination' => [
            'total' => $total, 'page' => $page, 'per_page' => $perPage,
            'total_pages' => max(1, ceil($total / $perPage)),
        ],
    ]);
} catch (Throwable $e) {
    error_log("Error admin/comentarios-agencias.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
