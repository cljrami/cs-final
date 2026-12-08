<?php
// public/api/admin/avisos-agencias.php
// GET: Listar avisos de agencia (para panel admin)
// Parámetros opcionales: ?estado=pendiente_aprobacion&search=texto&page=1&limit=50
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

    $estado = isset($_GET['estado']) ? trim($_GET['estado']) : 'pendiente_aprobacion';
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = isset($_GET['limit']) ? max(1, min(100, intval($_GET['limit']))) : 50;
    $offset = ($page - 1) * $limit;

    // Estados permitidos
    $estadosValidos = ['pendiente_aprobacion', 'activo', 'rechazada', 'pausado', 'todos', 'eliminada'];

    if (!in_array($estado, $estadosValidos)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Estado no válido']);
        exit;
    }

    $where = '';
    $params = [];

    if ($estado === 'todos') {
        $where = 'av.eliminada = 0';
    } elseif ($estado === 'eliminada') {
        $where = 'av.eliminada = 1';
    } else {
        $where = 'av.estado = :estado AND av.eliminada = 0';
        $params[':estado'] = $estado;
    }

    // Búsqueda por nombre artístico o agencia
    if ($search !== '') {
        if ($where !== '') $where .= ' AND ';
        $where .= '(av.nombre_artistico LIKE :search1 OR a.nombre LIKE :search2)';
        $params[':search1'] = '%' . $search . '%';
        $params[':search2'] = '%' . $search . '%';
    }

    $countWhere = $where !== '' ? $where : '1';
    $countSql = "SELECT COUNT(*) FROM avisos_agencia av LEFT JOIN agencias a ON av.agencia_id = a.id WHERE $countWhere";
    $countStmt = $pdo->prepare($countSql);
    foreach ($params as $key => $val) {
        $countStmt->bindValue($key, $val);
    }
    $countStmt->execute();
    $total = (int)$countStmt->fetchColumn();

    $sql = "
        SELECT av.*, a.nombre, a.slug, a.logo_url, a.telefono, a.whatsapp,
               a.descripcion AS agencia_descripcion, a.logo_url as agencia_logo_url,
                a.cuenta_aprobada, a.activa, av.eliminada, a.creado_en AS agencia_creado_en
        FROM avisos_agencia av
        LEFT JOIN agencias a ON av.agencia_id = a.id
    WHERE $countWhere
    ORDER BY av.creado_en DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $avisos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $resultado = [];
    foreach ($avisos as $aviso) {
        $resultado[] = [
            'id' => (int)$aviso['id'],
            'agencia_id' => (int)$aviso['agencia_id'],
            'agencia_nombre' => $aviso['nombre'],
            'agencia_slug' => $aviso['slug'],
            'agencia_logo_url' => $aviso['agencia_logo_url'],
            'agencia_ciudad' => $aviso['ciudad'],
            'agiente_telefono' => $aviso['telefono'],
            'agencia_whatsapp' => $aviso['whatsapp'],
            'nombre_artistico' => $aviso['nombre_artistico'],
            'edad' => $aviso['edad'],
            'altura' => $aviso['altura'],
            'peso' => $aviso['peso'],
            'medidas' => $aviso['medidas'],
            'whatsapp' => $aviso['whatsapp'],
            'telefono' => $aviso['telefono'],
            'descripcion_corta' => $aviso['descripcion_corta'],
            'descripcion_larga' => $aviso['descripcion_larga'],
            'servicios' => $aviso['servicios'] ? json_decode($aviso['servicios'], true) : [],
            'foto_principal' => $aviso['foto_principal'],
            'precio' => $aviso['precio'],
            'estado' => $aviso['estado'],
            'creado_en' => $aviso['creado_en'],
'activo' => (bool)$aviso['activa'],
'eliminado' => (bool)$aviso['eliminada'],
            'agencia_cuenta_aprobada' => (bool)$aviso['cuenta_aprobada'],
            'motivo_rechazo' => $aviso['motivo_rechazo'],
            'aprobado_en' => $aviso['aprobado_en'],
        ];
    }

    echo json_encode([
        'success' => true,
        'avisos' => $resultado,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => ceil($total / $limit),
            'hasMore' => ($page * $limit) < $total,
        ]
    ]);
    exit;
} catch (Throwable $e) {
    error_log("avisos-agencias.php ERROR: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}