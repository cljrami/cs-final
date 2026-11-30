<?php
// public/api/agencias/avisos/fotos.php
// GET: listar fotos de un aviso
// POST: agregar foto a un aviso
// DELETE: eliminar foto de un aviso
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

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $avisoId = isset($_GET['aviso_id']) ? intval($_GET['aviso_id']) : 0;
        if ($avisoId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'ID de aviso requerido']);
            exit;
        }
        $checkStmt = $pdo->prepare("SELECT id FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
        $checkStmt->execute([$avisoId, $agenciaId]);
        if (!$checkStmt->fetch()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
            exit;
        }
        $stmt = $pdo->prepare("SELECT * FROM avisos_agencia_fotos WHERE aviso_id = ? ORDER BY orden ASC, id ASC");
        $stmt->execute([$avisoId]);
        $fotos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'fotos' => $fotos]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        $avisoId = isset($input['aviso_id']) ? intval($input['aviso_id']) : 0;
        $url = isset($input['url']) ? trim($input['url']) : '';
        $esPortada = isset($input['es_portada']) ? (int)$input['es_portada'] : 0;
        $orden = isset($input['orden']) ? intval($input['orden']) : 0;

        if ($avisoId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'ID de aviso no válido']);
            exit;
        }
        if (empty($url)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'URL de foto requerida']);
            exit;
        }

        $checkStmt = $pdo->prepare("SELECT id FROM avisos_agencia WHERE id = ? AND agencia_id = ?");
        $checkStmt->execute([$avisoId, $agenciaId]);
        if (!$checkStmt->fetch()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
            exit;
        }

        if ($esPortada === 1) {
            $pdo->prepare("UPDATE avisos_agencia_fotos SET es_portada = 0 WHERE aviso_id = ?")->execute([$avisoId]);
        }

        $stmt = $pdo->prepare("
            INSERT INTO avisos_agencia_fotos (aviso_id, url, es_portada, orden, creado_en)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$avisoId, $url, $esPortada, $orden]);

        echo json_encode(['success' => true, 'message' => 'Foto agregada', 'id' => (int)$pdo->lastInsertId()]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        $fotoId = isset($_GET['id']) ? intval($_GET['id']) : 0;
        if ($fotoId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'ID de foto no válido']);
            exit;
        }
        $avisoStmt = $pdo->prepare("
            SELECT f.aviso_id
            FROM avisos_agencia_fotos f
            JOIN avisos_agencia a ON f.aviso_id = a.id
            WHERE f.id = ? AND a.agencia_id = ?
        ");
        $avisoStmt->execute([$fotoId, $agenciaId]);
        $avisoId = (int)$avisoStmt->fetchColumn();
        if ($avisoId <= 0) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Foto no encontrada']);
            exit;
        }

        $stmt = $pdo->prepare("
            DELETE f FROM avisos_agencia_fotos f
            JOIN avisos_agencia a ON f.aviso_id = a.id
            WHERE f.id = ? AND a.agencia_id = ?
        ");
        $stmt->execute([$fotoId, $agenciaId]);
        if ($avisoId > 0) {
            $nuevaPortada = $pdo->prepare("SELECT url FROM avisos_agencia_fotos WHERE aviso_id = ? ORDER BY es_portada DESC, orden ASC, id ASC LIMIT 1");
            $nuevaPortada->execute([$avisoId]);
            $urlPortada = $nuevaPortada->fetchColumn();
            $pdo->prepare("UPDATE avisos_agencia_fotos SET es_portada = 0 WHERE aviso_id = ?")->execute([$avisoId]);
            if ($urlPortada) {
                $pdo->prepare("UPDATE avisos_agencia_fotos SET es_portada = 1 WHERE aviso_id = ? AND url = ? ORDER BY id ASC LIMIT 1")
                    ->execute([$avisoId, $urlPortada]);
            }
            $pdo->prepare("UPDATE avisos_agencia SET foto_principal = ?, actualizado_en = NOW() WHERE id = ? AND agencia_id = ?")
                ->execute([$urlPortada ?: null, $avisoId, $agenciaId]);
        }

        echo json_encode(['success' => true, 'message' => 'Foto eliminada']);
        exit;
    }

    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
