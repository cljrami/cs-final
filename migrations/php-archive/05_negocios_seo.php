<?php
// public/api/migrations/05_negocios_seo.php
// Migración idempotente: agrega columnas SEO a negocios (migrations/negocios_seo.sql)
header('Content-Type: application/json');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();

    $cols = $pdo->query("SHOW COLUMNS FROM negocios")->fetchAll(PDO::FETCH_COLUMN);
    $added = [];

    if (!in_array('seo_title', $cols, true)) {
        $pdo->exec("ALTER TABLE negocios ADD COLUMN seo_title VARCHAR(255) DEFAULT NULL AFTER descripcion");
        $added[] = 'seo_title';
    }
    if (!in_array('seo_description', $cols, true)) {
        $pdo->exec("ALTER TABLE negocios ADD COLUMN seo_description TEXT DEFAULT NULL AFTER seo_title");
        $added[] = 'seo_description';
    }
    if (!in_array('seo_keywords', $cols, true)) {
        $pdo->exec("ALTER TABLE negocios ADD COLUMN seo_keywords VARCHAR(255) DEFAULT NULL AFTER seo_description");
        $added[] = 'seo_keywords';
    }

    echo json_encode([
        'success' => true,
        'message' => count($added) ? 'Columnas SEO agregadas' : 'Columnas SEO ya existen',
        'added' => $added
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
