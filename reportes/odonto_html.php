<?php

function estilosInformeOdonto(): string
{
    return '<style>
        body { color:#000; font-family:timesnewroman, freeserif, serif; font-size:10pt; }
        .od-page { color:#000; font-family:timesnewroman, freeserif, serif; }
        .od-heading { line-height:1.08; margin:1mm 0 3mm; text-align:center; }
        .od-heading-title { font-size:14pt; font-style:italic; font-weight:bold; margin-bottom:1.2mm; }
        .od-heading-brand, .od-heading-license { font-size:10.5pt; font-style:italic; font-weight:bold; }
        .od-heading-professional { font-size:10.5pt; font-weight:bold; margin-top:1.5mm; }
        .od-heading-role { font-size:10.5pt; }
        .od-heading-registration { font-size:10.5pt; font-style:italic; }
        .od-patient { border-collapse:collapse; font-size:11.5pt; font-weight:bold; table-layout:fixed; width:100%; }
        .od-patient td { padding:1.5mm 0; vertical-align:bottom; }
        .od-patient-name { margin:3mm 0 0; }
        .od-patient-meta { margin:0 0 2.5mm; }
        .od-patient-meta td, .od-name-label { white-space:nowrap; }
        .od-value { border-bottom:0.25mm solid #000; font-weight:normal; padding-left:2mm !important; }
        .od-age-label, .od-date-label, .od-code-label { padding-left:3mm !important; }
        .od-report-result { font-size:11.5pt; height:144mm; line-height:1.5; padding:8mm 5mm 0; text-align:justify; }
        .od-report-signature { font-size:10.5pt; line-height:1.1; margin-left:auto; text-align:center; width:42%; }
        .od-report-signature-name { font-size:11pt; font-weight:bold; }
        .od-report-signature-role { font-size:10.5pt; font-weight:bold; }
        .od-report-signature-registration { font-style:italic; }
        .od-odontogram { margin:1.5mm 0 2.5mm; text-align:center; }
        .od-odontogram img { height:67.8mm; width:100%; }
        .od-table { border-collapse:collapse; font-size:9.5pt; page-break-inside:avoid; table-layout:fixed; width:100%; }
        .od-table th, .od-table td { border:0.25mm solid #000; padding:1.2mm 2mm; vertical-align:middle; }
        .od-table th { font-weight:bold; text-align:center; }
        .od-treatment-label { font-size:9pt; font-weight:bold; text-align:center; width:26%; }
        .od-treatment-value { height:6mm; line-height:1.15; white-space:pre-line; width:74%; }
        .od-treatment-long .od-treatment-label, .od-treatment-long .od-treatment-value { height:9mm; }
        .od-exam { margin-top:3mm; }
        .od-exam-status { font-size:10.5pt; font-weight:bold; height:34mm; line-height:2; width:36%; }
        .od-exam-signature { height:34mm; text-align:center; vertical-align:bottom !important; width:64%; }
        .od-check-marked { font-size:11.5pt; }
        .od-signature-name { font-size:11pt; font-weight:bold; }
        .od-signature-role { font-size:10.5pt; font-weight:bold; }
        .od-signature-registration { font-size:10.5pt; font-style:italic; }
    </style>';
}

function cabeceraProfesionalOdontoHtml(string $titulo): string
{
    return '<div class="od-heading">'
        . '<div class="od-heading-title">' . odontoHtml($titulo) . '</div>'
        . '<div class="od-heading-brand">ODONTORISA</div>'
        . '<div class="od-heading-license">HABILITADO POR EL MSPYBS SEGÚN RESOLUCIÓN SG NRO 312/2020</div>'
        . '<div class="od-heading-professional">Dra. Dora E. Florentín</div>'
        . '<div class="od-heading-role">Odontóloga</div>'
        . '<div class="od-heading-registration">Reg. Prof. 3.050</div>'
        . '</div>';
}

function datosPacienteOdontoHtml(array $paciente): string
{
    // "DOCUMENTO" necesita más lugar que "C.I.".
    $etiqueta = etiquetaDocumento($paciente['ci'], 'C.I.', 'DOCUMENTO');
    $anchos = $etiqueta === 'C.I.' ? [7, 19, 10, 13, 10, 17, 11, 13] : [17, 14, 10, 12, 10, 14, 11, 12];
    return '<table class="od-patient od-patient-name"><tr>'
        . '<td class="od-name-label" width="28%">NOMBRE Y APELLIDO:</td>'
        . '<td class="od-value" width="72%">' . odontoHtml($paciente['nombre']) . '</td>'
        . '</tr></table>'
        . '<table class="od-patient od-patient-meta"><tr>'
        . '<td width="' . $anchos[0] . '%">' . $etiqueta . ':</td><td class="od-value" width="' . $anchos[1] . '%">' . odontoHtml($paciente['ci']) . '</td>'
        . '<td class="od-age-label" width="' . $anchos[2] . '%">EDAD:</td><td class="od-value" width="' . $anchos[3] . '%">' . odontoHtml($paciente['edad']) . ' AÑOS</td>'
        . '<td class="od-date-label" width="' . $anchos[4] . '%">FECHA:</td><td class="od-value" width="' . $anchos[5] . '%">' . odontoHtml($paciente['fecha']) . '</td>'
        . '<td class="od-code-label" width="' . $anchos[6] . '%">CÓDIGO:</td><td class="od-value" width="' . $anchos[7] . '%">' . odontoHtml($paciente['codigo_paciente'] ?? '') . '</td>'
        . '</tr></table>';
}

function informePanoramicoOdontoHtml(array $paciente, string $resultado): string
{
    $contenido = $resultado !== '' ? nl2br(odontoHtml($resultado)) : '&nbsp;';
    return '<div class="od-page">'
        . cabeceraProfesionalOdontoHtml('INFORME DE RADIOGRAFÍA PANORÁMICA')
        . datosPacienteOdontoHtml($paciente)
        . '<div class="od-report-result">' . $contenido . '</div>'
        . '<div class="od-report-signature">'
        . '<div class="od-report-signature-name">DRA. DORA FLORENTÍN</div>'
        . '<div class="od-report-signature-role">ODONTÓLOGA</div>'
        . '<div class="od-report-signature-registration">REG. 3.050</div>'
        . '</div></div>';
}

function fichaOdontologicaHtml(array $paciente, array $campos, string $odontograma): string
{
    return '<div class="od-page">'
        . cabeceraProfesionalOdontoHtml('FICHA ODONTOLÓGICA')
        . datosPacienteOdontoHtml($paciente)
        . '<div class="od-odontogram"><img src="' . odontoHtml($odontograma) . '"></div>'
        . '<table class="od-table od-treatments">'
        . '<tr><th colspan="2">TRATAMIENTOS</th></tr>'
        . filaTratamientoOdonto('CARIES', $campos['caries'])
        . filaTratamientoOdonto('DIENTE A EXTRAER', $campos['diente_extraer'])
        . filaTratamientoOdonto('ESPACIO DE DIENTE CON PRÓTESIS FIJA', $campos['protesis_fija'], true)
        . filaTratamientoOdonto('OTROS', $campos['otros'])
        . '</table>'
        . '<table class="od-table od-exam">'
        . '<tr><th>EXAMEN BUCAL</th><th>FIRMA DEL PROFESIONAL</th></tr>'
        . '<tr><td class="od-exam-status">'
        . '<span class="od-check-marked">( X ) APTO</span><br>'
        . '( &nbsp; ) NO APTO<br>'
        . '( &nbsp; ) EN TRATAMIENTO'
        . '</td><td class="od-exam-signature">'
        . '<div class="od-signature-name">Dra. Dora E. Florentín</div>'
        . '<div class="od-signature-role">ODONTÓLOGA</div>'
        . '<div class="od-signature-registration">Reg. Prof. 3.050</div>'
        . '</td></tr></table></div>';
}

function filaTratamientoOdonto(string $etiqueta, string $valor, bool $larga = false): string
{
    $clase = $larga ? ' class="od-treatment-long"' : '';
    return '<tr' . $clase . '><td class="od-treatment-label">' . odontoHtml($etiqueta) . '</td>'
        . '<td class="od-treatment-value">' . nl2br(odontoHtml($valor)) . '</td></tr>';
}

function odontoHtml($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
