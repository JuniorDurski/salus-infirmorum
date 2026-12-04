-- Informe de inspección ginecológica para postulantes (texto fijo, como RX).
-- El enrutador reportes/index_ginecologia.php permite un diseño por escuela.
INSERT INTO permisos (codigo, nombre, descripcion, activo) VALUES
    ('reportes.ginecologia.imprimir', 'Imprimir informes de ginecología',
     'Busca postulantes y genera informes de inspección ginecológica individuales o masivos', 1),
    ('menu.postulantes.ginecologia', 'Ver menú INFORME GINECO',
     'Permite visualizar el módulo INFORME GINECO dentro de POSTULANTES', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT INTO menus
    (id_menu_padre, id_permiso, codigo, etiqueta, url, icono, orden, visible_todos, activo)
SELECT padre.id_menu, permiso.id_permiso, 'postulantes.ginecologia', 'INFORME GINECO',
       'informe_ginecologia.php', 'femenino', 89, 0, 1
FROM menus padre
INNER JOIN permisos permiso ON permiso.codigo = 'menu.postulantes.ginecologia'
WHERE padre.codigo = 'postulantes'
ON DUPLICATE KEY UPDATE
    id_menu_padre = VALUES(id_menu_padre), id_permiso = VALUES(id_permiso),
    etiqueta = VALUES(etiqueta), url = VALUES(url), icono = VALUES(icono),
    orden = VALUES(orden), visible_todos = 0, activo = 1;

-- Acceso inicial para administradores y profesionales.
INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE rol.codigo IN ('ADMIN', 'PROFESIONAL')
  AND permiso.codigo IN ('reportes.ginecologia.imprimir', 'menu.postulantes.ginecologia');

-- Rol específico para la persona encargada de los informes ginecológicos.
INSERT INTO roles (codigo, nombre, descripcion, activo)
VALUES ('INFO_GINECO_POSTULANTES', 'Informe Gineco - Postulantes',
        'Ve e imprime informes ginecológicos de postulantes', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
INNER JOIN permisos permiso ON permiso.codigo IN (
    'menu.postulantes',
    'menu.postulantes.ginecologia',
    'reportes.ginecologia.imprimir',
    'pacientes.ver',
    'escuelas.ver'
)
WHERE rol.codigo = 'INFO_GINECO_POSTULANTES';
