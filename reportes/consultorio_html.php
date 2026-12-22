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
        .doc-texto p { line-height:1.55; margin:0 0 3.5mm; text-align:justify; }
        .doc-subtitulo { border-bottom:0.2mm solid #000; font-size:11.5pt; font-weight:bold; margin:5mm 0 2.5mm; padding-bottom:0.8mm; page-break-after:avoid; }
        .doc-ficha p { line-height:1.35; margin:0 0 1.1mm; text-align:justify; }
        .doc-ficha .doc-subtitulo { margin:2.6mm 0 1.4mm; }
        .doc-medicamento { font-size:11pt; line-height:1.3; padding-bottom:1.2mm; text-align:justify; }
    </style>';
}

/** Ficha, certificado o constancia, sin membrete: en el PDF va en el encabezado de cada página. */
function documentoConsultorioHtml(array $documento): string
{
    $cuerpo = match ($documento['tipo']) {
        'FICHA' => fichaDocumentoHtml($documento['contenido']),
        default => certificadoDocumentoHtml($documento['contenido']),
    };
    $esFicha = $documento['tipo'] === 'FICHA';
    return tituloDocumentoHtml($documento['titulo'], $documento['fecha_emision']) . datosPacienteHtml($documento['paciente_datos'], $esFicha)
        . '<div style="height:' . ($esFicha ? 1 : 5) . 'mm;"></div>' . $cuerpo . firmaDocumentoHtml($documento['profesional_datos'], $esFicha ? 16 : 26);
}

/** Título centrado con la fecha a la derecha, en la misma línea. */
function tituloDocumentoHtml(string $titulo, string $fecha, string $etiqueta = 'Fecha:'): string
{
    // Sin cortar palabras: en el celular la columna queda angosta.
    $celda = 'overflow-wrap:normal; vertical-align:middle;';
    return '<table style="border-collapse:collapse; color:#000; margin:0 0 2mm; width:100%;"><tr><td width="22%">&nbsp;</td>'
        . '<td width="56%" style="' . $celda . ' font-family:timesnewroman, freeserif, serif; font-size:15pt; font-weight:bold; letter-spacing:0.3mm; text-align:center;">'
        . docEscapar(mb_strtoupper($titulo, 'UTF-8')) . '</td>'
        . '<td width="22%" style="' . $celda . ' ' . FUENTE_DOCUMENTO . ' font-size:10.5pt; text-align:right;">' . $etiqueta . ' <strong>' . fechaPantalla($fecha) . '</strong></td></tr></table>';
}

