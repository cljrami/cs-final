<?php
// public/api/run_migration_agencia_slug_fix.php
// Actualiza el slug de la agencia "olga" para que coincida con su nombre.
// Ejecutar una sola vez en el servidor.
// GET: ejecuta la migración y devuelve JSON.
// 🔒 Borrar este archivo después de usarlo.
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/bootstrap.php';

try {
    $pdo = getDBConnection();

    $results = [];

    // 1. Intentar actualizar por nombre exacto 'Olga Cales' o 'olga'
    $stmt = $pdo->prepare("UPDATE agencias SET slug = 'olga' WHERE (nombre = 'Olga Cales' OR nombre = 'olga') AND slug != 'olga'");
    $stmt->execute();
    $results[] = ['accion' => 'actualizar_slug_nombre_exacto', 'filas_afectadas' => $stmt->rowCount()];

    // 2. Si no se actualizó nada, intentar por nombre que contenga 'olga'
    $stmt = $pdo->prepare("UPDATE agencias SET slug = 'olga' WHERE nombre LIKE '%olga%' AND slug != 'olga'");
    $stmt->execute();
    $results[] = ['accion' => 'actualizar_slug_nombre_contiene', 'filas_afectadas' => $stmt->rowCount()];

    // 3. Verificar resultado final
    $stmt = $pdo->prepare("SELECT id, nombre, slug FROM agencias WHERE slug = 'olga' LIMIT 5");
    $stmt->execute();
    $agencias = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $results[] = ['accion' => 'verificacion', 'agencias_slug_olga' => $agencias];

    $total = 0;
    foreach ($results as $r) {
        $total += $r['filas_afectadas'] ?? 0;
    }

    echo json_encode([
        'success' => true,
        'mensaje' => $total > 0 ? 'Slug actualizado a "olga"' : 'No se actualizó ninguna fila. Verifique el nombre de la agencia.',
        'resultados' => $results,
    ], JSON_UNESCAPED_UNICODE);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor', 'debug' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
