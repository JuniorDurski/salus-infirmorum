<?php

/*
 * PDF del ecocardiograma Doppler (datos y fórmulas de doc/Modelo Ecocardio Dr. Meza.xls,
 * estilo de la hoja impresa del Dr. Meza), incluido por reportes/informe_cardio.php.
 * Membrete igual que el informe ECO. Una hoja por postulante.
 */

const FUENTE_ECOCARDIO = 'color:#000; font-family:winarial, freesans, sans-serif;';

function imprimirEcocardio(array $plantilla, array $pacientes, array $guardados): void
{
    $configuracion = configurarFuentesInforme([
        'mode' => 'utf-8',
        'format' => $plantilla['formato'],
        'margin_top' => 4,
        'margin_right' => 15,
        'margin_bottom' => 8,
        'margin_left' => 18,
    ]);
    $mpdf = new \Mpdf\Mpdf($configuracion);
    $mpdf->SetTitle($plantilla['titulo']);
    $mpdf->SetAuthor('Clínica Médica Florentín');
    $mpdf->WriteHTML('<style>body { ' . FUENTE_ECOCARDIO . ' font-size:11pt; }</style>');
    $membrete = membreteClinicaHtml();

    foreach ($pacientes as $indice => $paciente) {
        $resultado = normalizarResultadoInformeCardio(
            $plantilla,
            $guardados[(int) $paciente['id_paciente']] ?? [],
            contextoPacienteCardio($paciente)
        );
        if ($indice > 0) $mpdf->AddPage();
        $mpdf->WriteHTML($membrete . htmlEcocardio($plantilla, $paciente, $resultado));
    }

    $mpdf->Output('Informes_ECOCARDIOGRAMA_DOPPLER.pdf', 'I');
}

