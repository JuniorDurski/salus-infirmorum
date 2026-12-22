<?php

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/membrete_clinica.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}

$permisoReporte = 'reportes.rx.imprimir';
$id = $_POST['id'] ?? null;
$ids = $_POST['ids'] ?? [];

include __DIR__ . '/../backend/header_pacientes.php';

$configuracion = [
    'mode' => 'utf-8',
    'format' => 'legal',
    'margin_top' => 4,
    'margin_right' => 23.5,
    'margin_bottom' => 5,
    'margin_left' => 23.5,
];

// Fuentes del membrete (Times, Calibri…) más la fuente manuscrita de la firma.
$configuracion = configurarFuentesInforme($configuracion);
$fuenteFirma = 'freeserif';
$rutaFuenteFirma = 'C:/Windows/Fonts/FRSCRIPT.TTF';
if (is_file($rutaFuenteFirma)) {
    if (!isset($configuracion['fontdata'])) {
        $variables = (new \Mpdf\Config\ConfigVariables())->getDefaults();
        $variablesFuentes = (new \Mpdf\Config\FontVariables())->getDefaults();
        $configuracion['fontDir'] = array_merge($variables['fontDir'], [dirname($rutaFuenteFirma)]);
        $configuracion['fontdata'] = $variablesFuentes['fontdata'];
    }
    $configuracion['fontdata']['frenchscriptmt'] = ['R' => basename($rutaFuenteFirma)];
    $fuenteFirma = 'frenchscriptmt';
}

$mpdf = new \Mpdf\Mpdf($configuracion);
$mpdf->SetTitle('Informes RX');
$mpdf->SetAuthor('Clínica Médica Florentín');

