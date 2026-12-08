<?php
require_once __DIR__ . '/../bootstrap.php';
$tokenData = requireAuth();
requireAdminRole($tokenData, ['admin', 'superadmin']);

header('Content-Type: application/json; charset=utf-8');
$pdo = getDBConnection();

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'POST' || $method === 'PUT') {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $nombre = trim($input['nombre_negocio'] ?? '');
        $categoria = $input['categoria'] ?? 'otro';
        $ciudad_id = intval($input['ciudad_id'] ?? 0);
        $direccion = trim($input['direccion'] ?? '');
        $telefono = trim($input['telefono'] ?? '');
        $whatsapp = trim($input['whatsapp'] ?? '');
        $web = trim($input['web'] ?? '');
        $instagram = trim($input['instagram'] ?? '');
        $logo_url = $input['logo_url'] ?? '';
        $plan_id = intval($input['plan_id'] ?? 0);
        $destacado = intval($input['destacado'] ?? 0);
        $descripcion = trim($input['descripcion'] ?? '');
        $activo = intval($input['activo'] ?? 1);

        if ($nombre === '') {
            jsonResponse(false, ['error'=>'Nombre requerido','fieldErrors'=>['nombre_negocio'=>'Nombre requerido']]);
            return;
        }

        $slug = strtolower(preg_replace('/[^a-z0-9]+/i','-', $nombre));
        $slug = trim($slug,'-');

        $expiracion = null;
        if (isset($input['fecha_expiracion']) && $input['fecha_expiracion']) {
            $expiracion = $input['fecha_expiracion'];
        }

        if ($method === 'POST') {
            // Verificar si ya existe un anuncio para este nombre/slug
            $stmt = $pdo->prepare("SELECT id FROM directorio_anuncios WHERE nombre_negocio = ? AND slug = ? LIMIT 1");
            $stmt->execute([$nombre, $slug]);
            if ($stmt->fetch()) {
                jsonResponse(false, ['error'=>'Ya existe un anuncio con este nombre']);
                return;
            }
            $stmt = $pdo->prepare("
                INSERT INTO directorio_anuncios (nombre_negocio, slug, categoria, ciudad_id, direccion, telefono, whatsapp, web, instagram, logo_url, plan_negocio_id, destacado, activo, descripcion, fecha_expiracion, estado)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendiente')
            ");
            $stmt->execute([$nombre, $slug, $categoria, $ciudad_id ?: null, $direccion, $telefono, $whatsapp, $web, $instagram, $logo_url, $plan_id ?: null, $destacado, $activo, $descripcion, $expiracion]);
            $id = $pdo->lastInsertId();
        } else {
            $id = intval($input['id'] ?? 0);
            if (!$id) { jsonResponse(false, ['error'=>'ID requerido']); return; }
            // Verificar que el anuncio pertenezca al negocio admin
            $stmt = $pdo->prepare("SELECT id FROM directorio_anuncios WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);
            if (!$stmt->fetch()) {
                jsonResponse(false, ['error'=>'Annuncio no encontrado']);
                return;
            }
            $stmt = $pdo->prepare("
                UPDATE directorio_anuncios SET nombre_negocio=?, categoria=?, ciudad_id=?, direccion=?, telefono=?, whatsapp=?, web=?, instagram=?, logo_url=?, plan_negocio_id=?, destacado=?, activo=?, descripcion=?, fecha_expiracion=? WHERE id=?
            ");
            $stmt->execute([$nombre, $slug, $categoria, $ciudad_id ?: null, $direccion, $telefono, $whatsapp, $web, $instagram, $logo_url, $plan_id ?: null, $destacado, $activo, $descripcion, $expiracion, $id]);
        }
        jsonResponse(true, ['message'=>'Guardado']);
        return;
    }

    if ($method === 'DELETE') {
        $id = intval($_GET['id'] ?? 0);
        if (!$id) { jsonResponse(false, ['error'=>'ID requerido']); return; }

        require_once __DIR__ . '/directorio-negocio-purge.php';
        $resultado = purgarNegocioDirectorio($pdo, $id, (int)$tokenData['id'], $_SERVER['REMOTE_ADDR'] ?? null);

        if (!$resultado['success']) {
            http_response_code($resultado['status'] ?? 400);
            jsonResponse(false, ['error' => $resultado['error'] ?? 'No se pudo eliminar el negocio']);
            return;
        }

        unset($resultado['success']);
        jsonResponse(true, $resultado);
        return;
    }

    // GET
    $page = max(1, intval($_GET['page'] ?? 1));
    $limit = max(1, min(200, intval($_GET['limit'] ?? 50)));
    $offset = ($page-1)*$limit;
    $search = trim($_GET['search'] ?? '');
    $categoria = trim($_GET['categoria'] ?? '');
    $estado = trim($_GET['estado'] ?? 'todos');

    $where = [];
    $params = [];
    if ($search !== '') { $where[] = "(nombre_negocio LIKE ? OR descripcion LIKE ?)"; $like='%'.$search.'%'; $params[]=$like; $params[]=$like; }
    if ($categoria !== '') { $where[] = "LOWER(categoria) = LOWER(?)"; $params[]=$categoria; }
    if ($estado === 'activos') { $where[] = "activo = 1"; }
    if ($estado === 'inactivos') { $where[] = "activo = 0"; }

    $whereSql = $where ? 'WHERE '.implode(' AND ', $where) : '';

    // stats
    $statsStmt = $pdo->query("SELECT COUNT(*) as total FROM directorio_anuncios");
    $stats = $statsStmt->fetch();

    $stmt = $pdo->prepare("SELECT id, nombre_negocio, slug, categoria, ciudad_id, destacado, activo, descripcion, fecha_expiracion, creado_en FROM directorio_anuncios $whereSql ORDER BY destacado DESC, nombre_negocio ASC LIMIT ? OFFSET ?");
    $params[] = $limit; $params[] = $offset;
    $stmt->execute($params);
    $negocios = $stmt->fetchAll();

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM directorio_anuncios $whereSql");
    $countParams = array_slice($params, 0, -2);
    $countStmt->execute($countParams);
    $total = (int)$countStmt->fetchColumn();

    jsonResponse(true, [
        'negocios'=>$negocios,
        'stats'=>[
            'total'=> $stats['total'] ?? 0,
        ],
        'pagination'=>[
            'page'=>$page,
            'limit'=>$limit,
            'total'=>$total,
            'pages'=>ceil($total/$limit)
        ]
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    jsonResponse(false, ['error'=>$e->getMessage()]);
}
