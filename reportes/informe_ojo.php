<?php

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/informes_ojo_service.php';
require_once __DIR__ . '/membrete_clinica.php';
require_once __DIR__ . '/ojo_html.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}

$permisoReporte = 'reportes.ojo.imprimir';
$id = $_POST['id'] ?? null;
$ids = $_POST['ids'] ?? [];
include __DIR__ . '/../backend/header_pacientes.php';
$identidad = requerirAutenticacion($conexion, $permisoReporte);

$configuracion = configurarFuentesInforme([
    'mode' => 'utf-8',
    'format' => 'Letter',
    'margin_top' => 4,
    'margin_right' => 18,
    'margin_bottom' => 15,
    'margin_left' => 18,
]);
$fuentesWindows = 'C:/Windows/Fonts';
if (isset($configuracion['fontdata']) && is_file($fuentesWindows . '/BKANT.TTF')) {
    $configuracion['fontdata']['bookantiqua'] = [
        'R' => 'BKANT.TTF', 'B' => 'ANTQUAB.TTF',
        'I' => 'ANTQUAI.TTF', 'BI' => 'ANTQUABI.TTF',
    ];
}

$mpdf = new \Mpdf\Mpdf($configuracion);
$mpdf->SetTitle('Informes de agudeza visual');
$mpdf->SetAuthor('Clínica Médica Florentín');
$mpdf->WriteHTML(estilosInformeOjo());
$membrete = membreteClinicaHtml();

foreach ($pacientes as $indice => $paciente) {
    if ($indice > 0) $mpdf->AddPage();
    $resultado = obtenerOCrearResultadoOjo(
        $conexion,
        (int) $paciente['id_paciente'],
        (int) $identidad['id_usuario']
    );
    $mpdf->WriteHTML($membrete . informeAgudezaVisualHtml($paciente, $resultado));
}

$mpdf->Output('Informes_Agudeza_Visual.pdf', 'I');
