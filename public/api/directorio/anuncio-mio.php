<?php
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$payload = requireNegocioAuth();
$pdo = getDBConnection();

$stmt = $pdo->prepare("
    SELECT da.id, da.nombre_negocio, da.slug, da.categoria, da.descripcion, da.direccion,
           da.telefono, da.whatsapp, da.web, da.instagram, da.facebook, da.tiktok, da.x_twitter, da.logo_url,
           da.ciudad_id, da.estado, da.motivo_rechazo, da.fecha_expiracion, da.creado_en,
           da.actualizado_en, da.plan_negocio_id, da.plan_estado_pago, da.plan_comprobante_url, da.plan_aprobado_en,
           p.nombre AS plan_nombre, p.duracion_dias,
           c.nombre AS ciudad_nombre
    FROM directorio_anuncios da
    LEFT JOIN planes_negocio p ON p.id = da.plan_negocio_id
    LEFT JOIN ciudades c ON c.id = da.ciudad_id
    WHERE da.usuario_negocio_id = ?
    ORDER BY da.creado_en DESC
    LIMIT 1
");
$stmt->execute([$payload['id']]);
$anuncio = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$anuncio) {
    echo json_encode([
        'success' => true,
        'anuncio' => null,
        'mensaje' => 'No tienes un anuncio registrado',
    ]);
    exit;
}

// Determinar si estǭ expirado
$expirado = false;
if (!empty($anuncio['fecha_expiracion'])) {
    $ahora = new DateTime();
    $fechaFin = new DateTime($anuncio['fecha_expiracion']);
    $expirado = $ahora > $fechaFin && $anuncio['estado'] === 'aprobado';
}

// Expiración perezosa: si venció, reflejarlo en la respuesta y en la BD
if ($expirado) {
    try {
        $pdo->prepare("UPDATE directorio_anuncios SET estado = 'expirado', actualizado_en = NOW() WHERE id = ?")->execute([(int)$anuncio['id']]);
        $anuncio['estado'] = 'expirado';
    } catch (Throwable $e) {
        error_log('anuncio-mio expiración: ' . $e->getMessage());
    }
}

echo json_encode([
    'success' => true,
    'anuncio' => [
        'id' => (int)$anuncio['id'],
        'nombre_negocio' => $anuncio['nombre_negocio'],
        'slug' => $anuncio['slug'],
        'categoria' => $anuncio['categoria'],
        'direccion' => $anuncio['direccion'],
        'ciudad_id' => (int)$anuncio['ciudad_id'],
        'descripcion' => $anuncio['descripcion'],
        'telefono' => $anuncio['telefono'],
        'whatsapp' => $anuncio['whatsapp'],
        'web' => $anuncio['web'],
        'instagram' => $anuncio['instagram'],
        'facebook' => $anuncio['facebook'],
        'tiktok' => $anuncio['tiktok'],
        'x_twitter' => $anuncio['x_twitter'],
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
            'estado_pago' => $anuncio['plan_estado_pago'] ?? null,
            'aprobado_en' => isset($anuncio['plan_aprobado_en']) ? (int)$anuncio['plan_aprobado_en'] : null,
            'comprobante_url' => $anuncio['plan_comprobante_url'] ?? null,
        ],
        'ciudad' => $anuncio['ciudad_nombre'],
        'expirado' => $expirado,
        'url' => '/directorio/negocio/' . $anuncio['slug'],
    ],
]);
