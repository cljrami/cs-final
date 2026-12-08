-- Migraci��n 07: directorio direccion + plan opcional
ALTER TABLE `directorio_anuncios`
  ADD COLUMN `direccion` VARCHAR(255) NULL AFTER `descripcion`,
  MODIFY COLUMN `plan_negocio_id` INT NULL DEFAULT NULL;
