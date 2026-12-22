<?php

/*
 * Diseño común de los certificados y evaluaciones por especialidad, en negro y sin fondos:
 * membrete, fecha, título, datos del postulante, texto y firma. Lo único que cambia entre ellos
 * es el contenido.
 */

function estilosCertificados(): string
{
    return '<style>
        body { color:#000; font-family:calibri, freesans, sans-serif; font-size:12pt; }
        .cert-fecha { font-size:11pt; margin:0; text-align:right; }
        .cert-titulo { font-family:timesnewroman, freeserif, serif; font-size:17pt; font-weight:bold; letter-spacing:0.3mm; margin:8mm 0 7mm; text-align:center; }
        .cert-texto p { line-height:1.55; margin:0 0 4mm; text-align:justify; }
        .cert-texto ul, .cert-texto ol { line-height:1.55; margin:0 0 4mm 6mm; padding:0; }
        .cert-texto li { margin:0 0 0.6mm; }
        .cert-atte { margin:3mm 0 0; }
    </style>';
}

/** $firmante: profesional elegido al imprimir, o null para dejar la línea de firma y sello. */
function certificadoHtml(array $plantilla, array $paciente, array $resultado, ?array $firmante, string $membrete): string
{
    return $membrete
        . '<p class="cert-fecha">Fecha del estudio: <strong>' . certificadoEscapar($paciente['fecha']) . '</strong></p>'
        . '<div class="cert-titulo">' . mb_strtoupper(certificadoEscapar($plantilla['nombre']), 'UTF-8') . '</div>'
        . datosPostulanteCertificadoHtml($paciente)
        // El texto ya viene saneado por resultadoCertificado().
        . '<div class="cert-texto">' . $resultado['texto'] . '</div>'
        . firmaCertificadoHtml($firmante, $plantilla['especialidad']);
}

/**
 * Los mismos datos en todos los certificados: el nombre ocupa toda la primera fila y debajo van
 * dos columnas, de lo más a lo menos importante. Estilos en línea: mPDF no aplica bien las clases en celdas.
 */
function datosPostulanteCertificadoHtml(array $paciente): string
{
    $filas = [
        [[etiquetaDocumento($paciente['ci'], 'C.I. Nº'), $paciente['ci']], ['Fecha de nacimiento', $paciente['fecha_nacimiento'] ?? '']],
        [['Código', $paciente['codigo_paciente'] ?? ''], ['Edad', $paciente['edad'] . ' años']],
    ];
    $celda = 'padding:1.7mm 0; vertical-align:middle;';
    $etiqueta = $celda . ' font-size:10.5pt;';
    $dato = $celda . ' font-size:11.5pt; font-weight:bold;';
    $fino = ' border-top:0.15mm solid #000;';

    $html = '<table style="border-bottom:0.35mm solid #000; border-collapse:collapse; border-top:0.35mm solid #000; color:#000;'
        . ' font-family:calibri, freesans, sans-serif; margin:0 0 8mm; table-layout:fixed; width:100%;">'
        . '<tr><td style="' . $etiqueta . ' width:34mm;">Nombre y apellido</td>'
        . '<td colspan="3" style="' . $celda . ' font-size:13.5pt; font-weight:bold;">'
        . certificadoEscapar(mb_strtoupper((string) $paciente['nombre'], 'UTF-8')) . '</td></tr>';
    foreach ($filas as [$izquierda, $derecha]) {
        $html .= '<tr><td style="' . $etiqueta . $fino . ' width:34mm;">' . certificadoEscapar($izquierda[0]) . '</td>'
            . '<td style="' . $dato . $fino . ' width:56mm;">' . certificadoEscapar($izquierda[1]) . '</td>'
            . '<td style="' . $etiqueta . $fino . ' width:38mm;">' . certificadoEscapar($derecha[0]) . '</td>'
            . '<td style="' . $dato . $fino . ' width:38mm;">' . certificadoEscapar($derecha[1]) . '</td></tr>';
    }
    return $html . '</table>';
}

/** Firma centrada: línea, profesional elegido, especialidad y registro. */
function firmaCertificadoHtml(?array $firmante, string $especialidad): string
{
    $lineas = $firmante === null
        ? ['<strong>Firma y sello del profesional</strong>', certificadoEscapar($especialidad)]
        : [
            '<span style="font-size:12pt; font-weight:bold;">' . certificadoEscapar($firmante['nombre']) . '</span>',
            certificadoEscapar($especialidad),
            'R.P. ' . certificadoEscapar($firmante['registro']),
        ];
    return '<div style="page-break-inside:avoid;"><p class="cert-atte">Atte.</p>'
        . '<table style="border-collapse:collapse; margin-top:28mm; width:100%;"><tr><td>&nbsp;</td>'
        . '<td style="border-top:0.3mm solid #000; color:#000; font-family:calibri, freesans, sans-serif; font-size:10.5pt; line-height:1.3; padding:1.5mm 0 0; text-align:center; width:76mm;">'
        . implode('<br>', $lineas) . '</td><td>&nbsp;</td></tr></table></div>';
}

function certificadoEscapar($valor): string
{
    return htmlspecialchars(trim((string) $valor), ENT_QUOTES, 'UTF-8');
}
