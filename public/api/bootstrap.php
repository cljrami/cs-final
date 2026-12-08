<?php
/**
 * Bootstrap global para APIs PHP del proyecto Kimi.
 * Carga variables de entorno, conexión a BD y helpers de seguridad.
 */
date_default_timezone_set('UTC');

// CORS handling - whitelist de orígenes permitidos
$allowedOrigins = [
    'https://www.consexvip.cl',
    'https://consexvip.cl',
    'http://localhost:4321',
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Access-Control-Expose-Headers: X-RateLimit-Limit, X-RateLimit-Remaining');
    header('Vary: Origin');
}
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Polyfills para compatibilidad
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool {
        return strpos($haystack, $needle) === 0;
    }
}
if (!function_exists('getallheaders')) {
    function getallheaders() {
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (strpos($name, 'HTTP_') === 0) {
                $headers[str_replace('_', '-', substr($name, 5))] = $value;
            }
        }
        if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $headers['Authorization'] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        return $headers;
    }
}

// Cargar variables de entorno desde .env (si existe)
$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (strpos($line, '=') === false) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key !== '' && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }
    }
}


/**
 * Obtiene una variable de entorno o un valor por defecto.
 */
function env($key, $default = null)
{
    $value = $_ENV[$key] ?? getenv($key);
    if ($value === false || $value === null || $value === '') {
        return $default;
    }
    return $value;
}

// Constantes de base de datos
define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_NAME', env('DB_NAME', 'consexvip_app'));
define('DB_USER', env('DB_USER', 'consexvip_app'));
define('DB_PASS', env('DB_PASS', ''));
define('DB_CHARSET', env('DB_CHARSET', 'utf8mb4'));

/**
 * Conexión PDO singleton.
 */
function getDBConnection(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            $pdo->exec("SET NAMES " . DB_CHARSET);
            // $pdo->exec("SET time_zone = '+00:00'");
        } catch (PDOException $e) {
            throw new PDOException($e->getMessage(), (int)$e->getCode());
        }
    }
    return $pdo;
}

/**
 * Helpers de respuesta JSON.
 */
