-- Convenio PARTICULAR para todas las escuelas, en el año en curso.
-- Se crea con orden de inicio 100 y todos los importes en 0; los valores reales se
-- cargan después editando el convenio. Los convenios PARTICULAR que ya existen no se tocan.

-- El cobro puede ser 0 mientras no se cargue la tarifa.
ALTER TABLE postulantes_arreador_escuela
    DROP CONSTRAINT ck_postulantes_arreador_escuela_montos;

ALTER TABLE postulantes_arreador_escuela
    ADD CONSTRAINT ck_postulantes_arreador_escuela_montos
        CHECK (
            monto_total_hombre >= 0
            AND monto_total_mujer >= 0
            AND comision_arreador >= 0
            AND comision_arreador <= monto_total_hombre
            AND comision_arreador <= monto_total_mujer
            AND monto_clinica >= 0
        );

INSERT INTO postulantes_arreadores (nombre, institucion)
SELECT 'PARTICULAR', 'PARTICULAR'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM postulantes_arreadores WHERE nombre = 'PARTICULAR');

INSERT INTO postulantes_arreador_escuela
    (id_arreador, id_escuela, anio, orden_inicio, monto_total_hombre, monto_total_mujer,
     comision_arreador, monto_clinica)
SELECT particular.id_arreador, e.id_escuela, YEAR(CURDATE()), 100, 0, 0, 0, 0
FROM escuelas e
CROSS JOIN (
    SELECT id_arreador FROM postulantes_arreadores
    WHERE nombre = 'PARTICULAR'
    ORDER BY activo DESC, id_arreador
    LIMIT 1
) particular
WHERE NOT EXISTS (
    SELECT 1
    FROM postulantes_arreador_escuela ae
    INNER JOIN postulantes_arreadores a ON a.id_arreador = ae.id_arreador
    WHERE ae.id_escuela = e.id_escuela
      AND ae.anio = YEAR(CURDATE())
      AND a.nombre = 'PARTICULAR'
);