/** Nombre en una línea y los demás datos en otra. La ficha agrega celular y dirección. */
function datosPacienteHtml(array $paciente, bool $conContacto): string
{
    // Una sola tabla: Edad y Dirección empiezan en la misma columna. Lo que sigue a la edad va
    // en la misma celda, con una separación fija, para que quede parejo con cualquier dato.
    $dato = static fn(string $etiqueta, string $valor, float $letra = 10.5): string =>
        $etiqueta . '&nbsp;&nbsp; <strong style="font-size:' . $letra . 'pt;">' . docEscapar($valor) . '</strong>';
    $hueco = '<span class="doc-hueco">' . str_repeat('&nbsp;', 12) . '</span> ';
    $nombre = mb_strtoupper($paciente['nombre'], 'UTF-8');
    $direccion = $paciente['direccion'] ?? '' ?: '—';
    $filas = [[
        etiquetaDocumento($paciente['documento'], 'C.I. N°'), formatearDocumento($paciente['documento']),
        $dato('Edad', $paciente['edad']) . $hueco . $dato('Fecha de nacimiento', fechaPantalla($paciente['fecha_nacimiento'])) . $hueco . $dato('Sexo', $paciente['sexo']),
    ]];
    // Una dirección larga va con letra más chica para no ocupar otra línea.
    if ($conContacto) $filas[] = ['Celular', $paciente['telefono'] ?? '' ?: '—', $dato('Dirección', $direccion, mb_strlen($direccion) > 40 ? 9.5 : 10.5)];

    $celda = 'font-size:10pt; padding:0.9mm 0; vertical-align:middle; border-top:';
    $html = '<table class="doc-paciente" style="border-bottom:0.35mm solid #000; border-collapse:collapse; color:#000; ' . FUENTE_DOCUMENTO . ' margin:0; table-layout:fixed; width:100%;">'
        . '<tr><td width="11%" style="' . $celda . '0.35mm solid #000;">Paciente</td>'
        . '<td colspan="2" style="' . $celda . '0.35mm solid #000; font-size:' . (mb_strlen($nombre) > 55 ? 9.5 : 12.5) . 'pt; font-weight:bold;">' . docEscapar($nombre) . '</td></tr>';
    foreach ($filas as [$etiqueta, $valor, $resto]) {
        $html .= '<tr><td width="11%" style="' . $celda . '0.15mm solid #000;">' . $etiqueta . '</td>'
            . '<td width="18%" style="' . $celda . '0.15mm solid #000; font-size:10.5pt; font-weight:bold;">' . docEscapar($valor) . '</td>'
            . '<td width="71%" style="' . $celda . '0.15mm solid #000;">' . $resto . '</td></tr>';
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

/**
 * Las dos partes de la receta, cada una con sus renglones [destacado, texto]. En la hoja van
 * separadas por una línea de corte.
 */
function partesReceta(array $contenido): array
{
    $partes = ['PRESCRIPCIÓN' => [], 'INDICACIONES' => []];
    foreach ($contenido['medicamentos'] as $i => $medicamento) {
        $nombre = ($i + 1) . '. ' . mayusculasClinicas($medicamento['nombre']);
        $partes['PRESCRIPCIÓN'][] = [$nombre, ''];
        if ($medicamento['indicacion'] !== '') $partes['INDICACIONES'][] = ["{$nombre}:", mayusculasClinicas($medicamento['indicacion'])];
    }
    foreach (explode("\n", mayusculasClinicas($contenido['indicaciones_generales'])) as $linea) {
        if (trim($linea) !== '') $partes['INDICACIONES'][] = ['', $linea];
    }
    return array_filter($partes);
}

function renglonRecetaHtml(string $destacado, string $texto): string
{
    return '<div class="doc-medicamento">' . ($destacado === '' ? '' : '<strong>' . docEscapar($destacado) . '</strong> ') . nl2br(docEscapar($texto)) . '</div>';
}

/** Membrete, título con la fecha y datos del paciente: se repite en cada mitad. */
function encabezadoRecetaHtml(array $documento, string $titulo): string
{
    return membreteClinicaHtml(true)
        . tituloDocumentoHtml($titulo, $documento['fecha_emision'])
        . datosPacienteHtml($documento['paciente_datos'], false);
}

/** Receta en la pantalla: las mismas dos mitades, una debajo de la otra. */
function recetaPantallaHtml(array $documento): string
{
    $mitades = [];
    foreach (partesReceta($documento['contenido']) as $titulo => $renglones) {
        $mitades[] = encabezadoRecetaHtml($documento, $titulo)
            . '<div style="margin-top:4mm;">' . implode('', array_map(static fn(array $r): string => renglonRecetaHtml(...$r), $renglones)) . '</div>'
            . firmaDocumentoHtml($documento['profesional_datos'], 16);
    }
    return implode('<div style="border-top:0.3mm dashed #000; margin:8mm 0;"></div>', $mitades);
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
            // Hasta cinco datos muy cortos (peso, talla, IMC…) van en una sola fila; los demás, de a tres.
            $largo = max([0, ...array_map(static fn(string $c): int => mb_strlen(html_entity_decode(strip_tags($c))), $cortos)]);
            $columnas = $largo <= 17 ? min(5, max(3, count($cortos))) : 3;
            foreach (array_chunk($cortos, $columnas) as $fila) {
                $html .= '<table class="doc-cortos" style="border-collapse:collapse; ' . FUENTE_DOCUMENTO . ' margin:0 0 0.6mm; table-layout:fixed; width:100%;"><tr>';
                foreach (array_pad($fila, $columnas, '&nbsp;') as $celda) {
                    $html .= '<td width="' . round(100 / $columnas, 1) . '%" style="font-size:11pt; padding:0.6mm 2mm 0.6mm 0; vertical-align:top;">' . $celda . '</td>';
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

function parrafosDocumento(string $texto): string
{
    $html = '';
    foreach (explode("\n", $texto) as $linea) {
        if (trim($linea) !== '') $html .= '<p>' . docEscapar($linea) . '</p>';
    }
    return $html;
}

/** Espacio para firma y sello, con los datos de quien emitió el documento. */
function firmaDocumentoHtml(array $profesional, int $espacio): string
{
    return '<div style="page-break-inside:avoid;">' . tablaFirmaHtml($profesional, $espacio) . '</div>';
}

function tablaFirmaHtml(array $profesional, int $espacio): string
{
    $lineas = ['<span style="font-size:11.5pt; font-weight:bold;">' . docEscapar(nombreProfesional($profesional)) . '</span>'];
    $detalle = array_filter([$profesional['titulo'] ?? '', $profesional['especialidad'] ?? '']);
    if ($detalle !== []) $lineas[] = docEscapar(implode(' · ', $detalle));
    if (($profesional['registro'] ?? '') !== '') $lineas[] = 'Reg. Prof. N° ' . docEscapar($profesional['registro']);
    $lineas[] = '<span style="font-size:9pt;">Firma y sello</span>';
    return '<table style="border-collapse:collapse; width:100%;">'
        // El espacio para firmar es una fila: un margen se perdería si la firma pasa a otra página.
        . '<tr><td colspan="3" style="height:' . $espacio . 'mm;">&nbsp;</td></tr><tr><td>&nbsp;</td>'
        . '<td style="border-top:0.3mm solid #000; color:#000; ' . FUENTE_DOCUMENTO . ' font-size:10.5pt; line-height:1.3; padding:1.5mm 0 0; text-align:center; width:80mm;">'
        . implode('<br>', $lineas) . '</td><td>&nbsp;</td></tr></table>';
}

/** Página completa para mostrar en la pantalla, dentro de un iframe aislado. */
function paginaDocumentoHtml(array $documento): string
{
    // El membrete usa la ruta del archivo, que solo sirve en el PDF. Aquí el logo va incluido:
    // el iframe aislado no puede pedir archivos con la sesión del usuario.
    $cuerpo = $documento['tipo'] === 'RECETA' ? recetaPantallaHtml($documento) : membreteClinicaHtml(true) . documentoConsultorioHtml($documento);
    $cuerpo = preg_replace_callback(
        '#src="[^"]*/images/([\w.-]+)"#',
        static fn(array $m): string => 'src="data:image/png;base64,' . base64_encode((string) file_get_contents(dirname(__DIR__) . '/images/' . $m[1])) . '"',
        $cuerpo
    );
    $avisos = '';
    if (!empty($documento['anulado_en'])) $avisos = '<div class="aviso">ANULADO' . (empty($documento['motivo_anulacion']) ? '' : ': ' . docEscapar($documento['motivo_anulacion'])) . '</div>';
    elseif (!empty($documento['rectificado_en'])) $avisos = '<div class="aviso">Versión ' . (int) $documento['version'] . ', rectificada el ' . fechaPantalla($documento['rectificado_en']) . '</div>';
    return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . estilosDocumentoConsultorio()
        . '<style>html { background:#fff; } body { box-sizing:border-box; margin:0 auto; max-width:190mm; padding:7mm; overflow-wrap:anywhere; }
            .aviso { border:0.4mm solid #000; font-weight:bold; margin:0 0 4mm; padding:2mm; text-align:center; }
            @media (max-width:560px) { body { padding:4mm; font-size:10.5pt; }
                .doc-paciente tr { display:block; border-top:0.15mm solid #000; padding:1mm 0; } .doc-paciente td { border:0 !important; display:inline; margin-right:1.5mm; } .doc-hueco { display:none; }
                .doc-cortos td { display:inline-block; margin-right:4mm; width:auto; } }</style></head><body>'
        . $avisos . $cuerpo . '</body></html>';
}
