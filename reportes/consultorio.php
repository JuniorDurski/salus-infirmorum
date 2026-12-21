<?php

/*
 * PDF de los documentos del consultorio. Imprime siempre lo guardado en la base:
 *   documento = id   un documento (y, opcional, version = n)
 *   consulta  = id   ficha médica, certificados y recetas vigentes de una consulta
 *   historial = id   todas las consultas visibles de un paciente
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/seguridad.php';
require_once __DIR__ . '/../backend/consultorio_service.php';
require_once __DIR__ . '/consultorio_html.php';

header('Cache-Control: no-store, private');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}
$identidad = requerirAlgunPermiso($conexion, ['consultorio.atender', 'historial_medico.ver']);
validarCsrf();

try {
    [$titulo, $documentos, $portada] = documentosSolicitados($conexion, $identidad);
} catch (ErrorConsultorio $e) {
    http_response_code($e->estado);
    exit('<!doctype html><meta charset="utf-8"><title>No se pudo imprimir</title><p style="font-family:sans-serif;padding:24px">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>');
}

$pdf = pdfConsultorio($titulo, $documentos, $portada);
$archivo = preg_replace('/[^A-Za-z0-9_-]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $titulo)) . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $archivo . '"');
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . strlen($pdf));
echo $pdf;

/** Reúne lo que se va a imprimir, valida el acceso y deja la impresión en la auditoría. */
function documentosSolicitados(mysqli $db, array $identidad): array
{
    if (($id = (int) ($_POST['documento'] ?? 0)) > 0) {
        $documento = documentoVisible($db, $identidad, $id);
        $version = (int) ($_POST['version'] ?? 0);
        if ($version > 0 && $version !== (int) $documento['version']) $documento = documentoEnVersion($db, $documento, $version);
        registrarAuditoria($db, 'CONSULTORIO', 'consultas_documentos', 'IMPRIMIR', $id, null, null, ['tipo' => $documento['tipo'], 'version' => (int) $documento['version']]);
        return [$documento['titulo'] . ' ' . $documento['paciente_datos']['nombre'], [$documento], ''];
    }

    if (($id = (int) ($_POST['consulta'] ?? 0)) > 0) {
        $consulta = consultaVisible($db, $identidad, $id);
        $documentos = documentosVigentes($db, [$id]);
        if ($documentos === []) throw new ErrorConsultorio('La consulta todavía no tiene documentos guardados.', 404);
        registrarAuditoria($db, 'CONSULTORIO', 'consultas', 'IMPRIMIR', $id, null, null, ['documentos' => array_map('intval', array_column($documentos, 'id_documento'))]);
        return ["Consulta {$consulta['paciente']} " . substr($consulta['iniciada_en'], 0, 10), $documentos, ''];
    }

    $id = (int) ($_POST['historial'] ?? 0);
    if (!tienePermiso($identidad, 'historial_medico.ver')) throw new ErrorConsultorio('No tiene permiso para ver el historial médico.', 403);
    $historial = historialMedico($db, $identidad, $id);
    if ($historial['consultas'] === []) throw new ErrorConsultorio('El paciente no tiene consultas para imprimir.', 404);
    // Se imprime en orden cronológico: de la primera consulta a la última.
    $consultas = array_reverse($historial['consultas']);
    $documentos = documentosVigentes($db, array_column($consultas, 'id_consulta'));
    registrarAuditoria($db, 'CONSULTORIO', 'historial_medico', 'IMPRIMIR', $id, null, null, ['consultas' => array_column($consultas, 'id_consulta')]);
    return ['Historial medico ' . $historial['paciente']['nombre'], $documentos, portadaHistorialHtml($historial, $consultas)];
}

/** Documentos no anulados: por consulta en el orden recibido y, dentro de ella, ficha, certificados y recetas. */
function documentosVigentes(mysqli $db, array $idsConsulta): array
{
    $marcas = implode(',', array_fill(0, count($idsConsulta), '?'));
    return array_map('decodificarDocumento', consultarFilas(
        $db,
        "SELECT * FROM consultas_documentos WHERE id_consulta IN ({$marcas}) AND anulado_en IS NULL
         ORDER BY FIELD(id_consulta, {$marcas}), tipo, id_documento",
        [...$idsConsulta, ...$idsConsulta]
    ));
}

