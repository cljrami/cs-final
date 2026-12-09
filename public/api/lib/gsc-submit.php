<?php
/**
 * gsc-submit.php - Envía sitemap a Google Search Console y pings IndexNow
 * Uso: php gsc-submit.php o acceso vía HTTP
 */

require_once __DIR__ . "/../bootstrap.php";

header("Content-Type: application/json; charset=utf-8");

$response = [
    "success" => false,
    "actions" => [],
    "errors" => [],
    "timestamp" => date("Y-m-d H:i:s")
];

try {
    // 1. Obtener configuración SEO
    $seoConfig = getSeoConfig();
    $indexnowKey = $seoConfig["indexnow_key"] ?? "";
    $seoUrl = "https://www.consexvip.cl";
    $sitemapUrl = $seoUrl . "/sitemap.php";

    // 2. Enviar sitemap a Google Search Console
    $sitemapPingUrl = "https://www.google.com/ping?sitemap=" . urlencode($sitemapUrl);
    
    try {
        $ch = curl_init($sitemapPingUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $responseSitemap = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        $response["actions"][] = [
            "action" => "submit_sitemap",
            "url" => $sitemapUrl,
            "status_code" => $httpCode,
            "success" => in_array($httpCode, [200, 201, 202]),
            "response" => $responseSitemap
        ];
        
        if (in_array($httpCode, [200, 201, 202])) {
            $response["success"] = true;
        }
    } catch (Throwable $e) {
        $response["errors"][] = "Error submitiendo sitemap: " . $e->getMessage();
    }

    // 3. Enviar pings IndexNow para URLs importantes
    $urlsToPing = [
        $seoUrl . "/",
        $seoUrl . "/ciudades",
        $seoUrl . "/blog",
        $seoUrl . "/directorio",
    ];

    // Obtener algunas URLs de escorts para indexar
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->query("SELECT id FROM escorts WHERE activa = 1 AND estado = 
'
aprobada
'
 LIMIT 10");
        $escorts = $stmt->fetchAll();
        foreach ($escorts as $escort) {
            $urlsToPing[] = $seoUrl . "/escort-" . $escort["id"];
        }
    } catch (Throwable $e) {
        error_log("Error obteniendo escorts para IndexNow: " . $e->getMessage());
    }

    // Enviar pings IndexNow
    if (!empty($indexnowKey)) {
        indexnowPing($urlsToPing, $indexnowKey);
        $response["actions"][] = [
            "action" => "indexnow_ping",
            "urls_count" => count($urlsToPing),
            "urls" => $urlsToPing,
            "success" => true
        ];
        $response["success"] = true;
    } else {
        $response["errors"][] = "IndexNow key no configurada";
    }

    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    $response["errors"][] = $e->getMessage();
    http_response_code(500);
    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

