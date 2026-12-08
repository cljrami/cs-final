<?php
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = getDBConnection();

// Asegurar que la tabla existe
$pdo->exec("CREATE TABLE IF NOT EXISTS directorio_fotos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  aviso_id INT NOT NULL,
  url VARCHAR(255) NOT NULL,
  gif_url VARCHAR(255) DEFAULT NULL,
  es_portada TINYINT(1) DEFAULT 0,
  orden INT DEFAULT 0,
  tipo ENUM('imagen','video') DEFAULT 'imagen',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (aviso_id) REFERENCES directorio_anuncios(id)
)");

$tieneGif = $pdo->query("SHOW COLUMNS FROM directorio_fotos LIKE 'gif_url'")->fetch();
if (!$tieneGif) {
    $pdo->exec("ALTER TABLE directorio_fotos ADD COLUMN gif_url VARCHAR(255) DEFAULT NULL AFTER url");
}

$method = $_SERVER['REQUEST_METHOD'];
$token = getBearerToken();

if (empty($token)) {
    jsonError('No autorizado', 401);
}

// Verificar que el token sea de negocio
$payload = verifyToken($token);
if (($payload['tipo'] ?? '') !== 'negocio') {
    jsonError('Se requiere autenticación de negocio', 401);
}

$avisoId = (int)($_GET['aviso_id'] ?? 0);
$fotoId = (int)($_GET['id'] ?? 0);

try {
    if ($method === 'GET') {
        if ($avisoId <= 0) {
            jsonError('ID de aviso requerido', 400);
        }
        $stmt = $pdo->prepare("SELECT * FROM directorio_fotos WHERE aviso_id = ? ORDER BY es_portada DESC, orden ASC");
        $stmt->execute([$avisoId]);
        $fotos = $stmt->fetchAll();
        jsonResponse(true, ['fotos' => $fotos]);
    } elseif ($method === 'DELETE') {
        if ($fotoId <= 0) {
            jsonError('ID de foto requerido', 400);
        }
        // Verificar que la foto pertenece a este usuario
        $stmt = $pdo->prepare("SELECT af.*, da.usuario_negocio_id FROM directorio_fotos af JOIN directorio_anuncios da ON af.aviso_id = da.id WHERE af.id = ? AND da.usuario_negocio_id = ?");
        $stmt->execute([$fotoId, $payload['id']]);
        $foto = $stmt->fetch();
        if (!$foto) {
            jsonError('Foto no encontrada o no te pertenece', 403);
        }
        $stmt = $pdo->prepare("DELETE FROM directorio_fotos WHERE id = ?");
        $stmt->execute([$fotoId]);
        jsonResponse(true, ['mensaje' => 'Foto eliminada']);
    } else {
        jsonError('Método no permitido', 405);
    }
} catch (PDOException $e) {
    jsonError($e->getMessage(), 500);
}