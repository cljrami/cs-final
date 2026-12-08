<?php
// public/api/directorio/subir-foto.php
// POST multipart: foto + aviso_id. Sube imagen a /api/directorio/uploads/.
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        jsonError('Método no permitido', 405);
    }

    $payload = requireNegocioAuth();
    $pdo = getDBConnection();

    // Asegurar tabla (compat con instalaciones sin migración)
    $pdo->exec("CREATE TABLE IF NOT EXISTS directorio_fotos (
      id INT AUTO_INCREMENT PRIMARY KEY,
      aviso_id INT NOT NULL,
      url VARCHAR(255) NOT NULL,
      gif_url VARCHAR(255) DEFAULT NULL,
      es_portada TINYINT(1) DEFAULT 0,
      orden INT DEFAULT 0,
      tipo ENUM('imagen','video') DEFAULT 'imagen',
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      FOREIGN KEY (aviso_id) REFERENCES directorio_anuncios(id)
    )");

    $tieneHash = $pdo->query("SHOW COLUMNS FROM directorio_fotos LIKE 'hash'")->fetch();
    if (!$tieneHash) {
        $pdo->exec("ALTER TABLE directorio_fotos ADD COLUMN hash VARCHAR(32) DEFAULT NULL");
        $pdo->exec("ALTER TABLE directorio_fotos ADD INDEX idx_aviso_hash (aviso_id, hash)");
    }

    $tieneGif = $pdo->query("SHOW COLUMNS FROM directorio_fotos LIKE 'gif_url'")->fetch();
    if (!$tieneGif) {
        $pdo->exec("ALTER TABLE directorio_fotos ADD COLUMN gif_url VARCHAR(255) DEFAULT NULL AFTER url");
    }

    $avisoId = (int)($_POST['aviso_id'] ?? 0);
    if ($avisoId <= 0) {
        jsonError('ID de aviso requerido', 400);
    }

    $stmt = $pdo->prepare("SELECT id, plan_negocio_id, plan_estado_pago FROM directorio_anuncios WHERE id = ? AND usuario_negocio_id = ?");
    $stmt->execute([$avisoId, $payload['id']]);
    $aviso = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$aviso) {
        jsonError('Aviso no encontrado o no te pertenece', 403);
    }

    // Límites de fotos y videos del plan aprobado (mismo criterio que mi-plan.php)
    $planStmt = $pdo->prepare("
        SELECT p.max_fotos, p.max_videos
        FROM suscripciones_negocio s
        JOIN planes_negocio p ON p.id = s.plan_negocio_id
        WHERE s.usuario_negocio_id = ?
          AND s.estado = 'aprobado'
          AND (s.fecha_fin IS NULL OR s.fecha_fin > NOW())
        ORDER BY s.creado_en DESC
        LIMIT 1
    ");
    $planStmt->execute([$payload['id']]);
    $plan = $planStmt->fetch(PDO::FETCH_ASSOC);

    // Fallback compat: plan aprobado en el anuncio
    if (!$plan && (int)$aviso['plan_negocio_id'] > 0 && $aviso['plan_estado_pago'] === 'aprobado') {
        $planStmt = $pdo->prepare("SELECT max_fotos, max_videos FROM planes_negocio WHERE id = ?");
        $planStmt->execute([(int)$aviso['plan_negocio_id']]);
        $plan = $planStmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$plan) {
        jsonError('Tu plan no está aprobado. No puedes subir archivos todavía.', 403);
    }
    $maxFotos = (int)($plan['max_fotos'] ?? 0);
    $maxVideos = (int)($plan['max_videos'] ?? 0);

    if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        jsonError('No se recibió el archivo', 400);
    }

    $file = $_FILES['foto'];

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
    ];
    $mime = function_exists('mime_content_type') ? mime_content_type($file['tmp_name']) : ($file['type'] ?? '');
    if (!isset($allowed[$mime])) {
        jsonError('Formato no permitido (JPG, PNG, GIF, WEBP, MP4, WEBM o MOV)', 400);
    }

    $tipo = str_starts_with($mime, 'video/') ? 'video' : 'imagen';

    if (($file['size'] ?? 0) > 10 * 1024 * 1024) {
        jsonError($tipo === 'video' ? 'El video supera los 10 MB' : 'La imagen supera los 10 MB', 400);
    }

    $hash = md5_file($file['tmp_name']);
    $dupStmt = $pdo->prepare("SELECT id FROM directorio_fotos WHERE aviso_id = ? AND hash = ?");
    $dupStmt->execute([$avisoId, $hash]);
    if ($dupStmt->fetchColumn()) {
        jsonError('Este archivo ya está en tu galería. No se permiten duplicados.', 409);
    }

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM directorio_fotos WHERE aviso_id = ? AND tipo = ?");
    $countStmt->execute([$avisoId, $tipo]);
    $actualesTipo = (int)$countStmt->fetchColumn();

    if ($tipo === 'imagen' && $maxFotos >= 0 && $actualesTipo >= $maxFotos) {
        jsonError('Has alcanzado el límite de fotos de tu plan', 403);
    }
    if ($tipo === 'video') {
        if ($maxVideos <= 0) {
            jsonError('Tu plan no incluye videos.', 403);
        }
        if ($actualesTipo >= $maxVideos) {
            jsonError('Has alcanzado el límite de videos de tu plan', 403);
        }
    }

    $totalStmt = $pdo->prepare("SELECT COUNT(*) FROM directorio_fotos WHERE aviso_id = ?");
    $totalStmt->execute([$avisoId]);
    $totalActual = (int)$totalStmt->fetchColumn();

    $ordenStmt = $pdo->prepare("SELECT COALESCE(MAX(orden), 0) FROM directorio_fotos WHERE aviso_id = ?");
    $ordenStmt->execute([$avisoId]);
    $orden = (int)$ordenStmt->fetchColumn();
    $esPortada = $totalActual === 0 ? 1 : 0;

    $extension = $allowed[$mime];
    $nombreUnico = 'foto_' . $avisoId . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
    $uploadDir = __DIR__ . '/uploads/';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        jsonError('No se pudo preparar el directorio de subidas', 500);
    }
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $nombreUnico)) {
        jsonError('No se pudo guardar el archivo', 500);
    }

    $url = '/api/directorio/uploads/' . $nombreUnico;

    $pdo->prepare("INSERT INTO directorio_fotos (aviso_id, url, hash, es_portada, orden, tipo) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute([$avisoId, $url, $hash, $esPortada, $orden + 1, $tipo]);

    $fotoId = (int)$pdo->lastInsertId();

    jsonResponse(true, [
        'id' => $fotoId,
        'url' => $url,
        'tipo' => $tipo,
        'gif_url' => null,
        'es_portada' => (bool)$esPortada,
        'mensaje' => $tipo === 'video' ? 'Video subido correctamente' : 'Foto subida correctamente',
    ]);
} catch (Throwable $e) {
    jsonError('Error del servidor', 500);
}
