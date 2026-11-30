-- Resultados oftalmológicos editables y consolidación JSON de la ficha Odonto.
ALTER TABLE postulantes_informes_odonto
    ADD COLUMN resultados JSON NULL AFTER id_postulante;

UPDATE postulantes_informes_odonto
SET resultados = JSON_OBJECT(
    'caries', caries,
    'diente_extraer', diente_extraer,
    'protesis_fija', protesis_fija,
    'otros', otros
);

ALTER TABLE postulantes_informes_odonto
    MODIFY COLUMN resultados JSON NOT NULL,
    DROP COLUMN caries,
    DROP COLUMN diente_extraer,
    DROP COLUMN protesis_fija,
    DROP COLUMN otros;

CREATE TABLE postulantes_informes_ojo (
    id_informe_ojo BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_postulante INT UNSIGNED NOT NULL,
    resultados JSON NOT NULL,
    actualizado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_informe_ojo),
    UNIQUE KEY uk_postulante_informe_ojo (id_postulante),
    CONSTRAINT fk_informe_ojo_postulante
        FOREIGN KEY (id_postulante) REFERENCES pacientes (id_paciente),
    CONSTRAINT fk_informe_ojo_actualizado_por
        FOREIGN KEY (actualizado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT ck_informe_ojo_resultados CHECK (JSON_VALID(resultados))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permisos (codigo, nombre, descripcion, activo)
VALUES ('reportes.ojo.editar', 'Editar informes de oftalmología',
        'Edita y guarda todos los resultados de los informes oftalmológicos', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE rol.codigo IN ('ADMIN', 'PROFESIONAL', 'INFO_OJO_POSTULANTES')
  AND permiso.codigo = 'reportes.ojo.editar';
