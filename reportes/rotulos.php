<?php

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/seguridad.php';
require_once __DIR__ . '/../backend/rotulos_service.php';
require_once __DIR__ . '/membrete_clinica.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}

$formato = obtenerFormatoRotulo((string) ($_POST['formato'] ?? ''));
if ($formato === null) {
    http_response_code(400);
    exit('Formato de rótulo no válido');
}

$permisoReporte = 'reportes.rotulos.imprimir';
$id = null;
$ids = preg_split('/\s*,\s*/', trim((string) ($_POST['ids'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);

include __DIR__ . '/../backend/header_pacientes.php';
validarCsrf();

// header_pacientes consulta por IN; se restaura aquí el orden exacto recibido desde la pantalla.
$pacientesPorId = [];
foreach ($pacientes as $paciente) {
    $pacientesPorId[(int) $paciente['id_paciente']] = $paciente;
}
$pacientes = array_values(array_filter(array_map(
    static fn(int $idPaciente): ?array => $pacientesPorId[$idPaciente] ?? null,
    $listaIds
)));

$configuracion = configurarFuentesInforme([
    'mode' => 'utf-8',
    'format' => $formato['pagina'] ?? 'legal',
    'margin_top' => $formato['margen_superior'] ?? 8,
    'margin_right' => $formato['margen_derecho'] ?? 8,
    'margin_bottom' => $formato['margen_inferior'] ?? 8,
    'margin_left' => $formato['margen_izquierdo'] ?? 8,
]);

$mpdf = new \Mpdf\Mpdf($configuracion);
$mpdf->SetTitle($formato['nombre']);
$mpdf->SetAuthor('Clínica Médica Florentín');
$mpdf->SetDisplayMode('fullwidth');

$fuente = ($formato['fuente'] ?? 'winarial') === 'timesnewroman' ? 'timesnewroman' : 'winarial';
$peso = !empty($formato['negrita']) ? 'bold' : 'normal';
$altoCelda = isset($formato['alto_celda']) ? ' height: ' . (float) $formato['alto_celda'] . 'mm;' : '';
$mpdf->WriteHTML('<style>
    body { color: #000; font-family: ' . $fuente . ', freesans, sans-serif; margin: 0; padding: 0; }
    .rotulo { border: ' . (float) ($formato['borde'] ?? 2) . 'mm solid #000; border-collapse: collapse; height: ' . (float) ($formato['alto'] ?? 84) . 'mm; margin: 0 0 ' . (float) ($formato['separacion_rotulos'] ?? 4) . 'mm; page-break-inside: avoid; table-layout: fixed; width: 100%; }
    .rotulo td {' . $altoCelda . ' font-family: ' . $fuente . ', freeserif, serif; font-size: ' . (int) $formato['tamano_letra'] . 'pt; font-weight: ' . $peso . '; line-height: ' . (float) ($formato['line_height'] ?? 1.04) . '; padding: ' . (float) ($formato['padding_vertical'] ?? 5) . 'mm ' . (float) ($formato['padding_horizontal'] ?? 7) . 'mm; text-align: center; vertical-align: middle; }
    .rotulo-linea { display: block; }
    .rotulo-linea + .rotulo-linea { margin-top: ' . (float) ($formato['separacion_lineas'] ?? 3) . 'mm; }
</style>');

foreach ($pacientes as $paciente) {
    $codigoManual = trim((string) ($paciente['codigo_manual'] ?? ''));
    $valores = [
        'codigo' => rotuloHtml(formatearCodigoRotulo((string) ($paciente['codigo_paciente'] ?? ''))),
        'codigo_completo' => rotuloHtml((string) ($paciente['codigo_paciente'] ?? '')),
        'codigo_disersanfa' => rotuloHtml($codigoManual !== '' ? $codigoManual : 'SIN CODIGO'),
        'nombre' => rotuloHtml($paciente['nombre']),
        'cedula' => etiquetaDocumento($paciente['ci'], 'C.I.') . ': ' . rotuloHtml(formatearCedulaRotulo((string) $paciente['ci'])),
        'cedula_disersanfa' => etiquetaDocumento($paciente['ci'], 'CI') . ' Nº ' . rotuloHtml(formatearCedulaRotulo((string) $paciente['ci'])),
    ];
    $lineas = '';
    foreach ($formato['campos'] as $campo) {
        $lineas .= '<div class="rotulo-linea rotulo-' . $campo . '">' . ($valores[$campo] ?? '') . '</div>';
    }
    $mpdf->WriteHTML(
        '<table class="rotulo"><tr><td>'
        . $lineas
        . '</td></tr></table>'
    );
}

$sufijoFormato = strtoupper($formato['codigo']);
$mpdf->Output(
    count($pacientes) === 1 ? "Rotulo_{$sufijoFormato}.pdf" : "Rotulos_{$sufijoFormato}.pdf",
    'I'
);

function formatearCedulaRotulo(string $documento): string
{
    $original = trim($documento);
    if ($original === '' || preg_match('/^\d+$/', $original) !== 1) {
        return $original;
    }
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $original) ?? $original;
}

function formatearCodigoRotulo(string $codigo): string
{
    $codigo = trim($codigo);
    $posicionGuion = strpos($codigo, '-');
    return $posicionGuion === false ? $codigo : trim(substr($codigo, 0, $posicionGuion));
}

function rotuloHtml($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
