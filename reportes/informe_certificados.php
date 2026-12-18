<?php

/*
 * PDF de certificados y evaluaciones por especialidad. Recibe uno o varios postulantes (id / ids[])
 * y uno o varios certificados[]; a cada postulante se le imprimen solo los que le corresponden por sexo.
 * profesionales[CERTIFICADO] es quién firma (vacío: solo la línea); si no llega, firma el predeterminado.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/seguridad.php';
require_once __DIR__ . '/../backend/informes_certificados_service.php';
require_once __DIR__ . '/../backend/certificados_profesionales_service.php';
require_once __DIR__ . '/membrete_clinica.php';
require_once __DIR__ . '/certificados_html.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}

$solicitados = $_POST['certificados'] ?? [];
if (!is_array($solicitados)) $solicitados = [$solicitados];
$plantillas = array_filter(
    plantillasCertificados(),
    static fn(string $codigo): bool => in_array($codigo, $solicitados, true),
    ARRAY_FILTER_USE_KEY
);
if ($plantillas === []) exit('Seleccione al menos un certificado válido.');

// La certificación oftalmológica también se imprime desde INFORMES OJO con el permiso de esa pantalla.
$identidad = requerirAutenticacion($conexion);
$permisoReporte = array_keys($plantillas) === ['OFTALMOLOGICA'] && !tienePermiso($identidad, 'reportes.certificados.imprimir')
    ? 'reportes.ojo.imprimir'
    : 'reportes.certificados.imprimir';
$id = $_POST['id'] ?? null;
$ids = $_POST['ids'] ?? [];
include __DIR__ . '/../backend/header_pacientes.php';

$guardados = certificadosGuardados(
    $conexion,
    array_map(static fn(array $paciente): int => (int) $paciente['id_paciente'], $pacientes)
);

$elegidos = is_array($_POST['profesionales'] ?? null) ? $_POST['profesionales'] : [];
$profesionales = profesionalesCertificados($conexion);
$firmantes = [];
try {
    foreach (array_keys($plantillas) as $codigo) {
        $elegido = is_scalar($elegidos[$codigo] ?? null) ? trim((string) $elegidos[$codigo]) : null;
        $firmantes[$codigo] = profesionalFirmante($profesionales, $codigo, $elegido);
    }
} catch (InvalidArgumentException $e) {
    exit(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

$mpdf = new \Mpdf\Mpdf(configurarFuentesInforme([
    'mode' => 'utf-8',
    'format' => 'A4',
    'margin_top' => 13,
    'margin_right' => 22,
    'margin_bottom' => 16,
    'margin_left' => 22,
]));
$titulo = count($plantillas) === 1 ? reset($plantillas)['nombre'] : 'Certificados';
$mpdf->SetTitle($titulo);
$mpdf->SetAuthor('Clínica Médica Florentín');
$mpdf->jSWord = 1; // Al justificar se separan las palabras, no las letras.
$mpdf->WriteHTML(estilosCertificados());
$membrete = membreteClinicaHtml();

$impresos = 0;
foreach ($pacientes as $paciente) {
    foreach ($plantillas as $codigo => $plantilla) {
        if (!certificadoAplicaAlSexo($plantilla, $paciente['sexo'])) continue;
        if ($impresos++ > 0) $mpdf->AddPage();
        $resultado = resultadoCertificado($plantilla, $guardados[(int) $paciente['id_paciente']][$codigo] ?? [], $paciente);
        $mpdf->WriteHTML(certificadoHtml($plantilla, $paciente, $resultado, $firmantes[$codigo], $membrete));
    }
}
if ($impresos === 0) exit('Los certificados elegidos no corresponden al sexo de los postulantes.');

$mpdf->Output(str_replace(' ', '_', $titulo) . '.pdf', 'I');