function portadaHistorialHtml(array $historial, array $consultas): string
{
    $celda = 'border-bottom:0.15mm solid #000; font-size:10.5pt; padding:1.6mm 2mm 1.6mm 0; vertical-align:top; text-align:left;';
    $filas = '';
    foreach ($consultas as $consulta) {
        $titulos = array_map(
            static fn(array $d): string => $d['titulo'] . ($d['anulado'] ? ' (anulado)' : ''),
            $consulta['documentos']
        );
        $filas .= '<tr><td style="' . $celda . '">' . $consulta['fecha'] . '<br>' . $consulta['hora'] . '</td>'
            . '<td style="' . $celda . '">' . docEscapar($consulta['profesional']) . '<br>' . docEscapar($consulta['especialidad']) . '</td>'
            . '<td style="' . $celda . '">' . docEscapar($titulos === [] ? 'Sin documentos' : implode(' · ', $titulos)) . '</td></tr>';
    }
    $paciente = $historial['paciente'];
    $encabezado = str_replace('text-align:left;', 'font-weight:bold; text-align:left;', $celda);
    $foto = archivoFotoPaciente($paciente['url_foto']);
    return '<p class="doc-fecha">Impreso el <strong>' . date('d/m/Y') . '</strong></p><div class="doc-titulo">HISTORIAL MÉDICO</div>'
        . ($foto === null ? '' : '<div style="float:right; width:28mm; text-align:right;"><img src="' . docEscapar($foto) . '" style="max-width:26mm; max-height:30mm;"></div>')
        . '<p style="margin:0 0 1mm; font-size:13pt;"><strong>' . docEscapar($paciente['nombre']) . '</strong></p>'
        . '<p style="margin:0 0 5mm;">C.I. N° ' . docEscapar($paciente['documento']) . ' · Fecha de nacimiento: ' . fechaPantalla($paciente['fecha_nacimiento']) . ' · Edad: ' . $paciente['edad'] . '</p>'
        . ($foto === null ? '' : '<div style="clear:both;"></div>')
        . '<table style="border-collapse:collapse; ' . FUENTE_DOCUMENTO . ' width:100%;"><thead><tr><th width="16%" style="' . $encabezado . '">Fecha</th><th width="36%" style="' . $encabezado . '">Profesional</th><th width="48%" style="' . $encabezado . '">Documentos</th></tr></thead><tbody>'
        . $filas . '</tbody></table>'
        . ($historial['parcial'] ? '<p style="font-size:9.5pt; margin-top:4mm;">Incluye solamente las consultas del profesional que lo imprime.</p>' : '');
}

/** Un único PDF: cada documento empieza en una página nueva y numera las suyas. */
function pdfConsultorio(string $titulo, array $documentos, string $portada): string
{
    $mpdf = new \Mpdf\Mpdf(configurarFuentesInforme([
        'mode' => 'utf-8', 'format' => 'A4',
        'margin_left' => 20, 'margin_right' => 20, 'margin_top' => 42, 'margin_bottom' => 18,
        'margin_header' => 9, 'margin_footer' => 8,
    ]));
    $mpdf->SetTitle($titulo);
    $mpdf->SetAuthor(NOMBRE_CLINICA);
    $mpdf->jSWord = 1; // Al justificar se separan las palabras, no las letras.
    $mpdf->SetHTMLHeader(membreteClinicaHtml());
    $mpdf->WriteHTML(estilosDocumentoConsultorio(), \Mpdf\HTMLParserMode::DEFAULT_MODE);

    $paginas = $portada === '' ? [] : [['html' => $portada, 'nota' => '', 'anulado' => false]];
    foreach ($documentos as $documento) {
        $paginas[] = [
            'html' => documentoConsultorioHtml($documento),
            'nota' => $documento['rectificado_en'] === null ? '' : "Versión {$documento['version']}, rectificada el " . fechaPantalla($documento['rectificado_en']),
            'anulado' => $documento['anulado_en'] !== null,
        ];
    }
    foreach ($paginas as $i => $pagina) {
        if ($i > 0) $mpdf->AddPageByArray(['resetpagenum' => 1]);
        $mpdf->SetHTMLFooter('<table style="' . FUENTE_DOCUMENTO . ' font-size:9pt; width:100%;"><tr><td style="text-align:left;">' . $pagina['nota'] . '</td><td style="text-align:right;">Página {PAGENO} de {nbpg}</td></tr></table>');
        $mpdf->SetWatermarkText($pagina['anulado'] ? 'ANULADO' : '');
        $mpdf->showWatermarkText = $pagina['anulado'];
        $mpdf->WriteHTML($pagina['html'], \Mpdf\HTMLParserMode::HTML_BODY);
    }
    return $mpdf->Output('', 'S');
}