function jsonResponse(bool $success, array $data = []): void
{
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['success' => $success], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonError(string $message, int $code = 500): void
{
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Obtiene el token del header Authorization.
 */
function getBearerToken(): string
{
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    // Fallback: extraer de getallheaders() si lo anterior falló
    if (empty($authHeader) && function_exists('getallheaders')) {
        $headers = getallheaders();
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    if (!empty($authHeader) && str_starts_with($authHeader, 'Bearer ')) {
        return substr($authHeader, 7);
    }
    return '';
}

/**
 * Firma un payload y devuelve un token base64.HMAC.
 */
function signToken(array $payload): string
{
    $secret = env('APP_SECRET');
    if (empty($secret)) {
        throw new Exception('APP_SECRET no configurado');
    }

    $header = json_encode(['alg' => 'HS256', 'typ' => 'KIMI']);
    $body = json_encode($payload);

    $encodedHeader = rtrim(strtr(base64_encode($header), '+/', '-_'), '=');
    $encodedBody = rtrim(strtr(base64_encode($body), '+/', '-_'), '=');
    $signature = hash_hmac('sha256', "$encodedHeader.$encodedBody", $secret, true);
    $encodedSignature = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

    return "$encodedHeader.$encodedBody.$encodedSignature";
}

/**
 * Verifica un token firmado. Devuelve el payload o false.
 */
function verifyToken($token)
{
    $secret = env('APP_SECRET');
    if (empty($secret)) {
        return false;
    }

    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return false;
    }

    [$encodedHeader, $encodedBody, $encodedSignature] = $parts;

    // Verificar firma
    $expectedSignature = hash_hmac('sha256', "$encodedHeader.$encodedBody", $secret, true);
    $expectedEncodedSignature = rtrim(strtr(base64_encode($expectedSignature), '+/', '-_'), '=');

    if (!hash_equals($expectedEncodedSignature, $encodedSignature)) {
        return false;
    }

    $body = base64_decode(strtr($encodedBody, '-_', '+/') . str_repeat('=', (4 - strlen($encodedBody) % 4) % 4));
    $payload = json_decode($body, true);

    if (!$payload || !isset($payload['exp']) || $payload['exp'] < time()) {
        return false;
    }

    return $payload;
}

/**
 * Extrae y verifica el token del header. Devuelve el payload o responde 401.
 * Soporta admin actuando como escort vía query param ?acting_as=ID.
 */
function requireAuth(): array
{
    $token = getBearerToken();
    if (empty($token)) {
        jsonError('No autorizado', 401);
    }

    $payload = verifyToken($token);
    if (!$payload) {
        jsonError('Token inválido o expirado', 401);
    }

    // Admin actuando como escort (solo lectura del id; se audita y NO hereda rol)
    if (in_array($payload['tipo'] ?? '', ['admin', 'superadmin', 'moderador'])) {
        $actingAs = (int)($_GET['acting_as'] ?? $_POST['acting_as'] ?? 0);
        if ($actingAs > 0) {
            try {
                $pdo = getDBConnection();
                $stmt = $pdo->prepare("SELECT id, eliminada FROM escorts WHERE id = ?");
                $stmt->execute([$actingAs]);
                $escort = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($escort && (int)$escort['eliminada'] !== 1) {
                    $adminId = (int)($payload['id'] ?? 0);
                    $payload['id'] = (int)$escort['id'];
                    $payload['tipo'] = 'escort';
                    $payload['email'] = '';
                    unset($payload['rol'], $payload['role']);
                    $payload['admin_acting'] = $adminId;
                    // Auditoría en mutaciones (GET de lectura no se registra)
                    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
                        try {
                            $pdo->prepare("INSERT INTO logs_auditoria (usuario_id, escort_id, accion, tabla_afectada, registro_id, datos_nuevos, ip_address) VALUES (?, ?, 'acting_as', 'escorts', ?, ?, ?)")
                                ->execute([$adminId, (int)$escort['id'], (int)$escort['id'], json_encode(['uri' => $_SERVER['REQUEST_URI'] ?? '']), $_SERVER['REMOTE_ADDR'] ?? null]);
                        } catch (Throwable $auditErr) {
                            error_log('acting_as audit error: ' . $auditErr->getMessage());
                        }
                    }
                }
            } catch (Throwable $e) {
                error_log("requireAuth acting_as error: " . $e->getMessage());
            }
        }
    }

    // Revocación: el token debe coincidir con la versión vigente de la cuenta
    // (logout la incrementa). Sin tv en el payload se acepta (compatibilidad).
    if (isset($payload['tv'])) {
        try {
            $tipo = $payload['tipo'] ?? '';
            $rol = $payload['rol'] ?? $payload['role'] ?? '';
            $tvTabla = $tipo === 'usuario' ? 'usuarios'
                : ($tipo === 'escort' ? 'escorts'
                : (in_array($rol, ['admin', 'superadmin', 'moderador'], true) ? 'admins' : null));
            if ($tvTabla !== null) {
                $pdo = getDBConnection();
                $vigente = getTokenVersion($pdo, $tvTabla, (int)($payload['id'] ?? 0));
                if ($vigente !== null && $vigente !== (int)$payload['tv']) {
                    jsonError('Sesión revocada', 401);
                }
            }
        } catch (Throwable $e) {
            error_log('token version check: ' . $e->getMessage());
        }
    }

    return $payload;
}
function requireAdminAuth(): array
{
    $payload = requireAuth();
    $role = $payload['rol'] ?? $payload['role'] ?? '';
    if (!in_array($role, ['admin', 'superadmin', 'moderador'], true)) {
        jsonError('No tienes permisos de administrador', 403);
    }
    return $payload;
}

/**
 * Requiere un rol específico de administrador.
 */
function requireAdminRole(array $tokenData, array $allowedRoles = ['admin', 'superadmin', 'moderador']): void
{
    $role = $tokenData['rol'] ?? $tokenData['role'] ?? '';
    if (!in_array($role, $allowedRoles, true)) {
        jsonError('No tienes permisos para realizar esta acción', 403);
    }
}

/**
 * Requiere autenticación de usuario (cualquier token válido de usuario).
 * Además verifica que la cuenta no esté eliminada.
 */
function requireUsuarioAuth(): array
{
    $payload = requireAuth();

    if (!in_array($payload['tipo'] ?? '', ['usuario', 'admin', 'superadmin', 'moderador'])) {
        jsonError('Se requiere autenticación de usuario', 401);
    }

    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT eliminada FROM usuarios WHERE id = ?");
        $stmt->execute([$payload['id']]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$usuario || (int)$usuario['eliminada'] === 1) {
            jsonError('Cuenta eliminada', 401);
        }
    } catch (Throwable $e) {
        error_log("Error en requireUsuarioAuth: " . $e->getMessage());
        jsonError('Error del servidor', 500);
    }

    return $payload;
}

