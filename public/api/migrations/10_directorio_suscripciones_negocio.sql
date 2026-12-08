-- public/api/migrations/10_directorio_suscripciones_negocio.sql
-- Modelo tipo agencias para planes de negocio: suscripciones con historial + pagos.
-- Tabla de suscripciones de negocio (1..N por usuario_negocio)
CREATE TABLE IF NOT EXISTS `suscripciones_negocio` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `usuario_negocio_id` INT NOT NULL,
  `plan_negocio_id` INT NULL,
  `anuncio_id` INT NULL,
  `estado` VARCHAR(40) NOT NULL DEFAULT 'pendiente_comprobante',
  `comprobante_url` VARCHAR(500) NULL,
  `motivo_rechazo` TEXT NULL,
  `notas_admin` TEXT NULL,
  `fecha_solicitud` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_aprobacion` DATETIME NULL,
  `fecha_fin` DATETIME NULL,
  `aprobado_por` INT NULL,
  `rechazado_por` INT NULL,
  `creado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_usuario_creado` (`usuario_negocio_id`,`creado_en` DESC),
  KEY `idx_estado` (`estado`),
  KEY `idx_plan` (`plan_negocio_id`),
  KEY `idx_anuncio` (`anuncio_id`),
  CONSTRAINT `fk_sn_usuario` FOREIGN KEY (`usuario_negocio_id`) REFERENCES `usuarios_negocios`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sn_plan` FOREIGN KEY (`plan_negocio_id`) REFERENCES `planes_negocio`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sn_anuncio` FOREIGN KEY (`anuncio_id`) REFERENCES `directorio_anuncios`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de pagos de negocio (tipo agencias)
CREATE TABLE IF NOT EXISTS `pagos_negocio` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `suscripcion_negocio_id` INT NULL,
  `usuario_negocio_id` INT NOT NULL,
  `monto` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `moneda` VARCHAR(10) NOT NULL DEFAULT 'CLP',
  `metodo_pago` VARCHAR(40) NOT NULL DEFAULT 'transferencia',
  `estado_pago` VARCHAR(20) NOT NULL DEFAULT 'pendiente',
  `comprobante_url` VARCHAR(500) NULL,
  `notas` TEXT NULL,
  `creado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_usuario` (`usuario_negocio_id`),
  KEY `idx_estado_pago` (`estado_pago`),
  KEY `idx_suscripcion` (`suscripcion_negocio_id`),
  CONSTRAINT `fk_pn_usuario` FOREIGN KEY (`usuario_negocio_id`) REFERENCES `usuarios_negocios`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pn_suscripcion` FOREIGN KEY (`suscripcion_negocio_id`) REFERENCES `suscripciones_negocio`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
