-- Ergometría en los informes de cardiología: imágenes adjuntas (trazados del equipo) por informe.
-- Lista ordenada de rutas relativas dentro de uploads/informes_cardio/.
ALTER TABLE postulantes_informes_cardio
    ADD COLUMN imagenes JSON NULL AFTER resultados,
    ADD CONSTRAINT ck_informe_cardio_imagenes CHECK (imagenes IS NULL OR JSON_VALID(imagenes));
