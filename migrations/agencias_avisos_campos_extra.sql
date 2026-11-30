-- Migración: Añadir columnas faltantes a avisos_agencia para soportar editor completo estilo PerfilForm
-- Ejecutar manualmente en la base de datos
-- NOTA: MySQL no soporta IF NOT EXISTS en ALTER TABLE. Ejecutar una sola vez.
-- Si alguna columna ya existe, omitir esa línea y continuar con las demás.

ALTER TABLE avisos_agencia ADD COLUMN nacionalidad VARCHAR(100) NULL AFTER ciudad;
ALTER TABLE avisos_agencia ADD COLUMN etnia VARCHAR(100) NULL AFTER nacionalidad;
ALTER TABLE avisos_agencia ADD COLUMN color_ojos VARCHAR(50) NULL AFTER etnia;
ALTER TABLE avisos_agencia ADD COLUMN color_pelo VARCHAR(50) NULL AFTER color_ojos;
ALTER TABLE avisos_agencia ADD COLUMN orientacion VARCHAR(100) NULL AFTER color_pelo;
ALTER TABLE avisos_agencia ADD COLUMN estilo VARCHAR(100) NULL AFTER orientacion;
ALTER TABLE avisos_agencia ADD COLUMN categoria_id INT NULL AFTER estilo;
ALTER TABLE avisos_agencia ADD COLUMN en_gira TINYINT(1) DEFAULT 0 AFTER categoria_id;
ALTER TABLE avisos_agencia ADD COLUMN gira_ciudad_id INT NULL AFTER en_gira;
ALTER TABLE avisos_agencia ADD COLUMN gira_fecha_inicio DATE NULL AFTER gira_ciudad_id;
ALTER TABLE avisos_agencia ADD COLUMN gira_fecha_fin DATE NULL AFTER gira_fecha_inicio;
ALTER TABLE avisos_agencia ADD COLUMN idiomas JSON NULL AFTER gira_fecha_fin;
ALTER TABLE avisos_agencia ADD COLUMN privacidad JSON NULL AFTER idiomas;

-- Índices opcionales para búsquedas (ignorar si ya existen)
CREATE INDEX idx_avisos_agencia_nacionalidad ON avisos_agencia(nacionalidad);
CREATE INDEX idx_avisos_agencia_etnia ON avisos_agencia(etnia);
CREATE INDEX idx_avisos_agencia_categoria ON avisos_agencia(categoria_id);