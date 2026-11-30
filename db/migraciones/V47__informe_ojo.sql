-- Informes de oftalmología: certificación e informe de agudeza visual.
INSERT INTO permisos (codigo, nombre, descripcion, activo) VALUES
    ('reportes.ojo.imprimir', 'Imprimir informes de oftalmología',
     'Busca postulantes y genera certificaciones oftalmológicas e informes de agudeza visual', 1),
    ('menu.postulantes.ojo', 'Ver menú INFORMES OJO',
     'Permite visualizar el módulo INFORMES OJO dentro de POSTULANTES', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT INTO menus
    (id_menu_padre, id_permiso, codigo, etiqueta, url, icono, orden, visible_todos, activo)
SELECT padre.id_menu, permiso.id_permiso, 'postulantes.ojo', 'INFORMES OJO',
       'informe_ojo.php', 'ojo', 88, 0, 1
FROM menus padre
INNER JOIN permisos permiso ON permiso.codigo = 'menu.postulantes.ojo'
WHERE padre.codigo = 'postulantes'
ON DUPLICATE KEY UPDATE
    id_menu_padre = VALUES(id_menu_padre), id_permiso = VALUES(id_permiso),
    etiqueta = VALUES(etiqueta), url = VALUES(url), icono = VALUES(icono),
    orden = VALUES(orden), visible_todos = 0, activo = 1;

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE rol.codigo IN ('ADMIN', 'PROFESIONAL')
  AND permiso.codigo IN ('reportes.ojo.imprimir', 'menu.postulantes.ojo');

INSERT INTO roles (codigo, nombre, descripcion, activo)
VALUES ('INFO_OJO_POSTULANTES', 'Informe Ojo - Postulantes',
        'Ve e imprime informes oftalmológicos de postulantes', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
INNER JOIN permisos permiso ON permiso.codigo IN (
    'menu.postulantes',
    'menu.postulantes.ojo',
    'reportes.ojo.imprimir',
    'pacientes.ver',
    'escuelas.ver'
)
WHERE rol.codigo = 'INFO_OJO_POSTULANTES';
