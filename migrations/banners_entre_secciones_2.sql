-- ============================================
-- Banners: ubicación independiente "home_entre_secciones_2"
-- La columna placement era ENUM y no incluía "selector_ciudad" ni la nueva
-- "home_entre_secciones_2". Se pasa a VARCHAR(50): la validación de ubicaciones
-- vive en banners_placements() (public/api/lib/banners.php).
-- No hay runner de migraciones: aplicar manualmente (phpMyAdmin, etc.).
-- ============================================

ALTER TABLE `banners`
  MODIFY COLUMN `placement` VARCHAR(50) NOT NULL;
