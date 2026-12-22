<?php

/* Foto de un paciente. Se entrega solo con sesión: la carpeta uploads/pacientes no es pública. */

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/pacientes_service.php';

requerirAlgunPermiso($conexion, ['pacientes.ver', 'consultorio.pacientes', 'historial_medico.ver'], true);
$paciente = consultarFila($conexion, 'SELECT url_foto FROM pacientes WHERE id_paciente = ?', [(int) ($_GET['id'] ?? 0)]);
$archivo = archivoFotoPaciente($paciente['url_foto'] ?? null);
if ($archivo === null) {
    http_response_code(404);
    exit;
}
$tipos = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . $tipos[pathinfo($archivo, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize($archivo));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($archivo);
