-- Edición de los resultados del INFORME LAB.
INSERT INTO permisos (codigo, nombre, descripcion, activo)
VALUES ('reportes.lab.editar', 'Editar informes de laboratorio',
        'Carga y corrige los resultados de los informes de laboratorio de postulantes', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE rol.codigo IN ('ADMIN', 'PROFESIONAL')
  AND permiso.codigo = 'reportes.lab.editar';
