-- Escuelas con nombre único.
-- Había escuelas repetidas (DISERSANFA con id 7 y 17). Por cada nombre repetido se
-- conserva la más usada (activa primero, luego más convenios/postulantes/asignaciones,
-- y ante empate la de id menor); sus referencias pasan a ella y las demás se eliminan.
-- Después el nombre queda UNIQUE (la collation unicode_ci no distingue mayúsculas ni tildes).

CREATE TEMPORARY TABLE tmp_uso_escuelas AS
SELECT
    e.id_escuela,
    e.nombre,
    e.activo,
    (SELECT COUNT(*) FROM postulantes_arreador_escuela ae WHERE ae.id_escuela = e.id_escuela)
    + (SELECT COUNT(*)
       FROM postulantes_arreador_postulante ap
       JOIN postulantes_arreador_escuela ae ON ae.id_arreador_escuela = ap.id_arreador_escuela
       WHERE ae.id_escuela = e.id_escuela)
    + (SELECT COUNT(*) FROM postulantes_asignar_atencion_escuelas aa WHERE aa.id_escuela = e.id_escuela)
    AS usos
FROM escuelas e;

CREATE TEMPORARY TABLE tmp_rango_escuelas AS
SELECT
    id_escuela,
    nombre,
    ROW_NUMBER() OVER (PARTITION BY nombre ORDER BY activo DESC, usos DESC, id_escuela) AS rango
FROM tmp_uso_escuelas;

CREATE TEMPORARY TABLE tmp_ganadora_escuelas AS
SELECT nombre, id_escuela FROM tmp_rango_escuelas WHERE rango = 1;

-- id_vieja (la menos usada) -> id_nueva (la que se conserva).
CREATE TEMPORARY TABLE tmp_mapa_escuelas AS
SELECT r.id_escuela AS id_vieja, g.id_escuela AS id_nueva
FROM tmp_rango_escuelas r
JOIN tmp_ganadora_escuelas g ON g.nombre = r.nombre
WHERE r.rango > 1;

-- Convenios arreador-escuela.
UPDATE postulantes_arreador_escuela ae
JOIN tmp_mapa_escuelas m ON m.id_vieja = ae.id_escuela
SET ae.id_escuela = m.id_nueva;

-- Asignaciones de atención: se copian a la escuela conservada (sin duplicar) y se quitan las viejas.
INSERT IGNORE INTO postulantes_asignar_atencion_escuelas (id_asignar_atencion, id_escuela)
SELECT aa.id_asignar_atencion, m.id_nueva
FROM postulantes_asignar_atencion_escuelas aa
JOIN tmp_mapa_escuelas m ON m.id_vieja = aa.id_escuela;

DELETE aa
FROM postulantes_asignar_atencion_escuelas aa
JOIN tmp_mapa_escuelas m ON m.id_vieja = aa.id_escuela;

-- Escuelas repetidas.
DELETE e
FROM escuelas e
JOIN tmp_mapa_escuelas m ON m.id_vieja = e.id_escuela;

DROP TEMPORARY TABLE tmp_mapa_escuelas;
DROP TEMPORARY TABLE tmp_ganadora_escuelas;
DROP TEMPORARY TABLE tmp_rango_escuelas;
DROP TEMPORARY TABLE tmp_uso_escuelas;

ALTER TABLE escuelas
    DROP INDEX ix_escuelas_nombre,
    ADD UNIQUE KEY uk_escuelas_nombre (nombre);
