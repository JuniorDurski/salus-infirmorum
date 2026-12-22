<?php

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/informes_cardio_service.php';
require_once __DIR__ . '/../backend/informes_cardio_imagenes.php';
require_once __DIR__ . '/membrete_clinica.php';
require_once __DIR__ . '/informe_ergometria.php';
require_once __DIR__ . '/informe_ecocardio.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}

$plantilla = plantillaInformeCardio((string) ($_POST['estudio'] ?? ''));
if ($plantilla === null) exit('Estudio no válido');

$permisoReporte = 'reportes.cardio.imprimir';
$id = $_POST['id'] ?? null;
$ids = $_POST['ids'] ?? [];
include __DIR__ . '/../backend/header_pacientes.php';

if ($plantilla['sexo'] !== null) {
    $pacientes = array_values(array_filter(
        $pacientes,
        static fn(array $paciente): bool => $paciente['sexo'] === $plantilla['sexo']
    ));
}
if ($pacientes === []) exit('No hay postulantes compatibles con el estudio seleccionado');

$guardados = [];
$imagenesGuardadas = [];
$listaIds = array_map(static fn(array $paciente): int => (int) $paciente['id_paciente'], $pacientes);
$marcas = implode(',', array_fill(0, count($listaIds), '?'));
$stmt = $conexion->prepare(
    "SELECT id_postulante, resultados, imagenes
     FROM postulantes_informes_cardio
     WHERE codigo_estudio = ? AND id_postulante IN ({$marcas})"
);
$parametros = array_merge([$plantilla['codigo']], $listaIds);
$stmt->bind_param('s' . str_repeat('i', count($listaIds)), ...$parametros);
$stmt->execute();
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
    $decodificado = json_decode($fila['resultados'], true);
    if (is_array($decodificado)) $guardados[(int) $fila['id_postulante']] = $decodificado;
    $imagenesGuardadas[(int) $fila['id_postulante']] = imagenesInformeCardio($fila['imagenes']);
}

/** Contexto que usan las plantillas para generar valores: id, sexo, edad al registrarse y escuela. */
function contextoPacienteCardio(array $paciente): array
{
    return [
        'id' => (int) $paciente['id_paciente'],
        'sexo' => $paciente['sexo'],
        'edad' => (int) $paciente['edad'],
        'escuela' => (string) ($paciente['escuela'] ?? ''),
    ];
}

if ($plantilla['tipo'] === 'ergometria') {
    imprimirErgometria($plantilla, $pacientes, $guardados, $imagenesGuardadas);
    exit;
}
if ($plantilla['tipo'] === 'ecocardio') {
    imprimirEcocardio($plantilla, $pacientes, $guardados);
    exit;
}

$configuracion = configurarFuentesInforme([
    'mode' => 'utf-8',
    'format' => $plantilla['formato'],
    'margin_top' => 4,
    'margin_right' => 15,
    'margin_bottom' => 20,
    'margin_left' => 15,
]);
/** Arial negrita 11, en línea: mPDF no aplica bien las clases dentro de celdas. */
const ESTILO_TEXTO_CARDIO = 'color:#000; font-family:winarial, freesans, sans-serif; font-size:11pt; font-weight:bold;';

$mpdf = new \Mpdf\Mpdf($configuracion);
$mpdf->SetTitle($plantilla['nombre']);
$mpdf->SetAuthor('Clínica Médica Florentín');

// Membrete igual que el informe ECO; los datos del paciente y el cuerpo siguen el modelo ECG-MEZA.docx.
$mpdf->WriteHTML('<style>body { color: #000; font-family: winarial, freesans, sans-serif; }</style>');

$firma = htmlFirmaCardio($plantilla['firma']);
$membrete = membreteClinicaHtml();

foreach ($pacientes as $indice => $paciente) {
    $resultado = normalizarResultadoInformeCardio(
        $plantilla,
        $guardados[(int) $paciente['id_paciente']] ?? [],
        contextoPacienteCardio($paciente)
    );
    if ($indice > 0) $mpdf->AddPage();
    $mpdf->WriteHTML(htmlInformeCardio($plantilla, $paciente, $resultado, $membrete, $firma));
}

$mpdf->Output('Informes_CARDIO.pdf', 'I');

/** Filas etiqueta / valor con los valores alineados en una columna (el tab del modelo). */
function htmlFilasCardio(array $filas, string $espacio): string
{
    $html = '';
    foreach ($filas as [$etiqueta, $valor]) {
        $celda = ESTILO_TEXTO_CARDIO . ' padding:0 0 ' . $espacio . '; vertical-align:top;';
        $html .= '<tr><td style="' . $celda . ' width:52mm;">' . cardioHtml($etiqueta) . ':</td>'
            . '<td style="' . $celda . '">' . nl2br(cardioHtml($valor)) . '</td></tr>';
    }
    return '<table style="border-collapse:collapse; width:100%;">' . $html . '</table>';
}

function htmlInformeCardio(array $plantilla, array $paciente, array $resultado, string $membrete, string $firma): string
{
    $datos = [
        ['FECHA', $paciente['fecha']],
        ['PACIENTE', mb_strtoupper((string) $paciente['nombre'], 'UTF-8')],
        ['EDAD', $paciente['edad'] . ' AÑOS'],
        [etiquetaDocumento($paciente['ci'], 'CI', 'DOCUMENTO'), $paciente['ci']],
        ['CÓDIGO', $paciente['codigo_paciente']],
    ];
    $parametros = [];
    foreach ($plantilla['campos'] as $campo) {
        $valor = $resultado['campos'][$campo['clave']] ?? '';
        if ($valor !== '') $parametros[] = [$campo['etiqueta'], $valor];
    }

    // Las líneas van 10 mm hacia adentro de los márgenes y el texto 7,5 mm más adentro, como en el modelo.
    $html = $membrete . '<div style="margin:0 10mm;">
        <div style="margin:8mm 0 0 7.5mm;">' . htmlFilasCardio($datos, '2.9mm') . '</div>
        <div style="' . ESTILO_TEXTO_CARDIO . ' border-bottom:0.4mm solid #000; margin-top:12mm; padding-bottom:2.5mm; text-align:center;">'
            . cardioHtml($plantilla['titulo']) . '</div>
        <div style="margin:6mm 0 0 7.5mm;">' . htmlFilasCardio($parametros, '5mm') . '</div>';

    if ($resultado['conclusion'] !== '') {
        $html .= '<div style="' . ESTILO_TEXTO_CARDIO . ' margin:5mm 0 0 7.5mm;">CONCLUSIONES: '
            . nl2br(cardioHtml($resultado['conclusion'])) . '</div>';
    }

    return $html . $firma . '</div>';
}

/** Firma a la derecha, centrada en su bloque, y la línea de cierre. */
function htmlFirmaCardio(array $firma): string
{
    return '<div style="border-bottom:0.4mm solid #000; margin-top:28mm; padding-bottom:7mm; page-break-inside:avoid;">'
        . '<table style="border-collapse:collapse; width:100%;"><tr><td>&nbsp;</td>'
        . '<td style="' . ESTILO_TEXTO_CARDIO . ' line-height:1.35; padding:0; text-align:center; width:50mm;">'
        . cardioHtml($firma['nombre']) . '<br>' . cardioHtml($firma['especialidad']) . '<br>' . cardioHtml($firma['registro'])
        . '</td></tr></table></div>';
}

function cardioHtml($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
