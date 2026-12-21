-- CONSULTORIO: permisos administrativos y clínicos por separado, y sus menús.

INSERT INTO permisos (codigo, nombre, descripcion, activo) VALUES
    -- Administrativos
    ('agendamientos.ver', 'Ver agendamientos',
     'Consulta el calendario. Sin permisos de edición, un profesional ve solamente los suyos', 1),
    ('agendamientos.editar', 'Administrar agendamientos',
     'Crea, edita, confirma, reagenda y cancela agendamientos', 1),
    ('agendamientos.entrada', 'Registrar entrada de pacientes',
     'Registra la llegada de un paciente, con o sin agendamiento previo', 1),
    ('agendamiento_estados.ver', 'Ver estados de agendamiento', 'Consulta el catálogo de estados', 1),
    ('agendamiento_estados.editar', 'Administrar estados de agendamiento',
     'Alta y edición de estados; los esenciales conservan su código', 1),
    ('especialidades.ver', 'Ver especialidades', 'Consulta el catálogo de especialidades médicas', 1),
    ('especialidades.editar', 'Administrar especialidades', 'Alta, edición y activación de especialidades', 1),
    ('certificado_plantillas.ver', 'Ver plantillas de certificados',
     'Consulta las plantillas de certificados y constancias del consultorio', 1),
    ('certificado_plantillas.editar', 'Administrar plantillas de certificados',
     'Alta, edición y activación de plantillas de certificados y constancias', 1),
    -- Clínicos
    ('consultorio.atender', 'Atender pacientes en consultorio',
     'Quien lo tiene figura como profesional: inicia y finaliza consultas y emite fichas, certificados y recetas', 1),
    ('consultorio.ver_todos', 'Ver consultas de todos los profesionales',
     'Permiso especial: listado del día e historial médico de consultas de otros profesionales', 1),
    ('consultorio.rectificar', 'Rectificar consultas finalizadas',
     'Corrige documentos de sus consultas finalizadas; conserva la versión original y el motivo', 1),
    ('consultorio.recetas.fecha', 'Cambiar fecha de emisión de recetas',
     'Permite editar la fecha de emisión, que por defecto es el día actual', 1),
    ('historial_medico.ver', 'Ver historial médico',
     'Abre e imprime consultas, fichas, certificados y recetas de un paciente', 1),
    -- Menús
    ('menu.consultorio', 'Ver menú CONSULTORIO', 'Permite visualizar el menú consultorio', 1),
    ('menu.consultorio.agendamiento', 'Ver menú AGENDAMIENTO', 'Permite visualizar el calendario de agendamientos', 1),
    ('menu.consultorio.consultorio', 'Ver menú CONSULTORIO (atención)', 'Permite visualizar la atención del día', 1),
    ('menu.referenciales.especialidades', 'Ver menú ESPECIALIDADES', 'Permite visualizar el menú referenciales.especialidades', 1),
    ('menu.referenciales.agendamiento_estados', 'Ver menú ESTADOS DE AGENDAMIENTO', 'Permite visualizar el menú referenciales.agendamiento_estados', 1),
    ('menu.referenciales.certificado_plantillas', 'Ver menú PLANTILLAS DE CERTIFICADOS', 'Permite visualizar el menú referenciales.certificado_plantillas', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT INTO menus
    (id_menu_padre, id_permiso, codigo, etiqueta, url, icono, orden, visible_todos, activo)
SELECT NULL, permiso.id_permiso, 'consultorio', 'CONSULTORIO', NULL, 'estetoscopio', 20, 0, 1
FROM permisos permiso WHERE permiso.codigo = 'menu.consultorio'
ON DUPLICATE KEY UPDATE
    id_permiso = VALUES(id_permiso), etiqueta = VALUES(etiqueta), icono = VALUES(icono),
    orden = VALUES(orden), activo = 1;

-- PACIENTES ya existía como módulo suelto e inactivo: se muda adentro de CONSULTORIO
-- y conserva su permiso, así los roles que lo tenían no pierden el acceso.
UPDATE permisos
SET codigo = 'menu.consultorio.pacientes', nombre = 'Ver menú PACIENTES',
    descripcion = 'Permite visualizar el menú consultorio.pacientes', activo = 1
WHERE codigo = 'menu.pacientes';

UPDATE menus hijo
INNER JOIN menus padre ON padre.codigo = 'consultorio'
INNER JOIN permisos permiso ON permiso.codigo = 'menu.consultorio.pacientes'
SET hijo.codigo = 'consultorio.pacientes', hijo.id_menu_padre = padre.id_menu,
    hijo.id_permiso = permiso.id_permiso, hijo.etiqueta = 'PACIENTES', hijo.url = 'pacientes.php',
    hijo.icono = 'paciente', hijo.orden = 10, hijo.visible_todos = 0, hijo.activo = 1
WHERE hijo.codigo = 'pacientes';

INSERT INTO menus
    (id_menu_padre, id_permiso, codigo, etiqueta, url, icono, orden, visible_todos, activo)
SELECT padre.id_menu, permiso.id_permiso, nuevo.codigo, nuevo.etiqueta, nuevo.url, nuevo.icono, nuevo.orden, 0, 1
FROM (
    SELECT 'consultorio' AS padre, 'consultorio.agendamiento' AS codigo, 'AGENDAMIENTO' AS etiqueta,
           'agendamiento.php' AS url, 'calendario' AS icono, 20 AS orden
    UNION ALL SELECT 'consultorio', 'consultorio.consultorio', 'CONSULTORIO', 'consultorio.php', 'estetoscopio', 30
    UNION ALL SELECT 'referenciales', 'referenciales.especialidades', 'ESPECIALIDADES', 'especialidades.php', 'estetoscopio', 30
    UNION ALL SELECT 'referenciales', 'referenciales.agendamiento_estados', 'ESTADOS DE AGENDAMIENTO', 'agendamiento_estados.php', 'etiqueta', 40
    UNION ALL SELECT 'referenciales', 'referenciales.certificado_plantillas', 'PLANTILLAS DE CERTIFICADOS', 'certificado_plantillas.php', 'documento', 50
) nuevo
INNER JOIN menus padre ON padre.codigo = nuevo.padre
INNER JOIN permisos permiso ON permiso.codigo = CONCAT('menu.', nuevo.codigo)
ON DUPLICATE KEY UPDATE
    id_menu_padre = VALUES(id_menu_padre), id_permiso = VALUES(id_permiso),
    etiqueta = VALUES(etiqueta), url = VALUES(url), icono = VALUES(icono),
    orden = VALUES(orden), visible_todos = 0, activo = 1;

-- ---------- Roles ----------
INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE rol.codigo = 'ADMIN'
  AND (permiso.codigo IN (
        'agendamientos.ver', 'agendamientos.editar', 'agendamientos.entrada',
        'agendamiento_estados.ver', 'agendamiento_estados.editar',
        'especialidades.ver', 'especialidades.editar',
        'certificado_plantillas.ver', 'certificado_plantillas.editar',
        'consultorio.atender', 'consultorio.ver_todos', 'consultorio.rectificar',
        'consultorio.recetas.fecha', 'historial_medico.ver', 'menu.referenciales',
        'menu.referenciales.especialidades', 'menu.referenciales.agendamiento_estados',
        'menu.referenciales.certificado_plantillas')
       OR permiso.codigo = 'menu.consultorio' OR permiso.codigo LIKE 'menu.consultorio.%');

-- Profesional: lo clínico, y el calendario en modo consulta.
INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE rol.codigo = 'PROFESIONAL'
  AND permiso.codigo IN (
        'agendamientos.ver', 'consultorio.atender', 'consultorio.rectificar', 'historial_medico.ver',
        'menu.consultorio', 'menu.consultorio.pacientes', 'menu.consultorio.agendamiento',
        'menu.consultorio.consultorio');

-- Recepción: lo administrativo, sin acceso a fichas, certificados, recetas ni historial.
INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE rol.codigo = 'RECEPCION'
  AND permiso.codigo IN (
        'agendamientos.ver', 'agendamientos.editar', 'agendamientos.entrada',
        'menu.consultorio', 'menu.consultorio.pacientes', 'menu.consultorio.agendamiento');
