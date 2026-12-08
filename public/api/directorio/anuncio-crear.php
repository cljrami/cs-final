<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/validar.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

try {
$payload = requireNegocioAuth();
$pdo = getDBConnection();

// Verificar que el usuario no tenga ya un anuncio activo
$stmt = $pdo->prepare("SELECT id, estado, plan_negocio_id, plan_estado_pago FROM directorio_anuncios WHERE usuario_negocio_id = ? ORDER BY creado_en DESC LIMIT 1");
$stmt->execute([$payload['id']]);
$existe = $stmt->fetch(PDO::FETCH_ASSOC);

if ($existe && in_array($existe['estado'], ['pendiente', 'aprobado'])) {
    http_response_code(409);
    echo json_encode([
        'success' => false,
        'error' => 'Ya tienes un anuncio con estado: ' . $existe['estado'],
    ]);
    exit;
}

// Determinar plan aprobado del negocio (columnas del anuncio o tabla auxiliar de selección)
$planNegocioId = null;
if ($existe && !empty($existe['plan_negocio_id']) && ($existe['plan_estado_pago'] ?? null) === 'aprobado') {
    $planNegocioId = (int)$existe['plan_negocio_id'];
} else {
    $stmtAux = $pdo->prepare("SELECT plan_negocio_id, estado_pago FROM directorio_plan_negocio_usuario WHERE usuario_negocio_id = ? LIMIT 1");
    $stmtAux->execute([$payload['id']]);
    $aux = $stmtAux->fetch(PDO::FETCH_ASSOC);
    if ($aux && !empty($aux['plan_negocio_id']) && ($aux['estado_pago'] ?? null) === 'aprobado') {
        $planNegocioId = (int)$aux['plan_negocio_id'];
    }
}

if (!$planNegocioId) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Primero selecciona tu plan en Mi Plan y espera a que un administrador lo apruebe.',
    ]);
    exit;
}

// Obtener duración del plan aprobado
$stmtPlan = $pdo->prepare("SELECT id, duracion_dias FROM planes_negocio WHERE id = ? AND activo = 1");
$stmtPlan->execute([$planNegocioId]);
$plan = $stmtPlan->fetch(PDO::FETCH_ASSOC);
if (!$plan) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Plan aprobado no válido']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

$nombre     = trim($input['nombre_negocio'] ?? '');
$categoria  = trim($input['categoria'] ?? '');
$ciudadRaw  = $input['ciudad_id'] ?? null;
$descripcion= trim($input['descripcion'] ?? '');
$telefono   = trim($input['telefono'] ?? '');
$whatsapp   = trim($input['whatsapp'] ?? '');
$web        = trim($input['web'] ?? '');
$instagram  = trim($input['instagram'] ?? '');
$facebook   = trim($input['facebook'] ?? '');
$tiktok     = trim($input['tiktok'] ?? '');
$xTwitter   = trim($input['x_twitter'] ?? '');
$logoUrl    = trim($input['logo_url'] ?? '');
$direccion  = trim($input['direccion'] ?? '');

// --- Validaciones ---
$errores = [];
$err = validarRequerido($nombre, 'nombre_negocio');
if ($err) $errores[] = $err;
elseif (strlen($nombre) < 3) $errores[] = 'El nombre debe tener al menos 3 caracteres';

if ($categoria === '') $errores[] = 'La categoría es requerida';
if ($ciudadRaw === '' || !is_numeric($ciudadRaw)) $errores[] = 'La ciudad es requerida';
$err = validarRequerido($descripcion, 'descripcion');
if ($err) $errores[] = $err;
elseif (strlen($descripcion) < 10) $errores[] = 'La descripción debe tener al menos 10 caracteres';

$err = validarTelefono($telefono);
if ($err) $errores[] = $err;

$err = validarTelefono($whatsapp);
if ($err) $errores[] = $err;

$err = validarUrl($web);
if ($err) $errores[] = $err;