/**
 * Requiere autenticación de escort (cualquier token válido de escort).
 * Además verifica que la cuenta no esté eliminada.
 */
function requireEscortAuth(): array
{
    $payload = requireAuth();

    // El token debe ser de escort (acting_as ya reescribe tipo a 'escort').
    // Evita confusión cross-role por colisión numérica de IDs.
    if (($payload['tipo'] ?? '') !== 'escort') {
        jsonError('Se requiere autenticación de escort', 401);
    }

    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT eliminada FROM escorts WHERE id = ?");
        $stmt->execute([$payload['id']]);
        $escort = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$escort || (int)$escort['eliminada'] === 1) {
            jsonError('Cuenta eliminada', 401);
        }
    } catch (Throwable $e) {
        error_log("Error en requireEscortAuth: " . $e->getMessage());
        jsonError('Error del servidor', 500);
    }

    return $payload;
}

/**
 * Requiere autenticación de usuario negocio (directorio).
 * El token debe ser de tipo 'negocio' y la cuenta debe estar activa.
 */
function requireNegocioAuth(): array
{
    $payload = requireAuth();

    if (($payload['tipo'] ?? '') !== 'negocio') {
        jsonError('Se requiere autenticación de negocio', 401);
    }

    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT estado FROM usuarios_negocios WHERE id = ?");
        $stmt->execute([$payload['id']]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$usuario || ($usuario['estado'] ?? '') !== 'activo') {
            jsonError('Cuenta no disponible', 401);
        }
    } catch (Throwable $e) {
        error_log("Error en requireNegocioAuth: " . $e->getMessage());
        jsonError('Error del servidor', 500);
    }

    return $payload;
}

/**
 * Verificación estricta de un token de escort, para endpoints que autentican
 * con `verifyToken()` en lugar de `requireAuth()`.
 *
 * Añade las comprobaciones que faltaban:
 *  - el token debe ser de tipo 'escort' (evita el cross-role por colisión de IDs:
 *    un token de usuario/admin con el mismo id numérico no puede entrar aquí);
 *  - revocación por token_version (igual que requireAuth), para que un logout
 *    invalide el token;
 *  - la cuenta no puede estar eliminada.
 *
 * Devuelve el payload o null (el llamante ya gestiona el 401).
 */
function verifyEscortToken(string $token): ?array
{
    $payload = verifyToken($token);
    if (!$payload) return null;

    if (($payload['tipo'] ?? '') !== 'escort') {
        return null;
    }

    $escortId = (int)($payload['id'] ?? 0);
    if ($escortId <= 0) return null;

    try {
        $pdo = getDBConnection();

        // Revocación (token_version) si el token la trae
        if (isset($payload['tv'])) {
            $vigente = getTokenVersion($pdo, 'escorts', $escortId);
            if ($vigente !== null && $vigente !== (int)$payload['tv']) {
                return null;
            }
        }

        // Cuenta eliminada o inexistente
        $stmt = $pdo->prepare("SELECT eliminada FROM escorts WHERE id = ?");
        $stmt->execute([$escortId]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$fila || (int)$fila['eliminada'] === 1) {
            return null;
        }
    } catch (Throwable $e) {
        error_log('verifyEscortToken error: ' . $e->getMessage());
        return null;
    }

    return $payload;
}

function validarMIME(string $ruta, array $permitidos): bool {
    if (!file_exists($ruta) || !is_file($ruta)) return false;
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo === false) return false;
    $mime = finfo_file($finfo, $ruta);
    finfo_close($finfo);
    return in_array($mime, $permitidos, true);
}

/**
 * Compatibilidad progresiva: asegura que la columna permite_audio exista en planes.
 * - Idempotentente (verifica INFORMATION_SCHEMA antes de ALTER).
 * - Fail-safe: nunca debe romper una request por error de DDL.
 * Permite desplegar código que referencia p.permite_audio sin downtime mientras
 * la migración SQL se aplica manualmente.
 */
