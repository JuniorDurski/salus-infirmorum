-- Profesionales que firman los certificados (nombre y registro profesional). Se eligen al
-- imprimir y se administran desde POSTULANTES > CERTIFICADOS.
CREATE TABLE certificados_profesionales (
    id_profesional INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(120) NOT NULL,
    -- Solo el número: «R.P.» se agrega al imprimir.
    registro VARCHAR(30) NOT NULL,
    actualizado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_profesional),
    UNIQUE KEY uk_certificados_profesionales_nombre_registro (nombre, registro),
    CONSTRAINT fk_certificados_profesionales_usuario
        FOREIGN KEY (actualizado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT ck_certificados_profesionales_datos
        CHECK (CHAR_LENGTH(TRIM(nombre)) > 0 AND CHAR_LENGTH(TRIM(registro)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada certificado tiene a lo sumo un profesional predeterminado; el mismo profesional puede
-- serlo de varios. Si se quita al profesional, el certificado queda sin predeterminado.
CREATE TABLE certificados_profesionales_predeterminados (
    certificado VARCHAR(40) NOT NULL,
    id_profesional INT UNSIGNED NOT NULL,
    PRIMARY KEY (certificado),
    KEY ix_certificados_predeterminados_profesional (id_profesional),
    CONSTRAINT fk_certificados_predeterminados_profesional
        FOREIGN KEY (id_profesional) REFERENCES certificados_profesionales (id_profesional) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- El único que ya firmaba: la evaluación por cardiología.
INSERT INTO certificados_profesionales (nombre, registro) VALUES ('Dr. Alfredo Meza', '12783');

INSERT INTO certificados_profesionales_predeterminados (certificado, id_profesional)
SELECT 'CARDIOLOGIA', id_profesional
FROM certificados_profesionales
WHERE nombre = 'Dr. Alfredo Meza' AND registro = '12783';