function ecoHtml($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/** Celda con estilos en línea (mPDF no aplica bien las clases dentro de celdas). */
function celdaEcocardio(string $contenido, string $estilo = '', int $columnas = 1): string
{
    $colspan = $columnas > 1 ? ' colspan="' . $columnas . '"' : '';
    return '<td' . $colspan . ' style="' . FUENTE_ECOCARDIO . ' font-size:10.5pt; padding:0.3mm 0; vertical-align:bottom; ' . $estilo . '">' . $contenido . '</td>';
}

function htmlEcocardio(array $plantilla, array $paciente, array $resultado): string
{
    $c = $resultado['campos'];
    $k = calcularEcocardio($c);
    $negrita = 'font-weight:bold;';
    $chico = 'font-size:8.5pt;';
    $linea = 'border-bottom:0.35mm solid #000;';

    // Título con una línea debajo.
    $html = '<div style="' . FUENTE_ECOCARDIO . ' font-size:14pt; font-weight:bold; margin-top:3mm; padding:1.8mm 0 1.5mm; text-align:center; ' . $linea . '">'
        . ecoHtml($plantilla['titulo']) . '</div>';

    // Datos del paciente.
    $ci = preg_match('/^\d+$/', trim((string) $paciente['ci'])) === 1
        ? preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', trim((string) $paciente['ci']))
        : (string) $paciente['ci'];
    $html .= '<table style="border-collapse:collapse; margin-top:4mm; width:100%;">'
        . '<tr>' . celdaEcocardio('Nombre:', $negrita . ' width:40mm;') . celdaEcocardio(ecoHtml(mb_strtoupper((string) $paciente['nombre'], 'UTF-8')), $negrita . ' width:82mm;')
        . celdaEcocardio('Fecha:', $negrita . ' width:22mm;') . celdaEcocardio(ecoHtml($paciente['fecha']), $negrita) . '</tr>'
        . '<tr>' . celdaEcocardio('Motivo del estudio:', 'font-size:10pt; vertical-align:top;') . celdaEcocardio(ecoHtml($c['motivo']), 'font-size:10pt; vertical-align:top;')
            . celdaEcocardio('Código:', $negrita . ' font-size:10pt; vertical-align:top;') . celdaEcocardio(ecoHtml($paciente['codigo_paciente'] ?? ''), $negrita . ' font-size:10pt; vertical-align:top;') . '</tr>'
        . '<tr>' . celdaEcocardio('Edad:', 'font-size:10pt;') . celdaEcocardio(ecoHtml($paciente['edad']), 'font-size:10pt;', 3) . '</tr>'
        . '<tr>' . celdaEcocardio(etiquetaDocumento($ci, 'C. I. nº') . ':', 'font-size:10pt;') . celdaEcocardio(ecoHtml($ci), $negrita . ' font-size:10pt;', 3) . '</tr>'
        . '</table>';

    $html .= tituloSeccionEcocardio('Dimensiones');

    // Dimensiones: etiqueta | diástole/sístole | valor | v.n. | unidad.
    $fila = static function (string $etiqueta, string $sub, string $valor, bool $resaltar, string $normal, string $unidad = '', bool $normalLargo = false) use ($negrita, $chico): string {
        $celdas = celdaEcocardio(ecoHtml($etiqueta), 'width:66mm;')
            . celdaEcocardio(ecoHtml($sub), 'width:18mm;')
            . celdaEcocardio(ecoHtml($valor), ($resaltar ? $negrita : '') . ' text-align:right; width:10mm;');
        if ($normalLargo) return '<tr>' . $celdas . celdaEcocardio(ecoHtml($normal), $chico . ' padding-left:6mm;', 2) . '</tr>';
        return '<tr>' . $celdas
            . celdaEcocardio(ecoHtml($normal), $chico . ' padding-left:6mm; width:27mm;')
            . celdaEcocardio($unidad, $chico) . '</tr>';
    };
    $m2 = 'ml/m<sup>2</sup>';
    $html .= '<table style="border-collapse:collapse; margin-top:1.5mm; width:100%;">'
        . $fila('Aorta (AO):', '', $c['aorta'], true, 'v.n.: 20 - 37', 'mm')
        . $fila('Aurícula izquierda (AI):', '', $c['auricula_izquierda'], true, 'v.n.: 20 - 40', 'mm')
        . $fila('Ventrículo derecho:', '', $c['ventriculo_derecho'], true, 'v.n.: 09 - 26', 'mm')
        . $fila('Ventrículo izquierdo:', 'Diástole', $c['vi_diastole'], true, 'v.n.: 37 - 56', 'mm')
        . $fila('', 'Sístole', $c['vi_sistole'], true, 'v.n.: 27 - 37', 'mm')
        . filaVolumenEcocardio('Volumen de fin de Diástole del VI:', $k['volumen_diastole'], $k['volumen_diastole_indexado'], $m2)
        . filaVolumenEcocardio('Volumen de fin de Sístole del VI:', $k['volumen_sistole'], $k['volumen_sistole_indexado'], $m2)
        . $fila('Fracción de acortamiento:', '', $k['fraccion_acortamiento'], true, 'v.n.: 28 - 40 %', '', true)
        . $fila('Fracción de eyección:', '', $k['fraccion_eyeccion'], true, 'v.n.: 55 - 70 %', '', true)
        . $fila('Espesor del tabique interventricular:', '', $c['tabique'], true, 'v.n.: 7 - 11', 'mm')
        . $fila('Espesor de la pared posterior del VI:', '', $c['pared_posterior'], true, 'v.n.: 7 - 11', 'mm')
        . $fila('Espesor parietal relativo:', '', $k['espesor_relativo'], true, 'HVI concéntrica >0.42 – HVI excéntrica <=0.42', '', true)
        . $fila('Masa del VI (g):', '', $k['masa'], true, '', '', true)
        . $fila('Índice de Masa del VI (g/m2):', '', $k['indice_masa'], true, 'v.n.: <125 g/m2 (hombres) - <95 g/m2 (mujeres)', '', true)
        . '</table>';

    $html .= tituloSeccionEcocardio('Examen Doppler');

    // Doppler: etiqueta | valor | valor de tiempos / unidad | unidad de tiempos / v.n.
    $texto = static fn(string $etiqueta, string $valor, string $estiloEtiqueta = ''): string => '<tr>'
        . celdaEcocardio(ecoHtml($etiqueta), 'width:48mm; ' . $estiloEtiqueta)
        . celdaEcocardio(ecoHtml($valor), '', 3) . '</tr>';
    $medida = static fn(string $etiqueta, string $valor, string $unidad, bool $resaltar = false, string $estiloEtiqueta = ''): string => '<tr>'
        . celdaEcocardio(ecoHtml($etiqueta), $estiloEtiqueta)
        . celdaEcocardio(ecoHtml($valor), ($resaltar ? $negrita : '') . ' text-align:right; width:24mm;')
        . celdaEcocardio(ecoHtml($unidad), $chico . ' padding-left:8mm;', 2) . '</tr>';
    $tiempo = static fn(string $etiqueta, string $valor): string => '<tr>'
        . celdaEcocardio(ecoHtml($etiqueta), '', 2)
        . celdaEcocardio(ecoHtml($valor), 'text-align:right; width:21mm;')
        . celdaEcocardio('ms', $chico . ' padding-left:9mm;') . '</tr>';
    $normalEa = 'v.n.: < 40 años:1,5±0,40 ms; <60 años:1,3±0,25 ms; >60 años:0,96±0,18 ms';
    $html .= '<table style="border-collapse:collapse; margin-top:1.5mm; width:100%;">'
        . $texto('Flujo mitral:', $c['flujo_mitral'], $negrita)
        . $medida('Onda E:', $c['onda_e'], 'm/seg')
        . $medida('Onda A:', $c['onda_a'], 'm/seg')
        . '<tr>' . celdaEcocardio('E/A:') . celdaEcocardio(ecoHtml($k['e_a']), $negrita . ' text-align:right;')
            . celdaEcocardio('<i>' . ecoHtml($normalEa) . '</i>', 'font-size:7.5pt; padding-left:8mm;', 2) . '</tr>'
        . $texto('Flujo tricuspídeo:', $c['flujo_tricuspideo'], $negrita)
        . $medida('Gradiente VD/AD:', $c['gradiente_vd_ad'], 'mmHg', false, 'font-size:10pt;')
        . '<tr><td colspan="4" style="height:2mm;"></td></tr>'
        . $texto('Flujo pulmonar:', $c['flujo_pulmonar'], $negrita . ' font-size:10pt;')
        . $medida('Presión pulmonar sistólica:', $c['presion_pulmonar'], 'mmHg', true, 'font-size:10pt;')
        . $tiempo('Tiempo de pre-eyección:', $c['pre_eyeccion'])
        . $tiempo('Tiempo de aceleración:', $c['aceleracion'])
        . '</table>';

    if ($resultado['conclusion'] !== '') {
        $html .= '<div style="' . FUENTE_ECOCARDIO . ' font-size:11pt; font-weight:bold; margin-top:1mm;">CONCLUSIÓN</div>'
            . '<div style="' . FUENTE_ECOCARDIO . ' font-size:10pt; font-weight:bold; line-height:1.25; margin:2mm 0 0 2mm;">'
            . nl2br(ecoHtml($resultado['conclusion'])) . '</div>';
    }

    $firma = $plantilla['firma'];
    return $html . '<table style="border-collapse:collapse; margin-top:14mm; page-break-inside:avoid; width:100%;"><tr><td style="width:100mm;">&nbsp;</td>'
        . '<td style="' . FUENTE_ECOCARDIO . ' font-size:11pt; line-height:1.3; text-align:center; width:50mm;">'
        . ecoHtml($firma['nombre']) . '<br>' . ecoHtml($firma['especialidad']) . '<br>' . ecoHtml($firma['registro'])
        . '</td><td>&nbsp;</td></tr></table>';
}

/** Volúmenes: el valor sin resaltar y el indexado por superficie corporal en la columna de v.n. */
function filaVolumenEcocardio(string $etiqueta, string $volumen, string $indexado, string $unidad): string
{
    return '<tr>' . celdaEcocardio(ecoHtml($etiqueta)) . celdaEcocardio('')
        . celdaEcocardio(ecoHtml($volumen), 'text-align:right;')
        . celdaEcocardio(ecoHtml($indexado), 'font-size:8.5pt; padding-left:6mm; text-align:center;')
        . celdaEcocardio($unidad, 'font-size:8.5pt;') . '</tr>';
}

/** Subtítulo en negrita cursiva entre dos líneas negras. */
function tituloSeccionEcocardio(string $titulo): string
{
    return '<div style="border-bottom:0.3mm solid #000; border-top:0.3mm solid #000; ' . FUENTE_ECOCARDIO
        . ' font-size:11pt; font-style:italic; font-weight:bold; margin-top:2.5mm; padding:0.5mm 0;">' . ecoHtml($titulo) . '</div>';
}
