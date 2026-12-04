<?php

/*
 * Informe de inspección ginecológica (modelo doc/informe ginecologia.docx).
 * Texto fijo, igual que RX: solo cambian los datos de la postulante.
 * Para un diseño distinto por escuela, crear otro archivo y apuntarlo en index_ginecologia.php.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/membrete_clinica.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}

$permisoReporte = 'reportes.ginecologia.imprimir';
$id = $_POST['id'] ?? null;
$ids = $_POST['ids'] ?? [];

include __DIR__ . '/../backend/header_pacientes.php';

$configuracion = configurarFuentesInforme([
    'mode' => 'utf-8',
    'format' => 'legal',
    'margin_top' => 4,
    'margin_right' => 23.5,
    'margin_bottom' => 5,
    'margin_left' => 23.5,
]);

$mpdf = new \Mpdf\Mpdf($configuracion);
$mpdf->SetTitle('Informes ginecológicos');
$mpdf->SetAuthor('Clínica Médica Florentín');

$membrete = membreteClinicaHtml();
// Estilos del Word: «Título 1» y «Título 2» en Cambria azul, datos en Calibri negrita 12 pt
// con interlineado 1,74 y valores alineados a 3" (76,2 mm), texto independiente en Calibri 10 pt.
$mpdf->WriteHTML('
<style>
    body { color: #000; font-family: calibri, freesans, sans-serif; font-size: 10pt; }
    .gin-title { color: #365F91; font-family: wincambria, freeserif, serif; font-size: 16pt; margin: 4mm 0 6mm; text-decoration: underline; }
    .gin-patient { border-collapse: collapse; font-family: calibri, freesans, sans-serif; font-size: 12pt; font-weight: bold; margin-left: 1.8mm; table-layout: fixed; width: 100%; }
    .gin-patient td { height: 7.4mm; padding: 0; vertical-align: middle; }
    .gin-patient-label { width: 74.4mm; white-space: nowrap; }
    .gin-heading { color: #365F91; font-family: wincambria, freeserif, serif; font-size: 13pt; margin: 0; }
    .gin-text { font-size: 10pt; line-height: 1.2; margin: 0; text-align: justify; }
    .gin-gap-2 { height: 9mm; }
    .gin-gap-1 { height: 4.5mm; }
</style>', \Mpdf\HTMLParserMode::HEADER_CSS);

foreach ($pacientes as $indice => $paciente) {
    if ($indice > 0) {
        $mpdf->AddPage();
    }

    $e = static fn ($valor): string => htmlspecialchars(trim((string) $valor), ENT_QUOTES, 'UTF-8');
    // El modelo muestra la fecha del informe con guiones y la de nacimiento con barras.
    $fecha = $e(str_replace('/', '-', (string) $paciente['fecha']));
    $filas = [
        ['FECHA:', $fecha],
        ['NOMBRE Y APELLIDO :', $e($paciente['nombre'])],
        ['NÚMERO DE CÉDULA :', $e($paciente['ci'])],
        ['FECHA DE NACIMIENTO:', $e($paciente['fecha_nacimiento'] ?? '')],
        ['EDAD:', $e($paciente['edad'])],
    ];
    $datos = '';
    foreach ($filas as [$etiqueta, $valor]) {
        $datos .= '<tr><td class="gin-patient-label" width="74.4mm">' . $etiqueta . '</td><td>' . $valor . '</td></tr>';
    }

    $mpdf->WriteHTML($membrete . '
        <div class="gin-title">INSPECCION GINECOLOGICA</div>
        <table class="gin-patient">' . $datos . '</table>
        <div class="gin-gap-2"></div>
        <p class="gin-heading">ESTUDIOS POR IMÁGENES ECOGRAFIA GINECOLOGICA NORMAL DENTRO DEL PARAMETRO</p>
        <div class="gin-gap-2"></div>
        <p class="gin-text">ANTE LA EVALUACIÓN Y EXPLORACIÓN FÍSICA SE DESCARTA PATOLOGÍA GINECOLOGICA, LA PACIENTE EN EL MOMENTO DE LA INSPECCION GOZA DE BUENA SALUD, AL EXAMEN CLINICO GINECOLOGICO NO PRESENTA IMPEDIMENTO ALGUNO, SALVO EXISTIESE PATOLOGIA NO DETECTABLE POR EVALUACION CLINICA.</p>
        <div class="gin-gap-1"></div>
        <p class="gin-heading">LA PACIENTE NO CUENTA CON CONTRAINDICACIONES PARA REALIZAR ACTIVIDADES FÍSICAS.</p>
        <div class="gin-gap-2"></div>
        <p class="gin-heading">SIN CONDUCTA AL MOMENTO DE LA EVALUACIÓN.</p>', \Mpdf\HTMLParserMode::HTML_BODY);
}

$mpdf->Output('Informes_Ginecologia.pdf', 'I');
