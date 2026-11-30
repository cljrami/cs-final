<?php
header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../../bootstrap.php';

try {
    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        jsonError('Se requiere autenticación de agencia', 401);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        jsonError('Método no permitido', 405);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = [];
    }
    $avisoId = (int)($input['aviso_id'] ?? 0);
    $fotoId = (int)($input['foto_id'] ?? 0);
    if ($avisoId <= 0 || $fotoId <= 0) {
        jsonError('Datos no válidos', 422);
    }

    $pdo = getDBConnection();
    $agenciaId = (int)($tokenData['id'] ?? 0);
    $check = $pdo->prepare('SELECT id FROM avisos_agencia WHERE id = ? AND agencia_id = ?');
    $check->execute([$avisoId, $agenciaId]);
    if (!$check->fetch()) {
        jsonError('Aviso no encontrado', 404);
    }

    $fotoStmt = $pdo->prepare('SELECT id, url FROM avisos_agencia_fotos WHERE id = ? AND aviso_id = ?');
    $fotoStmt->execute([$fotoId, $avisoId]);
    $foto = $fotoStmt->fetch(PDO::FETCH_ASSOC);
    if (!$foto) {
        jsonError('Foto no encontrada', 404);
    }

    $pdo->beginTransaction();
    $pdo->prepare('UPDATE avisos_agencia_fotos SET es_portada = 0 WHERE aviso_id = ?')->execute([$avisoId]);
    $pdo->prepare('UPDATE avisos_agencia_fotos SET es_portada = 1 WHERE id = ?')->execute([$fotoId]);
    $pdo->prepare('UPDATE avisos_agencia SET foto_principal = ?, actualizado_en = NOW() WHERE id = ?')
        ->execute([$foto['url'], $avisoId]);
    $pdo->commit();

    jsonResponse(true, ['message' => 'Portada actualizada', 'url' => $foto['url']]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonError('Error del servidor', 500);
}
