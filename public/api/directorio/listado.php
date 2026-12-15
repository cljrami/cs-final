<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/validar.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = getDBConnection();

    // Expiración perezosa: los anuncios aprobados vencidos dejan de mostrarse.
    try {
        $pdo->exec("UPDATE directorio_anuncios SET estado = 'expirado', actualizado_en = NOW() WHERE estado = 'aprobado' AND fecha_expiracion IS NOT NULL AND fecha_expiracion < CURDATE()");
    } catch (Throwable $e) {
        error_log('directorio/listado expiración: ' . $e->getMessage());
    }

    // --- Validación de parámetros de entrada ---
    $errores = [];

    $pageRaw   = $_GET['page'] ?? '1';
    $limitRaw  = $_GET['limit'] ?? '20';
    $categoria = $_GET['categoria'] ?? '';
    $ciudadRaw = $_GET['ciudad_id'] ?? '';
    $search    = trim($_GET['search'] ?? '');
    $activo    = $_GET['activo'] ?? '1';

    // page
    if (!preg_match('/^\d+$/', $pageRaw)) {
        $errores[] = 'El parámetro "page" debe ser un entero positivo';
    }
    $page = max(1, (int)$pageRaw);

    // limit
    if (!preg_match('/^\d+$/', $limitRaw)) {
        $errores[] = 'El parámetro "limit" debe ser un entero positivo';
    }
    $limit = max(1, min(100, (int)$limitRaw));

    // ciudad_id
    if ($ciudadRaw !== '' && !preg_match('/^\d+$/', $ciudadRaw)) {
        $errores[] = 'El parámetro "ciudad_id" debe ser un entero';
    }
    $ciudad_id = $ciudadRaw !== '' ? (int)$ciudadRaw : '';

    // activo
    if ($activo !== '' && !in_array($activo, ['0', '1'], true)) {
        $errores[] = 'El parámetro "activo" debe ser 0 o 1';
    }

    // search (máximo 100 caracteres)
    if ($search !== '' && strlen($search) > 100) {
        $errores[] = 'La búsqueda no debe exceder los 100 caracteres';
    }

    if (count($errores) > 0) {
        responderErrorValidacion($errores);
    }

    $offset = ($page - 1) * $limit;

    // La tabla de fotos es opcional en instalaciones antiguas.
    $tieneTablaFotos = false;
    $tieneGifCol = false;
    try {
        $stmtTablaFotos = $pdo->query("SHOW TABLES LIKE 'directorio_fotos'");
        $tieneTablaFotos = (bool)$stmtTablaFotos->fetchColumn();
        if ($tieneTablaFotos) {
            $stmtGifCol = $pdo->query("SHOW COLUMNS FROM directorio_fotos LIKE 'gif_url'");
            $tieneGifCol = (bool)$stmtGifCol->fetch();
        }
    } catch (Throwable $e) {
        $tieneTablaFotos = false;
        $tieneGifCol = false;
    }

    if ($tieneTablaFotos && $tieneGifCol) {
        $portadaSql = "(SELECT CASE WHEN f.tipo = 'video' THEN f.gif_url ELSE f.url END FROM directorio_fotos f WHERE f.aviso_id = a.id AND (f.tipo = 'imagen' OR (f.gif_url IS NOT NULL AND f.gif_url <> '')) ORDER BY f.es_portada DESC, f.orden ASC, f.id ASC LIMIT 1)";
    } elseif ($tieneTablaFotos) {
        $portadaSql = "(SELECT f.url FROM directorio_fotos f WHERE f.aviso_id = a.id AND f.tipo = 'imagen' ORDER BY f.es_portada DESC, f.orden ASC, f.id ASC LIMIT 1)";
    } else {
        $portadaSql = "NULL";
    }

    // Anuncios aprobados y vigentes del directorio nuevo.
    $unionSql = "
        SELECT a.id, a.nombre_negocio AS nombre, a.slug, a.categoria, a.descripcion, a.direccion,
               a.telefono, a.whatsapp, a.web, a.instagram, a.logo_url,
               {$portadaSql} AS portada_url,
               COALESCE(p.destacada, 0) AS destacado, 1 AS activo, a.actualizado_en, a.ciudad_id,
               c.nombre AS ciudad_nombre,
               'anuncio' AS origen, CONCAT('a-', a.id) AS uid, a.estado
        FROM directorio_anuncios a
        LEFT JOIN planes_negocio p ON p.id = a.plan_negocio_id
        LEFT JOIN ciudades c ON c.id = a.ciudad_id
        WHERE a.estado = 'aprobado'
          AND (a.fecha_expiracion IS NULL OR a.fecha_expiracion >= CURDATE())
          AND EXISTS (SELECT 1 FROM suscripciones_negocio sn WHERE sn.usuario_negocio_id = a.usuario_negocio_id AND sn.estado = 'aprobado' AND (sn.fecha_fin IS NULL OR sn.fecha_fin >= CURDATE()))
    ";

    $where = ['1 = 1'];
    $params = [];

    if ($categoria !== '') {
        $where[] = 'LOWER(u.categoria) = LOWER(?)';
        $params[] = $categoria;
    }
    if ($ciudad_id !== '') {
        $where[] = 'u.ciudad_id = ?';
        $params[] = (int)$ciudad_id;
    }
    if ($search !== '') {
        $where[] = '(LOWER(u.nombre) LIKE LOWER(?) OR LOWER(u.descripcion) LIKE LOWER(?) OR LOWER(u.direccion) LIKE LOWER(?) OR LOWER(u.telefono) LIKE LOWER(?) OR LOWER(u.whatsapp) LIKE LOWER(?) OR LOWER(u.web) LIKE LOWER(?) OR LOWER(u.instagram) LIKE LOWER(?) OR LOWER(u.ciudad_nombre) LIKE LOWER(?))';
        $like = '%' . $search . '%';
        for ($i = 0; $i < 8; $i++) {
            $params[] = $like;
        }
    }
    if ($activo !== '') {
        $where[] = 'u.activo = ?';
        $params[] = (int)$activo;
    }

    $whereSql = implode(' AND ', $where);

    $sql = "
        SELECT *
        FROM ($unionSql) u
        WHERE $whereSql
        ORDER BY u.nombre ASC
        LIMIT ? OFFSET ?
    ";
    $queryParams = array_merge($params, [$limit, $offset]);

    $stmt = $pdo->prepare($sql);
    $stmt->execute($queryParams);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $negocios = array_map(function ($n) {
        $n['id'] = (int)$n['id'];
        $n['destacado'] = (int)$n['destacado'];
        $n['activo'] = (int)$n['activo'];
        return $n;
    }, $data);

    $countSql = "SELECT COUNT(*) FROM ($unionSql) u WHERE $whereSql";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($params);
    $total = (int)$stmtCount->fetchColumn();

    jsonResponse(true, [
        'negocios' => $negocios,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'has_more' => $offset + $limit < $total
        ]
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    jsonResponse(false, ['error' => $e->getMessage()]);
}
