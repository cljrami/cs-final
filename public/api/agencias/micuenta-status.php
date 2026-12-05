<?php
// public/api/agencias/micuenta-status.php
// GET: estado de cuenta de agencia
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Se requiere autenticación de agencia']);
        exit;
    }
    $pdo = getDBConnection();
    $agenciaId = (int)($tokenData['id'] ?? 0);

    // Datos de la agencia
    $stmt = $pdo->prepare("SELECT * FROM agencias WHERE id = ? AND eliminada = 0");
    $stmt->execute([$agenciaId]);
    $agencia = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$agencia) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Agencia no encontrada']);
        exit;
    }

    // Última suscripción
    $susStmt = $pdo->prepare("
        SELECT s.*, p.nombre as plan_nombre, p.max_avisos, p.max_fotos_por_aviso, p.max_videos_por_aviso, p.permite_audio
        FROM suscripciones_agencia s
        JOIN planes_agencia p ON p.id = s.plan_agencia_id
        WHERE s.agencia_id = ?
        ORDER BY s.creado_en DESC LIMIT 1
    ");
    $susStmt->execute([$agenciaId]);
    $suscripcion = $susStmt->fetch(PDO::FETCH_ASSOC);

    // Contar avisos activos
    $avisosActivos = 0;
    $avisosTotales = 0;
    $avisosPendientes = 0;
    $avisosPausados = 0;
    $maxAvisos = 0;
    $puedeCrearAvisos = false;
    $planEstado = 'sin_plan';
    $pagoEstado = 'pendiente';

    $countTotal = $pdo->prepare('SELECT COUNT(*) FROM avisos_agencia WHERE agencia_id = ?');
    $countTotal->execute([$agenciaId]);
    $avisosTotales = (int)$countTotal->fetchColumn();

    $countPendientes = $pdo->prepare("SELECT COUNT(*) FROM avisos_agencia WHERE agencia_id = ? AND estado = 'pendiente_aprobacion'");
    $countPendientes->execute([$agenciaId]);
    $avisosPendientes = (int)$countPendientes->fetchColumn();

    $countPausados = $pdo->prepare("SELECT COUNT(*) FROM avisos_agencia WHERE agencia_id = ? AND estado = 'pausado'");
    $countPausados->execute([$agenciaId]);
    $avisosPausados = (int)$countPausados->fetchColumn();

    if ($suscripcion) {
        $maxAvisos = (int)($suscripcion['max_avisos'] ?? 0);
        $planEstado = $suscripcion['estado'];
        $pagoEstado = $suscripcion['estado'];

        // Si el plan está activo pero ya venció por fecha_fin, marcar como expirada
        if ($planEstado === 'activa' && !empty($suscripcion['fecha_fin']) && $suscripcion['fecha_fin'] < date('Y-m-d')) {
            $planEstado = 'expirada';
        }

        // Contar avisos que consumen cupo (activos, pendientes y pausados)
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM avisos_agencia WHERE agencia_id = ? AND estado IN ('pendiente_aprobacion', 'activo', 'pausado')");
        $countStmt->execute([$agenciaId]);
        $avisosUsados = (int)$countStmt->fetchColumn();
        $avisosActivos = $avisosUsados;

        $puedeCrearAvisos = ($planEstado === 'activa') && ($maxAvisos === 0 || $avisosUsados < $maxAvisos);
    }

    $estadosPlan = [
        'sin_plan' => 'Sin plan',
        'pendiente' => 'Pendiente de aprobación',
        'pendiente_aprobacion' => 'Pendiente de aprobación',
        'activa' => 'Activo',
        'pausada' => 'Pausado',
        'rechazada' => 'Rechazado',
        'expirada' => 'Expirado',
        'cancelada' => 'Cancelado',
    ];
    $estadosPago = [
        'sin_pago' => 'Sin pago registrado',
        'pendiente' => 'Pendiente',
        'pendiente_aprobacion' => 'Pendiente de aprobación',
        'verificado' => 'Verificado',
        'activa' => 'Al día',
        'pausada' => 'Pausado',
        'rechazado' => 'Rechazado',
        'rechazada' => 'Rechazado',
        'reembolsado' => 'Reembolsado',
        'expirada' => 'Expirado',
        'cancelada' => 'Cancelado',
    ];
    $esIlimitado = $suscripcion && $maxAvisos === 0;
    $cupoDisponible = $suscripcion ? ($esIlimitado ? null : max(0, $maxAvisos - $avisosUsados)) : null;

    echo json_encode([
        'success' => true,
        'agencia' => [
            'id' => (int)$agencia['id'],
            'nombre' => $agencia['nombre'],
            'email' => $agencia['email'],
            'slug' => $agencia['slug'],
            'logo_url' => $agencia['logo_url'],
            'descripcion' => $agencia['descripcion'],
            'telefono' => $agencia['telefono'],
            'whatsapp' => $agencia['whatsapp'],
            'sitio_web' => $agencia['sitio_web'],
            'redes_sociales' => $agencia['redes_sociales'],
            'activa' => (int)$agencia['activa'],
            'cuenta_aprobada' => (int)$agencia['cuenta_aprobada'],
            'eliminada' => (int)$agencia['eliminada']
        ],
        'plan_estado' => $planEstado,
        'plan_estado_label' => $estadosPlan[$planEstado] ?? ucfirst(str_replace('_', ' ', $planEstado)),
        'pago_estado' => $pagoEstado,
        'pago_estado_label' => $estadosPago[$pagoEstado] ?? ucfirst(str_replace('_', ' ', $pagoEstado)),
        'plan_nombre' => $suscripcion['plan_nombre'] ?? null,
        'max_avisos' => $maxAvisos,
        'max_fotos_por_aviso' => $suscripcion['max_fotos_por_aviso'] ?? null,
        'avisos_activos' => $avisosActivos,
        'avisos_totales' => $avisosTotales,
        'avisos_pendientes' => $avisosPendientes,
        'avisos_pausados' => $avisosPausados,
        'cupo_usado' => $avisosActivos,
        'cupo_disponible' => $cupoDisponible,
        'puede_crear_avisos' => $puedeCrearAvisos,
        'es_ilimitado' => $esIlimitado,
        'permite_audio' => (int)($suscripcion['permite_audio'] ?? 0),
        'max_fotos_por_aviso' => (int)($suscripcion['max_fotos_por_aviso'] ?? 5),
        'max_videos_por_aviso' => (int)($suscripcion['max_videos_por_aviso'] ?? 0)
    ]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
