<?php
// public/api/admin/aprobar-publicar.php
// GET  ?escort_id=123  -> checklist de publicación (perfil completo + fotos + suscripción)
// POST {escort_id|suscripcion_id} -> Aprobar y publicar (manual, con candado de completitud)
// No aprueba si el perfil está incompleto o no tiene al menos 1 foto. Nunca es automático.

ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';
if (file_exists(__DIR__ . '/../mail.php')) {
    require_once __DIR__ . '/../mail.php';
}

$tokenData = requireAuth();
requireAdminRole($tokenData);
$pdo = getDBConnection();

function publicacionChecks(PDO $pdo, int $escortId): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM escorts WHERE id = ? LIMIT 1");
    $stmt->execute([$escortId]);
    $escort = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$escort) return null;

    $checks = [];
    $add = function (string $key, string $label, bool $ok, string $detalle = '') use (&$checks) {
        $checks[] = ['key' => $key, 'label' => $label, 'ok' => $ok, 'detalle' => $detalle];
    };

    $add('nombre', 'Nombre artístico', trim((string)($escort['nombre'] ?? '')) !== '');
    $add('edad', 'Edad (18+)', (int)($escort['edad'] ?? 0) >= 18);
    $add('ciudad', 'Ciudad', trim((string)($escort['ciudad'] ?? '')) !== '' || (int)($escort['ciudad_id'] ?? 0) > 0);
    $add('contacto', 'Teléfono o WhatsApp', trim((string)($escort['telefono'] ?? '')) !== '' || trim((string)($escort['whatsapp'] ?? '')) !== '');

    $servStmt = $pdo->prepare("SELECT COUNT(*) FROM escort_servicios WHERE escort_id = ?");
    $servStmt->execute([$escortId]);
    $serviciosCount = (int)$servStmt->fetchColumn();
    $add('servicios', 'Al menos 1 servicio', $serviciosCount >= 1, $serviciosCount > 0 ? $serviciosCount . ' seleccionado(s)' : 'ninguno');

    $fotosStmt = $pdo->prepare("SELECT COUNT(*) FROM escort_fotos WHERE escort_id = ?");
    $fotosStmt->execute([$escortId]);
    $fotosCount = (int)$fotosStmt->fetchColumn();
    $add('fotos', 'Al menos 1 foto', $fotosCount >= 1, $fotosCount . ' foto(s)');

    $subStmt = $pdo->prepare("
        SELECT s.id, s.estado, s.comprobante_pago, s.plan_id,
               p.nombre AS plan_nombre, p.precio, p.duracion_dias, p.tipo
        FROM suscripciones s
        JOIN planes p ON p.id = s.plan_id
        WHERE s.escort_id = ? AND p.tipo = 'base'
        ORDER BY (s.estado = 'pendiente_aprobacion') DESC, s.creado_en DESC
        LIMIT 1
    ");
    $subStmt->execute([$escortId]);
    $sub = $subStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $add('suscripcion', 'Suscripción base solicitada', $sub !== null, $sub ? (string)($sub['plan_nombre'] ?? '') : 'sin solicitud');

    // Candado de pago: un plan pagado sin comprobante cargado NO se puede publicar.
    // El plan gratis no requiere comprobante.
    $esPagado = $sub !== null && (float)($sub['precio'] ?? 0) > 0;
    $tieneComprobante = $sub ? trim((string)($sub['comprobante_pago'] ?? '')) !== '' : false;
    $add('comprobante', 'Comprobante de pago', !$esPagado || $tieneComprobante, $esPagado ? ($tieneComprobante ? 'adjunto' : 'sin comprobante') : 'plan gratis');

    // Paso 1 ya hecho en Suscripciones: la suscripción debe estar activa y el pago validado.
    // Este endpoint solo publica (activa=1); nunca aprueba suscripción ni pago.
    $pagoPendiente = false;
    if ($sub && (float)($sub['precio'] ?? 0) > 0) {
        $pagoStmt = $pdo->prepare("SELECT id FROM pagos WHERE suscripcion_id = ? AND estado_pago = 'pendiente' LIMIT 1");
        $pagoStmt->execute([(int)$sub['id']]);
        $pagoPendiente = (bool)$pagoStmt->fetch();
    }
    $add('suscripcion_activa', 'Suscripción aprobada', $sub !== null && ($sub['estado'] ?? '') === 'activa', $sub ? (string)($sub['plan_nombre'] ?? '') . ' (' . (string)($sub['estado'] ?? '') . ')' : 'sin solicitud');
    $add('pago', 'Pago validado', !$esPagado || !$pagoPendiente, $esPagado ? ($pagoPendiente ? 'pendiente' : 'completado') : 'plan gratis');

    $faltantes = [];
    $listo = true;
    foreach ($checks as $c) {
        if (!$c['ok']) {
            $listo = false;
            $faltantes[] = $c['label'];
        }
    }

    return [
        'escort_id' => $escortId,
        'listo' => $listo,
        'faltantes' => $faltantes,
        'checks' => $checks,
        'fotos_count' => $fotosCount,
        'servicios_count' => $serviciosCount,
        'suscripcion' => $sub ? [
            'id' => (int)$sub['id'],
            'estado' => (string)$sub['estado'],
            'plan_nombre' => (string)($sub['plan_nombre'] ?? ''),
            'precio' => (float)($sub['precio'] ?? 0),
            'duracion_dias' => (int)($sub['duracion_dias'] ?? 0),
        ] : null,
        'pago_pendiente' => $pagoPendiente,
        'comprobante_url' => $sub && !empty($sub['comprobante_pago']) ? (string)$sub['comprobante_pago'] : null,
    ];
}

