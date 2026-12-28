-- Rol Administrador: todo lo del Super Administrador, salvo los módulos Permisos y Menús.
INSERT INTO roles (codigo, nombre, descripcion, activo) VALUES
    ('ADMINISTRADOR', 'Administrador', 'Acceso a todo el sistema, salvo los módulos Permisos y Menús', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT nuevo.id_rol, acceso.id_permiso
FROM roles nuevo
INNER JOIN roles superadmin ON superadmin.codigo = 'ADMIN'
INNER JOIN rol_permisos acceso ON acceso.id_rol = superadmin.id_rol
INNER JOIN permisos permiso ON permiso.id_permiso = acceso.id_permiso
WHERE nuevo.codigo = 'ADMINISTRADOR'
  AND permiso.codigo NOT IN (
        'seguridad.administrar', 'permisos.ver', 'permisos.editar', 'menus.ver', 'menus.editar',
        'menu.seguridad.permisos', 'menu.seguridad.menus');
