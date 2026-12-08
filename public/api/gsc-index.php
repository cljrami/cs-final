<?php
/**
 * gsc-index.php - Consulta el estado de indexación de Google Search Console
 * Usa el refresh token para obtener datos de la Search Console API
 */

header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');

// Cargar variables de entorno
$envFile = 'C:\Users\jrami\Desktop\httpdocs\Proyextos_Personales\proyecto-kimi - copia\app-web\public\api\.env';
$envContent = file_get_contents($envFile);
preg_match('/GSC_REFRESH_TOKEN=(.+)/', $envContent, $match);
$refreshToken = trim($match[1] ?? '');

if (empty($refreshToken)) {
    http_response_code(500);
    echo json_encode(['error' => 'GSC_REFRESH_TOKEN no configurado en .env']);
    exit;
}

// Endpoint de la propiedad GSC
$property = 'https://www.consexvip.cl';

// Obtener access token usando refresh token
$tokenData = [
    'client_id' => '634633321493-2vr6aap8pnn464t4vdooj6k3qtpve7tq.apps.googleusercontent.com',
    'client_secret' => ' /* client secret from GCP console */',
    'refresh_token' => $refreshToken,
    'grant_type' => 'refresh_token',
];

$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($tokenData));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
$tokenResponse = curl_exec($ch);
curl_close($ch);

$tokenJson = json_decode($tokenResponse, true);
$accessToken = $tokenJson['access_token'] ?? '';

if (empty($accessToken)) {
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo obtener access token', 'details' => $tokenResponse]);
    exit;
}

// Consultar Search Console Data API - Rendimiento (últimos 3 meses)
$startDate = date('Y-m-d', strtotime('-3 months'));
$endDate = date('Y-m-d');

$apiUrl = 'https://searchconsole.googleapis.com/v1/searchAnalytics/query';

$ch = curl_init($apiUrl);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'startDate' => $startDate,
    'endDate' => $endDate,
    'dimensions' => ['page'],
    'rowLimit' => 25000,
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $accessToken,
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

$result = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    http_response_code($httpCode);
    echo json_encode(['error' => 'Error en API Search Console', 'code' => $httpCode, 'response' => $result]);
    exit;
}

$data = json_decode($result, true);

// Formatear resultados
$rows = $data['rows'] ?? [];
$totalClicks = 0;
$totalImpressions = 0;
$totalPosition = 0;
$count = 0;

foreach ($rows as $row) {
    $keys = $row['keys'] ?? [];
    $clicks = $row['clicks'] ?? 0;
    $impressions = $row['impressions'] ?? 0;
    $position = $row['position'] ?? 0;
    $ctr = $row['ctr'] ?? 0;
    
    $totalClicks += $clicks;
    $totalImpressions += $impressions;
    $totalPosition += $position;
    $count++;
}

// Calcular promedios
$avgCtr = $count > 0 ? round(($totalClicks / $totalImpressions) * 100, 2) : 0;
$avgPosition = $count > 0 ? round($totalPosition / $count, 2) : 0;

// Consultar URL Inspection para URLs clave
$inspectionUrls = ['/perfil', '/', '/blog', '/ciudades'];
$inspectionResults = [];

foreach ($inspectionUrls as $url) {
    $inspCh = curl_init("https://searchconsole.googleapis.com/v1/urlInspection:inspect?requestUrlProperty=https://www.consexvip.cl&url=" . urlencode($url));
    curl_setopt($inspCh, CURLOPT_POST, true);
    curl_setopt($inspCh, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $accessToken,
    ]);
    curl_setopt($inspCh, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($inspCh, CURLOPT_SSL_VERIFYPEER, false);
    $inspResult = curl_exec($inspCh);
    curl_close($inspCh);
    $inspectionResults[$url] = json_decode($inspResult, true) ?? [];
}

echo json_encode([
    'success' => true,
    'property' => 'https://www.consexvip.cl',
    'period' => 'Últimos 3 meses',
    'performance' => [
        'totalClicks' => $totalClicks,
        'totalImpressions' => $totalImpressions,
        'avgCtr' => $avgCtr,
        'avgPosition' => $avgPosition,
        'pagesAnalyzed' => $count,
        'rows' => array_slice($rows, 0, 20), // Top 20
    ],
    'indexStatus' => [
        'inspectionResults' => $inspectionResults,
    ],
    'timestamp' => date('Y-m-d H:i:s')
]);