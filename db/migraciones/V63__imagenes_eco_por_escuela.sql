-- Carga de comprimidos ECO: qué estudio es cada imagen, por escuela y sexo.
-- "estudios" es una lista JSON en orden de captura: códigos de estudio o "DESCARTAR".
-- La escuela sin filas usa el orden general (estudiosGeneralesLoteEco en informes_eco_lote.php).
CREATE TABLE escuelas_imagenes_eco (
    id_escuela INT UNSIGNED NOT NULL,
    es_femenino TINYINT(1) NOT NULL,
    estudios LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    actualizado_por INT UNSIGNED NULL,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_escuela, es_femenino),
    CONSTRAINT fk_imagenes_eco_escuela
        FOREIGN KEY (id_escuela) REFERENCES escuelas (id_escuela) ON DELETE CASCADE,
    CONSTRAINT fk_imagenes_eco_actualizado_por
        FOREIGN KEY (actualizado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT ck_imagenes_eco_estudios CHECK (JSON_VALID(estudios))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- DISERSANFA solo tiene una ecografía por postulante (antes estaba fijo en el código).
INSERT INTO escuelas_imagenes_eco (id_escuela, es_femenino, estudios)
SELECT id_escuela, 0, '["TESTICULAR"]' FROM escuelas WHERE nombre = 'DISERSANFA'
UNION ALL
SELECT id_escuela, 1, '["GINECOLOGICA"]' FROM escuelas WHERE nombre = 'DISERSANFA';
