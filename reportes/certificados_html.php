<?php

/*
 * Diseño común de los certificados y evaluaciones por especialidad: marco, membrete, título,
 * datos del postulante, texto y firma. Lo único que cambia entre ellos es el contenido.
 */

const COLOR_CERTIFICADO = '#1F3A4D';

/** mPDF con un marco fino en todas las hojas, también en las de continuación. */
final class CertificadosPdf extends \Mpdf\Mpdf
{
    public function Header($content = '')
    {
        parent::Header($content);
        $this->SetDrawColor(31, 58, 77);
        $this->SetLineWidth(0.5);
        $this->Rect(8, 8, $this->w - 16, $this->h - 16);
        $this->SetLineWidth(0.15);
        $this->Rect(9.4, 9.4, $this->w - 18.8, $this->h - 18.8);
        $this->SetDrawColor(0);
        $this->SetLineWidth(0.2);
    }
}

function estilosCertificados(): string
{
    return '<style>
        body { color:#000; font-family:calibri, freesans, sans-serif; font-size:12.5pt; }
        .cert-titulo { color:' . COLOR_CERTIFICADO . '; font-family:timesnewroman, freeserif, serif; font-size:18pt; font-weight:bold; letter-spacing:0.2mm; margin:7mm 0 0; text-align:center; }
        .cert-adorno { border-top:0.5mm solid ' . COLOR_CERTIFICADO . '; margin:2.5mm auto 8mm; width:34mm; }
        .cert-texto p { line-height:1.6; margin:0 0 4.5mm; text-align:justify; }
        .cert-texto ul, .cert-texto ol { line-height:1.6; margin:0 0 4mm 6mm; padding:0; }
        .cert-texto li { margin:0 0 1mm; }
        .cert-atte { margin:3mm 0 0; }
    </style>';
}

function certificadoHtml(array $plantilla, array $paciente, array $resultado, string $membrete): string
{
    return $membrete
        . '<div class="cert-titulo">' . mb_strtoupper(certificadoEscapar($plantilla['nombre']), 'UTF-8') . '</div>'
        . '<div class="cert-adorno"></div>'
        . datosPostulanteCertificadoHtml($paciente)
        . hallazgosCertificadoHtml($plantilla, $resultado['hallazgos'])
        // El texto ya viene saneado por resultadoCertificado().
        . '<div class="cert-texto">' . $resultado['texto'] . '</div>'
        . firmaCertificadoHtml($plantilla['firma'] ?? []);
}

/** Los mismos datos, en el mismo orden, en todos los certificados. */
function datosPostulanteCertificadoHtml(array $paciente): string
{
    $filas = [
        [['Nombre y apellido', mb_strtoupper((string) $paciente['nombre'], 'UTF-8')], ['Código', $paciente['codigo_paciente'] ?? '']],
        [['Número de cédula', $paciente['ci']], ['Edad', $paciente['edad'] . ' años']],
        [['Fecha de nacimiento', $paciente['fecha_nacimiento'] ?? ''], ['Fecha del estudio', $paciente['fecha']]],
    ];
    return cuadroCertificadoHtml($filas, ['37mm', '66mm', '32mm', '31mm'], true);
}

/** Hallazgos del examen en dos columnas (Urología). */
function hallazgosCertificadoHtml(array $plantilla, array $valores): string
{
    $hallazgos = $plantilla['hallazgos'] ?? [];
    if ($hallazgos === []) return '';
    $filas = [];
    foreach (array_chunk($hallazgos, 2) as $par) {
        $filas[] = array_map(
            static fn(array $hallazgo): array => [$hallazgo['etiqueta'], $valores[$hallazgo['clave']] ?? ''],
            $par
        );
    }
    return cuadroCertificadoHtml($filas, ['37mm', '58mm', '24mm', '47mm'], false);
}

/** Cuadro de etiqueta y valor en dos columnas. Estilos en línea: mPDF no aplica bien las clases en celdas. */
function cuadroCertificadoHtml(array $filas, array $anchos, bool $resaltarValor): string
{
    $borde = 'border:0.2mm solid #B8C4CC; padding:2mm 2.5mm; vertical-align:middle;';
    $etiqueta = $borde . ' background-color:#EEF2F5; color:' . COLOR_CERTIFICADO . '; font-size:10pt; font-weight:bold;';
    $dato = $borde . ' color:#000; font-size:11pt;' . ($resaltarValor ? ' font-weight:bold;' : '');
    $html = '<table style="border-collapse:collapse; font-family:calibri, freesans, sans-serif; margin:0 0 7mm; table-layout:fixed; width:100%;">';
    foreach ($filas as $par) {
        $html .= '<tr>';
        foreach ($par as $indice => [$nombre, $valor]) {
            $html .= '<td style="' . $etiqueta . ' width:' . $anchos[$indice * 2] . ';">' . certificadoEscapar($nombre) . '</td>'
                . '<td style="' . $dato . ' width:' . $anchos[$indice * 2 + 1] . ';">' . certificadoEscapar($valor) . '</td>';
        }
        $html .= '</tr>';
    }
    return $html . '</table>';
}

/** Firma centrada: línea, profesional si está definido, y especialidad. */
function firmaCertificadoHtml(array $firma): string
{
    $lineas = [];
    if (($firma['nombre'] ?? '') !== '') {
        $lineas[] = '<span style="font-family:timesnewroman, freeserif, serif; font-size:13pt; font-weight:bold;">' . certificadoEscapar($firma['nombre']) . '</span>';
        $lineas[] = certificadoEscapar($firma['especialidad'] ?? '');
        if (($firma['registro'] ?? '') !== '') $lineas[] = certificadoEscapar($firma['registro']);
    } else {
        $lineas[] = '<strong>Firma y sello del profesional</strong>';
        $lineas[] = certificadoEscapar($firma['especialidad'] ?? '');
    }
    return '<div style="page-break-inside:avoid;"><p class="cert-atte">Atte.</p>'
        . '<table style="border-collapse:collapse; margin-top:30mm; width:100%;"><tr><td>&nbsp;</td>'
        . '<td style="border-top:0.3mm solid #000; color:#000; font-family:calibri, freesans, sans-serif; font-size:10.5pt; line-height:1.3; padding:1.5mm 0 0; text-align:center; width:72mm;">'
        . implode('<br>', $lineas) . '</td><td>&nbsp;</td></tr></table></div>';
}

function certificadoEscapar($valor): string
{
    return htmlspecialchars(trim((string) $valor), ENT_QUOTES, 'UTF-8');
}
