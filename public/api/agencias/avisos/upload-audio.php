<?php
// public/api/agencias/avisos/upload-audio.php
// Subida de audio de presentación para avisos de agencia (máx 20MB)
// Formatos: mp3, m4a, aac, ogg, wav
// Gate: plan activo con p.permite_audio = 1

header('Content-Type: application/json');
header('Permissions-Policy: microphone=*');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../../bootstrap.php';

try {
    $pdo = getDBConnection();
    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Se requiere autenticación de agencia']);
        exit;
    }
    $agenciaId = (int)($tokenData['id'] ?? 0);

    // 4. GET: obtener audio actual del aviso
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $avisoId = isset($_GET['aviso_id']) ? intval($_GET['aviso_id']) : 0;
        if ($avisoId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'ID de aviso requerido']);
            exit;
        }
        $stmt = $pdo->prepare("SELECT audio_preview FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
        $stmt->execute([$avisoId, $agenciaId]);
        $url = $stmt->fetchColumn();
        echo json_encode(['success' => true, 'url' => $url ?: null]);
        exit;
    }

    // 5. DELETE | POST _method=delete: eliminar audio del aviso
    $isDelete = $_SERVER['REQUEST_METHOD'] === 'DELETE'
        || ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['_method'] ?? '') === 'delete' || ($_GET['_method'] ?? '') === 'delete'));
    if ($isDelete) {
        $avisoId = isset($_POST['aviso_id']) ? intval($_POST['aviso_id']) : 0;
        if ($avisoId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'ID de aviso no válido']);
            exit;
        }
        $stmt = $pdo->prepare("SELECT audio_preview FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
        $stmt->execute([$avisoId, $agenciaId]);
        $oldUrl = $stmt->fetchColumn();
        if ($oldUrl && !str_starts_with($oldUrl, 'http')) {
            $oldPath = __DIR__ . '/../../../..' . $oldUrl;
            if (file_exists($oldPath)) @unlink($oldPath);
        }
        $pdo->prepare("UPDATE avisos_agencia SET audio_preview = NULL WHERE id = ? AND agencia_id = ?")->execute([$avisoId, $agenciaId]);
        echo json_encode(['success' => true, 'eliminado' => true]);
        exit;
    }

    // 6. POST: subir audio
    $avisoId = isset($_POST['aviso_id']) ? intval($_POST['aviso_id']) : 0;
    if ($avisoId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID de aviso no válido']);
        exit;
    }

    // Verificar propiedad del aviso
    $check = $pdo->prepare("SELECT id FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
    $check->execute([$avisoId, $agenciaId]);
    if (!$check->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }

    // Gate: plan activo que permite audio
    $gateStmt = $pdo->prepare("
        SELECT p.permite_audio
        FROM suscripciones_agencia s
        JOIN planes_agencia p ON p.id = s.plan_agencia_id
        WHERE s.agencia_id = ? AND s.estado = 'activa' AND (s.fecha_fin IS NULL OR s.fecha_fin >= CURDATE())
        ORDER BY s.creado_en DESC LIMIT 1
    ");
    $gateStmt->execute([$agenciaId]);
    $row = $gateStmt->fetch(PDO::FETCH_ASSOC);
    $permiteAudio = $row ? (bool)$row['permite_audio'] : false;
    if (!$permiteAudio) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Tu plan no incluye audio de presentación. Actualiza tu plan para subir tu saludo de audio.']);
        exit;
    }

    if (!isset($_FILES['audio_preview']) || $_FILES['audio_preview']['error'] !== UPLOAD_ERR_OK) {
        $errCode = $_FILES['audio_preview']['error'] ?? UPLOAD_ERR_NO_FILE;
        $errMsg = [
            UPLOAD_ERR_INI_SIZE => 'Archivo supera upload_max_filesize',
            UPLOAD_ERR_FORM_SIZE => 'Archivo supera MAX_FILE_SIZE',
            UPLOAD_ERR_PARTIAL => 'Subida parcial',
            UPLOAD_ERR_NO_FILE => 'No se envió archivo',
            UPLOAD_ERR_NO_TMP_DIR => 'Falta directorio temporal',
            UPLOAD_ERR_CANT_WRITE => 'Error escritura disco',
            UPLOAD_ERR_EXTENSION => 'Extensión PHP bloqueó subida',
        ][$errCode] ?? 'Error subida: ' . $errCode;
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => $errMsg]);
        exit;
    }

    $file = $_FILES['audio_preview'];

    // Validar MIME (detección real por contenido)
    $mime = '';
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo !== false) {
        $detected = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        if (is_string($detected) && $detected !== '') {
            $mime = $detected;
        }
    }
    if ($mime === '') {
        $extFallback = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $extToMime = [
            'mp3' => 'audio/mpeg',
            'm4a' => 'audio/mp4',
            'aac' => 'audio/aac',
            'ogg' => 'audio/ogg',
            'opus' => 'audio/ogg',
            'wav' => 'audio/wav',
            'webm' => 'audio/webm',
        ];
        if (isset($extToMime[$extFallback])) {
            $mime = $extToMime[$extFallback];
        }
    }

    $allowedMimes = [
        'audio/mpeg'      => 'mp3',
        'audio/mp3'       => 'mp3',
        'audio/x-mpeg'    => 'mp3',
        'audio/x-mp3'     => 'mp3',
        'audio/mp4'       => 'm4a',
        'audio/m4a'       => 'm4a',
        'audio/x-m4a'     => 'm4a',
        'audio/aac'       => 'aac',
        'audio/x-aac'     => 'aac',
        'audio/ogg'       => 'ogg',
        'audio/x-ogg'     => 'ogg',
        'audio/opus'      => 'opus',
        'audio/wav'       => 'wav',
        'audio/x-wav'     => 'wav',
        'audio/wave'      => 'wav',
        'audio/webm'      => 'webm',
        'audio/x-webm'    => 'webm',
        'video/webm'      => 'webm',
        'application/webm' => 'webm',
    ];

    if (!isset($allowedMimes[$mime])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Formato no permitido. Usa MP3, M4A, AAC, OGG, WAV o WebM (grabación)']);
        exit;
    }

    $extension = $allowedMimes[$mime];

    // Tamaño máximo: 20MB
    if ($file['size'] > 20 * 1024 * 1024) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Audio demasiado grande (máx 20MB)']);
        exit;
    }

    $hash = md5_file($file['tmp_name']);

    // Directorio de subida
    $uploadDir = __DIR__ . '/../../../uploads/agencias/avisos/audio/' . $agenciaId . '/' . $avisoId . '/';
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0755, true)) {
            throw new Exception("No se pudo crear directorio: $uploadDir");
        }
    }
    if (!is_writable($uploadDir)) {
        throw new Exception("Directorio no escribible: $uploadDir");
    }

    // Limpiar audio anterior
    $stmt = $pdo->prepare("SELECT audio_preview FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
    $stmt->execute([$avisoId, $agenciaId]);
    $oldUrl = $stmt->fetchColumn();
    if ($oldUrl && !str_starts_with($oldUrl, 'http')) {
        $oldPath = __DIR__ . '/../../../..' . $oldUrl;
        if (file_exists($oldPath)) @unlink($oldPath);
    }

    // Nombre único
    $newName = 'audio_' . date('YmdHis') . '_' . substr($hash, 0, 8) . '.' . $extension;
    $destPath = $uploadDir . $newName;
    $counter = 1;
    while (file_exists($destPath)) {
        $newName = 'audio_' . date('YmdHis') . '_' . substr($hash, 0, 8) . '_' . $counter . '.' . $extension;
        $destPath = $uploadDir . $newName;
        $counter++;
    }

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        throw new Exception("move_uploaded_file falló");
    }

    $url = '/uploads/agencias/avisos/audio/' . $agenciaId . '/' . $avisoId . '/' . $newName;

    // Guardar en BD
    $pdo->prepare("UPDATE avisos_agencia SET audio_preview = ? WHERE id = ? AND agencia_id = ?")->execute([$url, $avisoId, $agenciaId]);

    echo json_encode(['success' => true, 'url' => $url, 'hash' => $hash, 'mime' => $mime]);

} catch (Throwable $e) {
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error interno']);
}
