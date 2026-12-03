-- Informes ECO: cantidad ilimitada de imágenes por estudio.
-- Las rutas pasan de las columnas fijas imagen_1/imagen_2 a una lista JSON ordenada
-- (la primera es la que reemplaza la carga por lote). Se conservan las ya cargadas.
ALTER TABLE postulantes_informes_eco
    ADD COLUMN imagenes LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '[]' AFTER resultados,
    ADD CONSTRAINT ck_informe_eco_imagenes CHECK (JSON_VALID(imagenes));

UPDATE postulantes_informes_eco
SET imagenes = CASE
    WHEN NULLIF(imagen_1, '') IS NOT NULL AND NULLIF(imagen_2, '') IS NOT NULL THEN JSON_ARRAY(imagen_1, imagen_2)
    WHEN NULLIF(imagen_1, '') IS NOT NULL THEN JSON_ARRAY(imagen_1)
    WHEN NULLIF(imagen_2, '') IS NOT NULL THEN JSON_ARRAY(imagen_2)
    ELSE JSON_ARRAY()
END;

ALTER TABLE postulantes_informes_eco
    DROP COLUMN imagen_1,
    DROP COLUMN imagen_2;
