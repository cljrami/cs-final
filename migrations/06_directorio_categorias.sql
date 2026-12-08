-- Migración 06: directorio_categorias
-- Crear tabla de categorías para el Directorio (negocios)

CREATE TABLE IF NOT EXISTS directorio_categorias (
    id INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    descripcion VARCHAR(255) DEFAULT NULL,
    icono VARCHAR(50) NOT NULL DEFAULT 'fa-tag',
    color VARCHAR(20) NOT NULL DEFAULT '#6366f1',
    orden INT NOT NULL DEFAULT 0,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_directorio_categorias_slug (slug),
    INDEX idx_directorio_categorias_activa (activa),
    INDEX idx_directorio_categorias_orden (orden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed inicial (mismos slugs que el catálogo hardcoded actual para no romper anuncios existentes)
INSERT IGNORE INTO directorio_categorias (nombre, slug, descripcion, icono, color, orden, activa) VALUES
('Motel', 'motel', '', 'fa-bed', '#ff3b30', 1, 1),
('Sauna', 'sauna', '', 'fa-hot-tub', '#64d2ff', 2, 1),
('Night Club', 'night_club', '', 'fa-glass-cheers', '#ff9500', 3, 1),
('Discoteca', 'discoteca', '', 'fa-music', '#ff9500', 4, 1),
('Sex Shop', 'sex_shop', '', 'fa-heart', '#ff2d55', 5, 1),
('Bar', 'bar', '', 'fa-beer', '#0a84ff', 6, 1),
('Masaje', 'masaje', '', 'fa-hands', '#64d2ff', 7, 1),
('Otro', 'otro', '', 'fa-store', '#64748b', 8, 1);
