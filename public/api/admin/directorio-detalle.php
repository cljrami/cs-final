<?php
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$tokenData = requireAuth();
requireAdminRole($tokenData, ['admin', 'superadmin']);

$pdo = getDBConnection();

$id = (int)($_GET['id'] ?? 0);
$slug = $_GET['slug'] ?? '';

if ($id <= 0 && empty($slug)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ID o slug de anuncio requerido']);
    exit;
}

try {
    if ($slug && !$id) {
        $stmt = $pdo->prepare("SELECT id FROM directorio_anuncios WHERE slug = ?");
        $stmt->execute([$slug]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$result) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Anuncio no encontrado']);
            exit;
        }
        $id = (int)$result['id'];
    }

    $stmt = $pdo->prepare("
        SELECT da.id, da.nombre_negocio, da.slug, da.categoria, da.descripcion,
               da.telefono, da.whatsapp, da.web, da.instagram, da.logo_url,
               da.estado, da.motivo_rechazo, da.fecha_expiracion, da.creado_en,
               da.actualizado_en, da.plan_negocio_id, da.usuario_negocio_id,
               p.nombre AS plan_nombre, p.duracion_dias,
               u.nombre AS usuario_nombre, u.email AS usuario_email, u.telefono AS usuario_telefono,
               c.nombre AS ciudad_nombre
        FROM directorio_anuncios da
        LEFT JOIN planes_negocio p ON p.id = da.plan_negocio_id
        LEFT JOIN usuarios_negocios u ON u.id = da.usuario_negocio_id
        LEFT JOIN ciudades c ON c.id = da.ciudad_id
        WHERE da.id = ?
    ");
    $stmt->execute([$id]);
    $anuncio = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$anuncio) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Anuncio no encontrado']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'anuncio' => [
            'id' => (int)$anuncio['id'],
            'nombre_negocio' => $anuncio['nombre_negocio'],
            'slug' => $anuncio['slug'],
            'categoria' => $anuncio['categoria'],
            'descripcion' => $anuncio['descripcion'],
            'telefono' => $anuncio['telefono'],
            'whatsapp' => $anuncio['whatsapp'],
            'web' => $anuncio['web'],
            'instagram' => $anuncio['instagram'],
            'logo_url' => $anuncio['logo_url'],
            'estado' => $anuncio['estado'],
            'motivo_rechazo' => $anuncio['motivo_rechazo'],
            'fecha_expiracion' => $anuncio['fecha_expiracion'],
            'creado_en' => $anuncio['creado_en'],
            'actualizado_en' => $anuncio['actualizado_en'],
            'plan' => [
                'id' => (int)$anuncio['plan_negocio_id'],
                'nombre' => $anuncio['plan_nombre'],
                'duracion_dias' => (int)$anuncio['duracion_dias'],
            ],
            'usuario' => [
                'id' => (int)$anuncio['usuario_negocio_id'],
                'nombre' => $anuncio['usuario_nombre'],
                'email' => $anuncio['usuario_email'],
                'telefono' => $anuncio['usuario_telefono'],
            ],
            'ciudad' => $anuncio['ciudad_nombre'],
            'url' => '/directorio/negocio/' . $anuncio['slug'],
        ],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error interno']);
}