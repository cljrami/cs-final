<?php
// public/api/agencias/avisos/por-ciudad.php
// GET: Listado paginado de avisos de agencia activos de una ciudad (para mezclar en listados de ciudad)
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../bootstrap.php';

try {
    $pdo = getDBConnection();

    $ciudad = trim($_GET['ciudad'] ?? '');
    $page = max(1, intval($_GET['page'] ?? 1));
    $limit = min(200, max(1, intval($_GET['limit'] ?? 20)));
    $offset = ($page - 1) * $limit;

    // Resolve ciudad_id from ciudad name
    $ciudadId = 0;
    if ($ciudad !== '') {
        $stmtC = $pdo->prepare("SELECT id FROM ciudades WHERE LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(nombre, 'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u'),'ñ','n')) = LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(?, 'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u'),'ñ','n')) LIMIT 1");
        $stmtC->execute([$ciudad]);
        $ciudadId = (int)$stmtC->fetchColumn();
    }

    $where = ["av.estado = 'activo'", "a.eliminada = 0", "a.cuenta_aprobada = 1",
        "EXISTS (SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = a.id AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE()))"];
    $params = [];

    if ($ciudad !== '') {
        $ciudadNorm = strtolower(str_replace(
            ['á','é','í','ó','ú','ñ','Á','É','Í','Ó','Ú','Ñ'],
            ['a','e','i','o','u','n','a','e','i','o','u','n'],
            $ciudad
        ));
        $where[] = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(av.ciudad, 'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u'),'ñ','n')) = ?";
        $params[] = $ciudadNorm;
    }

    if (!empty($_GET['q'])) {
        $where[] = "(av.nombre_artistico LIKE ? OR av.ciudad LIKE ? OR a.nombre LIKE ?)";
        $searchTerm = '%' . $_GET['q'] . '%';
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }

    $whereClause = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM avisos_agencia av JOIN agencias a ON a.id = av.agencia_id WHERE $whereClause");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT av.id, av.nombre_artistico, av.edad, av.ciudad, av.foto_principal, av.estado, av.audio_preview,
               av.en_gira, av.gira_ciudad_id, av.gira_fecha_inicio, av.gira_fecha_fin, av.creado_en,
               av.precio, a.nombre AS agencia_nombre, a.slug AS agencia_slug,
               COALESCE(sa.orden, 0) AS sticky_orden
        FROM avisos_agencia av
        JOIN agencias a ON a.id = av.agencia_id
        LEFT JOIN sticky_aviso sa ON sa.aviso_id = av.id AND sa.ciudad_id = ?
        WHERE $whereClause
        ORDER BY RAND()
        LIMIT $limit OFFSET $offset
    ");
    // Prepend ciudadId to params for the sticky join
    array_unshift($params, $ciudadId);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $avisos = [];
    foreach ($rows as $r) {
        $giraCiudad = null;
        if (!empty($r['gira_ciudad_id'])) {
            $gcStmt = $pdo->prepare("SELECT nombre FROM ciudades WHERE id = ? LIMIT 1");
            $gcStmt->execute([(int)$r['gira_ciudad_id']]);
            $giraCiudad = $gcStmt->fetchColumn() ?: null;
        }

        $avisos[] = [
            'id' => (int)$r['id'],
            'nombre' => $r['nombre_artistico'] ?: 'Aviso',
            'slug' => $r['agencia_slug'],
            'edad' => $r['edad'] ? (int)$r['edad'] : null,
            'ciudad' => $r['ciudad'],
            'foto_principal' => $r['foto_principal'],
            'vip' => 0,
            'verificado' => 0,
            'destacado' => 0,
            'estado' => $r['estado'],
            'likes' => 0,
            'visitas_perfil' => 0,
            'rating' => 0,
            'total_valoraciones' => 0,
            'tarifa_1h' => null,
            'servicios' => [],
            'plan' => null,
            'extras_count' => 0,
            'en_gira' => (int)($r['en_gira'] ?? 0),
            'gira_ciudad' => $giraCiudad,
            'gira_activa' => 0,
            'gira_fecha_inicio' => $r['gira_fecha_inicio'],
            'gira_fecha_fin' => $r['gira_fecha_fin'],
            'ciudad_base' => $r['ciudad'],
            'descripcion_corta' => null,
            'audio_preview' => $r['audio_preview'] ?? null,
            'created_at' => $r['creado_en'],
            'fecha_aprobacion' => null,
            'sticky' => 0,
            'sticky_orden' => 0,
            'disponible_ahora' => 0,
            'verificado_vigente' => 0,
            'vip_vigente' => 0,
            'destacado_vigente' => 0,
            'sticky_vigente' => 0,
            'activa_vigente' => 1,
            'plan_vencido' => false,
            'is_aviso' => true,
            'agencia_nombre' => $r['agencia_nombre'],
            'url' => '/' . $r['agencia_slug'] . '/escort-' . $r['id'],
            'sticky_orden' => (int)($r['sticky_orden'] ?? 0),
            'sticky' => (int)($r['sticky_orden'] ?? 0) > 0 ? 1 : 0,
        ];
    }

    echo json_encode([
        'success' => true,
        'ciudad' => $ciudad,
        'total' => $total,
        'data' => $avisos,
        'page' => $page,
        'has_more' => ($page * $limit) < $total,
    ]);
} catch (Throwable $e) {
    error_log("Error agencias/avisos/por-ciudad.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
