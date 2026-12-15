<?php
// public/api/agencias/publicas.php
// GET: listar agencias públicas con sus avisos activos (para listado general, ciudades, búsqueda)
// GET con ?slug=: obtener una agencia específica + sus avisos activos
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $slug = isset($_GET['slug']) ? trim($_GET['slug']) : null;

    if ($slug) {
        // Obtener una agencia específica con sus avisos activos
        $stmt = $pdo->prepare("
            SELECT * FROM agencias
            WHERE slug = ? AND activa = 1 AND eliminada = 0 AND cuenta_aprobada = 1
              AND EXISTS (SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = agencias.id AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE()))
            LIMIT 1
        ");
        $stmt->execute([$slug]);
        $agencia = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$agencia) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Agencia no encontrada']);
            exit;
        }

        $avisosStmt = $pdo->prepare("
            SELECT id, nombre_artistico, edad, altura, peso, medidas, ciudad, whatsapp, telefono,
                   descripcion_corta, descripcion_larga, servicios, foto_principal, precio,
                   estado, creado_en
            FROM avisos_agencia
            WHERE agencia_id = ? AND estado = 'activo'
            ORDER BY creado_en DESC
        ");
        $avisosStmt->execute([$agencia['id']]);
        $avisos = $avisosStmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'agencia' => [
                'id' => (int)$agencia['id'],
                'nombre' => $agencia['nombre'],
                'slug' => $agencia['slug'],
                'ciudad' => $agencia['ciudad'],
                'activa' => (int)$agencia['activa'],
                'cuenta_aprobada' => (int)$agencia['cuenta_aprobada'],
                'logo_url' => $agencia['logo_url'],
                'descripcion' => $agencia['descripcion'],
                'telefono' => $agencia['telefono'],
                'whatsapp' => $agencia['whatsapp'],
                'sitio_web' => $agencia['sitio_web'],
                'redes_sociales' => $agencia['redes_sociales']
            ],
            'avisos' => array_map(function($a) use ($agencia) {
                return [
                    'id' => (int)$a['id'],
                    'nombre_artistico' => $a['nombre_artistico'],
                    'edad' => $a['edad'],
                    'altura' => $a['altura'],
                    'peso' => $a['peso'],
                    'medidas' => $a['medidas'],
                    'ciudad' => $a['ciudad'],
                    'whatsapp' => $a['whatsapp'],
                    'telefono' => $a['telefono'],
                    'descripcion_corta' => $a['descripcion_corta'],
                    'descripcion_larga' => $a['descripcion_larga'],
                    'servicios' => $a['servicios'] ? json_decode($a['servicios'], true) : null,
                    'foto_principal' => $a['foto_principal'],
                    'precio' => $a['precio'],
                    'estado' => $a['estado'],
                    'tipo' => 'agencia',
                    'url' => '/agencias/' . $agencia['slug'] . '/escort-' . $a['id']
                ];
            }, $avisos)
        ]);
        exit;
    }

    // Listar agencias públicas con conteo de avisos activos
    $stmt = $pdo->prepare("
        SELECT a.*,
               (SELECT COUNT(*) FROM avisos_agencia av WHERE av.agencia_id = a.id AND av.estado = 'activo') AS avisos_activos
        FROM agencias a
        WHERE a.activa = 1 AND a.eliminada = 0 AND a.cuenta_aprobada = 1
          AND EXISTS (SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = a.id AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE()))
        ORDER BY a.nombre ASC
    ");
    $stmt->execute();
    $agencias = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'agencias' => array_map(function($a) {
            return [
                'id' => (int)$a['id'],
                'nombre' => $a['nombre'],
                'slug' => $a['slug'],
                'ciudad' => $a['ciudad'],
                'logo_url' => $a['logo_url'],
                'descripcion' => $a['descripcion'],
                'telefono' => $a['telefono'],
                'whatsapp' => $a['whatsapp'],
                'sitio_web' => $a['sitio_web'],
                'avisos_activos' => (int)($a['avisos_activos'] ?? 0)
            ];
        }, $agencias)
    ]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