$membrete = membreteClinicaHtml();
$css = '
<style>
    body { color: #000; font-family: "Times New Roman", freeserif, serif; font-size: 10pt; }
    .rx-content { margin: 4mm 0 0; width: 100%; }
    .rx-patient { border-collapse: collapse; font-family: "Times New Roman", freeserif, serif; font-size: 12pt; line-height: 1.1; margin: 0; table-layout: fixed; width: 100%; }
    .rx-patient td { height: 6mm; padding: 0; vertical-align: middle; white-space: nowrap; }
    .rx-patient-label { width: 35%; }
    .rx-patient-separator { width: 3%; }
    .rx-patient-value { width: 17%; }
    .rx-patient-secondary-label { width: 9%; }
    .rx-patient-secondary-separator { width: 3%; }
    .rx-patient-secondary-value { width: 33%; }
    .rx-patient-rule { border-top: 0.25mm solid #000; margin: 1mm 0 0; width: 100%; }
    .rx-study-title { font-size: 14pt; font-weight: normal; margin: 19mm 0 11mm; text-align: center; }
    .rx-report-title { font-size: 11pt; font-weight: bold; margin: 0 0 5mm; text-decoration: underline; }
    .rx-findings { font-size: 11.5pt; font-style: italic; font-weight: bold; line-height: 1.25; margin: 0 0 0 9mm; padding-left: 4mm; }
    .rx-findings li { padding: 0 0 1mm 1.5mm; }
    .rx-lumbar { margin-top: 13mm; }
    .rx-lumbar-title, .rx-sinus-title { font-size: 14pt; margin: 0 0 7mm; text-align: center; }
    .rx-sinus { margin-top: 10mm; }
    .rx-signature { font-size: 10pt; line-height: 1.15; margin: 12mm 0 0; }
    .rx-signature-name { font-family: ' . $fuenteFirma . ', freeserif, serif; font-size: 26pt; line-height: 1; margin: 1mm 0 0; }
    .rx-registration { font-family: "Times New Roman", freeserif, serif; font-size: 12pt; margin: 1.5mm 0 0 9.5mm; }
    .rx-bottom-rule { border-top: 0.25mm solid #000; margin: 5mm 0 0; width: 100%; }
    .rx-disc-space { height: 8mm; }
</style>';

$mpdf->WriteHTML($css);

foreach ($pacientes as $indice => $paciente) {
    if ($indice > 0) {
        $mpdf->AddPage();
    }

    $nombre = htmlspecialchars((string) $paciente['nombre'], ENT_QUOTES, 'UTF-8');
    $fecha = htmlspecialchars((string) $paciente['fecha'], ENT_QUOTES, 'UTF-8');
    $edad = htmlspecialchars((string) $paciente['edad'], ENT_QUOTES, 'UTF-8');
    $documento = htmlspecialchars((string) $paciente['ci'], ENT_QUOTES, 'UTF-8');
    $etiquetaDocumento = etiquetaDocumento($paciente['ci'], 'CI', 'DOCUMENTO');
    $anchoEtiqueta = $etiquetaDocumento === 'CI' ? 9 : 18; // "DOCUMENTO" necesita más lugar.
    $codigo = htmlspecialchars(trim((string) ($paciente['codigo_paciente'] ?? '')), ENT_QUOTES, 'UTF-8');
    // Siempre hay código: el cargado a mano o el generado "NNN-ID".
    $celdaCodigo = '<td class="rx-patient-secondary-label" style="width:' . $anchoEtiqueta . '%;"><b>COD</b></td><td class="rx-patient-secondary-separator" width="3%">:</td><td class="rx-patient-secondary-value" style="width:' . (42 - $anchoEtiqueta) . '%;">' . $codigo . '</td>';

    $html = $membrete . '
        <div class="rx-content">
        <table class="rx-patient">
            <tr>
                <td class="rx-patient-label" width="35%"><b>NOMBRE&nbsp;Y&nbsp;APELLIDO</b></td>
                <td class="rx-patient-separator" width="3%">:</td>
                <td colspan="4" width="62%">' . $nombre . '</td>
            </tr>
            <tr>
                <td class="rx-patient-label" width="35%"><b>FECHA</b></td>
                <td class="rx-patient-separator" width="3%">:</td>
                <td class="rx-patient-value" width="17%">' . $fecha . '</td>
                ' . $celdaCodigo . '
            </tr>
            <tr>
                <td class="rx-patient-label" width="35%"><b>EDAD</b></td>
                <td class="rx-patient-separator" width="3%">:</td>
                <td class="rx-patient-value" width="17%">' . $edad . ' AÑOS</td>
                <td class="rx-patient-secondary-label" style="width:' . $anchoEtiqueta . '%;"><b>' . $etiquetaDocumento . '</b></td>
                <td class="rx-patient-secondary-separator" width="3%">:</td>
                <td class="rx-patient-secondary-value" style="width:' . (42 - $anchoEtiqueta) . '%;">' . $documento . '</td>
            </tr>
        </table>
        <div class="rx-patient-rule"></div>

        <div class="rx-study-title">RADIOGRAFÍA DE TÓRAX PA. Y LATERAL.</div>
        <div class="rx-report-title">INFORME RADIOLÓGICO:</div>

        <ul class="rx-findings">
            <li>Pulmones aireados, hilios simétricos, trama hiliar e hilio basal conservada.</li>
            <li>Índice cardiopulmonar conservado.</li>
            <li>Mediastino no ensanchado.</li>
            <li>Senos cardio y costofrénicos libres.</li>
            <li>Material de osteosíntesis a nivel de la clavícula derecha.</li>
        </ul>

        <div class="rx-lumbar">
            <div class="rx-lumbar-title">RADIOGRAFÍA DE COLUMNA LUMBO SACRA AP. LAT.</div>
            <ul class="rx-findings">
                <li>Alineación sagital y altura de los cuerpos vertebrales conservados.</li>
                <li>Mineralización ósea conservada.</li>
                <li>No se aprecian trazos de fractura.</li>
            </ul>
        </div>

        <div class="rx-sinus">
            <div class="rx-sinus-title">RADIOGRAFÍA DE SENOS PARANASALES.</div>
            <ul class="rx-findings">
                <li>Senos frontales bien aireados.</li>
                <li>Antros maxilares libres.</li>
                <li>Tabique nasal conservado.</li>
            </ul>
        </div>

        <div class="rx-signature">
            <div>Atte.</div>
            <div class="rx-signature-name">Dr. Andrés Marecos</div>
            <div class="rx-registration">R.P: 8136</div>
        </div>
        <div class="rx-bottom-rule"></div>
        <div class="rx-disc-space"></div>
        </div>';

    $mpdf->WriteHTML($html);
}

$pdf = $mpdf->Output('Informes_RX_ACADEMIL.pdf', $destinoPdf ?? 'I');
