-- =====================================================================
-- MIGRACION PARA SERVIDOR — planes_agencia
-- Objetivo: dar paridad al CRUD de "Planes de Agencia" con el de
--           "Planes de Escort" (mismos campos y comportamiento).
-- Base de datos: consexvip_app
-- Idempotente: se puede ejecutar las veces que sea necesario.
-- Formato: compatible con mysql CLI y phpMyAdmin (pestaña SQL).
-- =====================================================================

DELIMITER $$

DROP PROCEDURE IF EXISTS `_kimi_add_col` $$

CREATE PROCEDURE `_kimi_add_col`(IN p_tabla VARCHAR(64), IN p_col VARCHAR(64), IN p_def TEXT)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_tabla
          AND COLUMN_NAME = p_col
    ) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_tabla, '` ADD COLUMN `', p_col, '` ', p_def);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END $$

-- Tipo base / extra (igual que en `planes`)
CALL `_kimi_add_col`('planes_agencia', 'tipo', "ENUM('base','extra') NOT NULL DEFAULT 'base' AFTER `slug`");

-- Permisos y opciones (igual que en `planes`)
CALL `_kimi_add_col`('planes_agencia', 'permite_vip', "TINYINT(1) DEFAULT 0 AFTER `permite_audio`");
CALL `_kimi_add_col`('planes_agencia', 'permite_destacado', "TINYINT(1) DEFAULT 0 AFTER `permite_vip`");
CALL `_kimi_add_col`('planes_agencia', 'permite_historias', "TINYINT(1) DEFAULT 0 AFTER `permite_destacado`");
CALL `_kimi_add_col`('planes_agencia', 'permite_verificacion', "TINYINT(1) DEFAULT 0 AFTER `permite_historias`");
CALL `_kimi_add_col`('planes_agencia', 'uso_unico', "TINYINT(1) DEFAULT 0 AFTER `permite_verificacion`");

-- Pausas (igual que en `planes`)
CALL `_kimi_add_col`('planes_agencia', 'max_pausas_permitidas', "INT DEFAULT 3 AFTER `uso_unico`");

-- Plan gratis y color propio (igual que en `planes`)
CALL `_kimi_add_col`('planes_agencia', 'es_gratis', "TINYINT(1) NOT NULL DEFAULT 0 AFTER `max_pausas_permitidas`");
CALL `_kimi_add_col`('planes_agencia', 'color', "VARCHAR(7) DEFAULT '#3b82f6' AFTER `es_gratis`");

DROP PROCEDURE IF EXISTS `_kimi_add_col` $$

DELIMITER ;

-- Indice sobre tipo (solo si no existe)
SET @idx_count = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'planes_agencia'
      AND INDEX_NAME = 'idx_planes_agencia_tipo'
);
SET @sql_idx = IF(@idx_count = 0,
    'CREATE INDEX `idx_planes_agencia_tipo` ON `planes_agencia` (`tipo`)',
    'SELECT 1'
);
PREPARE stmt_idx FROM @sql_idx;
EXECUTE stmt_idx;
DEALLOCATE PREPARE stmt_idx;

-- Verificacion: columnas finales de planes_agencia
SELECT COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'planes_agencia'
ORDER BY ORDINAL_POSITION;
