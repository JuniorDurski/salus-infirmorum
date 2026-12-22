<?php
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/seguridad.php';
require_once __DIR__ . '/../backend/laboratorio_catalogo.php';
require_once __DIR__ . '/impresion_por_escuela.php';
requerirAutenticacion($conexion, 'reportes.imprimir');

$grupos = agruparPorEscuela($conexion, array_map(static fn($informe) => "informe_{$informe}.php", INFORMES_LABORATORIO));

if (count($grupos) === 1) {
    // Una sola escuela: su informe sale directo.
    include __DIR__ . '/' . reset($grupos)['archivo'];
    exit;
}

set_time_limit(0);
$documentos = [];
foreach ($grupos as $grupo) {
    $documentos[] = pdfDeEscuela($conexion, $grupo['archivo'], $grupo['ids']);
}
unirPdf($documentos, 'Pacientes_Examenes.pdf');
