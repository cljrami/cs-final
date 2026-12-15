<?php
// public/api/sticky/posiciones.php
// GET: Devuelve elementos sticky de una ciudad (o home si ciudad_id=0)
// Params: ?ciudad_id=X&tipo=escort|aviso|todos (default: todos)
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();
    $ciudadId = intval($_GET['ciudad_id'] ?? 0);
    $tipo = $_GET['tipo'] ?? 'todos';

    $result = [];

    // Escorts sticky (tabla antigua sticky_posiciones)
    if ($tipo === 'todos' || $tipo === 'escort') {
        try {
            $stmt = $pdo->prepare("
                SELECT sp.escort_id AS elemento_id, sp.orden, sp.ciudad_id, e.nombre, e.foto_principal, e.ciudad
                FROM sticky_posiciones sp
                JOIN escorts e ON e.id = sp.escort_id
                WHERE sp.ciudad_id = ? AND e.eliminada = 0
                ORDER BY sp.orden ASC
            ");
            $stmt->execute([$ciudadId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $result[] = [
                    'tipo' => 'escort',
                    'elemento_id' => (int)$r['elemento_id'],
                    'ciudad_id' => (int)$r['ciudad_id'],
                    'orden' => (int)$r['orden'],
                    'nombre' => $r['nombre'],
                    'foto_principal' => $r['foto_principal'],
                    'ciudad' => $r['ciudad'],
                ];
            }
        } catch (Throwable $e) {
            // tabla puede no existir, ignorar
        }
    }

    // Avisos sticky (tabla nueva sticky_aviso)
    if ($tipo === 'todos' || $tipo === 'aviso') {
        try {
            $stmt = $pdo->prepare("
                SELECT sa.aviso_id AS elemento_id, sa.orden, sa.ciudad_id, av.nombre_artistico, av.foto_principal, av.ciudad, ag.nombre AS agencia_nombre
                FROM sticky_aviso sa
                JOIN avisos_agencia av ON av.id = sa.aviso_id
                JOIN agencias ag ON ag.id = av.agencia_id
                WHERE sa.ciudad_id = ? AND av.estado = 'activo' AND ag.eliminada = 0
                  AND EXISTS (SELECT 1 FROM suscripciones_agencia sa2 JOIN planes_agencia p2 ON p2.id = sa2.plan_agencia_id AND p2.tipo = 'base' WHERE sa2.agencia_id = ag.id AND sa2.estado = 'activa' AND (sa2.fecha_fin IS NULL OR sa2.fecha_fin >= CURDATE()))
                ORDER BY sa.orden ASC
            ");
            $stmt->execute([$ciudadId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $result[] = [
                    'tipo' => 'aviso',
                    'elemento_id' => (int)$r['elemento_id'],
                    'ciudad_id' => (int)$r['ciudad_id'],
                    'orden' => (int)$r['orden'],
                    'nombre' => $r['nombre_artistico'] ?: 'Aviso',
                    'foto_principal' => $r['foto_principal'],
                    'ciudad' => $r['ciudad'],
                    'agencia_nombre' => $r['agencia_nombre'],
                ];
            }
        } catch (Throwable $e) {
            // tabla puede no existir, ignorar
        }
    }

    // Ordenar por orden (mezclando escorts y avisos)
    usort($result, function($a, $b) {
        return $a['orden'] - $b['orden'];
    });

    echo json_encode(['success' => true, 'data' => $result]);
} catch (Throwable $e) {
    error_log("Error sticky/posiciones.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