try {
    // ===== GET: estado/checklist =====
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $escortId = intval($_GET['escort_id'] ?? 0);
        if ($escortId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'escort_id requerido']);
            exit;
        }
        $estado = publicacionChecks($pdo, $escortId);
        if (!$estado) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Escort no encontrada']);
            exit;
        }
        echo json_encode(['success' => true, 'estado' => $estado]);
        exit;
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $escortId = intval($input['escort_id'] ?? 0);
    $suscripcionId = intval($input['suscripcion_id'] ?? 0);
    if ($escortId <= 0 && $suscripcionId > 0) {
        $stmtE = $pdo->prepare("SELECT escort_id FROM suscripciones WHERE id = ? LIMIT 1");
        $stmtE->execute([$suscripcionId]);
        $escortId = (int)$stmtE->fetchColumn();
    }
    if ($escortId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'escort_id o suscripcion_id requerido']);
        exit;
    }

    $estado = publicacionChecks($pdo, $escortId);
    if (!$estado) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Escort no encontrada']);
        exit;
    }
    if (!$estado['listo']) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'error' => 'Perfil incompleto: falta ' . implode(', ', $estado['faltantes']) . '.',
            'faltantes' => $estado['faltantes'],
            'checks' => $estado['checks'],
        ]);
        exit;
    }

    $sub = $estado['suscripcion'];
    $subId = (int)($sub['id'] ?? 0);
    $duracionDias = max(1, (int)($sub['duracion_dias'] ?? 30));

    $colCheck = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'escorts' AND COLUMN_NAME = 'aprobada'
    ");
    $colCheck->execute();
    $setAprobada = (int)$colCheck->fetchColumn() > 0 ? ', aprobada = 1' : '';

    $pdo->beginTransaction();

    // Publicar exige el paso 1 ya hecho (suscripción aprobada en Suscripciones).
    if ($subId <= 0 || ($sub['estado'] ?? '') !== 'activa') {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Primero aprueba la suscripción en Suscripciones.']);
        exit;
    }

    $pdo->prepare("UPDATE escorts SET activa = 1, estado = 'aprobada'{$setAprobada} WHERE id = ?")
        ->execute([$escortId]);

    $pdo->prepare("
        INSERT INTO notificaciones (escort_id, tipo, titulo, mensaje, url, created_at)
        VALUES (?, 'cuenta_aprobada', 'Cuenta aprobada', 'Tu cuenta ha sido aprobada por el administrador. Ya puedes completar tu perfil y publicar tu anuncio.', '/micuenta/perfil', NOW())
    ")->execute([$escortId]);

    $datos = $pdo->prepare("SELECT nombre, foto_principal FROM escorts WHERE id = ?");
    $datos->execute([$escortId]);
    $fila = $datos->fetch(PDO::FETCH_ASSOC);
    $nombreEscort = $fila['nombre'] ?? ('ID ' . $escortId);
    $pdo->prepare("INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, url, actor_foto, escort_id) VALUES (NULL, 'cuenta_aprobada', 'Cuenta aprobada', ?, '/admin/escorts', ?, ?)")
        ->execute(["{$nombreEscort} (ID {$escortId}) ha sido aprobada.", $fila['foto_principal'] ?? null, $escortId]);

    $pdo->commit();

    if (function_exists('sendCuentaAprobada')) {
        try { sendCuentaAprobada($escortId); } catch (Throwable $e) { error_log('aprobar-publicar email: ' . $e->getMessage()); }
    }
    if (function_exists('indexnowPing')) {
        try { indexnowPing(["https://www.consexvip.cl/escort-{$escortId}"]); } catch (Throwable $e) {}
    }

    echo json_encode(['success' => true, 'message' => 'Escort aprobada y publicada correctamente.']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('aprobar-publicar.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno al aprobar y publicar']);
}
