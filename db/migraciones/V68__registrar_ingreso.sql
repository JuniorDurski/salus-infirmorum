-- "Registrar ingreso" es una consulta sin agendar; la llegada es la de un turno.
UPDATE permisos
SET nombre = 'Registrar ingreso de pacientes',
    descripcion = 'Registra la llegada a un turno o el ingreso de un paciente sin agendamiento previo'
WHERE codigo = 'agendamientos.entrada';
