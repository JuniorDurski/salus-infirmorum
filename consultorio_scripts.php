<?php

/*
 * Scripts comunes de las pantallas del consultorio. Incluir después de menu.php.
 * Los permisos solo deciden qué se muestra: el backend los valida siempre.
 */

$permisosConsultorio = [];
foreach ([
    'pacientes.editar', 'pacientes.crear', 'pacientes.datos_basicos', 'agendamientos.ver', 'agendamientos.editar', 'agendamientos.entrada', 'historial_medico.ver',
    'consultorio.atender', 'consultorio.ver_todos', 'consultorio.rectificar', 'consultorio.recetas.fecha',
] as $permisoConsultorio) {
    $permisosConsultorio[$permisoConsultorio] = tienePermiso($usuarioAutenticado, $permisoConsultorio);
}
?>
<script>
window.CONSULTORIO = <?= json_encode([
    'hoy' => date('Y-m-d'),
    'id_usuario' => (int) $usuarioAutenticado['id_usuario'],
    'permisos' => $permisosConsultorio,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
</script>
<?php foreach (['consultorio.js', 'consultorio_documentos.js'] as $scriptConsultorio): ?>
<script src="assets/js/<?= $scriptConsultorio ?>?v=<?= (int) @filemtime(__DIR__ . '/assets/js/' . $scriptConsultorio) ?>"></script>
<?php endforeach; ?>
