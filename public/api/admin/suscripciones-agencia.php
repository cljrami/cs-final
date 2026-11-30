<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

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

    $detalleId = isset($_GET['id']) ? intval($_GET['id']) : 0;

    $selectBase = "
        SELECT
            s.id as suscripcion_id,
            s.agencia_id,
            s.plan_agencia_id,
            s.fecha_inicio,
            s.fecha_aprobacion,
            s.fecha_fin,
            s.estado,
            s.creado_en,
            s.actualizado_en,
            a.nombre as agencia_nombre,
            a.email as agencia_email,
            a.telefono as agencia_telefono,
            a.whatsapp as agencia_whatsapp,
            a.logo_url as agencia_logo,
            a.activa as agencia_activa,
            a.cuenta_aprobada,
            p.nombre as plan_nombre,
            p.slug as plan_slug,
            p.duracion_dias,
            p.precio as plan_precio,
            p.moneda as plan_moneda,
            p.badge as plan_badge,
            p.color_badge,
            p.max_avisos,
            p.max_fotos_por_aviso,
            adm.nombre as aprobado_por_nombre,
            pg.id as pago_id,
            pg.monto as pago_monto,
            pg.moneda as pago_moneda,
            pg.metodo_pago,
            pg.estado_pago,
            pg.comprobante_url,
            pg.notas as pago_notas,
            pg.creado_en as pago_creado_en,
            CASE
                WHEN s.fecha_aprobacion IS NULL AND s.estado IN ('pendiente', 'pendiente_aprobacion') THEN 'pendiente_aprobacion'
                WHEN s.estado = 'pausada' THEN 'pausada'
                WHEN s.estado = 'activa' AND s.fecha_fin IS NOT NULL AND s.fecha_fin < CURDATE() THEN 'expirada'
                WHEN s.estado = 'expirada' THEN 'expirada'
                WHEN s.estado = 'cancelada' THEN 'cancelada'
                WHEN s.estado = 'rechazada' THEN 'rechazada'
                ELSE s.estado
            END as estado_calculado,
            GREATEST(0, DATEDIFF(s.fecha_fin, CURDATE())) as dias_restantes
        FROM suscripciones_agencia s
        JOIN agencias a ON a.id = s.agencia_id
        JOIN planes_agencia p ON p.id = s.plan_agencia_id
        LEFT JOIN admins adm ON adm.id = s.aprobado_por
        LEFT JOIN pagos_agencia pg ON pg.id = (
            SELECT pg2.id FROM pagos_agencia pg2
            WHERE pg2.suscripcion_id = s.id
            ORDER BY pg2.creado_en DESC, pg2.id DESC
            LIMIT 1
        )
    ";

    function urlComprobanteAgencia(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        $path = trim($raw);
        $path = str_replace('\\', '/', $path);
        if (preg_match('#^/comprobantes_agencia/[A-Za-z0-9_.-]+$#i', $path)) {
            return $path;
        }
        $path = ltrim($path, '/');
        if (preg_match('#^comprobantes_agencia/[A-Za-z0-9_.-]+$#i', $path)) {
            return '/' . $path;
        }
        return null;
    }

    function formatearSuscripcionAgencia(array $s): array
    {
        return [
            'suscripcion_id' => (int)$s['suscripcion_id'],
            'agencia' => [
                'id' => (int)$s['agencia_id'],
                'nombre' => $s['agencia_nombre'],
                'email' => $s['agencia_email'],
                'telefono' => $s['agencia_telefono'],
                'whatsapp' => $s['agencia_whatsapp'],
                'logo_url' => $s['agencia_logo'] ?: null,
                'activa' => (int)$s['agencia_activa'],
                'cuenta_aprobada' => (int)$s['cuenta_aprobada'],
            ],
            'plan' => [
                'id' => (int)$s['plan_agencia_id'],
                'nombre' => $s['plan_nombre'],
                'slug' => $s['plan_slug'],
                'duracion_dias' => (int)$s['duracion_dias'],
                'precio' => (float)$s['plan_precio'],
                'moneda' => $s['plan_moneda'] ?: 'CLP',
                'badge' => $s['plan_badge'],
                'color' => $s['color_badge'] ?: '#6b7280',
                'max_avisos' => (int)$s['max_avisos'],
                'max_fotos_por_aviso' => (int)$s['max_fotos_por_aviso'],
            ],
            'suscripcion' => [
                'fecha_inicio' => $s['fecha_inicio'],
                'fecha_aprobacion' => $s['fecha_aprobacion'],
                'fecha_fin' => $s['fecha_fin'],
                'estado' => $s['estado_calculado'],
                'estado_raw' => $s['estado'],
                'dias_restantes' => (int)$s['dias_restantes'],
                'creado_en' => $s['creado_en'],
                'aprobado_por' => $s['aprobado_por_nombre'],
                'pago_id' => $s['pago_id'] !== null ? (int)$s['pago_id'] : null,
                'precio_pagado' => (float)($s['pago_monto'] ?? $s['plan_precio']),
                'moneda' => $s['pago_moneda'] ?: ($s['plan_moneda'] ?: 'CLP'),
                'metodo_pago' => $s['metodo_pago'],
                'estado_pago' => $s['estado_pago'] ?: 'pendiente',
                'comprobante_pago' => urlComprobanteAgencia($s['comprobante_url'] ?? null),
                'notas_admin' => $s['pago_notas'],
                'pago_creado_en' => $s['pago_creado_en'],
            ],
        ];
    }

    if ($detalleId > 0) {
        $stmt = $pdo->prepare($selectBase . " WHERE s.id = ? LIMIT 1");
        $stmt->execute([$detalleId]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Suscripción de agencia no encontrada']);
            exit;
        }

        $detalle = formatearSuscripcionAgencia($fila);
        $detalle['historial_pausas'] = [];
        $detalle['extras'] = [];
        $detalle['dias_activo'] = $fila['fecha_inicio']
            ? (int)(new DateTime($fila['fecha_inicio']))->diff(new DateTime())->days
            : 0;

        echo json_encode(['success' => true, 'suscripcion' => $detalle]);
        exit;
    }

    $estado = isset($_GET['estado']) ? $_GET['estado'] : 'todos';
    $search = trim($_GET['search'] ?? '');
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $perPage = isset($_GET['limit']) ? max(10, min(100, intval($_GET['limit']))) : 20;
    $offset = ($page - 1) * $perPage;

    $where = 'WHERE a.eliminada = 0';
    $params = [];

    $mapEstados = [
        'pendientes' => 'pendiente_aprobacion',
        'pendiente' => 'pendiente_aprobacion',
        'activas' => 'activa',
        'activa' => 'activa',
        'pausadas' => 'pausada',
        'pausada' => 'pausada',
        'expiradas' => 'expirada',
        'expirada' => 'expirada',
        'rechazadas' => 'rechazada',
        'rechazada' => 'rechazada',
        'canceladas' => 'cancelada',
        'cancelada' => 'cancelada',
    ];

    if ($estado !== 'todos' && isset($mapEstados[$estado])) {
        $estadoSql = $mapEstados[$estado];
        if ($estadoSql === 'pendiente_aprobacion') {
            $where .= " AND s.fecha_aprobacion IS NULL AND s.estado IN ('pendiente', 'pendiente_aprobacion')";
        } elseif ($estadoSql === 'expirada') {
            $where .= " AND (s.estado = 'expirada' OR (s.estado = 'activa' AND s.fecha_fin IS NOT NULL AND s.fecha_fin < CURDATE()))";
        } elseif ($estadoSql === 'activa') {
            $where .= " AND s.estado = 'activa' AND (s.fecha_fin IS NULL OR s.fecha_fin >= CURDATE())";
        } else {
            $where .= " AND s.estado = ?";
            $params[] = $estadoSql;
        }
    }

    if ($search !== '') {
        $escapedSearch = str_replace(['%', '_'], ['\\%', '\\_'], $search);
        $s = "%{$escapedSearch}%";
        $where .= " AND (s.id LIKE ? OR a.id LIKE ? OR a.nombre LIKE ? OR a.email LIKE ? OR a.telefono LIKE ? OR p.nombre LIKE ?)";
        for ($i = 0; $i < 6; $i++) {
            $params[] = $s;
        }
    }

    $stmtCount = $pdo->prepare("
        SELECT COUNT(*) as total
        FROM suscripciones_agencia s
        JOIN agencias a ON a.id = s.agencia_id
        JOIN planes_agencia p ON p.id = s.plan_agencia_id
        $where
    ");
    $stmtCount->execute($params);
    $total = (int)$stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

    $stmt = $pdo->prepare($selectBase . "
        $where
        ORDER BY
            CASE
                WHEN s.fecha_aprobacion IS NULL AND s.estado IN ('pendiente', 'pendiente_aprobacion') THEN 1
                WHEN s.estado = 'activa' THEN 2
                WHEN s.estado = 'pausada' THEN 3
                ELSE 4
            END,
            s.creado_en DESC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $suscripciones = array_map('formatearSuscripcionAgencia', $filas);

    $stmtCounts = $pdo->query("
        SELECT
            SUM(CASE WHEN s.fecha_aprobacion IS NULL AND s.estado IN ('pendiente', 'pendiente_aprobacion') THEN 1 ELSE 0 END) as pendientes,
            SUM(CASE WHEN s.estado = 'activa' AND (s.fecha_fin IS NULL OR s.fecha_fin >= CURDATE()) THEN 1 ELSE 0 END) as activas,
            SUM(CASE WHEN s.estado = 'pausada' THEN 1 ELSE 0 END) as pausadas,
            SUM(CASE WHEN s.estado = 'expirada' OR (s.estado = 'activa' AND s.fecha_fin IS NOT NULL AND s.fecha_fin < CURDATE()) THEN 1 ELSE 0 END) as expiradas,
            SUM(CASE WHEN s.estado = 'rechazada' THEN 1 ELSE 0 END) as rechazadas,
            SUM(CASE WHEN s.estado = 'cancelada' THEN 1 ELSE 0 END) as canceladas,
            SUM(CASE WHEN s.estado = 'activa' AND s.fecha_fin = CURDATE() THEN 1 ELSE 0 END) as vencen_hoy
        FROM suscripciones_agencia s
        JOIN agencias a ON a.id = s.agencia_id
        JOIN planes_agencia p ON p.id = s.plan_agencia_id
        WHERE a.eliminada = 0
    ");
    $counts = $stmtCounts->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'suscripciones' => $suscripciones,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => (int)ceil($total / $perPage),
            'hasMore' => ($page * $perPage) < $total,
        ],
        'counts' => [
            'todos' => $total,
            'pendientes' => (int)$counts['pendientes'],
            'activas' => (int)$counts['activas'],
            'pausadas' => (int)$counts['pausadas'],
            'expiradas' => (int)$counts['expiradas'],
            'rechazadas' => (int)$counts['rechazadas'],
            'canceladas' => (int)$counts['canceladas'],
            'vencen_hoy' => (int)$counts['vencen_hoy'],
        ],
    ]);
} catch (PDOException $e) {
    error_log('Error suscripciones-agencia.php PDO: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error de base de datos']);
} catch (Throwable $e) {
    error_log('Error suscripciones-agencia.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno']);
}
