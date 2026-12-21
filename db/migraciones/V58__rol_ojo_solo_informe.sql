-- El rol de ojo accede únicamente a INFORMES OJO. pacientes.ver y escuelas.ver también
-- abrían por URL postulantes, arreadores, pagos, exportación y escuelas; la búsqueda y el
-- filtro de escuelas del informe ahora se habilitan con reportes.ojo.imprimir.
DELETE rp
FROM rol_permisos rp
INNER JOIN roles r ON r.id_rol = rp.id_rol
INNER JOIN permisos p ON p.id_permiso = rp.id_permiso
WHERE r.codigo = 'INFO_OJO_POSTULANTES'
  AND p.codigo IN ('pacientes.ver', 'escuelas.ver');
