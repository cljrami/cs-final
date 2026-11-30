<?php
// public/api/run_migration_agencia_slug_tia_olga.php
// Cambia el slug de la agencia de 'olga' a 'tia-olga'.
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

    // 1. Actualizar slug de 'olga' a 'tia-olga'
    $stmt = $pdo->prepare("UPDATE agencias SET slug = 'tia-olga' WHERE slug = 'olga'");
    $stmt->execute();
    $results[] = ['accion' => 'actualizar_slug_olga_a_tia_olga', 'filas_afectadas' => $stmt->rowCount()];

    // 2. Si no hay ninguna con slug 'olga', buscar por nombre que contenga 'tia olga'
    if ($stmt->rowCount() === 0) {
        $stmt = $pdo->prepare("UPDATE agencias SET slug = 'tia-olga' WHERE (nombre = 'tia olga' OR nombre = 'Tia Olga' OR nombre = 'TÍA OLGA') AND slug != 'tia-olga'");
        $stmt->execute();
        $results[] = ['accion' => 'actualizar_slug_por_nombre_tia_olga', 'filas_afectadas' => $stmt->rowCount()];
    }

    // 3. Verificar resultado final
    $stmt = $pdo->prepare("SELECT id, nombre, slug FROM agencias WHERE slug = 'tia-olga' LIMIT 5");
    $stmt->execute();
    $agencias = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $results[] = ['accion' => 'verificacion', 'agencias_slug_tia_olga' => $agencias];

    // 4. También mostrar qué agencias existen con slug que contenga 'olga' (para debug)
    $stmt = $pdo->prepare("SELECT id, nombre, slug FROM agencias WHERE slug LIKE '%olga%' LIMIT 10");
    $stmt->execute();
    $todas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $results[] = ['accion' => 'debug_agencias_con_olga', 'agencias' => $todas];

    $total = 0;
    foreach ($results as $r) {
        $total += $r['filas_afectadas'] ?? 0;
    }

    echo json_encode([
        'success' => true,
        'mensaje' => $total > 0 ? 'Slug actualizado a "tia-olga"' : 'No se actualizó ninguna fila.',
        'resultados' => $results,
    ], JSON_UNESCAPED_UNICODE);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor', 'debug' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
