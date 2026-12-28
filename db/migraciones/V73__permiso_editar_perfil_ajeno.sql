-- Editar el perfil de otra persona pasa a depender de un permiso y no del rol.
INSERT INTO permisos (codigo, nombre, descripcion, activo) VALUES
    ('usuarios.perfil.editar', 'Editar el perfil de otros usuarios',
     'Cambia los datos, la firma y los sellos de otra persona. Sin este permiso, cada uno edita solo el suyo', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE rol.codigo = 'ADMIN' AND permiso.codigo = 'usuarios.perfil.editar';
