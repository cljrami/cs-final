<?php
// public/api/agencias/avisos/crear.php
// POST: crear un nuevo aviso de escort para la agencia
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../../bootstrap.php';

try {
    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Se requiere autenticación de agencia']);
        exit;
    }
    $pdo = getDBConnection();
    $agenciaId = (int)($tokenData['id'] ?? 0);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    // Verificar que la agencia tenga plan activo y pueda crear avisos
    $susStmt = $pdo->prepare("
        SELECT s.*, p.max_avisos, p.max_fotos_por_aviso, p.max_videos_por_aviso, p.permite_audio
        FROM suscripciones_agencia s
        JOIN planes_agencia p ON p.id = s.plan_agencia_id
        WHERE s.agencia_id = ? AND s.estado = 'activa' AND (s.fecha_fin IS NULL OR s.fecha_fin >= CURDATE())
        ORDER BY s.creado_en DESC LIMIT 1
    ");
    $susStmt->execute([$agenciaId]);
    $suscripcion = $susStmt->fetch(PDO::FETCH_ASSOC);
    if (!$suscripcion) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'No tienes un plan activo para crear avisos']);
        exit;
    }

    // Contar avisos que consumen cupo (activos, pendientes y pausados)
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM avisos_agencia WHERE agencia_id = ? AND estado IN ('pendiente_aprobacion', 'activo', 'pausado')");
    $countStmt->execute([$agenciaId]);
    $avisosUsados = (int)$countStmt->fetchColumn();
    $maxAvisos = (int)($suscripcion['max_avisos'] ?? 0);
    if ($maxAvisos > 0 && $avisosUsados >= $maxAvisos) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Has alcanzado el límite de avisos de tu plan']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $nombreArtistico = isset($input['nombre_artistico']) ? trim($input['nombre_artistico']) : '';
    $edad = isset($input['edad']) ? intval($input['edad']) : null;
    $altura = isset($input['altura']) ? intval($input['altura']) : null;
    $peso = isset($input['peso']) ? intval($input['peso']) : null;
    $medidas = isset($input['medidas']) ? trim($input['medidas']) : null;
    $ciudad = isset($input['ciudad']) ? trim($input['ciudad']) : '';
    $nacionalidad = isset($input['nacionalidad']) ? trim($input['nacionalidad']) : null;
    $etnia = isset($input['etnia']) ? trim($input['etnia']) : null;
    $color_ojos = isset($input['color_ojos']) ? trim($input['color_ojos']) : null;
    $color_pelo = isset($input['color_pelo']) ? trim($input['color_pelo']) : null;
    $orientacion = isset($input['orientacion']) ? trim($input['orientacion']) : null;
    $estilo = isset($input['estilo']) ? trim($input['estilo']) : null;
    $categoriaId = isset($input['categoria_id']) ? intval($input['categoria_id']) : null;
    $whatsapp = isset($input['whatsapp']) ? trim($input['whatsapp']) : null;
    $telefono = isset($input['telefono']) ? trim($input['telefono']) : null;
    $descripcionCorta = isset($input['descripcion_corta']) ? trim($input['descripcion_corta']) : null;
    $descripcionLarga = isset($input['descripcion_larga']) ? trim($input['descripcion_larga']) : null;
    $servicios = isset($input['servicios']) ? $input['servicios'] : null;
    $fotoPrincipal = isset($input['foto_principal']) ? trim($input['foto_principal']) : null;
    $precio = isset($input['precio']) ? floatval($input['precio']) : 0;
    $enGira = isset($input['en_gira']) ? intval($input['en_gira']) : 0;
    $giraCiudadId = isset($input['gira_ciudad_id']) ? intval($input['gira_ciudad_id']) : null;
    $giraFechaInicio = isset($input['gira_fecha_inicio']) ? $input['gira_fecha_inicio'] : null;
    $giraFechaFin = isset($input['gira_fecha_fin']) ? $input['gira_fecha_fin'] : null;
    $idiomas = isset($input['idiomas']) ? $input['idiomas'] : null;
    $privacidad = isset($input['privacidad']) ? $input['privacidad'] : null;

    if (empty($nombreArtistico)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'El nombre artístico es obligatorio']);
        exit;
    }
    if (empty($ciudad)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'La ciudad es obligatoria']);
        exit;
    }

    // Evitar avisos duplicados con el mismo nombre artístico en la misma agencia
    $dupStmt = $pdo->prepare("SELECT id FROM avisos_agencia WHERE agencia_id = ? AND nombre_artistico = ? LIMIT 1");
    $dupStmt->execute([$agenciaId, $nombreArtistico]);
    if ($dupStmt->fetch()) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'error' => 'Ya existe un aviso con ese nombre artístico',
            'fieldErrors' => ['nombre' => 'Ya existe un aviso con ese nombre']
        ]);
        exit;
    }

    $serviciosJson = $servicios !== null ? json_encode($servicios) : null;
    $idiomasJson = $idiomas !== null ? json_encode($idiomas) : null;
    $privacidadJson = $privacidad !== null ? json_encode($privacidad) : null;

    $stmt = $pdo->prepare("
        INSERT INTO avisos_agencia
        (agencia_id, nombre_artistico, edad, altura, peso, medidas, ciudad, nacionalidad, etnia,
         color_ojos, color_pelo, orientacion, estilo, categoria_id, whatsapp, telefono,
         descripcion_corta, descripcion_larga, servicios, foto_principal, precio, estado,
         en_gira, gira_ciudad_id, gira_fecha_inicio, gira_fecha_fin, idiomas, privacidad,
         creado_en, actualizado_en)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendiente_aprobacion',
                ?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    $stmt->execute([
        $agenciaId, $nombreArtistico, $edad, $altura, $peso, $medidas, $ciudad, $nacionalidad, $etnia,
        $color_ojos, $color_pelo, $orientacion, $estilo, $categoriaId, $whatsapp, $telefono,
        $descripcionCorta, $descripcionLarga, $serviciosJson, $fotoPrincipal, $precio,
        $enGira, $giraCiudadId, $giraFechaInicio, $giraFechaFin, $idiomasJson, $privacidadJson
    ]);
    $newId = (int)$pdo->lastInsertId();

    try {
        require_once __DIR__ . '/../../mail.php';
        notificarAccionAgencia('avisos_agencia', $agenciaId, 'Nuevo aviso de agencia pendiente', [
            'Agencia ID' => $agenciaId,
            'Aviso' => $nombreArtistico,
            'Ciudad' => $ciudad,
            'ID aviso' => $newId,
            'Panel' => SITE_URL . '/admin/avisos-agencias',
        ]);
    } catch (Throwable $e) {
        error_log('avisos/crear.php email admin error: ' . $e->getMessage());
    }

    echo json_encode([
        'success' => true,
        'message' => 'Aviso creado. Queda pendiente de aprobación por el administrador.',
        'id' => $newId,
        'redirect' => '/nombreagencia/' . $agenciaId . '-' . $newId
    ]);
    exit;
} catch (Throwable $e) {
    error_log('Error crear.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
