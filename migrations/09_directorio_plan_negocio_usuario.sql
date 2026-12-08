-- Migración 09: tabla de selección de plan por usuario negocio (antes de crear anuncio)
CREATE TABLE IF NOT EXISTS directorio_plan_negocio_usuario (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_negocio_id INT NOT NULL,
    plan_negocio_id INT NULL COMMENT 'plan elegido en Mi Plan',
    estado_pago VARCHAR(40) NOT NULL DEFAULT 'sin_plan' COMMENT 'sin_plan|pendiente_comprobante|comprobante_subido|aprobado|rechazado',
    comprobante_url VARCHAR(500) NULL,
    pago_nota TEXT NULL,
    solicitado_en DATETIME NULL,
    aprobado_en DATETIME NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_usuario_plan (usuario_negocio_id),
    INDEX idx_usuario (usuario_negocio_id),
    INDEX idx_plan (plan_negocio_id),
    INDEX idx_estado (estado_pago)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
