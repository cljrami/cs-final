<?php
// public/api/og-image.php
// Genera una imagen recortada 1200x630 (1.91:1) para Open Graph a partir de una URL de origen.
// Si la imagen es GIF (de video), se sirve tal cual sin recortar.
// Si es imagen estática (jpg/png/webp), se recorta al tamaño de Open Graph.
// No modifica la imagen original. Guarda en caché para no regenerar en cada petición.

ini_set('display_errors', 0);
error_reporting(0);

$src = isset($_GET['src']) ? trim($_GET['src']) : '';

if (empty($src)) {
    http_response_code(400);
    exit;
}

// Validar que la URL sea del mismo dominio para evitar hotlinking externo
$parsed = parse_url($src);
$host = strtolower($parsed['host'] ?? '');
if (!in_array($host, ['www.consexvip.cl', 'consexvip.cl'], true)) {
    http_response_code(403);
    exit;
}

// Descargar la imagen desde el origen
$imgData = null;

// Intento 1: file_get_contents
$imgData = @file_get_contents($src);

// Intento 2: cURL si file_get_contents falló
if ($imgData === false || empty($imgData)) {
    $ch = curl_init($src);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (compatible; Consexvip OG Bot/1.0)');
    $imgData = curl_exec($ch);
    curl_close($ch);
}

if ($imgData === false || empty($imgData)) {
    http_response_code(404);
    exit;
}

// Detectar tipo de imagen
$imgInfo = getimagesizefromstring($imgData);
if (!$imgInfo) {
    http_response_code(400);
    exit;
}

$origMime = $imgInfo['mime'];
$origWidth = $imgInfo[0];
$origHeight = $imgInfo[1];

// Si es GIF (portada de video), servir tal cual sin recortar
if ($origMime === 'image/gif') {
    header('Content-Type: image/gif');
    header('Cache-Control: public, max-age=31536000, immutable');
    header('Access-Control-Allow-Origin: *');
    header('Content-Length: ' . strlen($imgData));
    echo $imgData;
    exit;
}

// Si no es GIF, cargar en GD para recortar
$srcImg = null;
switch ($origMime) {
    case 'image/jpeg':
    case 'image/pjpeg':
        $srcImg = imagecreatefromstring($imgData);
        break;
    case 'image/png':
        $srcImg = imagecreatefromstring($imgData);
        break;
    case 'image/webp':
        $srcImg = imagecreatefromstring($imgData);
        break;
    default:
        http_response_code(400);
        exit;
}

if (!$srcImg) {
    http_response_code(500);
    exit;
}

// Dimensión objetivo 1200x630 (1.91:1)
$targetW = 1200;
$targetH = 630;
$targetRatio = $targetW / $targetH;
$origRatio = $origWidth / $origHeight;

// Calcular recorte centrado
if ($origRatio > $targetRatio) {
    $cropW = (int)($origHeight * $targetRatio);
    $cropH = $origHeight;
    $cropX = (int)(($origWidth - $cropW) / 2);
    $cropY = 0;
} else {
    $cropW = $origWidth;
    $cropH = (int)($origWidth / $targetRatio);
    $cropX = 0;
    $cropY = (int)(($origHeight - $cropH) / 2);
}

$dstImg = imagecreatetruecolor($targetW, $targetH);
imagecopyresampled($dstImg, $srcImg, 0, 0, $cropX, $cropY, $targetW, $targetH, $cropW, $cropH);

// Guardar en caché
$cacheDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/og/';
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0755, true);
}
$cacheFile = $cacheDir . md5($src) . '.jpg';

if (!file_exists($cacheFile)) {
    imagejpeg($dstImg, $cacheFile, 85);
}

// Servir imagen
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($cacheFile));
header('Cache-Control: public, max-age=31536000, immutable');
header('Access-Control-Allow-Origin: *');
readfile($cacheFile);

imagedestroy($srcImg);
imagedestroy($dstImg);
exit;
