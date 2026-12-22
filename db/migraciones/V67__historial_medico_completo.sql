-- El historial médico muestra las consultas de todos los profesionales.
UPDATE permisos
SET descripcion = 'Abre e imprime todas las consultas, fichas, certificados y recetas de un paciente, de cualquier profesional'
WHERE codigo = 'historial_medico.ver';

UPDATE permisos
SET descripcion = 'Permiso especial: listado del día de otros profesionales'
WHERE codigo = 'consultorio.ver_todos';
