<?php
// public/api/admin/aviso-agencia-detalle.php
// GET: Obtener detalle de un aviso de agencia (para modal)
// Parámetro: ?id=123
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

    $id = isset($_GET['id']) ? intval($_GET['id']) : 0;

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID no válido']);
        exit;
    }

    // Obtener aviso con datos de la agencia
    $stmt = $pdo->prepare("
        SELECT av.*, a.nombre, a.slug, a.logo_url, a.ciudad, a.telefono, a.whatsapp,
               a.descripcion AS agencia_descripcion, a.logo_url as agencia_logo_url,
               a.sitio_web, a.cuenta_aprobada, a.activa, a.eliminada,
               (SELECT COUNT(*) FROM avisos_agencia_fotos avf WHERE avf.aviso_id = av.id) as total_fotos
        FROM avisos_agencia av
        JOIN agencias a ON av.agencia_id = a.id
        WHERE av.id = ?
    ");
    $stmt->execute([$id]);
    $aviso = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$aviso) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'aviso' => [
            'id' => (int)$aviso['id'],
            'agencia_id' => (int)$aviso['agencia_id'],
            'agencia_nombre' => $aviso['nombre'],
            'agencia_slug' => $aviso['slug'],
            'agencia_logo_url' => $aviso['agencia_logo_url'],
            'agencia_ciudad' => $aviso['ciudad'],
            'agencia_telefono' => $aviso['telefono'],
            'agencia_whatsapp' => $aviso['whatsapp'],
            'agencia_cuenta_aprobada' => (bool)$aviso['cuenta_aprobada'],
            'agencia_descripcion' => $aviso['agencia_descripcion'],
            'agencia_sitio_web' => $aviso['sitio_web'],
            'nombre_artistico' => $aviso['nombre_artistico'],
            'edad' => $aviso['edad'],
            'altura' => $aviso['altura'],
            'peso' => $aviso['peso'],
            'medidas' => $aviso['medidas'],
            'whatsapp' => $aviso['whatsapp'],
            'telefono' => $aviso['telefono'],
            'descripcion_corta' => $aviso['descripcion_corta'],
            'descripcion_larga' => $aviso['descripcion_larga'],
            'servicios' => $aviso['servicios'] ? json_decode($aviso['servicios'], true) : [],
            'foto_principal' => $aviso['foto_principal'],
            'precio' => $aviso['precio'],
            'estado' => $aviso['estado'],
            'total_fotos' => (int)$aviso['total_fotos'],
            'creado_en' => $aviso['creado_en'],
            'aprobado_en' => $aviso['aprobado_en'],
            'motivo_rechazo' => $aviso['motivo_rechazo'],
        ]
    ]);
    exit;
} catch (Throwable $e) {
    error_log("aviso-agencia-detalle.php ERROR: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}