$err = validarInstagram($instagram);
if ($err) $errores[] = $err;

$err = validarImagenUrl($logoUrl);
if ($err) $errores[] = $err;

if ($direccion !== '' && strlen($direccion) > 255) {
    $errores[] = 'La dirección no debe exceder los 255 caracteres';
}

if (count($errores) > 0) {
    responderErrorValidacion($errores);
}

// Verificar que la categoría exista en BD
$stmtCat = $pdo->prepare("SELECT id FROM directorio_categorias WHERE slug = ? AND activa = 1 LIMIT 1");
$stmtCat->execute([$categoria]);
if ($stmtCat->fetchColumn() === 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Categoría no válida']);
    exit;
}

// Verificar que la ciudad exista
$stmt = $pdo->prepare("SELECT id FROM ciudades WHERE id = ?");
$stmt->execute([(int)$ciudadRaw]);
if ($stmt->fetchColumn() === 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Ciudad no válida']);
    exit;
}

// Calcular slug único
$slugBase = strtolower(preg_replace('/[^a-z0-9]+/i', '-', trim($nombre)));
$slugBase = preg_replace('/-+/', '-', $slugBase);
$slug = strtolower(trim($slugBase, '-'));
if ($slug === '') $slug = 'negocio';
$contador = 1;
while (true) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM directorio_anuncios WHERE slug = ?");
    $stmt->execute([$slug]);
    if ((int)$stmt->fetchColumn() === 0) break;
    $slug = $slugBase . '-' . $contador++;
}

// Calcular fecha de expiración (plan aprobado del negocio)
$fechaFin = (new DateTime())->modify("+{$plan['duracion_dias']} days")->format('Y-m-d');

// Insertar anuncio (plan tomado del negocio aprobado, no del input)
$stmt = $pdo->prepare("
    INSERT INTO directorio_anuncios (
        usuario_negocio_id, plan_negocio_id, nombre_negocio, slug, categoria,
        ciudad_id, descripcion, telefono, whatsapp, web, instagram, facebook, tiktok, x_twitter, logo_url,
        direccion,
        estado, fecha_expiracion
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendiente', ?)
");
$stmt->execute([
    $payload['id'],
    $planNegocioId,
    $nombre,
    $slug,
    $categoria,
    (int)$ciudadRaw,
    $descripcion,
    $telefono,
    $whatsapp,
    $web ?: null,
    $instagram ?: null,
    $facebook ?: null,
    $tiktok ?: null,
    $xTwitter ?: null,
    $logoUrl ?: null,
    $direccion ?: null,
    $fechaFin,
]);

$id = (int)$pdo->lastInsertId();

// Sincronizar telefono/direccion a la cuenta del negocio
$pdo->prepare("UPDATE usuarios_negocios SET telefono = ? WHERE id = ?")->execute([$telefono, $payload['id']]);

// Vincular el anuncio a la suscripción aprobada más reciente (modelo tipo agencias)
try {
    $pdo->prepare("
        UPDATE suscripciones_negocio
        SET anuncio_id = ?, actualizado_en = NOW()
        WHERE usuario_negocio_id = ? AND estado = 'aprobado'
        ORDER BY creado_en DESC LIMIT 1
    ")->execute([$id, $payload['id']]);
} catch (Throwable $e) {
    error_log('anuncio-crear sync suscripciones_negocio: ' . $e->getMessage());
}

echo json_encode([
    'success' => true,
    'message' => 'Anuncio creado exitosamente. Queda pendiente de aprobación.',
    'anuncio' => [
        'id' => $id,
        'nombre_negocio' => $nombre,
        'slug' => $slug,
        'estado' => 'pendiente',
        'fecha_expiracion' => $fechaFin,
        'url' => '/directorio/negocio/' . $slug,
    ],
]);
} catch (Throwable $e) {
    error_log('Error directorio/anuncio-crear.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
