<?php
// public/api/admin/suscripciones-negocio.php
// GET: Listado y detalle de suscripciones de negocio (modelo tipo agencias)
// Query: page, limit, estado, buscar, id (detalle)
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}
require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData, ['admin', 'superadmin']);
    $pdo = getDBConnection();

    $detalleId = isset($_GET['id']) ? intval($_GET['id']) : 0;

    // ---------- DETALLE ----------
    if ($detalleId > 0) {
        $stmt = $pdo->prepare("
            SELECT
                s.id as suscripcion_id, s.usuario_negocio_id, s.plan_negocio_id, s.anuncio_id,
                s.estado, s.comprobante_url, s.motivo_rechazo, s.notas_admin,
                s.fecha_solicitud, s.fecha_aprobacion, s.fecha_fin,
                s.aprobado_por, s.rechazado_por, s.creado_en, s.actualizado_en,
                u.nombre AS negocio_nombre, u.email AS negocio_email, u.telefono AS negocio_telefono,
                CASE WHEN u.estado = 'activo' THEN 1 ELSE 0 END AS negocio_activo,
                p.nombre AS plan_nombre, p.duracion_dias, p.precio, p.destacada,
                pg.id AS pago_id, pg.monto AS pago_monto, pg.moneda AS pago_moneda, pg.metodo_pago,
                pg.estado_pago AS pago_estado_pago, pg.comprobante_url AS pago_comprobante_url, pg.notas AS pago_notas,
                pg.creado_en AS pago_creado_en,
                adm.nombre AS aprobado_por_nombre, ar.nombre AS rechazado_por_nombre,
                da.slug AS anuncio_slug, da.nombre_negocio AS anuncio_nombre, da.estado AS anuncio_estado,
                CASE
                    WHEN s.fecha_aprobacion IS NULL AND s.estado IN ('pendiente_comprobante','comprobante_subido') THEN 'pendiente_aprobacion'
                    WHEN s.estado = 'aprobado' AND s.fecha_fin IS NOT NULL AND s.fecha_fin < CURDATE() THEN 'expirada'
                    WHEN s.estado = 'rechazado' THEN 'rechazada'
                    WHEN s.estado = 'cancelado' THEN 'cancelada'
                    WHEN s.estado = 'aprobado' THEN 'activa'
                    ELSE s.estado
                END as estado_calculado,
                GREATEST(0, DATEDIFF(COALESCE(s.fecha_fin, s.fecha_solicitud), CURDATE())) as dias_restantes
            FROM suscripciones_negocio s
            LEFT JOIN usuarios_negocios u ON u.id = s.usuario_negocio_id
            LEFT JOIN planes_negocio p ON p.id = s.plan_negocio_id
            LEFT JOIN pagos_negocio pg ON pg.id = (
                SELECT p2.id FROM pagos_negocio p2
                WHERE p2.suscripcion_negocio_id = s.id
                ORDER BY p2.creado_en DESC, p2.id DESC
                LIMIT 1
            )
            LEFT JOIN admins adm ON adm.id = s.aprobado_por
            LEFT JOIN admins ar ON ar.id = s.rechazado_por
            LEFT JOIN directorio_anuncios da ON da.id = s.anuncio_id
            WHERE s.id = ?
            LIMIT 1
        ");
        $stmt->execute([$detalleId]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Suscripción de negocio no encontrada']);
            exit;
        }

        // Historial de suscripciones del mismo negocio (5B)
        $stmtHist = $pdo->prepare("
            SELECT s2.id as suscripcion_id, s2.plan_negocio_id, s2.estado,
                   s2.fecha_solicitud, s2.fecha_aprobacion, s2.fecha_fin,
                   s2.comprobante_url, s2.motivo_rechazo, s2.notas_admin,
                   p.nombre AS plan_nombre, p.duracion_dias, p.precio,
                   s2.creado_en
            FROM suscripciones_negocio s2
            LEFT JOIN planes_negocio p ON p.id = s2.plan_negocio_id
            WHERE s2.usuario_negocio_id = ?
            ORDER BY s2.creado_en DESC
        ");
        $stmtHist->execute([(int)$fila['usuario_negocio_id']]);
        $historial = $stmtHist->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'suscripcion' => [
                'suscripcion_id' => (int)$fila['suscripcion_id'],
                'usuario_negocio_id' => (int)$fila['usuario_negocio_id'],
                'negocio' => [
                    'id' => (int)$fila['usuario_negocio_id'],
                    'nombre' => $fila['negocio_nombre'],
                    'email' => $fila['negocio_email'],
                    'telefono' => $fila['negocio_telefono'],
                    'activo' => (int)$fila['negocio_activo'],
                ],
                'plan' => [
                    'id' => (int)$fila['plan_negocio_id'],
                    'nombre' => $fila['plan_nombre'],
                    'duracion_dias' => (int)$fila['duracion_dias'],
                    'precio' => (float)$fila['precio'],
                    'destacada' => (int)$fila['destacada'],
                ],
                'anuncio' => $fila['anuncio_id'] ? [
                    'id' => (int)$fila['anuncio_id'],
                    'slug' => $fila['anuncio_slug'],
                    'nombre_negocio' => $fila['anuncio_nombre'],
                    'estado' => $fila['anuncio_estado'],
                    'url' => $fila['anuncio_slug'] ? '/directorio/negocio/' . $fila['anuncio_slug'] : null,
                ] : null,
                'suscripcion' => [
                    'estado' => $fila['estado'],
                    'estado_calculado' => $fila['estado_calculado'],
                    'estado_pago' => $fila['pago_estado_pago'],
                    'fecha_solicitud' => $fila['fecha_solicitud'],
                    'fecha_aprobacion' => $fila['fecha_aprobacion'],
                    'fecha_fin' => $fila['fecha_fin'],
                    'precio_pagado' => (float)($fila['pago_monto'] ?? $fila['precio']),
                    'moneda' => $fila['pago_moneda'] ?: 'CLP',
                    'metodo_pago' => $fila['metodo_pago'],
                    'comprobante_pago' => $fila['comprobante_url'],
                    'motivo_rechazo' => $fila['motivo_rechazo'],
                    'notas_admin' => $fila['notas_admin'],
                    'aprobado_por' => $fila['aprobado_por_nombre'],
                    'rechazado_por' => $fila['rechazado_por_nombre'],
                    'creado_en' => $fila['creado_en'],
                    'dias_restantes' => (int)$fila['dias_restantes'],
                ],
                'pago' => [
                    'id' => $fila['pago_id'] ? (int)$fila['pago_id'] : null,
                    'monto' => (float)($fila['pago_monto'] ?? 0),
                    'moneda' => $fila['pago_moneda'] ?: 'CLP',
                    'metodo_pago' => $fila['metodo_pago'],
                    'estado_pago' => $fila['pago_estado_pago'],
                    'comprobante_url' => $fila['pago_comprobante_url'],
                    'notas' => $fila['pago_notas'],
                    'creado_en' => $fila['pago_creado_en'],
                ],
                'historial' => array_map(function($h) {
                    return [
                        'suscripcion_id' => (int)$h['suscripcion_id'],
                        'plan_negocio_id' => (int)$h['plan_negocio_id'],
                        'plan_nombre' => $h['plan_nombre'],
                        'duracion_dias' => (int)$h['duracion_dias'],
                        'precio' => (float)$h['precio'],
                        'estado' => $h['estado'],
                        'fecha_solicitud' => $h['fecha_solicitud'],
                        'fecha_aprobacion' => $h['fecha_aprobacion'],
                        'fecha_fin' => $h['fecha_fin'],
                        'comprobante_url' => $h['comprobante_url'],
                        'motivo_rechazo' => $h['motivo_rechazo'],
                        'notas_admin' => $h['notas_admin'],
                        'creado_en' => $h['creado_en'],
                    ];
                }, $historial),
            ],
        ]);
        exit;
    }

    // ---------- LISTADO ----------
    $estado = isset($_GET['estado']) ? $_GET['estado'] : 'todos';
    $buscar = trim($_GET['buscar'] ?? '');
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $perPage = isset($_GET['limit']) ? max(10, min(100, intval($_GET['limit']))) : 20;
    $offset = ($page - 1) * $perPage;

    $where = 'WHERE 1=1';
    $params = [];
    $mapEstados = [
        'pendiente_comprobante' => 'pendiente_comprobante',
        'comprobante_subido' => 'comprobante_subido',
        'aprobado' => 'aprobado',
        'rechazado' => 'rechazado',
        'cancelado' => 'cancelado',
        'expirado' => 'expirado',
        'pendiente' => 'pendiente_comprobante',
    ];

    if ($estado !== 'todos' && isset($mapEstados[$estado])) {
        $where .= " AND s.estado = ?";
        $params[] = $mapEstados[$estado];
    }

    if ($buscar !== '') {
        $escapedSearch = str_replace(['%', '_'], ['\\%', '\\_'], $buscar);
        $s = "%{$escapedSearch}%";
        $where .= " AND (u.nombre LIKE ? OR u.email LIKE ? OR u.telefono LIKE ? OR p.nombre LIKE ? OR CAST(s.id AS CHAR) LIKE ?)";
        for ($i = 0; $i < 5; $i++) {
            $params[] = $s;
        }
    }

    $selectBase = "
        SELECT
            s.id as suscripcion_id, s.usuario_negocio_id, s.plan_negocio_id, s.anuncio_id,
            s.estado, s.comprobante_url, s.motivo_rechazo, s.notas_admin,
            s.fecha_solicitud, s.fecha_aprobacion, s.fecha_fin, s.creado_en, s.actualizado_en,
            u.nombre AS negocio_nombre, u.email AS negocio_email, u.telefono AS negocio_telefono,
            p.nombre AS plan_nombre, p.duracion_dias, p.precio, p.destacada,
            pg.id AS pago_id, pg.monto AS pago_monto, pg.moneda AS pago_moneda,
            pg.estado_pago AS pago_estado_pago, pg.comprobante_url AS pago_comprobante_url,
            pg.creado_en AS pago_creado_en,
            adm.nombre AS aprobado_por_nombre, ar.nombre AS rechazado_por_nombre,
            da.slug AS anuncio_slug, da.nombre_negocio AS anuncio_nombre, da.estado AS anuncio_estado,
            CASE
                WHEN s.fecha_aprobacion IS NULL AND s.estado IN ('pendiente_comprobante','comprobante_subido') THEN 'pendiente_aprobacion'
                WHEN s.estado = 'aprobado' AND s.fecha_fin IS NOT NULL AND s.fecha_fin < CURDATE() THEN 'expirada'
                WHEN s.estado = 'rechazado' THEN 'rechazada'
                WHEN s.estado = 'cancelado' THEN 'cancelada'
                WHEN s.estado = 'aprobado' THEN 'activa'
                ELSE s.estado
            END as estado_calculado,
            GREATEST(0, DATEDIFF(COALESCE(s.fecha_fin, s.fecha_solicitud), CURDATE())) as dias_restantes
        FROM suscripciones_negocio s
        LEFT JOIN usuarios_negocios u ON u.id = s.usuario_negocio_id
        LEFT JOIN planes_negocio p ON p.id = s.plan_negocio_id
        LEFT JOIN pagos_negocio pg ON pg.id = (
            SELECT p2.id FROM pagos_negocio p2
            WHERE p2.suscripcion_negocio_id = s.id
            ORDER BY p2.creado_en DESC, p2.id DESC
            LIMIT 1
        )
        LEFT JOIN admins adm ON adm.id = s.aprobado_por
        LEFT JOIN admins ar ON ar.id = s.rechazado_por
        LEFT JOIN directorio_anuncios da ON da.id = s.anuncio_id
    ";

    // Contar total (sin pg join duplicado para conteo limpio)
    $countSql = "SELECT COUNT(*) as total FROM suscripciones_negocio s LEFT JOIN usuarios_negocios u ON u.id = s.usuario_negocio_id $where";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($params);
    $total = (int)$stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

    $stmt = $pdo->prepare($selectBase . "
        $where
        ORDER BY
            CASE
                WHEN s.estado = 'pendiente_comprobante' OR s.estado = 'comprobante_subido' THEN 1
                WHEN s.estado = 'aprobado' THEN 2
                ELSE 3
            END,
            s.creado_en DESC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $suscripciones = array_map(function($f) {
        return [
            'suscripcion_id' => (int)$f['suscripcion_id'],
            'usuario_negocio_id' => (int)$f['usuario_negocio_id'],
            'negocio' => [
                'id' => (int)$f['usuario_negocio_id'],
                'nombre' => $f['negocio_nombre'],
                'email' => $f['negocio_email'],
                'telefono' => $f['negocio_telefono'],
            ],
            'plan' => [
                'id' => (int)$f['plan_negocio_id'],
                'nombre' => $f['plan_nombre'],
                'duracion_dias' => (int)$f['duracion_dias'],
                'precio' => (float)$f['precio'],
                'destacada' => (int)$f['destacada'],
            ],
            'anuncio' => $f['anuncio_id'] ? [
                'id' => (int)$f['anuncio_id'],
                'slug' => $f['anuncio_slug'],
                'nombre_negocio' => $f['anuncio_nombre'],
                'estado' => $f['anuncio_estado'],
                'url' => $f['anuncio_slug'] ? '/directorio/negocio/' . $f['anuncio_slug'] : null,
            ] : null,
            'suscripcion' => [
                'estado' => $f['estado'],
                'estado_calculado' => $f['estado_calculado'],
                'estado_pago' => $f['pago_estado_pago'],
                'fecha_solicitud' => $f['fecha_solicitud'],
                'fecha_aprobacion' => $f['fecha_aprobacion'],
                'fecha_fin' => $f['fecha_fin'],
                'precio_pagado' => (float)($f['pago_monto'] ?? $f['precio']),
                'moneda' => $f['pago_moneda'] ?: 'CLP',
                'comprobante_pago' => $f['comprobante_url'],
                'motivo_rechazo' => $f['motivo_rechazo'],
                'notas_admin' => $f['notas_admin'],
                'aprobado_por_nombre' => $f['aprobado_por_nombre'],
                'rechazado_por_nombre' => $f['rechazado_por_nombre'],
                'creado_en' => $f['creado_en'],
                'dias_restantes' => (int)$f['dias_restantes'],
            ],
            'pago' => [
                'id' => $f['pago_id'] ? (int)$f['pago_id'] : null,
                'monto' => (float)($f['pago_monto'] ?? 0),
                'moneda' => $f['pago_moneda'] ?: 'CLP',
                'estado_pago' => $f['pago_estado_pago'],
                'comprobante_url' => $f['pago_comprobante_url'],
            ],
        ];
    }, $filas);

    // Counts por estado para StatCard
    $countSqlEstado = "
        SELECT
            SUM(CASE WHEN s.estado IN ('pendiente_comprobante','comprobante_subido') THEN 1 ELSE 0 END) as pendientes,
            SUM(CASE WHEN s.estado = 'aprobado' THEN 1 ELSE 0 END) as aprobadas,
            SUM(CASE WHEN s.estado = 'rechazado' THEN 1 ELSE 0 END) as rechazadas,
            SUM(CASE WHEN s.estado = 'cancelado' THEN 1 ELSE 0 END) as canceladas,
            SUM(CASE WHEN s.estado = 'expirado' THEN 1 ELSE 0 END) as expiradas
        FROM suscripciones_negocio s
    ";
    $counts = $pdo->query($countSqlEstado)->fetch(PDO::FETCH_ASSOC);
    $totalGlobal = (int)$pdo->query("SELECT COUNT(*) FROM suscripciones_negocio")->fetchColumn();

    echo json_encode([
        'success' => true,
        'suscripciones' => $suscripciones,
        'pagination' => [
            'page' => $page,
            'limit' => $perPage,
            'total' => $total,
            'total_pages' => (int)ceil($total / $perPage),
            'hasMore' => ($page * $perPage) < $total,
        ],
        'counts' => [
            'todos' => $totalGlobal,
            'pendientes' => (int)($counts['pendientes'] ?? 0),
            'aprobadas' => (int)($counts['aprobadas'] ?? 0),
            'rechazadas' => (int)($counts['rechazadas'] ?? 0),
            'canceladas' => (int)($counts['canceladas'] ?? 0),
            'expiradas' => (int)($counts['expiradas'] ?? 0),
        ],
    ]);
} catch (PDOException $e) {
    error_log('Error suscripciones-negocio.php PDO: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error de base de datos']);
} catch (Throwable $e) {
    error_log('Error suscripciones-negocio.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno']);
}
