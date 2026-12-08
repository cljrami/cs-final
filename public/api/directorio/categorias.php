<?php
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
try {
    $pdo = getDBConnection();
    // Lee categorías desde BD (tabla directorio_categorias creada por migración 06)
    $stmt = $pdo->prepare("
        SELECT id, nombre, slug, icono, color
        FROM directorio_categorias
        WHERE activa = 1
        ORDER BY orden ASC, nombre ASC
    ");
    $stmt->execute();
    $cats = $stmt->fetchAll(PDO::FETCH_ASSOC);
    jsonResponse(true, ['categorias' => $cats]);
} catch (Throwable $e) {
    http_response_code(500);
    jsonResponse(false, ['error'=>$e->getMessage()]);
}
