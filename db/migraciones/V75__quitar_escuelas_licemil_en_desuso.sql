-- LICEMIL | CARDENAS y LICEMIL | SANTOS no se usan: queda solo LICEMIL.
-- Se eliminan junto con sus convenios sin postulantes (los PARTICULAR en 0 de V70).
-- Si en alguna instalación tuvieran postulantes, atenciones o imágenes, no se tocan.
DELETE ae
FROM postulantes_arreador_escuela ae
INNER JOIN escuelas e ON e.id_escuela = ae.id_escuela
WHERE e.nombre IN ('LICEMIL | CARDENAS', 'LICEMIL | SANTOS')
  AND NOT EXISTS (SELECT 1 FROM postulantes_arreador_postulante ap
                  WHERE ap.id_arreador_escuela = ae.id_arreador_escuela);

DELETE e
FROM escuelas e
WHERE e.nombre IN ('LICEMIL | CARDENAS', 'LICEMIL | SANTOS')
  AND NOT EXISTS (SELECT 1 FROM postulantes_arreador_escuela ae WHERE ae.id_escuela = e.id_escuela)
  AND NOT EXISTS (SELECT 1 FROM postulantes_asignar_atencion_escuelas aa WHERE aa.id_escuela = e.id_escuela)
  AND NOT EXISTS (SELECT 1 FROM escuelas_imagenes_eco ie WHERE ie.id_escuela = e.id_escuela);
