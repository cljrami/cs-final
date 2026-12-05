<?php
// public/api/admin/agencias-listar.php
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

    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $estado = isset($_GET['estado']) ? $_GET['estado'] : 'todos';
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = isset($_GET['limit']) ? max(1, min(100, intval($_GET['limit']))) : 50;
    $offset = ($page - 1) * $limit;

    $where = [];
    $params = [];

    if ($estado === 'aprobadas') {
        $where[] = 'cuenta_aprobada = 1 AND eliminada = 0';
    } elseif ($estado === 'pendientes') {
        $where[] = 'cuenta_aprobada = 0 AND eliminada = 0';
    } elseif ($estado === 'rechazadas') {
        $where[] = 'cuenta_aprobada = 0 AND eliminada = 1';
    } elseif ($estado === 'activas') {
        $where[] = 'activa = 1 AND eliminada = 0';
    } elseif ($estado === 'inactivas') {
        $where[] = 'activa = 0 AND eliminada = 0';
    } elseif ($estado === 'eliminadas') {
        $where[] = 'eliminada = 1';
    } else {
        $where[] = 'eliminada = 0';
    }

    if ($search !== '') {
        $where[] = '(nombre LIKE :search1 OR email LIKE :search2 OR slug LIKE :search3)';
        $params[':search1'] = '%' . $search . '%';
        $params[':search2'] = '%' . $search . '%';
        $params[':search3'] = '%' . $search . '%';
    }

    $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $countSql = "SELECT COUNT(*) FROM agencias $whereClause";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $activas = (int)$pdo->query("SELECT COUNT(*) FROM agencias WHERE cuenta_aprobada = 1 AND eliminada = 0")->fetchColumn();
    $pendientes = (int)$pdo->query("SELECT COUNT(*) FROM agencias WHERE cuenta_aprobada = 0 AND eliminada = 0")->fetchColumn();
    $rechazadas = (int)$pdo->query("SELECT COUNT(*) FROM agencias WHERE cuenta_aprobada = 0 AND eliminada = 1")->fetchColumn();

    $sql = "
        SELECT id, nombre, slug, email, telefono, whatsapp, descripcion, logo_url, sitio_web,
               redes_sociales, activa, eliminada, cuenta_aprobada, creado_en, actualizado_en
        FROM agencias
        $whereClause
        ORDER BY creado_en DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $agencias = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'stats' => [
            'total' => $total,
            'activas' => $activas,
            'pendientes' => $pendientes,
            'rechazadas' => $rechazadas,
        ],
        'agencias' => array_map(function($a) {
            return [
                'id' => (int)$a['id'],
                'nombre' => $a['nombre'],
                'slug' => $a['slug'],
                'email' => $a['email'],
                'telefono' => $a['telefono'],
                'whatsapp' => $a['whatsapp'],
                'descripcion' => $a['descripcion'],
                'logo_url' => $a['logo_url'],
                'sitio_web' => $a['sitio_web'],
                'redes_sociales' => $a['redes_sociales'],
                'activa' => (int)$a['activa'],
                'eliminada' => (int)$a['eliminada'],
                'cuenta_aprobada' => (int)$a['cuenta_aprobada'],
                'creado_en' => $a['creado_en'],
                'actualizado_en' => $a['actualizado_en'],
            ];
        }, $agencias),
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => ceil($total / $limit),
            'hasMore' => ($page * $limit) < $total,
        ],
    ]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
