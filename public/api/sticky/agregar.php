<?php
// public/api/sticky/agregar.php
// POST: Marca un elemento (escort o aviso) como sticky en una ciudad (solo admin)
// Body: { tipo: 'escort'|'aviso', elemento_id, ciudad_id, orden }
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData);
    $pdo = getDBConnection();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $tipo = $input['tipo'] ?? '';
    $elementoId = intval($input['elemento_id'] ?? 0);
    $ciudadId = intval($input['ciudad_id'] ?? 0);
    $orden = intval($input['orden'] ?? 0);

    if (!in_array($tipo, ['escort', 'aviso']) || $elementoId <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
        exit;
    }

    if ($tipo === 'escort') {
        // Verificar que el escort existe
        $check = $pdo->prepare("SELECT id FROM escorts WHERE id = ? AND eliminada = 0");
        $check->execute([$elementoId]);
        if (!$check->fetch()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Escort no encontrado']);
            exit;
        }
        // Insertar o actualizar
        $stmt = $pdo->prepare("INSERT INTO sticky_posiciones (escort_id, ciudad_id, orden) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE orden = ?");
        $stmt->execute([$elementoId, $ciudadId, $orden, $orden]);
    } elseif ($tipo === 'aviso') {
        $check = $pdo->prepare("SELECT id FROM avisos_agencia WHERE id = ? AND estado = 'activo'");
        $check->execute([$elementoId]);
        if (!$check->fetch()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Aviso no encontrado']);
            exit;
        }
        $stmt = $pdo->prepare("INSERT INTO sticky_aviso (aviso_id, ciudad_id, orden, creado_en) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE orden = ?");
        $stmt->execute([$elementoId, $ciudadId, $orden, $orden]);
    }

    echo json_encode(['success' => true, 'message' => 'Sticky agregado']);
} catch (Throwable $e) {
    error_log("Error sticky/agregar.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
