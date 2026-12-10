<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

function getSince(string $key): string {
    $ts = $_GET["since_$key"] ?? '';
    if ($ts === '') return '';
    // Convert ISO 8601 (2026-07-09T12:48:00.000Z) to MySQL datetime (2026-07-09 12:48:00)
    $dt = date_create($ts);
    return $dt ? $dt->format('Y-m-d H:i:s') : '';
}

function safeCount(PDO $pdo, string $sql): int {
    try {
        return (int)$pdo->query($sql)->fetchColumn();
    } catch (Throwable $e) {
        // Una consulta mala no debe tumbar todos los contadores: se registra y devuelve 0.
        error_log('counts.php safeCount: ' . $e->getMessage() . ' | SQL: ' . substr($sql, 0, 160));
        return 0;
    }
}

try {
    $tokenData = requireAuth();

    requireAdminRole($tokenData);
    $pdo = getDBConnection();

    $sinceEscorts = getSince('escorts');
    $escorts = safeCount($pdo, "SELECT COUNT(*) FROM escorts WHERE eliminada = 0" . ($sinceEscorts ? " AND created_at > " . $pdo->quote($sinceEscorts) : ""));

    $tieneAprobada = false;
    try {
        $tieneAprobada = (bool)$pdo->query("SHOW COLUMNS FROM escorts LIKE 'aprobada'")->fetch();
    } catch (Throwable $e) {}
    $escortsPendientes = safeCount($pdo, $tieneAprobada
        ? "SELECT COUNT(*) FROM escorts WHERE activa = 0 AND (aprobada = 0 OR aprobada IS NULL) AND eliminada = 0"
        : "SELECT COUNT(*) FROM escorts WHERE activa = 0 AND eliminada = 0");

    $escortsEnGira = safeCount($pdo, "SELECT COUNT(*) FROM escorts WHERE en_gira = 1 AND eliminada = 0");

    $agenciasPendientes = safeCount($pdo, "SELECT COUNT(*) FROM agencias WHERE cuenta_aprobada = 0 AND eliminada = 0");

$avisosPendientes = safeCount($pdo, "SELECT COUNT(*) FROM avisos_agencia WHERE estado = 'pendiente_aprobacion'");

    $verificacionesPendientes = safeCount($pdo, "SELECT COUNT(*) FROM verificaciones WHERE estado = 'pendiente'");

    $verificacionesRechazadas = safeCount($pdo, "SELECT COUNT(*) FROM verificaciones WHERE estado = 'rechazada'");

    $verificacionesAprobadasTabla = safeCount($pdo, "SELECT COUNT(*) FROM verificaciones WHERE estado = 'aprobada'");

    $verificacionesLegacy = safeCount($pdo, "
        SELECT COUNT(*) FROM escorts e 
        WHERE e.verificado = 1 
        AND NOT EXISTS (SELECT 1 FROM verificaciones v WHERE v.escort_id = e.id)"
        . ($sinceEscorts ? " AND e.created_at > " . $pdo->quote($sinceEscorts) : "")
    );

    $verificacionesTotal = $verificacionesPendientes;

    $extrasPendientes = safeCount($pdo, "
        SELECT COUNT(*) FROM suscripciones s
        JOIN planes p ON p.id = s.plan_id
        WHERE p.tipo = 'extra' AND s.fecha_aprobacion IS NULL"
    );

    $solicitudesVip = safeCount($pdo, "
        SELECT COUNT(*) FROM escort_vip_solicitudes 
        WHERE estado = 'enviado'"
    );

    $pagosPendientes = safeCount($pdo, "
        SELECT COUNT(*) FROM pagos 
        WHERE estado_pago = 'pendiente'"
    );

    $categorias = safeCount($pdo, "SELECT COUNT(*) FROM categorias WHERE activa = 1");
    $servicios = safeCount($pdo, "SELECT COUNT(*) FROM servicios WHERE activo = 1");
    $ciudades = safeCount($pdo, "SELECT COUNT(*) FROM ciudades WHERE activa = 1");
    $planes = safeCount($pdo, "SELECT COUNT(*) FROM planes WHERE activo = 1");
    $extras = safeCount($pdo, "SELECT COUNT(*) FROM planes WHERE tipo = 'extra' AND activo = 1");

    $nacionalidades = safeCount($pdo, "SELECT COUNT(*) FROM nacionalidades WHERE activo = 1");
    $orientaciones = safeCount($pdo, "SELECT COUNT(*) FROM orientaciones_sexuales WHERE activa = 1");
    $etnias = safeCount($pdo, "SELECT COUNT(*) FROM etnias WHERE activo = 1");
    $colores = safeCount($pdo, "SELECT COUNT(*) FROM colores WHERE activo = 1");
    $estilos = safeCount($pdo, "SELECT COUNT(*) FROM estilos WHERE activo = 1");
    $idiomas = safeCount($pdo, "SELECT COUNT(*) FROM idiomas WHERE activo = 1");

    $suscripcionesPendientes = safeCount($pdo, "
        SELECT COUNT(*) FROM suscripciones s
        JOIN escorts e ON e.id = s.escort_id
        WHERE s.fecha_aprobacion IS NULL 
          AND e.eliminada = 0"
    );

    $suscripcionesAgenciaPendientes = safeCount($pdo, "
        SELECT COUNT(*) FROM suscripciones_agencia s
        JOIN agencias a ON a.id = s.agencia_id
        WHERE s.fecha_aprobacion IS NULL
          AND s.estado IN ('pendiente', 'pendiente_aprobacion')
          AND a.eliminada = 0"
    );

    $suscripcionesNegocioPendientes = safeCount($pdo, "
        SELECT COUNT(*) FROM suscripciones_negocio s
        WHERE s.fecha_aprobacion IS NULL
          AND s.estado IN ('pendiente_comprobante', 'comprobante_subido')"
    );

    $comentariosPendientes = safeCount($pdo, "
        SELECT COUNT(*) FROM comentarios WHERE aprobado = 0"
    );

    $comentariosAvisosAgenciasPendientes = safeCount($pdo, "
        SELECT COUNT(*) FROM avisos_agencia_comentarios WHERE aprobado = 0"
    );

    $reportesPendientes = safeCount($pdo, "
        SELECT COUNT(*) FROM reportes WHERE estado = 'pending'"
    );

    $bannersSolicitudes = safeCount($pdo, "SELECT COUNT(*) FROM banners WHERE estado = 'solicitud'");
    $bannersActivos = safeCount($pdo, "SELECT COUNT(*) FROM banners WHERE estado = 'activo'");

    $usuarios = safeCount($pdo, "SELECT COUNT(*) FROM usuarios WHERE activo = 1");

    $avisosTotales = safeCount($pdo, "SELECT COUNT(*) FROM avisos_agencia");
    $avisosActivos = safeCount($pdo, "SELECT COUNT(*) FROM avisos_agencia WHERE estado = 'activo'");
    $avisosRechazados = safeCount($pdo, "SELECT COUNT(*) FROM avisos_agencia WHERE estado = 'rechazada'");
    $avisosPausados = safeCount($pdo, "SELECT COUNT(*) FROM avisos_agencia WHERE estado = 'pausado'");

    echo json_encode([
        'success' => true,
        'counts' => [
            'usuarios' => $usuarios,
            'escorts' => $escorts,
            'escortsPendientes' => $escortsPendientes,
            'escortsEnGira' => $escortsEnGira,
            'agenciasPendientes' => $agenciasPendientes,
            'verificaciones' => $verificacionesTotal,
            'verificacionesPendientes' => $verificacionesPendientes,
            'solicitudesVip' => $solicitudesVip,
            'extrasPendientes' => $extrasPendientes,
            'pagosPendientes' => $pagosPendientes,
            'categorias' => $categorias,
            'servicios' => $servicios,
            'ciudades' => $ciudades,
            'planes' => $planes,
            'nacionalidades' => $nacionalidades,
            'orientaciones' => $orientaciones,
            'etnias' => $etnias,
            'colores' => $colores,
            'estilos' => $estilos,
            'idiomas' => $idiomas,
            'extras' => $extras,
            'suscripcionesPendientes' => $suscripcionesPendientes,
            'suscripcionesAgenciaPendientes' => $suscripcionesAgenciaPendientes,
            'suscripcionesNegocioPendientes' => $suscripcionesNegocioPendientes,
            'comentariosPendientes' => $comentariosPendientes,
            'comentariosAvisosAgenciasPendientes' => $comentariosAvisosAgenciasPendientes,
            'reportesPendientes' => $reportesPendientes,
            'bannersSolicitudes' => $bannersSolicitudes,
            'bannersActivos' => $bannersActivos,
            'avisosAgenciasPendientes' => $avisosPendientes,
            'avisos_pendientes' => $avisosPendientes,
            'avisos_totales' => $avisosTotales,
            'avisos_activos' => $avisosActivos,
            'avisos_rechazados' => $avisosRechazados,
            'avisos_pausados' => $avisosPausados,
        ]
    ]);
} catch (PDOException $e) {
    error_log("Error counts.php PDO: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error de base de datos']);
} catch (Throwable $e) {
    error_log("Error counts.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
