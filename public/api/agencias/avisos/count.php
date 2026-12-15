<?php
// public/api/agencias/avisos/count.php
// GET: Cuenta avisos de agencia activos (opcionalmente por ciudad)
// Params: ?ciudad=X (opcional)
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../bootstrap.php';

try {
    $pdo = getDBConnection();

    $ciudad = trim($_GET['ciudad'] ?? '');
    $where = ["av.estado = 'activo'", "a.eliminada = 0", "a.cuenta_aprobada = 1",
        "EXISTS (SELECT 1 FROM suscripciones_agencia sa JOIN planes_agencia p2 ON p2.id = sa.plan_agencia_id AND p2.tipo = 'base' WHERE sa.agencia_id = a.id AND sa.estado = 'activa' AND (sa.fecha_fin IS NULL OR sa.fecha_fin >= CURDATE()))"];
    $params = [];

    if ($ciudad !== '') {
        $ciudadNorm = strtolower(str_replace(
            ['á','é','í','ó','ú','ñ','Á','É','Í','Ó','Ú','Ñ'],
            ['a','e','i','o','u','n','a','e','i','o','u','n'],
            $ciudad
        ));
        $where[] = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(av.ciudad, 'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u'),'ñ','n')) = ?";
        $params[] = $ciudadNorm;
    }

    $whereClause = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM avisos_agencia av JOIN agencias a ON a.id = av.agencia_id WHERE $whereClause");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    echo json_encode(['success' => true, 'total' => $total]);
} catch (Throwable $e) {
    error_log("Error agencias/avisos/count.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