function compatEnsurePlanAudioColumn(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo = getDBConnection();
        $chk = $pdo->query(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS " .
            "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planes' AND COLUMN_NAME = 'permite_audio'"
        );
        if ((int)(is_array($row = $chk->fetch(PDO::FETCH_NUM)) ? $row[0] : 0) === 0) {
            $pdo->exec("ALTER TABLE planes ADD COLUMN permite_audio TINYINT(1) NOT NULL DEFAULT 0 AFTER permite_verificacion");
        }
    } catch (Throwable $e) {
        error_log("compatEnsurePlanAudioColumn: " . $e->getMessage());
    }
}

/**
 * Compatibilidad: asegura columna token_version en escorts/usuarios/admins.
 * Permite revocar sesiones (logout) invalidando tokens anteriores.
 */
function compatEnsureTokenVersion(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo = getDBConnection();
        foreach (['escorts', 'usuarios', 'admins'] as $tabla) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'token_version'");
            $chk->execute([$tabla]);
            if ((int)$chk->fetchColumn() === 0) {
                $pdo->exec("ALTER TABLE `$tabla` ADD COLUMN token_version INT NOT NULL DEFAULT 0");
            }
        }
    } catch (Throwable $e) {
        error_log('compatEnsureTokenVersion: ' . $e->getMessage());
    }
}

/**
 * Lee la versión vigente de tokens de una cuenta (0 si no existe columna aún).
 */
function getTokenVersion(PDO $pdo, string $tabla, int $id): ?int
{
    try {
        $st = $pdo->prepare("SELECT token_version FROM `$tabla` WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        return (int)$row['token_version'];
    } catch (Throwable $e) {
        return null; // columna aún no migrada: no bloquear
    }
}
/**
 * Rate limiting reutilizable (tabla `rate_limits`).
 */
function rateLimitCheck(string $endpoint, int $max, int $windowMinutes, string $extraKey = ''): array
{
    try {
        $pdo = getDBConnection();
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $key = $endpoint . ($extraKey !== '' ? ':' . $extraKey : '');
        $max = max(1, (int)$max);
        $windowMinutes = max(1, (int)$windowMinutes);

        $stmt = $pdo->prepare("SELECT id, contador, ventana_inicio FROM rate_limits WHERE ip = ? AND endpoint = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$ip, $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $now = date('Y-m-d H:i:s');
        if ($row) {
            $dentroVentana = strtotime($row['ventana_inicio']) >= (time() - $windowMinutes * 60);
            if ($dentroVentana) {
                $contador = (int)$row['contador'] + 1;
                if ($contador > $max) {
                    return ['blocked' => true, 'remaining' => 0];
                }
                $pdo->prepare("UPDATE rate_limits SET contador = ? WHERE id = ?")->execute([$contador, $row['id']]);
                return ['blocked' => false, 'remaining' => $max - $contador];
            }
            $pdo->prepare("UPDATE rate_limits SET contador = 1, ventana_inicio = ? WHERE id = ?")->execute([$now, $row['id']]);
            return ['blocked' => false, 'remaining' => $max - 1];
        }

        $pdo->prepare("INSERT INTO rate_limits (ip, endpoint, contador, ventana_inicio) VALUES (?, ?, 1, ?)")->execute([$ip, $key, $now]);

        // Limpieza ocasional de filas viejas (ventanas de 2 días)
        if (mt_rand(1, 100) === 1) {
            $pdo->prepare("DELETE FROM rate_limits WHERE ventana_inicio < DATE_SUB(NOW(), INTERVAL 2 DAY)")->execute();
        }

        return ['blocked' => false, 'remaining' => $max - 1];
    } catch (Throwable $e) {
        error_log('rateLimitCheck error (fail-closed): ' . $e->getMessage());
        return ['blocked' => true, 'remaining' => 0]; // fail-closed
    }
}

/**
 * Resetea el contador de rate limit de una IP+endpoint (tras un login exitoso).
 */
function rateLimitReset(string $endpoint, string $extraKey = ''): void
{
    try {
        $pdo = getDBConnection();
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $key = $endpoint . ($extraKey !== '' ? ':' . $extraKey : '');
        $pdo->prepare("DELETE FROM rate_limits WHERE ip = ? AND endpoint = ?")->execute([$ip, $key]);
    } catch (Throwable $e) {
        // no-op
    }
}

/**
 * Aplica rate limit a una respuesta de login: registra el intento, setea
 * cabeceras X-RateLimit-* y responde 429 si está bloqueado.
 *
 * @return bool true si el request debe detenerse (429 ya enviado), false si continúa.
 */
function rateLimitLogin(string $endpoint, int $max, int $windowMinutes, string $extraKey = ''): bool
{
    $rl = rateLimitCheck($endpoint, $max, $windowMinutes, $extraKey);
    header('X-RateLimit-Limit: ' . $max);
    header('X-RateLimit-Remaining: ' . $rl['remaining']);
    if ($rl['blocked']) {
        http_response_code(429);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Demasiados intentos fallidos. Inténtalo de nuevo en unos minutos.']);
        exit;
    }
    return false;
}

// Helpers SEO (IndexNow, verificación de buscadores)
require_once __DIR__ . '/lib/seo.php';
require_once __DIR__ . '/lib/comprobantes.php';

/**
 * Compatibilidad: asegura que la tabla avisos_agencia tenga las columnas
 * de moderación (aprobado_en, aprobado_por, motivo_rechazo, actualizado_en)
 * y que el ENUM de estado incluya 'rechazada'.
 * Idempotente y fail-safe.
 */
function compatEnsureAvisosAgenciaModeracion(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo = getDBConnection();

        // Asegurar columnas de moderación
        $cols = [
            'actualizado_en'   => 'DATETIME NULL DEFAULT NULL AFTER `creado_en`',
            'aprobado_en'      => 'DATETIME NULL DEFAULT NULL AFTER `actualizado_en`',
            'aprobado_por'     => 'INT UNSIGNED NULL DEFAULT NULL AFTER `aprobado_en`',
            'motivo_rechazo'   => 'TEXT NULL DEFAULT NULL AFTER `aprobado_por`',
        ];
        foreach ($cols as $col => $def) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'avisos_agencia' AND COLUMN_NAME = ?");
            $chk->execute([$col]);
            if ((int)$chk->fetchColumn() === 0) {
                try {
                    $pdo->exec("ALTER TABLE avisos_agencia ADD COLUMN `$col` $def");
                } catch (Throwable $e) {
                    // Column might already exist or position clause failed; try without AFTER
                    try {
                        $pdo->exec("ALTER TABLE avisos_agencia ADD COLUMN `$col` " . preg_replace('/\s+AFTER\s+`\w+`/', '', $def));
                    } catch (Throwable $e2) {
                        error_log("compatEnsureAvisosAgenciaModeracion add $col: " . $e2->getMessage());
                    }
                }
            }
        }

        // Asegurar que el ENUM de estado incluya 'rechazada'
        try {
            $pdo->exec("ALTER TABLE avisos_agencia MODIFY estado ENUM('pendiente_aprobacion','activo','pausado','expirado','cancelado','rechazada') DEFAULT 'pendiente_aprobacion'");
        } catch (Throwable $e) {
            error_log("compatEnsureAvisosAgenciaModeracion modify enum: " . $e->getMessage());
        }
    } catch (Throwable $e) {
        error_log("compatEnsureAvisosAgenciaModeracion: " . $e->getMessage());
    }
}

