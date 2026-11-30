-- Migración: Columnas de moderación para avisos_agencia
-- Añade columnas para control de aprobación/admin
-- Ejecutar manualmente en la base de datos MySQL

ALTER TABLE avisos_agencia ADD COLUMN aprobado_en DATETIME NULL AFTER actualizado_en;
ALTER TABLE avisos_agencia ADD COLUMN aprobado_por INT UNSIGNED NULL AFTER aprobado_en;
ALTER TABLE avisos_agencia ADD COLUMN motivo_rechazo TEXT NULL AFTER aprobado_por;

-- Añadir 'rechazada' al ENUM de estado (necesario para la acción de rechazar)
ALTER TABLE avisos_agencia MODIFY estado ENUM('pendiente_aprobacion','activo','pausado','expirado','cancelado','rechazada') DEFAULT 'pendiente_aprobacion';