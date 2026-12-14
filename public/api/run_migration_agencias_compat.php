<?php
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/bootstrap.php';

function kimiCompatColumnExists(PDO $pdo, string $tabla, string $columna): bool
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->execute([$tabla, $columna]);
    return (int)$stmt->fetchColumn() > 0;
}

function kimiCompatIndexExists(PDO $pdo, string $tabla, string $indice): bool
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?");
    $stmt->execute([$tabla, $indice]);
    return (int)$stmt->fetchColumn() > 0;
}

function kimiCompatAddColumn(PDO $pdo, string $tabla, string $columna, string $definicion, array &$results): void
{
    if (kimiCompatColumnExists($pdo, $tabla, $columna)) {
        $results[] = ['accion' => "columna:$tabla.$columna", 'status' => 'ya_existe'];
        return;
    }
    try {
        $pdo->exec("ALTER TABLE `$tabla` ADD COLUMN `$columna` $definicion");
        $results[] = ['accion' => "columna:$tabla.$columna", 'status' => 'ok'];
    } catch (Throwable $e) {
        $results[] = ['accion' => "columna:$tabla.$columna", 'status' => 'error', 'error' => $e->getMessage()];
    }
}

function kimiCompatModifyColumn(PDO $pdo, string $tabla, string $columna, string $definicion, array &$results): void
{
    try {
        $pdo->exec("ALTER TABLE `$tabla` MODIFY COLUMN `$columna` $definicion");
        $results[] = ['accion' => "modify:$tabla.$columna", 'status' => 'ok'];
    } catch (Throwable $e) {
        $results[] = ['accion' => "modify:$tabla.$columna", 'status' => 'error', 'error' => $e->getMessage()];
    }
}

