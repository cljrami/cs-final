<?php
// public/api/admin/directorio-planes.php
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData, ['admin', 'superadmin']);
    $pdo = getDBConnection();

    $method = $_SERVER['REQUEST_METHOD'];

    $fetchPlan = function (int $id) use ($pdo): ?array {
        $stmt = $pdo->prepare("
            SELECT p.id, p.nombre, p.duracion_dias, p.precio, p.destacada, p.activo, p.creado_en,
                (SELECT COUNT(*) FROM directorio_anuncios da WHERE da.plan_negocio_id = p.id) AS total_anuncios
            FROM planes_negocio p
            WHERE p.id = ?
        ");
        $stmt->execute([$id]);
        $plan = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$plan) {
            return null;
        }
        return [
            'id' => (int)$plan['id'],
            'nombre' => $plan['nombre'],
            'duracion_dias' => (int)$plan['duracion_dias'],
            'precio' => (float)$plan['precio'],
            'destacada' => (int)$plan['destacada'],
            'activo' => (int)$plan['activo'],
            'creado_en' => $plan['creado_en'],
            'total_anuncios' => (int)$plan['total_anuncios'],
        ];
    };

    // === GET - Listar planes de negocio ===
    if ($method === 'GET') {
        $stats = [
            'total' => (int)$pdo->query("SELECT COUNT(*) FROM planes_negocio")->fetchColumn(),
            'activos' => (int)$pdo->query("SELECT COUNT(*) FROM planes_negocio WHERE activo = 1")->fetchColumn(),
            'inactivos' => (int)$pdo->query("SELECT COUNT(*) FROM planes_negocio WHERE activo = 0")->fetchColumn(),
            'destacados' => (int)$pdo->query("SELECT COUNT(*) FROM planes_negocio WHERE destacada = 1 AND activo = 1")->fetchColumn(),
        ];

        $sql = "
            SELECT p.id, p.nombre, p.duracion_dias, p.max_fotos, p.max_videos, p.precio, p.destacada, p.activo, p.creado_en,
                (SELECT COUNT(*) FROM directorio_anuncios da WHERE da.plan_negocio_id = p.id) AS total_anuncios
            FROM planes_negocio p
            ORDER BY p.duracion_dias ASC, p.id ASC
        ";
        $planes = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'stats' => $stats,
            'planes' => array_map(function ($p) {
                return [
                    'id' => (int)$p['id'],
                    'nombre' => $p['nombre'],
                    'duracion_dias' => (int)$p['duracion_dias'],
                    'max_fotos' => (int)$p['max_fotos'],
                    'max_videos' => (int)$p['max_videos'],
                    'precio' => (float)$p['precio'],
                    'destacada' => (int)$p['destacada'],
                    'activo' => (int)$p['activo'],
                    'creado_en' => $p['creado_en'],
                    'total_anuncios' => (int)$p['total_anuncios'],
                ];
            }, $planes),
        ]);
        exit;
    }

    // === POST - Crear plan de negocio ===
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = [];
        }

        $nombre = isset($input['nombre']) ? trim($input['nombre']) : '';
        $duracion_dias = isset($input['duracion_dias']) ? intval($input['duracion_dias']) : 30;
        $max_fotos = isset($input['max_fotos']) ? intval($input['max_fotos']) : 5;
        $max_videos = isset($input['max_videos']) ? intval($input['max_videos']) : 0;
        $precio = isset($input['precio']) ? floatval($input['precio']) : 0;
        $destacada = isset($input['destacada']) ? (int)$input['destacada'] : 0;
        $activo = isset($input['activo']) ? (int)$input['activo'] : 1;

        $fieldErrors = [];

        if ($nombre === '') {
            $fieldErrors['nombre'] = 'El nombre es obligatorio';
        } elseif (strlen($nombre) < 2) {
            $fieldErrors['nombre'] = 'Mínimo 2 caracteres';
        } elseif (strlen($nombre) > 100) {
            $fieldErrors['nombre'] = 'Máximo 100 caracteres';
        } else {
            $dupStmt = $pdo->prepare("SELECT id, nombre FROM planes_negocio WHERE LOWER(nombre) = LOWER(?)");
            $dupStmt->execute([$nombre]);
            $existing = $dupStmt->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $fieldErrors['nombre'] = 'Ya existe un plan llamado "' . $existing['nombre'] . '"';
            }
        }

        if ($duracion_dias < 0) {
            $fieldErrors['duracion_dias'] = 'No puede ser negativo (0 = permanente)';
        }

        if ($precio < 0) {
            $fieldErrors['precio'] = 'No puede ser negativo';
        }

        if (!empty($fieldErrors)) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'fieldErrors' => $fieldErrors,
                'error' => 'Corrige los errores',
            ]);
            exit;
        }

        $stmt = $pdo->prepare("
            INSERT INTO planes_negocio (nombre, duracion_dias, max_fotos, max_videos, precio, destacada, activo)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $nombre,
            $duracion_dias,
            $max_fotos,
            $max_videos,
            $precio,
            $destacada ? 1 : 0,
            $activo ? 1 : 0,
        ]);
        $newId = (int)$pdo->lastInsertId();

        echo json_encode([
            'success' => true,
            'message' => 'Plan de negocio creado correctamente',
            'plan' => $fetchPlan($newId),
        ]);
        exit;
    }

    // === PUT - Actualizar plan de negocio ===
    if ($method === 'PUT') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = [];
        }
        $id = isset($input['id']) ? intval($input['id']) : 0;

        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'ID no válido']);
            exit;
        }

        $checkStmt = $pdo->prepare("SELECT id FROM planes_negocio WHERE id = ?");
        $checkStmt->execute([$id]);
        if (!$checkStmt->fetch()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Plan no encontrado']);
            exit;
        }

        $updates = [];
        $values = [];
        $fieldErrors = [];

        if (isset($input['nombre'])) {
            $nombre = trim($input['nombre']);
            if ($nombre === '') {
                $fieldErrors['nombre'] = 'El nombre no puede estar vacío';
            } elseif (strlen($nombre) < 2) {
                $fieldErrors['nombre'] = 'Mínimo 2 caracteres';
            } elseif (strlen($nombre) > 100) {
                $fieldErrors['nombre'] = 'Máximo 100 caracteres';
            } else {
                $dupStmt = $pdo->prepare("SELECT id FROM planes_negocio WHERE LOWER(nombre) = LOWER(?) AND id != ?");
                $dupStmt->execute([$nombre, $id]);
                if ($dupStmt->fetch()) {
                    $fieldErrors['nombre'] = 'Nombre duplicado';
                } else {
                    $updates[] = 'nombre = ?';
                    $values[] = $nombre;
                }
            }
        }

        if (isset($input['duracion_dias'])) {
            $duracion = intval($input['duracion_dias']);
            if ($duracion < 0) {
                $fieldErrors['duracion_dias'] = 'No puede ser negativo (0 = permanente)';
            } else {
                $updates[] = 'duracion_dias = ?';
                $values[] = $duracion;
            }
        }

        if (isset($input['max_fotos'])) {
            $max_fotos = intval($input['max_fotos']);
            if ($max_fotos < 0) {
                $fieldErrors['max_fotos'] = 'No puede ser negativo';
            } else {
                $updates[] = 'max_fotos = ?';
                $values[] = $max_fotos;
            }
        }

        if (isset($input['max_videos'])) {
            $max_videos = intval($input['max_videos']);
            if ($max_videos < 0) {
                $fieldErrors['max_videos'] = 'No puede ser negativo';
            } else {
                $updates[] = 'max_videos = ?';
                $values[] = $max_videos;
            }
        }

        if (isset($input['precio'])) {
            $precio = floatval($input['precio']);
            if ($precio < 0) {
                $fieldErrors['precio'] = 'No puede ser negativo';
            } else {
                $updates[] = 'precio = ?';
                $values[] = $precio;
            }
        }

        $boolFields = ['destacada', 'activo'];
        foreach ($boolFields as $field) {
            if (isset($input[$field])) {
                $updates[] = "$field = ?";
                $values[] = (int)$input[$field] ? 1 : 0;
            }
        }

        if (!empty($fieldErrors)) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'fieldErrors' => $fieldErrors,
                'error' => 'Corrige los errores',
            ]);
            exit;
        }

        if (empty($updates)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Sin datos para actualizar']);
            exit;
        }

        $values[] = $id;
        $sql = "UPDATE planes_negocio SET " . implode(', ', $updates) . " WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($values);

        echo json_encode([
            'success' => true,
            'message' => 'Plan de negocio actualizado',
            'plan' => $fetchPlan($id),
        ]);
        exit;
    }

    // === DELETE - Eliminar plan de negocio ===
    if ($method === 'DELETE') {
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;

        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'ID no válido']);
            exit;
        }

        $checkStmt = $pdo->prepare("SELECT nombre FROM planes_negocio WHERE id = ?");
        $checkStmt->execute([$id]);
        $plan = $checkStmt->fetch(PDO::FETCH_ASSOC);

        if (!$plan) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Plan no encontrado']);
            exit;
        }

        $useStmt = $pdo->prepare("SELECT COUNT(*) FROM directorio_anuncios WHERE plan_negocio_id = ?");
        $useStmt->execute([$id]);
        $useCount = (int)$useStmt->fetchColumn();

        if ($useCount > 0) {
            http_response_code(409);
            echo json_encode([
                'success' => false,
                'error' => ($useCount === 1
                    ? "Tiene $useCount anuncio asociado"
                    : "Tiene $useCount anuncios asociados"),
            ]);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM planes_negocio WHERE id = ?");
        $stmt->execute([$id]);

        echo json_encode(['success' => true, 'message' => 'Plan de negocio eliminado']);
        exit;
    }

    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
} catch (PDOException $e) {
    error_log("Error directorio-planes.php PDO: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error de base de datos']);
} catch (Throwable $e) {
    error_log("Error directorio-planes.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
