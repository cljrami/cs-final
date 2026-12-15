<?php
// public/api/agencias/avisos/editar.php
// PUT: editar un aviso de la agencia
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

    if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $avisoId = isset($input['id']) ? intval($input['id']) : 0;

    if ($avisoId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de aviso no válido']);
        exit;
    }

    // Verificar que el aviso pertenece a la agencia
    $checkStmt = $pdo->prepare("SELECT id FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
    $checkStmt->execute([$avisoId, $agenciaId]);
    if (!$checkStmt->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }

    // Plan vigente requerido para editar
    $planStmt = $pdo->prepare("SELECT id FROM suscripciones_agencia WHERE agencia_id = ? AND estado = 'activa' AND (fecha_fin IS NULL OR fecha_fin >= CURDATE()) ORDER BY creado_en DESC LIMIT 1");
    $planStmt->execute([$agenciaId]);
    if (!$planStmt->fetch()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Tu plan está vencido. Renueva tu plan para editar avisos.']);
        exit;
    }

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
    $estado = isset($input['estado']) ? trim($input['estado']) : null;
    $enGira = isset($input['en_gira']) ? intval($input['en_gira']) : null;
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

    // Evitar avisos duplicados con el mismo nombre artístico en la misma agencia
    $dupStmt = $pdo->prepare("SELECT id FROM avisos_agencia WHERE agencia_id = ? AND nombre_artistico = ? AND id <> ? LIMIT 1");
    $dupStmt->execute([$agenciaId, $nombreArtistico, $avisoId]);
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

    $updates = [];
    $values = [];
    $fields = [
        'nombre_artistico' => $nombreArtistico,
        'edad' => $edad,
        'altura' => $altura,
        'peso' => $peso,
        'medidas' => $medidas,
        'ciudad' => $ciudad,
        'nacionalidad' => $nacionalidad,
        'etnia' => $etnia,
        'color_ojos' => $color_ojos,
        'color_pelo' => $color_pelo,
        'orientacion' => $orientacion,
        'estilo' => $estilo,
        'categoria_id' => $categoriaId,
        'whatsapp' => $whatsapp,
        'telefono' => $telefono,
        'descripcion_corta' => $descripcionCorta,
        'descripcion_larga' => $descripcionLarga,
        'servicios' => $serviciosJson,
        'foto_principal' => $fotoPrincipal,
        'precio' => $precio,
        'en_gira' => $enGira,
        'gira_ciudad_id' => $giraCiudadId,
        'gira_fecha_inicio' => $giraFechaInicio,
        'gira_fecha_fin' => $giraFechaFin,
        'idiomas' => $idiomasJson,
        'privacidad' => $privacidadJson,
    ];
    foreach ($fields as $col => $val) {
        if ($val !== null && $val !== '') {
            $updates[] = "$col = ?";
            $values[] = $val;
        }
    }
    if ($estado !== null && in_array($estado, ['pendiente_aprobacion','activo','pausado','expirado','cancelado'])) {
        $updates[] = "estado = ?";
        $values[] = $estado;
    }
    $updates[] = "actualizado_en = NOW()";
    $values[] = $avisoId;

    $stmt = $pdo->prepare("UPDATE avisos_agencia SET " . implode(', ', $updates) . " WHERE id = ? AND agencia_id = ?");
    $values[] = $agenciaId;
    $stmt->execute($values);

    echo json_encode(['success' => true, 'message' => 'Aviso actualizado']);
    exit;
} catch (Throwable $e) {
    error_log('Error editar.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
