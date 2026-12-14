<?php
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$tokenData = requireAuth();
requireAdminRole($tokenData, ['admin', 'superadmin']);

$pdo = getDBConnection();

$input = json_decode(file_get_contents('php://input'), true);

$id = (int)($input['id'] ?? 0);

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ID de anuncio requerido']);
    exit;
}

// Verificar que el anuncio existe
$stmt = $pdo->prepare("SELECT id, estado FROM directorio_anuncios WHERE id = ?");
$stmt->execute([$id]);
$anuncioExistente = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$anuncioExistente) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Anuncio no encontrado']);
    exit;
}

// Recopilar campos a actualizar
$campos = [];
$params = [];

$camposEditables = [
    'nombre_negocio' => 'nombre_negocio',
    'categoria' => 'categoria',
    'ciudad_id' => 'ciudad_id',
    'descripcion' => 'descripcion',
    'telefono' => 'telefono',
    'whatsapp' => 'whatsapp',
    'web' => 'web',
    'instagram' => 'instagram',
    'logo_url' => 'logo_url',
    'estado' => 'estado',
];

foreach ($camposEditables as $campoApi => $campoDb) {
    if (isset($input[$campoApi]) && $input[$campoApi] !== '') {
        $campos[] = "$campoDb = ?";
        $params[] = $input[$campoApi];
    }
}

// Si se cambia estado a aprobado, calcular fecha de expiración basado en plan
if (isset($input['estado']) && $input['estado'] === 'aprobado' && $anuncioExistente['estado'] !== 'aprobado') {
    $stmtPlan = $pdo->prepare("SELECT plan_negocio_id FROM directorio_anuncios WHERE id = ?");
    $stmtPlan->execute([$id]);
    $planRow = $stmtPlan->fetch(PDO::FETCH_ASSOC);
    
    if ($planRow) {
        $stmtPlan2 = $pdo->prepare("SELECT duracion_dias FROM planes_negocio WHERE id = ?");
        $stmtPlan2->execute([$planRow['plan_negocio_id']]);
        $plan = $stmtPlan2->fetch(PDO::FETCH_ASSOC);
        if ($plan) {
            $fechaExpiracion = (new DateTime())->modify("+{$plan['duracion_dias']} days")->format('Y-m-d');
            $campos[] = 'fecha_expiracion = ?';
            $params[] = $fechaExpiracion;
        }
    }
}

if (count($campos) === 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No hay campos para actualizar']);
    exit;
}

$params[] = $id;
$sql = "UPDATE directorio_anuncios SET " . implode(', ', $campos) . ", actualizado_en = NOW() WHERE id = ?";

try {
    $pdo->prepare($sql)->execute($params);
    echo json_encode([
        'success' => true,
        'message' => 'Anuncio actualizado correctamente',
        'anuncio_id' => $id,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error interno']);
}