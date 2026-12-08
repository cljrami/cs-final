<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/validar.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$payload = requireNegocioAuth();
$pdo = getDBConnection();

$input = json_decode(file_get_contents('php://input'), true);
$id = (int)($input['id'] ?? 0);

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ID de anuncio requerido']);
    exit;
}

$stmt = $pdo->prepare("SELECT id, estado FROM directorio_anuncios WHERE id = ? AND usuario_negocio_id = ?");
$stmt->execute([$id, $payload['id']]);
$anuncio = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$anuncio) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Anuncio no encontrado o no te pertenece']);
    exit;
}

$nombre      = trim($input['nombre_negocio'] ?? '');
$categoria   = trim($input['categoria'] ?? '');
$ciudadRaw   = $input['ciudad_id'] ?? null;
$descripcion = trim($input['descripcion'] ?? '');
$telefono    = trim($input['telefono'] ?? '');
$whatsapp    = trim($input['whatsapp'] ?? '');
$web         = trim($input['web'] ?? '');
$instagram   = trim($input['instagram'] ?? '');
$facebook    = trim($input['facebook'] ?? '');
$tiktok      = trim($input['tiktok'] ?? '');
$xTwitter    = trim($input['x_twitter'] ?? '');
$logoUrl     = trim($input['logo_url'] ?? '');
$direccion   = trim($input['direccion'] ?? '');

$errores = [];
$err = validarRequerido($nombre, 'nombre_negocio');
if ($err) $errores[] = $err;
elseif (strlen($nombre) < 3) $errores[] = 'El nombre debe tener al menos 3 caracteres';

if ($categoria === '') $errores[] = 'La categoría es requerida';
elseif ($categoria !== '') {
    $stmtCat = $pdo->prepare("SELECT id FROM directorio_categorias WHERE slug = ? AND activa = 1 LIMIT 1");
    $stmtCat->execute([$categoria]);
    if ($stmtCat->fetchColumn() === 0) $errores[] = 'Categoría no válida';
}

if ($ciudadRaw === '' || $ciudadRaw === null || !is_numeric($ciudadRaw)) $errores[] = 'La ciudad es requerida';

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

$stmt = $pdo->prepare("SELECT id FROM ciudades WHERE id = ?");
$stmt->execute([(int)$ciudadRaw]);
if ($stmt->fetchColumn() === 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Ciudad no válida']);
    exit;
}

$nuevoEstado = $anuncio['estado'];

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare("
        UPDATE directorio_anuncios SET
            nombre_negocio = ?, categoria = ?, ciudad_id = ?, descripcion = ?,
            telefono = ?, whatsapp = ?, web = ?, instagram = ?, facebook = ?, tiktok = ?, x_twitter = ?, logo_url = ?,
            direccion = ?,
            estado = ?, motivo_rechazo = NULL, actualizado_en = NOW()
        WHERE id = ? AND usuario_negocio_id = ?
    ");
    $stmt->execute([
        $nombre,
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
        $nuevoEstado,
        $id,
        $payload['id'],
    ]);

    // Sincronizar telefono/direccion/nombre a la cuenta del negocio
    $syncUpdates = [];
    $syncParams = [];
    if ($nombre !== '') {
        $syncUpdates[] = 'nombre = ?';
        $syncParams[] = $nombre;
    }
    if (array_key_exists('telefono', $input)) {
        $syncUpdates[] = 'telefono = ?';
        $syncParams[] = $telefono;
    }
    if (array_key_exists('direccion', $input)) {
        $syncUpdates[] = 'telefono = telefono'; // no-op para evitar update vacía si solo hay direccion
    }
    if (count($syncUpdates) > 0) {
        $syncParams[] = $payload['id'];
        $pdo->prepare("UPDATE usuarios_negocios SET " . implode(', ', $syncUpdates) . " WHERE id = ?")->execute($syncParams);
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

$mensaje = $nuevoEstado === 'pendiente'
    ? 'Anuncio actualizado. Queda pendiente de aprobación.'
    : 'Anuncio actualizado correctamente.';

echo json_encode([
    'success' => true,
    'message' => $mensaje,
    'anuncio' => [
        'id' => $id,
        'nombre_negocio' => $nombre,
        'estado' => $nuevoEstado,
    ],
]);
