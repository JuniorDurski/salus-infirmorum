<?php

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/informes_odonto_service.php';
require_once __DIR__ . '/membrete_clinica.php';
require_once __DIR__ . '/odonto_html.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}

$tipo = (string) ($_POST['tipo'] ?? '');
if (!in_array($tipo, ['informe', 'ficha'], true)) exit('Documento odontológico no válido');

$permisoReporte = 'reportes.odonto.imprimir';
$id = $_POST['id'] ?? null;
$ids = $_POST['ids'] ?? [];
include __DIR__ . '/../backend/header_pacientes.php';

$guardados = [];
$listaIds = array_map(static fn(array $paciente): int => (int) $paciente['id_paciente'], $pacientes);
$marcas = implode(',', array_fill(0, count($listaIds), '?'));
$stmt = $conexion->prepare(
    "SELECT id_postulante, resultados
     FROM postulantes_informes_odonto
     WHERE id_postulante IN ({$marcas})"
);
$stmt->bind_param(str_repeat('i', count($listaIds)), ...$listaIds);
$stmt->execute();
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
    $decodificado = json_decode((string) $fila['resultados'], true);
    if (is_array($decodificado)) $guardados[(int) $fila['id_postulante']] = $decodificado;
}

$configuracion = configurarFuentesInforme([
    'mode' => 'utf-8',
    'format' => 'legal',
    'margin_top' => 4,
    'margin_right' => 15,
    'margin_bottom' => 15,
    'margin_left' => 15,
]);
$mpdf = new \Mpdf\Mpdf($configuracion);
$mpdf->SetTitle($tipo === 'ficha' ? 'Fichas odontológicas' : 'Informes odontológicos');
$mpdf->SetAuthor('Clínica Médica Florentín');
$mpdf->WriteHTML(estilosInformeOdonto());

$membrete = membreteClinicaHtml();
$odontograma = str_replace('\\', '/', dirname(__DIR__) . '/images/odontograma.jpg');
foreach ($pacientes as $indice => $paciente) {
    if ($indice > 0) $mpdf->AddPage();
    $valoresGuardados = $guardados[(int) $paciente['id_paciente']] ?? [];
    if ($tipo === 'ficha') {
        $campos = camposFichaOdonto($valoresGuardados);
        $contenido = fichaOdontologicaHtml($paciente, $campos, $odontograma);
    } else {
        $contenido = informePanoramicoOdontoHtml(
            $paciente,
            resultadoInformePanoramicoOdonto($valoresGuardados)
        );
    }
    $mpdf->WriteHTML($membrete . $contenido);
}

$archivo = $tipo === 'ficha' ? 'Fichas_Odontologicas.pdf' : 'Odonto_Informes.pdf';
$mpdf->Output($archivo, 'I');
