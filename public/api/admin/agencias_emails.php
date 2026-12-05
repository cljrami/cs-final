<?php
// public/api/admin/agencias_emails.php
// Runner de la migración migrations/agencias_emails.sql.
// HTTP: POST con token de superadministrador. CLI: sin autenticación.

ini_set('display_errors', 0);
error_reporting(E_ALL);

if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }
}

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../mail.php';

try {
    if (PHP_SAPI !== 'cli') {
        $tokenData = requireAuth();
        requireAdminRole($tokenData, ['superadmin']);
    }

    $pdo = getDBConnection();
    $results = [];

    $pdo->exec("CREATE TABLE IF NOT EXISTS `email_templates` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `codigo` varchar(50) NOT NULL,
      `nombre` varchar(100) NOT NULL,
      `asunto` varchar(200) NOT NULL,
      `cuerpo_html` text NOT NULL,
      `variables_disponibles` text DEFAULT NULL,
      `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
      PRIMARY KEY (`id`),
      UNIQUE KEY `uk_codigo` (`codigo`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $results[] = 'email_templates: tabla verificada';

    $colStmt = $pdo->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'password_resets' AND COLUMN_NAME = 'tipo' LIMIT 1");
    $colStmt->execute();
    $columnType = (string)$colStmt->fetchColumn();

    if ($columnType === '') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `password_resets` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `email` varchar(255) NOT NULL,
          `token` varchar(128) NOT NULL,
          `tipo` enum('usuario','escort','agencia') NOT NULL DEFAULT 'usuario',
          `expira_en` datetime NOT NULL,
          `usado` tinyint(1) NOT NULL DEFAULT 0,
          `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`),
          KEY `idx_token` (`token`),
          KEY `idx_email_tipo` (`email`,`tipo`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $results[] = 'password_resets: tabla creada con tipo agencia';
    } elseif (stripos($columnType, "'agencia'") === false) {
        $pdo->exec("ALTER TABLE `password_resets` MODIFY COLUMN `tipo` ENUM('usuario','escort','agencia') NOT NULL DEFAULT 'usuario'");
        $results[] = 'password_resets.tipo: agencia agregado';
    } else {
        $results[] = 'password_resets.tipo: agencia ya existía';
    }

    $stmt = $pdo->prepare("INSERT IGNORE INTO `email_templates` (`codigo`, `nombre`, `asunto`, `cuerpo_html`, `variables_disponibles`) VALUES (?, ?, ?, ?, ?)");
    foreach (getAgencyEmailTemplates() as $template) {
        $stmt->execute($template);
        $results[] = 'plantilla ' . $template[0] . ': ' . ($stmt->rowCount() > 0 ? 'insertada' : 'ya existía');
    }

    $configStmt = $pdo->prepare("INSERT IGNORE INTO `configuracion` (`clave`, `valor`, `tipo`, `descripcion`) VALUES (?, '1', 'boolean', ?)");
    $configDefaults = [
        ['notify_agencias', 'Notificar nueva agencia registrada o cuenta eliminada'],
        ['notify_avisos_agencia', 'Notificar nuevo aviso de agencia pendiente'],
        ['notify_pagos_agencia', 'Notificar nueva solicitud de plan de agencia'],
    ];
    foreach ($configDefaults as $configDefault) {
        $configStmt->execute($configDefault);
        $results[] = 'configuración ' . $configDefault[0] . ': ' . ($configStmt->rowCount() > 0 ? 'insertada' : 'ya existía');
    }

    echo json_encode([
        'success' => true,
        'message' => 'Migración de correos de agencias aplicada',
        'results' => $results,
    ], JSON_UNESCAPED_UNICODE);
    exit;
} catch (Throwable $e) {
    error_log('agencias_emails.php error: ' . $e->getMessage());
    if (PHP_SAPI !== 'cli') {
        http_response_code(500);
    }
    $payload = [
        'success' => false,
        'error' => 'No se pudo aplicar la migración',
    ];
    if (PHP_SAPI === 'cli') {
        $payload['detail'] = $e->getMessage();
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}
