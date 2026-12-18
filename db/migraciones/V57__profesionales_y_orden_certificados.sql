-- CERTIFICADOS pasa a estar debajo de RECIBOS (orden 45) en el menú POSTULANTES.
UPDATE menus SET orden = 46 WHERE codigo = 'postulantes.certificados';

-- Profesionales que firman, según sus sellos. Falta Ginecología (sin sello) y Traumatología
-- (el registro del sello no se lee): se cargan desde la pantalla Certificados.
INSERT IGNORE INTO certificados_profesionales (nombre, registro) VALUES
    ('Dra. Liz SantaCruz', '20.832'),
    ('Dra. Fernanda Ortiz Cano', '20.604'),
    ('Dra. Jessica Cáceres Jara', '18.521'),
    ('Dr. Franco E. Franco', '30.816'),
    ('Dra. Clara J. Adorno Salinas', '13.748');

-- IGNORE: si un certificado ya tiene predeterminado, se respeta.
INSERT IGNORE INTO certificados_profesionales_predeterminados (certificado, id_profesional)
SELECT sello.certificado, profesional.id_profesional
FROM (
    SELECT 'UROLOGICA' AS certificado, '20.832' AS registro
    UNION ALL SELECT 'OFTALMOLOGICA', '20.604'
    UNION ALL SELECT 'PEDIATRIA', '18.521'
    UNION ALL SELECT 'OTORRINOLARINGOLOGIA', '30.816'
    UNION ALL SELECT 'DERMATOLOGIA', '13.748'
) sello
INNER JOIN certificados_profesionales profesional ON profesional.registro = sello.registro;
