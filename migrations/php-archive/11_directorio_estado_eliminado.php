<?php
// public/api/migrations/11_directorio_estado_eliminado.php
// Migración idempotente: agrega el estado 'eliminado' al enum de directorio_anuncios.estado
// para que funcione la papelera (soft delete) del admin.
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $stmt = $pdo->prepare("
        SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'directorio_anuncios' AND COLUMN_NAME = 'estado'
        LIMIT 1
    ");
    $stmt->execute();
    $col = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$col) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'No existe la columna directorio_anuncios.estado']);
        exit;
    }

    $tipoActual = (string)$col['COLUMN_TYPE'];
    if (stripos($tipoActual, "'eliminado'") !== false) {
        echo json_encode([
            'success' => true,
            'message' => 'La columna estado ya acepta el valor eliminado',
            'column_type' => $tipoActual,
        ]);
        exit;
    }

    $nullSql = ($col['IS_NULLABLE'] === 'YES') ? 'NULL' : 'NOT NULL';

    $nuevoTipo = "ENUM('pendiente','aprobado','rechazado','expirado','eliminado')";
    $pdo->exec("ALTER TABLE directorio_anuncios MODIFY COLUMN estado $nuevoTipo $nullSql DEFAULT 'pendiente'");

    $stmt->execute();
    $colNuevo = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'message' => 'Enum de estado actualizado: ahora acepta eliminado',
        'column_type' => $colNuevo['COLUMN_TYPE'] ?? $nuevoTipo,
    ]);
    exit;
} catch (Throwable $e) {
    error_log('Error 11_directorio_estado_eliminado.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
