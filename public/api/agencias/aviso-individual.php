<?php
// public/api/agencias/aviso-individual.php
// GET: obtener un aviso individual de agencia con datos de la agencia
// Params: ?id=AVISO_ID
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $avisoId = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if ($avisoId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de aviso requerido']);
        exit;
    }

    // Token opcional: la agencia dueña puede ver el aviso en cualquier estado (ej. editar pendientes)
    $tokenData = null;
    $token = getBearerToken();
    if ($token !== '') {
        $tokenData = verifyToken($token);
    }

    $stmt = $pdo->prepare("
        SELECT av.*, ag.nombre as agencia_nombre, ag.slug as agencia_slug, ag.logo_url as agencia_logo,
               ag.descripcion as agencia_descripcion, ag.telefono as agencia_telefono,
                ag.whatsapp as agencia_whatsapp, ag.sitio_web as agencia_sitio_web,
                ag.redes_sociales as agencia_redes_sociales,
                ag.activa as agencia_activa,
                ag.cuenta_aprobada as agencia_cuenta_aprobada,
                ag.eliminada as agencia_eliminada
        FROM avisos_agencia av
        JOIN agencias ag ON av.agencia_id = ag.id
        WHERE av.id = ?
        LIMIT 1
    ");
    $stmt->execute([$avisoId]);
    $aviso = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$aviso) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }

    $esDueno = $tokenData
        && ($tokenData['tipo'] ?? '') === 'agencia'
        && (int)($tokenData['id'] ?? 0) === (int)$aviso['agencia_id'];

    if (!$esDueno) {
        if ($aviso['estado'] !== 'activo' || (int)$aviso['agencia_cuenta_aprobada'] !== 1 || (int)$aviso['agencia_eliminada'] !== 0) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
            exit;
        }

        // Agencia con plan base vigente (misma regla que los listados públicos)
        $planStmt = $pdo->prepare("SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = ? AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE()) LIMIT 1");
        $planStmt->execute([(int)$aviso['agencia_id']]);
        if (!$planStmt->fetchColumn()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
            exit;
        }

        // Contar visita al perfil público (solo vistas externas)
        try {
            $pdo->prepare("UPDATE avisos_agencia SET visitas_perfil = visitas_perfil + 1 WHERE id = ?")->execute([$avisoId]);
            $aviso['visitas_perfil'] = (int)($aviso['visitas_perfil'] ?? 0) + 1;
        } catch (Throwable $e) {
            // columna no existe - ignorar
        }
    }

    // Perfil completado (mismos campos base que el resumen de escort)
    $camposPerfil = ['nombre_artistico', 'telefono', 'edad', 'altura', 'peso', 'medidas', 'ciudad', 'descripcion_corta', 'descripcion_larga'];
    $llenos = 0;
    foreach ($camposPerfil as $c) {
        if (!empty($aviso[$c]) && $aviso[$c] !== '0' && $aviso[$c] !== '') {
            $llenos++;
        }
    }
    $perfilCompleto = min(100, (int)round(($llenos / count($camposPerfil)) * 100));

    // Fotos del aviso
    $fotosStmt = $pdo->prepare("SELECT * FROM avisos_agencia_fotos WHERE aviso_id = ? ORDER BY es_portada DESC, orden ASC, id ASC");
    $fotosStmt->execute([$avisoId]);
    $fotos = $fotosStmt->fetchAll(PDO::FETCH_ASSOC);

    // Historias activas (24h) del aviso
    $historiasStmt = $pdo->prepare("
        SELECT id, url, tipo, expira_en, vistas
        FROM avisos_agencia_historias
        WHERE aviso_id = ? AND expira_en > NOW()
        ORDER BY creado_en DESC
    ");
    $historiasStmt->execute([$avisoId]);
    $historias = $historiasStmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($historias as &$h) {
        if (!str_starts_with($h['url'], '/api/serve-upload.php')) {
            $h['url'] = '/api/serve-upload.php?path=/' . ltrim($h['url'], '/');
        }
        $h['expiraEn'] = $h['expira_en'];
        $h['id'] = (int)$h['id'];
        $h['vistas'] = (int)$h['vistas'];
    }
    unset($h);

    // Otros avisos activos de la misma agencia (excluyendo el actual)
    $otrosStmt = $pdo->prepare("
        SELECT id, nombre_artistico, foto_principal, ciudad, estado
        FROM avisos_agencia
        WHERE agencia_id = ? AND id != ? AND estado = 'activo'
        ORDER BY creado_en DESC
        LIMIT 6
    ");
    $otrosStmt->execute([(int)$aviso['agencia_id'], $avisoId]);
    $otrosAvisos = $otrosStmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'aviso' => [
            'id' => (int)$aviso['id'],
            'nombre_artistico' => $aviso['nombre_artistico'],
            'edad' => $aviso['edad'],
            'altura' => $aviso['altura'],
            'peso' => $aviso['peso'],
            'medidas' => $aviso['medidas'],
            'ciudad' => $aviso['ciudad'],
            'nacionalidad' => $aviso['nacionalidad'],
            'etnia' => $aviso['etnia'],
            'color_ojos' => $aviso['color_ojos'],
            'color_pelo' => $aviso['color_pelo'],
            'orientacion' => $aviso['orientacion'],
            'estilo' => $aviso['estilo'],
            'categoria_id' => $aviso['categoria_id'],
            'whatsapp' => $aviso['whatsapp'],
            'telefono' => $aviso['telefono'],
            'descripcion_corta' => $aviso['descripcion_corta'],
            'descripcion_larga' => $aviso['descripcion_larga'],
            'servicios' => $aviso['servicios'] ? json_decode($aviso['servicios'], true) : null,
            'foto_principal' => $aviso['foto_principal'],
            'precio' => $aviso['precio'],
            'estado' => $aviso['estado'],
            'audio_preview' => $aviso['audio_preview'] ?? null,
            'en_gira' => (int)($aviso['en_gira'] ?? 0),
            'gira_ciudad_id' => $aviso['gira_ciudad_id'],
            'gira_fecha_inicio' => $aviso['gira_fecha_inicio'],
            'gira_fecha_fin' => $aviso['gira_fecha_fin'],
            'idiomas' => $aviso['idiomas'] ? json_decode($aviso['idiomas'], true) : [],
            'privacidad' => $aviso['privacidad'] ? json_decode($aviso['privacidad'], true) : [],
            'visitas_perfil' => (int)($aviso['visitas_perfil'] ?? 0),
            'contactos_whatsapp' => (int)($aviso['contactos_whatsapp'] ?? 0),
            'contactos_llamar' => (int)($aviso['contactos_llamar'] ?? 0),
            'perfil_completo' => $perfilCompleto,
            'creado_en' => $aviso['creado_en'] ?? null,
            'actualizado_en' => $aviso['actualizado_en'] ?? null,
            'aprobado_en' => $aviso['aprobado_en'] ?? null,
            'motivo_rechazo' => $aviso['motivo_rechazo'] ?? null,
            'tipo' => 'agencia',
            'agencia' => [
                'id' => (int)$aviso['agencia_id'] ?? null,
                'nombre' => $aviso['agencia_nombre'],
                'slug' => $aviso['agencia_slug'],
                'logo_url' => $aviso['agencia_logo'],
                'descripcion' => $aviso['agencia_descripcion'],
                'telefono' => $aviso['agencia_telefono'],
                'whatsapp' => $aviso['agencia_whatsapp'],
                'sitio_web' => $aviso['agencia_sitio_web'],
                'redes_sociales' => $aviso['agencia_redes_sociales'],
                'publica' => (int)($aviso['agencia_activa'] ?? 0) === 1,
            ],
            'fotos' => array_map(function($f) {
                return [
                    'id' => (int)$f['id'],
                    'url' => $f['url'],
                    'es_portada' => (int)$f['es_portada'],
                    'orden' => (int)$f['orden']
                ];
            }, $fotos),
            'historias' => $historias,
            'otros_avisos' => array_map(function($o) {
                return [
                    'id' => (int)$o['id'],
                    'nombre_artistico' => $o['nombre_artistico'],
                    'foto_principal' => $o['foto_principal'],
                    'ciudad' => $o['ciudad'],
                    'estado' => $o['estado'],
                ];
            }, $otrosAvisos)
        ]
    ]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
