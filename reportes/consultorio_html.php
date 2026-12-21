<?php

/*
 * Diseño de los documentos del consultorio. El mismo HTML se usa en el PDF y en la vista
 * previa de la pantalla. Todos comparten membrete, título, datos del paciente y firma; lo
 * único que cambia es el contenido.
 *
 * Estilos en línea dentro de las tablas: mPDF no aplica bien las clases en las celdas.
 */

require_once __DIR__ . '/membrete_clinica.php';
require_once __DIR__ . '/../backend/consultorio_plantillas_service.php';

const FUENTE_DOCUMENTO = 'font-family:calibri, freesans, sans-serif;';

function docEscapar($valor): string
{
    return htmlspecialchars(trim((string) $valor), ENT_QUOTES, 'UTF-8');
}

function estilosDocumentoConsultorio(): string
{
    return '<style>
        body { color:#000; ' . FUENTE_DOCUMENTO . ' font-size:11.5pt; }
        .doc-fecha { font-size:11pt; margin:0; text-align:right; }
        .doc-titulo { font-family:timesnewroman, freeserif, serif; font-size:16pt; font-weight:bold; letter-spacing:0.3mm; margin:4mm 0 4mm; text-align:center; }
        .doc-texto p { line-height:1.55; margin:0 0 3.5mm; text-align:justify; }
        .doc-subtitulo { border-bottom:0.2mm solid #000; font-size:11.5pt; font-weight:bold; margin:5mm 0 2.5mm; padding-bottom:0.8mm; page-break-after:avoid; }
        .doc-ficha p { line-height:1.35; margin:0 0 1.1mm; text-align:justify; }
        .doc-ficha .doc-subtitulo { margin:2.6mm 0 1.4mm; }
        .doc-medicamento { margin:0 0 2.5mm; text-align:justify; line-height:1.45; }
    </style>';
}

/** Un documento completo, sin membrete: en el PDF va en el encabezado de cada página. */
function documentoConsultorioHtml(array $documento): string
{
    $fecha = '<p class="doc-fecha">Fecha: <strong>' . fechaPantalla($documento['fecha_emision']) . '</strong></p>';
    $titulo = '<div class="doc-titulo">' . docEscapar(mb_strtoupper($documento['titulo'], 'UTF-8')) . '</div>';
    $cuerpo = match ($documento['tipo']) {
        'FICHA' => fichaDocumentoHtml($documento['contenido']),
        'RECETA' => recetaDocumentoHtml($documento['contenido']),
        default => certificadoDocumentoHtml($documento['contenido']),
    };
    return $fecha . $titulo . datosPacienteHtml($documento['paciente_datos'], $documento['tipo'] === 'FICHA')
        . $cuerpo . firmaDocumentoHtml($documento['profesional_datos'], $documento['tipo'] === 'FICHA' ? 16 : 26);
}

/** Nombre a lo ancho y el resto en dos columnas. La ficha agrega celular y dirección. */
function datosPacienteHtml(array $paciente, bool $conContacto): string
{
    $filas = [
        [['C.I. N°', formatearDocumento($paciente['documento'])], ['Fecha de nacimiento', fechaPantalla($paciente['fecha_nacimiento'])]],
        [['Edad', $paciente['edad']], ['Sexo', $paciente['sexo']]],
    ];
    if ($conContacto) $filas[] = [['Celular', $paciente['telefono'] ?: '—'], ['Dirección', $paciente['direccion'] ?: '—']];
    $celda = 'padding:1.3mm 0; vertical-align:middle;';
    $etiqueta = $celda . ' font-size:10pt;';
    $dato = $celda . ' font-size:11pt; font-weight:bold;';
    $fino = ' border-top:0.15mm solid #000;';

    $html = '<table style="border-bottom:0.35mm solid #000; border-collapse:collapse; border-top:0.35mm solid #000; color:#000; '
        . FUENTE_DOCUMENTO . ' margin:0 0 ' . ($conContacto ? '2mm' : '6mm') . '; table-layout:fixed; width:100%;">'
        . '<tr><td width="19%" style="' . $etiqueta . '">Paciente</td>'
        . '<td width="81%" colspan="3" style="' . $celda . ' font-size:13pt; font-weight:bold;">' . docEscapar(mb_strtoupper($paciente['nombre'], 'UTF-8')) . '</td></tr>';
    foreach ($filas as [$izquierda, $derecha]) {
        $html .= '<tr><td width="19%" style="' . $etiqueta . $fino . '">' . docEscapar($izquierda[0]) . '</td>'
            . '<td width="29%" style="' . $dato . $fino . '">' . docEscapar($izquierda[1]) . '</td>'
            . '<td width="21%" style="' . $etiqueta . $fino . '">' . docEscapar($derecha[0]) . '</td>'
            . '<td width="31%" style="' . $dato . $fino . '">' . docEscapar($derecha[1]) . '</td></tr>';
    }
    return $html . '</table>';
}

/** Certificado o constancia: texto final guardado, justificado y en mayúsculas. */
function certificadoDocumentoHtml(array $contenido): string
{
    $html = '';
    foreach ($contenido['secciones'] as $seccion) {
        if (trim($seccion['texto']) === '') continue;
        if (($seccion['titulo'] ?? '') !== '') $html .= '<div class="doc-subtitulo">' . docEscapar(mayusculasClinicas($seccion['titulo'])) . '</div>';
        $html .= parrafosDocumento(mayusculasClinicas($seccion['texto']));
    }
    return '<div class="doc-texto">' . $html . '</div>';
}

function recetaDocumentoHtml(array $contenido): string
{
    $prescripcion = '';
    $indicaciones = '';
    foreach ($contenido['medicamentos'] as $i => $medicamento) {
        $numero = $i + 1;
        $nombre = docEscapar(mayusculasClinicas($medicamento['nombre']));
        $prescripcion .= "<p class=\"doc-medicamento\"><strong>{$numero}. {$nombre}</strong></p>";
        if ($medicamento['indicacion'] !== '') {
            $indicaciones .= "<p class=\"doc-medicamento\"><strong>{$numero}. {$nombre}:</strong> "
                . nl2br(docEscapar(mayusculasClinicas($medicamento['indicacion']))) . '</p>';
        }
    }
    if (trim($contenido['indicaciones_generales']) !== '') {
        $indicaciones .= parrafosDocumento(mayusculasClinicas($contenido['indicaciones_generales']), 'doc-medicamento');
    }
    return ($prescripcion === '' ? '' : '<div class="doc-subtitulo">PRESCRIPCIÓN</div>' . $prescripcion)
        . ($indicaciones === '' ? '' : '<div class="doc-subtitulo">INDICACIONES</div>' . $indicaciones);
}

/** Los datos cortos van en columnas; los textos, uno debajo del otro. Conserva lo que se escribió. */
function fichaDocumentoHtml(array $contenido): string
{
    $html = '';
    foreach ($contenido['sections'] as $seccion) {
        if ($seccion['fields'] === []) continue;
        $html .= '<div class="doc-subtitulo">' . docEscapar($seccion['title']) . '</div>';
        $cortos = [];
        $volcar = static function () use (&$cortos, &$html): void {
            foreach (array_chunk($cortos, 3) as $fila) {
                $html .= '<table style="border-collapse:collapse; ' . FUENTE_DOCUMENTO . ' margin:0 0 0.6mm; table-layout:fixed; width:100%;"><tr>';
                foreach (array_pad($fila, 3, '&nbsp;') as $celda) {
                    $html .= '<td width="33.3%" style="font-size:11pt; padding:0.6mm 2mm 0.6mm 0; vertical-align:top;">' . $celda . '</td>';
                }
                $html .= '</tr></table>';
            }
            $cortos = [];
        };
        foreach ($seccion['fields'] as $campo) {
            $valor = valorCampoFicha($campo);
            $etiqueta = '<strong>' . docEscapar($campo['label']) . ':</strong> ';
            // Una etiqueta larga no entra en un tercio del ancho.
            $esCorto = (mb_strlen($campo['label']) <= 24 && in_array($campo['type'], ['number', 'date', 'boolean'], true))
                || ($campo['type'] === 'text' && mb_strlen($campo['label'] . $valor) <= 28);
            if ($esCorto) {
                $cortos[] = $etiqueta . docEscapar($valor);
                continue;
            }
            $volcar();
            $html .= '<p>' . $etiqueta . nl2br(docEscapar($valor)) . '</p>';
        }
        $volcar();
    }
    return '<div class="doc-ficha">' . $html . '</div>';
}

function valorCampoFicha(array $campo): string
{
    $valor = $campo['value'];
    if ($campo['type'] === 'boolean') return $valor === null ? '—' : ($valor ? 'Sí' : 'No');
    if ($valor === '' || $valor === null) return '—';
    if ($campo['type'] === 'date') $valor = fechaPantalla($valor);
    if ($campo['type'] === 'number') $valor = str_replace('.', ',', (string) $valor);
    return $valor . (($campo['unit'] ?? '') === '' ? '' : ' ' . $campo['unit']);
}

function parrafosDocumento(string $texto, string $clase = ''): string
{
    $html = '';
    foreach (explode("\n", $texto) as $linea) {
        if (trim($linea) !== '') $html .= ($clase === '' ? '<p>' : "<p class=\"{$clase}\">") . docEscapar($linea) . '</p>';
    }
    return $html;
}

/** Espacio para firma y sello, con los datos de quien emitió el documento. */
function firmaDocumentoHtml(array $profesional, int $espacio): string
{
    $lineas = ['<span style="font-size:11.5pt; font-weight:bold;">' . docEscapar(nombreProfesional($profesional)) . '</span>'];
    $detalle = array_filter([$profesional['titulo'] ?? '', $profesional['especialidad'] ?? '']);
    if ($detalle !== []) $lineas[] = docEscapar(implode(' · ', $detalle));
    if (($profesional['registro'] ?? '') !== '') $lineas[] = 'Reg. Prof. N° ' . docEscapar($profesional['registro']);
    $lineas[] = '<span style="font-size:9pt;">Firma y sello</span>';
    return '<div style="page-break-inside:avoid;"><table style="border-collapse:collapse; width:100%;">'
        // El espacio para firmar es una fila: un margen se perdería si la firma pasa a otra página.
        . '<tr><td colspan="3" style="height:' . $espacio . 'mm;">&nbsp;</td></tr><tr><td>&nbsp;</td>'
        . '<td style="border-top:0.3mm solid #000; color:#000; ' . FUENTE_DOCUMENTO . ' font-size:10.5pt; line-height:1.3; padding:1.5mm 0 0; text-align:center; width:80mm;">'
        . implode('<br>', $lineas) . '</td><td>&nbsp;</td></tr></table></div>';
}

/** Página completa para mostrar en la pantalla, dentro de un iframe aislado. */
function paginaDocumentoHtml(array $documento): string
{
    // El membrete usa la ruta del archivo, que solo sirve en el PDF. Aquí el logo va incluido:
    // el iframe aislado no puede pedir archivos con la sesión del usuario.
    $membrete = preg_replace_callback(
        '#src="[^"]*/images/([\w.-]+)"#',
        static fn(array $m): string => 'src="data:image/png;base64,' . base64_encode((string) file_get_contents(dirname(__DIR__) . '/images/' . $m[1])) . '"',
        membreteClinicaHtml()
    );
    $avisos = '';
    if (!empty($documento['anulado_en'])) $avisos = '<div class="aviso">ANULADO' . (empty($documento['motivo_anulacion']) ? '' : ': ' . docEscapar($documento['motivo_anulacion'])) . '</div>';
    elseif (!empty($documento['rectificado_en'])) $avisos = '<div class="aviso">Versión ' . (int) $documento['version'] . ', rectificada el ' . fechaPantalla($documento['rectificado_en']) . '</div>';
    return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . estilosDocumentoConsultorio()
        . '<style>html { background:#fff; } body { box-sizing:border-box; margin:0 auto; max-width:190mm; padding:7mm; overflow-wrap:anywhere; }
            .aviso { border:0.4mm solid #000; font-weight:bold; margin:0 0 4mm; padding:2mm; text-align:center; }
            @media (max-width:560px) { body { padding:4mm; font-size:10.5pt; } }</style></head><body>'
        . $avisos . $membrete . documentoConsultorioHtml($documento) . '</body></html>';
}
