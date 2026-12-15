<?php
// public/api/agencias/historias.php - Historias activas agrupadas por agencia (publico)

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', 0);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    require_once __DIR__ . '/../bootstrap.php';

    $pdo = getDBConnection();

    // Limpiar historias expiradas
    $pdo->prepare("DELETE FROM avisos_agencia_historias WHERE expira_en < NOW()")->execute();

    $where = "av.estado = 'activo' AND ag.activa = 1 AND ag.cuenta_aprobada = 1 AND ag.eliminada = 0"
        . " AND EXISTS (SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = ag.id AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE()))";
    $params = [];

    if (!empty($_GET['ciudad'])) {
        $where .= " AND av.ciudad = ?";
        $params[] = $_GET['ciudad'];
    }

    $stmt = $pdo->prepare("
        SELECT
            h.id,
            h.aviso_id,
            h.url,
            h.tipo,
            h.creado_en,
            av.nombre_artistico,
            av.foto_principal,
            av.ciudad,
            ag.id as agencia_id,
            ag.nombre as agencia_nombre,
            ag.logo_url as agencia_logo
        FROM avisos_agencia_historias h
        JOIN avisos_agencia av ON av.id = h.aviso_id
        JOIN agencias ag ON ag.id = av.agencia_id
        WHERE h.expira_en > NOW()
          AND $where
        ORDER BY av.creado_en DESC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $agencias = [];
    foreach ($rows as $r) {
        $aid = (int)$r['agencia_id'];
        $vid = (int)$r['aviso_id'];

        $url = $r['url'];
        if (strpos($url, '/api/serve-upload.php') !== 0) {
            $url = '/api/serve-upload.php?path=/' . ltrim($url, '/');
        }

        $fotoPrincipal = $r['foto_principal'];
        if ($fotoPrincipal && strpos($fotoPrincipal, '/api/serve-upload.php') !== 0 && strpos($fotoPrincipal, 'http') !== 0) {
            $fotoPrincipal = '/api/serve-upload.php?path=/' . ltrim($fotoPrincipal, '/');
        }

        $agenciaLogo = $r['agencia_logo'];
        if ($agenciaLogo && strpos($agenciaLogo, '/api/serve-upload.php') !== 0 && strpos($agenciaLogo, 'http') !== 0) {
            $agenciaLogo = '/api/serve-upload.php?path=/' . ltrim($agenciaLogo, '/');
        }

        $avatar = $fotoPrincipal ?: $agenciaLogo;

        if (!isset($agencias[$aid])) {
            $agencias[$aid] = [
                'agencia_id' => $aid,
                'aviso_id' => $vid,
                'nombre' => $r['agencia_nombre'],
                'nombre_artistico' => $r['nombre_artistico'],
                'foto_principal' => $fotoPrincipal,
                'foto_portada' => $avatar,
                'ciudad' => $r['ciudad'],
                'historias' => [],
            ];
        }

        $agencias[$aid]['historias'][] = [
            'id' => (int)$r['id'],
            'url' => $url,
            'tipo' => $r['tipo'],
        ];
    }

    echo json_encode([
        'success' => true,
        'data' => array_values($agencias),
        'total' => count($agencias),
    ]);
} catch (Throwable $e) {
    error_log("Error agencias/historias.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