function kimiCompatAddIndex(PDO $pdo, string $tabla, string $indice, string $columna, array &$results): void
{
    if (kimiCompatIndexExists($pdo, $tabla, $indice)) {
        $results[] = ['accion' => "indice:$tabla.$indice", 'status' => 'ya_existe'];
        return;
    }
    try {
        $pdo->exec("CREATE INDEX `$indice` ON `$tabla` (`$columna`)");
        $results[] = ['accion' => "indice:$tabla.$indice", 'status' => 'ok'];
    } catch (Throwable $e) {
        $results[] = ['accion' => "indice:$tabla.$indice", 'status' => 'error', 'error' => $e->getMessage()];
    }
}

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData);
    $pdo = getDBConnection();
    $results = [];

    foreach (['suscripciones_agencia', 'avisos_agencia', 'avisos_agencia_fotos'] as $tabla) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
        $stmt->execute([$tabla]);
        if ((int)$stmt->fetchColumn() === 0) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => "Falta la tabla $tabla"]);
            exit;
        }
    }

    kimiCompatAddColumn($pdo, 'suscripciones_agencia', 'agencia_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `id`', $results);
    kimiCompatAddColumn($pdo, 'suscripciones_agencia', 'creado_en', 'DATETIME NULL DEFAULT NULL AFTER `fecha_fin`', $results);
    kimiCompatAddColumn($pdo, 'suscripciones_agencia', 'actualizado_en', 'DATETIME NULL DEFAULT NULL AFTER `creado_en`', $results);
    kimiCompatModifyColumn($pdo, 'suscripciones_agencia', 'estado', "ENUM('pendiente','pendiente_aprobacion','activa','pausada','rechazada','expirada','cancelada') NOT NULL DEFAULT 'pendiente'", $results);
    kimiCompatAddIndex($pdo, 'suscripciones_agencia', 'idx_suscripciones_agencia_agencia', 'agencia_id', $results);
    kimiCompatAddIndex($pdo, 'suscripciones_agencia', 'idx_suscripciones_agencia_creado', 'creado_en', $results);

    try {
        $pdo->exec("UPDATE `suscripciones_agencia` SET `creado_en` = `created_at`, `actualizado_en` = `created_at` WHERE `creado_en` IS NULL");
        $results[] = ['accion' => 'backfill:suscripciones_agencia', 'status' => 'ok'];
    } catch (Throwable $e) {
        $results[] = ['accion' => 'backfill:suscripciones_agencia', 'status' => 'error', 'error' => $e->getMessage()];
    }

    kimiCompatAddColumn($pdo, 'avisos_agencia', 'agencia_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `id`', $results);
    kimiCompatAddColumn($pdo, 'avisos_agencia', 'nombre_artistico', 'VARCHAR(100) NULL DEFAULT NULL AFTER `nombre_aviso`', $results);
    kimiCompatAddColumn($pdo, 'avisos_agencia', 'edad', 'INT NULL DEFAULT NULL AFTER `nombre_artistico`', $results);
    kimiCompatAddColumn($pdo, 'avisos_agencia', 'altura', 'INT NULL DEFAULT NULL AFTER `edad`', $results);
    kimiCompatAddColumn($pdo, 'avisos_agencia', 'peso', 'INT NULL DEFAULT NULL AFTER `altura`', $results);
    kimiCompatAddColumn($pdo, 'avisos_agencia', 'medidas', 'VARCHAR(50) NULL DEFAULT NULL AFTER `peso`', $results);
    kimiCompatAddColumn($pdo, 'avisos_agencia', 'whatsapp', 'VARCHAR(30) NULL DEFAULT NULL AFTER `medidas`', $results);
    kimiCompatAddColumn($pdo, 'avisos_agencia', 'telefono', 'VARCHAR(30) NULL DEFAULT NULL AFTER `whatsapp`', $results);
    kimiCompatAddColumn($pdo, 'avisos_agencia', 'descripcion_corta', 'TEXT NULL AFTER `telefono`', $results);
    kimiCompatAddColumn($pdo, 'avisos_agencia', 'descripcion_larga', 'TEXT NULL AFTER `descripcion_corta`', $results);
    kimiCompatAddColumn($pdo, 'avisos_agencia', 'foto_principal', 'VARCHAR(500) NULL DEFAULT NULL AFTER `descripcion_larga`', $results);
    kimiCompatAddColumn($pdo, 'avisos_agencia', 'precio', 'DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER `foto_principal`', $results);
    kimiCompatModifyColumn($pdo, 'avisos_agencia', 'nombre_aviso', 'VARCHAR(150) NULL DEFAULT NULL', $results);
    kimiCompatAddIndex($pdo, 'avisos_agencia', 'idx_avisos_agencia_agencia', 'agencia_id', $results);

    kimiCompatAddColumn($pdo, 'avisos_agencia_fotos', 'aviso_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `id`', $results);
    kimiCompatModifyColumn($pdo, 'avisos_agencia_fotos', 'aviso_agencia_id', 'INT UNSIGNED NULL DEFAULT NULL', $results);
    kimiCompatModifyColumn($pdo, 'avisos_agencia_fotos', 'tipo', "ENUM('imagen','video') NOT NULL DEFAULT 'imagen'", $results);
    kimiCompatModifyColumn($pdo, 'avisos_agencia_fotos', 'url', 'VARCHAR(500) NOT NULL', $results);
    kimiCompatAddIndex($pdo, 'avisos_agencia_fotos', 'idx_avisos_agencia_fotos_aviso', 'aviso_id', $results);

    try {
        $pdo->exec("UPDATE `avisos_agencia_fotos` SET `aviso_id` = `aviso_agencia_id` WHERE `aviso_id` IS NULL AND `aviso_agencia_id` IS NOT NULL");
        $results[] = ['accion' => 'backfill:avisos_agencia_fotos', 'status' => 'ok'];
    } catch (Throwable $e) {
        $results[] = ['accion' => 'backfill:avisos_agencia_fotos', 'status' => 'error', 'error' => $e->getMessage()];
    }

    $hayErrores = false;
    foreach ($results as $r) {
        if (($r['status'] ?? '') === 'error') {
            $hayErrores = true;
            break;
        }
    }

    echo json_encode([
        'success' => !$hayErrores,
        'mensaje' => $hayErrores ? 'Migracion con errores parciales' : 'Migracion completada',
        'resultados' => $results,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error interno']);
}
