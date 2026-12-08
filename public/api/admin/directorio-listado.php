<?php
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$tokenData = requireAuth();
requireAdminRole($tokenData, ['admin', 'superadmin']);

$pdo = getDBConnection();

// Expiración perezosa: marcar aprobados vencidos
try {
    $pdo->exec("UPDATE directorio_anuncios SET estado = 'expirado', actualizado_en = NOW() WHERE estado = 'aprobado' AND fecha_expiracion IS NOT NULL AND fecha_expiracion < CURDATE()");
} catch (Throwable $e) {
    error_log('directorio-listado expiración: ' . $e->getMessage());
}

$page   = max(1, intval($_GET['page'] ?? 1));
$limit  = max(1, min(100, intval($_GET['limit'] ?? 20)));
$offset = ($page - 1) * $limit;

$estado   = $_GET['estado'] ?? '';
$buscar   = trim($_GET['buscar'] ?? '');
$categoria= trim($_GET['categoria'] ?? '');

$where = [];
$params = [];

if ($estado !== '') {
    $where[] = 'da.estado = ?';
    $params[] = $estado;
} else {
    $where[] = "(da.estado IS NULL OR da.estado <> 'eliminado')";
}
if ($categoria !== '') {
    $where[] = 'da.categoria = ?';
    $params[] = $categoria;
}
if ($buscar !== '') {
    $where[] = '(da.nombre_negocio LIKE ? OR da.categoria LIKE ?)';
    $like = '%' . $buscar . '%';
    $params[] = $like;
    $params[] = $like;
}

$whereSql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "
    SELECT da.id, da.nombre_negocio, da.slug, da.categoria, da.descripcion,
           da.telefono, da.whatsapp, da.web, da.instagram, da.logo_url,
           da.estado, da.motivo_rechazo, da.fecha_expiracion, da.creado_en,
           da.actualizado_en, da.plan_negocio_id, da.usuario_negocio_id,
           da.plan_estado_pago, da.plan_comprobante_url, da.plan_solicitado_en, da.plan_aprobado_en,
           p.nombre AS plan_nombre,
           u.nombre AS usuario_nombre, u.email AS usuario_email,
           c.nombre AS ciudad_nombre
    FROM directorio_anuncios da
    LEFT JOIN planes_negocio p ON p.id = da.plan_negocio_id
    LEFT JOIN usuarios_negocios u ON u.id = da.usuario_negocio_id
    LEFT JOIN ciudades c ON c.id = da.ciudad_id
    $whereSql
    ORDER BY da.creado_en DESC
    LIMIT ? OFFSET ?
";
$params[] = $limit;
$params[] = $offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$anuncios = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Contar total
$countSql = "
    SELECT COUNT(*) as total
    FROM directorio_anuncios da
    LEFT JOIN planes_negocio p ON p.id = da.plan_negocio_id
    LEFT JOIN usuarios_negocios u ON u.id = da.usuario_negocio_id
    LEFT JOIN ciudades c ON c.id = da.ciudad_id
    $whereSql
";
$countParams = array_slice($params, 0, count($params) - 2);
$stmtCount = $pdo->prepare($countSql);
$stmtCount->execute($countParams);
$total = (int)$stmtCount->fetchColumn();

echo json_encode([
    'success' => true,
    'anuncios' => array_map(function($a) {
        return [
            'id' => (int)$a['id'],
            'nombre_negocio' => $a['nombre_negocio'],
            'slug' => $a['slug'],
            'categoria' => $a['categoria'],
            'descripcion' => $a['descripcion'],
            'telefono' => $a['telefono'],
            'whatsapp' => $a['whatsapp'],
            'web' => $a['web'],
            'instagram' => $a['instagram'],
            'logo_url' => $a['logo_url'],
            'estado' => $a['estado'],
            'motivo_rechazo' => $a['motivo_rechazo'],
            'fecha_expiracion' => $a['fecha_expiracion'],
            'creado_en' => $a['creado_en'],
            'actualizado_en' => $a['actualizado_en'],
            'plan' => [
                'id' => (int)$a['plan_negocio_id'],
                'nombre' => $a['plan_nombre'],
            ],
            'plan_estado_pago' => $a['plan_estado_pago'],
            'plan_comprobante_url' => $a['plan_comprobante_url'],
            'plan_solicitado_en' => $a['plan_solicitado_en'],
            'plan_aprobado_en' => $a['plan_aprobado_en'],
            'usuario' => [
                'id' => (int)$a['usuario_negocio_id'],
                'nombre' => $a['usuario_nombre'],
                'email' => $a['usuario_email'],
            ],
            'ciudad' => $a['ciudad_nombre'],
            'url' => '/directorio/negocio/' . $a['slug'],
        ];
    }, $anuncios),
    'pagination' => [
        'page' => $page,
        'limit' => $limit,
        'total' => $total,
        'has_more' => $offset + $limit < $total,
    ],
]);