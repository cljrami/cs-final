<?php
header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

function slugify(string $text): string
{
    $text = mb_strtolower($text);
    $text = preg_replace('/[^a-z0-9]+/u', '-', $text);
    $text = trim($text, '-');
    return $text;
}

function uniqueSlug(PDO $pdo, string $slug, int $excludeId): string
{
    $base = $slug;
    $counter = 1;
    while (true) {
        $stmt = $pdo->prepare("SELECT id FROM agencias WHERE slug = ? AND id != ? AND eliminada = 0 LIMIT 1");
        $stmt->execute([$slug, $excludeId]);
        if (!$stmt->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . $counter;
        $counter++;
    }
}

function agenciaPerfilPublico(PDO $pdo, int $agenciaId): ?array
{
        $stmt = $pdo->prepare("
            SELECT id, nombre, slug, ciudad, logo_url, descripcion, telefono, whatsapp, sitio_web,
               redes_sociales, activa, eliminada, cuenta_aprobada, creado_en, actualizado_en
            FROM agencias
            WHERE id = ? AND eliminada = 0
        ");
    $stmt->execute([$agenciaId]);
    $agencia = $stmt->fetch(PDO::FETCH_ASSOC);
    return $agencia ?: null;
}

try {
    $tokenData = requireAuth();
    if (($tokenData['tipo'] ?? '') !== 'agencia') {
        jsonError('Se requiere autenticación de agencia', 401);
    }
        $pdo = getDBConnection();
        // Crear la columna ciudad si aún no existe (migración automática de un solo paso)
        try {
            $pdo->query("SELECT ciudad FROM agencias LIMIT 1");
        } catch (PDOException $e) {
            if ($e->getCode() === '42S22') {
                $pdo->exec("ALTER TABLE agencias ADD COLUMN ciudad VARCHAR(100) NULL AFTER whatsapp");
            } else {
                throw $e;
            }
        }

        $agenciaId = (int)($tokenData['id'] ?? 0);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $agencia = agenciaPerfilPublico($pdo, $agenciaId);
        if (!$agencia) {
            jsonError('Agencia no encontrada', 404);
        }
        jsonResponse(true, ['agencia' => $agencia]);
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = [];
        }

        $nombre = trim((string)($input['nombre'] ?? ''));
        $descripcion = trim((string)($input['descripcion'] ?? ''));
        $telefono = trim((string)($input['telefono'] ?? ''));
    $whatsapp = trim((string)($input['whatsapp'] ?? ''));
    $ciudad = mb_substr(trim((string)($input['ciudad'] ?? '')), 0, 100);
    $sitioWeb = trim((string)($input['sitio_web'] ?? ''));
        $logoUrl = trim((string)($input['logo_url'] ?? ''));

        $redesInput = $input['redes_sociales'] ?? null;
        if (is_array($redesInput)) {
            $redesSociales = json_encode($redesInput, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif (is_string($redesInput)) {
            $redesSociales = trim($redesInput);
            if ($redesSociales !== '' && json_decode($redesSociales, true) === null) {
                $redesSociales = json_encode(['notas' => $redesSociales], JSON_UNESCAPED_UNICODE);
            }
        } else {
            $redesSociales = null;
        }

        if ($logoUrl !== '' && !preg_match('#^(?:/uploads/|https?://)#i', $logoUrl)) {
            $logoUrl = '';
        }

        $actual = agenciaPerfilPublico($pdo, $agenciaId);
        $activa = (int)($actual['activa'] ?? 0);
        if (array_key_exists('activa', $input)) {
            $activa = !empty($input['activa']) ? 1 : 0;
        }

        if ($nombre === '') {
            jsonError('El nombre es obligatorio', 422);
        }

        // Generar slug automáticamente a partir del nombre
        $slug = slugify($nombre);
        if ($slug === '') {
            $slug = 'agencia-' . $agenciaId;
        }
        $slug = uniqueSlug($pdo, $slug, $agenciaId);

        $stmt = $pdo->prepare("
            UPDATE agencias
            SET nombre = ?, slug = ?, descripcion = ?, telefono = ?, whatsapp = ?, ciudad = ?, sitio_web = ?,
                redes_sociales = ?, logo_url = ?, activa = ?, actualizado_en = NOW()
            WHERE id = ? AND eliminada = 0
        ");
        $stmt->execute([
            $nombre,
            $slug,
            $descripcion,
            $telefono !== '' ? $telefono : null,
            $whatsapp !== '' ? $whatsapp : null,
            $ciudad !== '' ? $ciudad : null,
            $sitioWeb !== '' ? $sitioWeb : null,
            $redesSociales !== '' ? $redesSociales : null,
            $logoUrl !== '' ? $logoUrl : null,
            $activa,
            $agenciaId,
        ]);

        jsonResponse(true, [
            'message' => 'Perfil actualizado',
            'agencia' => agenciaPerfilPublico($pdo, $agenciaId),
        ]);
    }

    jsonError('Método no permitido', 405);
} catch (Throwable $e) {
    jsonError('Error del servidor', 500);
}
