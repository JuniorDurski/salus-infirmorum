-- Roles del consultorio: encargado de agendamientos y profesional, y sus permisos.

INSERT INTO permisos (codigo, nombre, descripcion, activo) VALUES
    ('agendamientos.todos', 'Ver la agenda de todos los profesionales',
     'Sin este permiso, cada persona ve y agenda solamente lo suyo, sin los turnos sin asignar', 1),
    ('consultorio.pacientes', 'Consultar pacientes del consultorio',
     'Busca pacientes y ve sus datos. No exporta ni abre los módulos de postulantes', 1),
    ('pacientes.crear', 'Crear pacientes al agendar',
     'Da de alta un paciente desde la ventana de agendamiento. No permite editarlo después', 1),
    ('pacientes.datos_basicos', 'Corregir datos básicos de pacientes',
     'Cambia nombre, documento, nacimiento, sexo y país aunque figuren en el sistema o en el padrón', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

UPDATE permisos SET descripcion = 'Consulta el calendario. Sin "Ver la agenda de todos los profesionales", solo el propio'
WHERE codigo = 'agendamientos.ver';

INSERT INTO roles (codigo, nombre, descripcion, activo) VALUES
    ('AGENDAMIENTO', 'Encargado de agendamientos',
     'Administra la agenda de todos los profesionales y consulta pacientes', 1),
    ('PROFESIONAL_CONSULTORIO', 'Profesional de consultorio',
     'Atiende en consultorio, maneja su propia agenda y consulta pacientes', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE (rol.codigo IN ('AGENDAMIENTO', 'PROFESIONAL_CONSULTORIO') AND permiso.codigo IN (
        'agendamientos.ver', 'agendamientos.editar', 'agendamientos.entrada',
        'consultorio.pacientes', 'pacientes.crear', 'perfil.editar', 'menu.perfil',
        'menu.consultorio', 'menu.consultorio.pacientes', 'menu.consultorio.agendamiento'))
   OR (rol.codigo = 'AGENDAMIENTO' AND permiso.codigo = 'agendamientos.todos')
   OR (rol.codigo = 'PROFESIONAL_CONSULTORIO' AND permiso.codigo IN (
        'consultorio.atender', 'consultorio.rectificar', 'historial_medico.ver', 'menu.consultorio.consultorio'))
   -- El profesional que ya existía también maneja su propia agenda.
   OR (rol.codigo = 'PROFESIONAL' AND permiso.codigo IN (
        'agendamientos.editar', 'agendamientos.entrada', 'consultorio.pacientes', 'pacientes.crear'))
   OR (rol.codigo = 'ADMIN' AND permiso.codigo IN (
        'agendamientos.todos', 'consultorio.pacientes', 'pacientes.crear', 'pacientes.datos_basicos'));

-- Los demás roles que ya administraban la agenda siguen viéndola completa.
INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT DISTINCT actual.id_rol, nuevo.id_permiso
FROM rol_permisos actual
INNER JOIN permisos permiso ON permiso.id_permiso = actual.id_permiso
INNER JOIN roles rol ON rol.id_rol = actual.id_rol
CROSS JOIN permisos nuevo
WHERE permiso.codigo IN ('agendamientos.editar', 'agendamientos.entrada', 'consultorio.ver_todos')
  AND rol.codigo NOT IN ('PROFESIONAL', 'PROFESIONAL_CONSULTORIO')
  AND nuevo.codigo = 'agendamientos.todos';
