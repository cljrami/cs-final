<?php
// public/api/run_migration_agencias.php
// Runner de migración para tablas de agencias y avisos
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/bootstrap.php';

try {
    $tokenData = requireAuth();
    requireAdminRole($tokenData);
    $pdo = getDBConnection();

    $results = [];

    // Crear tabla agencias
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS agencias (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(100) NOT NULL,
            slug VARCHAR(100) NOT NULL UNIQUE,
            logo_url VARCHAR(500) NULL,
            descripcion TEXT NULL,
            telefono VARCHAR(30) NULL,
            whatsapp VARCHAR(30) NULL,
            sitio_web VARCHAR(500) NULL,
            redes_sociales TEXT NULL,
            activa TINYINT(1) DEFAULT 0,
            eliminada TINYINT(1) DEFAULT 0,
            cuenta_aprobada TINYINT(1) DEFAULT 0,
            creado_en DATETIME NOT NULL,
            actualizado_en DATETIME NOT NULL,
            INDEX idx_agencias_slug (slug),
            INDEX idx_agencias_activa (activa)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = ['tabla' => 'agencias', 'status' => 'ok'];
    } catch (Throwable $e) {
        $results[] = ['tabla' => 'agencias', 'status' => 'error', 'error' => $e->getMessage()];
    }

    // Crear tabla planes_agencia
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS planes_agencia (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(100) NOT NULL,
            slug VARCHAR(100) NOT NULL UNIQUE,
            descripcion TEXT NULL,
            duracion_dias INT NOT NULL DEFAULT 30,
            precio DECIMAL(10,2) DEFAULT 0,
            moneda VARCHAR(10) DEFAULT 'CLP',
            max_avisos INT NOT NULL DEFAULT 1,
            max_fotos_por_aviso INT NOT NULL DEFAULT 5,
            max_videos_por_aviso INT NOT NULL DEFAULT 0,
            permite_audio TINYINT(1) DEFAULT 0,
            badge VARCHAR(50) NULL,
            color_badge VARCHAR(20) DEFAULT '#6b7280',
            orden INT DEFAULT 0,
            activo TINYINT(1) DEFAULT 1,
            creado_en DATETIME NOT NULL,
            actualizado_en DATETIME NOT NULL,
            INDEX idx_planes_agencia_slug (slug),
            INDEX idx_planes_agencia_activo (activo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = ['tabla' => 'planes_agencia', 'status' => 'ok'];
    } catch (Throwable $e) {
        $results[] = ['tabla' => 'planes_agencia', 'status' => 'error', 'error' => $e->getMessage()];
    }

    // Crear tabla suscripciones_agencia
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS suscripciones_agencia (
            id INT AUTO_INCREMENT PRIMARY KEY,
            agencia_id INT NOT NULL,
            plan_agencia_id INT NOT NULL,
            estado ENUM('pendiente','pendiente_aprobacion','activa','pausada','rechazada') DEFAULT 'pendiente',
            fecha_inicio DATETIME NULL,
            fecha_fin DATETIME NULL,
            fecha_aprobacion DATETIME NULL,
            aprobado_por INT NULL,
            creado_en DATETIME NOT NULL,
            actualizado_en DATETIME NOT NULL,
            INDEX idx_suscripciones_agencia_agencia (agencia_id),
            INDEX idx_suscripciones_agencia_estado (estado)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = ['tabla' => 'suscripciones_agencia', 'status' => 'ok'];

        $columnasSuscripcion = [
            'fecha_aprobacion' => 'ALTER TABLE suscripciones_agencia ADD COLUMN fecha_aprobacion DATETIME NULL AFTER fecha_fin',
            'aprobado_por' => 'ALTER TABLE suscripciones_agencia ADD COLUMN aprobado_por INT NULL AFTER fecha_aprobacion',
        ];
        foreach ($columnasSuscripcion as $nombreColumna => $sqlColumna) {
            try {
                $stmtColumna = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'suscripciones_agencia' AND COLUMN_NAME = ?");
                $stmtColumna->execute([$nombreColumna]);
                if ((int)$stmtColumna->fetchColumn() === 0) {
                    $pdo->exec($sqlColumna);
                    $results[] = ['tabla' => 'suscripciones_agencia.' . $nombreColumna, 'status' => 'ok'];
                } else {
                    $results[] = ['tabla' => 'suscripciones_agencia.' . $nombreColumna, 'status' => 'existe'];
                }
            } catch (Throwable $e) {
                $results[] = ['tabla' => 'suscripciones_agencia.' . $nombreColumna, 'status' => 'error', 'error' => $e->getMessage()];
            }
        }
    } catch (Throwable $e) {
        $results[] = ['tabla' => 'suscripciones_agencia', 'status' => 'error', 'error' => $e->getMessage()];
    }

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS pagos_agencia (
            id INT AUTO_INCREMENT PRIMARY KEY,
            agencia_id INT NOT NULL,
            suscripcion_id INT NULL,
            plan_agencia_id INT NOT NULL,
            concepto VARCHAR(150) NULL,
            monto DECIMAL(10,2) NOT NULL DEFAULT 0,
            moneda VARCHAR(10) NOT NULL DEFAULT 'CLP',
            metodo_pago VARCHAR(50) NOT NULL DEFAULT 'transferencia',
            estado_pago ENUM('pendiente','verificado','rechazado','reembolsado') NOT NULL DEFAULT 'pendiente',
            comprobante_url VARCHAR(500) NULL,
            notas TEXT NULL,
            creado_en DATETIME NOT NULL,
            actualizado_en DATETIME NOT NULL,
            INDEX idx_pagos_agencia_agencia (agencia_id),
            INDEX idx_pagos_agencia_suscripcion (suscripcion_id),
            INDEX idx_pagos_agencia_estado (estado_pago)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = ['tabla' => 'pagos_agencia', 'status' => 'ok'];
    } catch (Throwable $e) {
        $results[] = ['tabla' => 'pagos_agencia', 'status' => 'error', 'error' => $e->getMessage()];
    }

    // Crear tabla avisos_agencia
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS avisos_agencia (
            id INT AUTO_INCREMENT PRIMARY KEY,
            agencia_id INT NOT NULL,
            nombre_artistico VARCHAR(100) NOT NULL,
            edad INT NULL,
            altura INT NULL,
            peso INT NULL,
            medidas VARCHAR(50) NULL,
            ciudad VARCHAR(100) NULL,
            whatsapp VARCHAR(30) NULL,
            telefono VARCHAR(30) NULL,
            descripcion_corta TEXT NULL,
            descripcion_larga TEXT NULL,
            servicios JSON NULL,
            foto_principal VARCHAR(500) NULL,
            precio DECIMAL(10,2) DEFAULT 0,
            estado ENUM('pendiente_aprobacion','activo','pausado','expirado','cancelado','rechazada') DEFAULT 'pendiente_aprobacion',
            creado_en DATETIME NOT NULL,
            actualizado_en DATETIME NOT NULL,
            INDEX idx_avisos_agencia_agencia (agencia_id),
            INDEX idx_avisos_agencia_estado (estado),
            INDEX idx_avisos_agencia_ciudad (ciudad),
            FOREIGN KEY (agencia_id) REFERENCES agencias(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = ['tabla' => 'avisos_agencia', 'status' => 'ok'];
    } catch (Throwable $e) {
        $results[] = ['tabla' => 'avisos_agencia', 'status' => 'error', 'error' => $e->getMessage()];
    }

    // Crear tabla avisos_agencia_fotos
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS avisos_agencia_fotos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            aviso_id INT NOT NULL,
            url VARCHAR(500) NOT NULL,
            es_portada TINYINT(1) DEFAULT 0,
            orden INT DEFAULT 0,
            creado_en DATETIME NOT NULL,
            INDEX idx_avisos_agencia_fotos_aviso (aviso_id),
            FOREIGN KEY (aviso_id) REFERENCES avisos_agencia(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = ['tabla' => 'avisos_agencia_fotos', 'status' => 'ok'];
    } catch (Throwable $e) {
        $results[] = ['tabla' => 'avisos_agencia_fotos', 'status' => 'error', 'error' => $e->getMessage()];
    }

    // Insertar planes de ejemplo
    try {
        $pdo->exec("INSERT IGNORE INTO planes_agencia (nombre, slug, descripcion, duracion_dias, precio, moneda, max_avisos, max_fotos_por_aviso, max_videos_por_aviso, permite_audio, badge, color_badge, orden, activo, creado_en, actualizado_en) VALUES
            ('Gratis', 'gratis', 'Plan gratuito para agencias con 1 aviso activo', 30, 0.00, 'CLP', 1, 3, 0, 0, 'Gratis', '#6b7280', 1, 1, NOW(), NOW()),
            ('Básico', 'basico', 'Plan básico para agencias con hasta 5 avisos activos', 30, 15000.00, 'CLP', 5, 5, 0, 0, 'Básico', '#3b82f6', 2, 1, NOW(), NOW()),
            ('Premium', 'premium', 'Plan premium para agencias con hasta 20 avisos activos', 30, 30000.00, 'CLP', 20, 10, 3, 1, 'Premium', '#a855f7', 3, 1, NOW(), NOW()),
            ('Ilimitado', 'ilimitado', 'Plan anual ilimitado para agencias', 365, 100000.00, 'CLP', 0, 15, 5, 1, 'Ilimitado', '#ef4444', 4, 1, NOW(), NOW())");
        $results[] = ['tabla' => 'planes_agencia_datos', 'status' => 'ok'];
    } catch (Throwable $e) {
        $results[] = ['tabla' => 'planes_agencia_datos', 'status' => 'error', 'error' => $e->getMessage()];
    }

    echo json_encode(['success' => true, 'results' => $results]);
} catch (Throwable $e) {
    http_response_code(500);
    error_log(basename(__FILE__) . ': ' . $e->getMessage()); echo json_encode(['success' => false, 'error' => 'Error interno']);
}