/**
 * Compatibilidad: asegura que avisos_agencia tenga columnas de estadísticas
 * (visitas_perfil, contactos_whatsapp, contactos_llamar) para el resumen
 * de aviso del panel de agencia.
 * Idempotente y fail-safe.
 */
function compatEnsureAvisosAgenciaStats(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo = getDBConnection();

        $cols = [
            'visitas_perfil'     => 'INT NOT NULL DEFAULT 0',
            'contactos_whatsapp' => 'INT NOT NULL DEFAULT 0',
            'contactos_llamar'   => 'INT NOT NULL DEFAULT 0',
        ];
        foreach ($cols as $col => $def) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'avisos_agencia' AND COLUMN_NAME = ?");
            $chk->execute([$col]);
            if ((int)$chk->fetchColumn() === 0) {
                try {
                    $pdo->exec("ALTER TABLE avisos_agencia ADD COLUMN `$col` $def");
                } catch (Throwable $e) {
                    error_log("compatEnsureAvisosAgenciaStats add $col: " . $e->getMessage());
                }
            }
        }
    } catch (Throwable $e) {
        error_log("compatEnsureAvisosAgenciaStats: " . $e->getMessage());
    }
}

compatEnsurePlanAudioColumn();
compatEnsureAvisosAgenciaModeracion();
compatEnsureAvisosAgenciaStats();
