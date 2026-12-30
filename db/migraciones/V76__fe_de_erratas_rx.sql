-- Médico informante que firma la fe de erratas de los informes RX.
INSERT IGNORE INTO certificados_profesionales (nombre, registro) VALUES ('Dr. Andrés Marecos', '8136');

-- IGNORE: si el certificado ya tiene predeterminado, se respeta.
INSERT IGNORE INTO certificados_profesionales_predeterminados (certificado, id_profesional)
SELECT 'RX_FE_DE_ERRATAS', id_profesional
FROM certificados_profesionales
WHERE nombre = 'Dr. Andrés Marecos' AND registro = '8136';
