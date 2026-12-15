<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/validar.php';
header('Content-Type: application/json; charset=utf-8');

$slug = $_GET['slug'] ?? '';

// Validación: slug requerido y con formato válido
$errores = [];
$errSlug = validarSlug($slug);
if ($errSlug !== null) {
    $errores[] = $errSlug;
}

if (count($errores) > 0) {
    responderErrorValidacion($errores);
}

try {
    $pdo = getDBConnection();

    // Expiración perezosa de anuncios vencidos.
    try {
        $pdo->exec("UPDATE directorio_anuncios SET estado = 'expirado', actualizado_en = NOW() WHERE estado = 'aprobado' AND fecha_expiracion IS NOT NULL AND fecha_expiracion < CURDATE()");
    } catch (Throwable $e) {
        error_log('directorio/ficha expiración: ' . $e->getMessage());
    }

    // Solo anuncios aprobados del directorio (sistema nuevo)
    $stmt = $pdo->prepare("
        SELECT a.id, a.nombre_negocio AS nombre, a.slug, a.categoria, a.descripcion,
               a.direccion, a.telefono, a.whatsapp, a.web, a.instagram, a.facebook, a.tiktok, a.x_twitter, a.logo_url,
               NULL AS seo_title, NULL AS seo_description, NULL AS seo_keywords,
               c.nombre AS ciudad_nombre, 'anuncio' AS origen,
               COALESCE(p.destacada, 0) AS destacado
        FROM directorio_anuncios a
        LEFT JOIN planes_negocio p ON p.id = a.plan_negocio_id
        LEFT JOIN ciudades c ON c.id = a.ciudad_id
        WHERE a.slug = ? AND a.estado = 'aprobado'
          AND (a.fecha_expiracion IS NULL OR a.fecha_expiracion >= CURDATE())
          AND EXISTS (SELECT 1 FROM suscripciones_negocio sn WHERE sn.usuario_negocio_id = a.usuario_negocio_id AND sn.estado = 'aprobado' AND (sn.fecha_fin IS NULL OR sn.fecha_fin >= CURDATE()))
        LIMIT 1
    ");
    $stmt->execute([$slug]);
    $negocio = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$negocio) {
        jsonResponse(false, ['error' => 'no encontrado']);
        return;
    }

    $negocio['id'] = (int)$negocio['id'];
    $negocio['destacado'] = (int)$negocio['destacado'];

    // Obtener fotos de la galería del anuncio
    $fotos = [];
    try {
        $tieneGif = $pdo->query("SHOW COLUMNS FROM directorio_fotos LIKE 'gif_url'")->fetch();
        $columnas = 'id, url, tipo, es_portada, orden' . ($tieneGif ? ', gif_url' : '');

        $stmtFotos = $pdo->prepare("
            SELECT $columnas
            FROM directorio_fotos
            WHERE aviso_id = ?
            ORDER BY es_portada DESC, orden ASC
        ");
        $stmtFotos->execute([$negocio['id']]);
        $fotosRaw = $stmtFotos->fetchAll(PDO::FETCH_ASSOC);
        foreach ($fotosRaw as $f) {
            $fotos[] = [
                'id' => (int)$f['id'],
                'url' => $f['url'],
                'tipo' => $f['tipo'],
                'gif_url' => $tieneGif ? ($f['gif_url'] ?? null) : null,
                'es_portada' => (int)$f['es_portada'],
                'orden' => (int)$f['orden'],
            ];
        }
    } catch (Throwable $e) {
        // Tabla directorio_fotos puede no existir aún, ignorar silenciosamente
        $fotos = [];
    }

    $negocio['fotos'] = $fotos;

    jsonResponse(true, ['negocio' => $negocio]);
} catch (Throwable $e) {
    http_response_code(500);
    jsonResponse(false, ['error' => $e->getMessage()]);
}
