-- INFORME GINECO pasa a ser la sección CERTIFICADOS: inspección ginecológica, certificación
-- urológica, oftalmológica y por traumatología, y evaluaciones por especialidad.
-- Guarda solo lo que se editó en cada certificado (el texto sale de la plantilla).
CREATE TABLE postulantes_informes_certificados (
    id_informe_certificado BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_postulante INT UNSIGNED NOT NULL,
    certificado VARCHAR(40) NOT NULL,
    resultados JSON NOT NULL,
    actualizado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_informe_certificado),
    UNIQUE KEY uk_postulante_certificado (id_postulante, certificado),
    CONSTRAINT fk_informe_certificado_postulante
        FOREIGN KEY (id_postulante) REFERENCES pacientes (id_paciente),
    CONSTRAINT fk_informe_certificado_actualizado_por
        FOREIGN KEY (actualizado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT ck_informe_certificado_resultados CHECK (JSON_VALID(resultados))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La certificación oftalmológica se muda de INFORMES OJO: se conservan los textos que
-- alguien haya personalizado, convertidos a párrafos con el texto escapado.
INSERT INTO postulantes_informes_certificados
    (id_postulante, certificado, resultados, actualizado_por, creado_en, actualizado_en)
SELECT ojo.id_postulante, 'OFTALMOLOGICA',
       JSON_OBJECT('texto', CONCAT(
           '<p>', REPLACE(REPLACE(REPLACE(REPLACE(ojo.introduccion, '&', '&amp;'), '<', '&lt;'), '>', '&gt;'), '\n', '<br>'), '</p>',
           '<p>', REPLACE(REPLACE(REPLACE(REPLACE(ojo.conclusion, '&', '&amp;'), '<', '&lt;'), '>', '&gt;'), '\n', '<br>'), '</p>'
       )),
       ojo.actualizado_por, ojo.creado_en, ojo.actualizado_en
FROM (
    SELECT id_postulante, actualizado_por, creado_en, actualizado_en,
           JSON_UNQUOTE(JSON_EXTRACT(resultados, '$.certificacion_introduccion')) AS introduccion,
           JSON_UNQUOTE(JSON_EXTRACT(resultados, '$.certificacion_conclusion')) AS conclusion
    FROM postulantes_informes_ojo
) ojo
WHERE ojo.introduccion IS NOT NULL
  AND ojo.conclusion IS NOT NULL
  AND (ojo.introduccion <> 'Se certifica que el/la paciente ha sido evaluado/a en consulta oftalmológica completa en esta fecha, con la siguiente conclusión:'
       OR ojo.conclusion <> 'Los hallazgos obtenidos en la evaluación oftalmológica no evidencian alteraciones funcionales ni estructurales en el sistema visual. La agudeza visual, la integridad del segmento anterior, la presión intraocular y el fondo de ojo se encuentran dentro de los parámetros fisiológicos normales. No se identificaron signos de ametropías significativas, patologías retinianas, alteraciones del nervio óptico ni otras condiciones que comprometan la salud visual del paciente en la fecha de la evaluación.');

-- Mismos permisos, menú y rol que INFORME GINECO con su nuevo nombre: nadie pierde el acceso.
UPDATE permisos
SET codigo = 'reportes.certificados.imprimir', nombre = 'Imprimir certificados de postulantes',
    descripcion = 'Busca postulantes y genera certificados y evaluaciones por especialidad, individuales o masivos'
WHERE codigo = 'reportes.ginecologia.imprimir';

UPDATE permisos
SET codigo = 'menu.postulantes.certificados', nombre = 'Ver menú CERTIFICADOS',
    descripcion = 'Permite visualizar el módulo CERTIFICADOS dentro de POSTULANTES'
WHERE codigo = 'menu.postulantes.ginecologia';

INSERT INTO permisos (codigo, nombre, descripcion, activo)
VALUES ('reportes.certificados.editar', 'Editar certificados de postulantes',
        'Edita y guarda el texto y los hallazgos de los certificados por especialidad', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

UPDATE menus
SET codigo = 'postulantes.certificados', etiqueta = 'CERTIFICADOS', url = 'certificados.php', icono = 'titulo'
WHERE codigo = 'postulantes.ginecologia';

UPDATE roles
SET codigo = 'INFO_CERTIFICADOS_POSTULANTES', nombre = 'Certificados - Postulantes',
    descripcion = 'Ve, edita e imprime los certificados por especialidad de los postulantes'
WHERE codigo = 'INFO_GINECO_POSTULANTES';

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE rol.codigo IN ('ADMIN', 'PROFESIONAL', 'INFO_CERTIFICADOS_POSTULANTES')
  AND permiso.codigo = 'reportes.certificados.editar';
