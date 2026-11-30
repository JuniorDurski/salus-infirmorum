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

$tipo = (string) ($_POST['tipo'] ?? '');
if (!in_array($tipo, ['certificacion', 'agudeza'], true)) exit('Documento oftalmológico no válido');

$permisoReporte = 'reportes.ojo.imprimir';
$id = $_POST['id'] ?? null;
$ids = $_POST['ids'] ?? [];
include __DIR__ . '/../backend/header_pacientes.php';
$identidad = requerirAutenticacion($conexion, $permisoReporte);

$listaIds = array_map(static fn(array $paciente): int => (int) $paciente['id_paciente'], $pacientes);
$marcas = implode(',', array_fill(0, count($listaIds), '?'));
$stmt = $conexion->prepare(
    "SELECT id_paciente, DATE_FORMAT(fecha_nacimiento, '%d/%m/%Y') AS nacimiento
     FROM pacientes WHERE id_paciente IN ({$marcas})"
);
$stmt->bind_param(str_repeat('i', count($listaIds)), ...$listaIds);
$stmt->execute();
$nacimientos = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
    $nacimientos[(int) $fila['id_paciente']] = (string) ($fila['nacimiento'] ?? '');
}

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
$mpdf->SetTitle($tipo === 'agudeza' ? 'Informes de agudeza visual' : 'Certificaciones oftalmológicas');
$mpdf->SetAuthor('Clínica Médica Florentín');
$mpdf->WriteHTML(estilosInformeOjo());
$membrete = membreteClinicaHtml();

foreach ($pacientes as $indice => $paciente) {
    if ($indice > 0) $mpdf->AddPage();
    $paciente['nacimiento'] = $nacimientos[(int) $paciente['id_paciente']] ?? '';
    $resultado = obtenerOCrearResultadoOjo(
        $conexion,
        (int) $paciente['id_paciente'],
        (int) $identidad['id_usuario']
    );
    $contenido = $tipo === 'agudeza'
        ? informeAgudezaVisualHtml($paciente, $resultado)
        : certificacionOftalmologicaHtml($paciente, $resultado);
    $mpdf->WriteHTML($membrete . $contenido);
}

$archivo = $tipo === 'agudeza' ? 'Informes_Agudeza_Visual.pdf' : 'Certificaciones_Oftalmologicas.pdf';
$mpdf->Output($archivo, 'I');
