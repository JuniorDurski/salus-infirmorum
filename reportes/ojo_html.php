<?php

function estilosInformeOjo(): string
{
    return '<style>
        body { color:#000; font-family:timesnewroman, freeserif, serif; font-size:11pt; }
        .ojo-page { color:#000; font-family:timesnewroman, freeserif, serif; }
        .ojo-visual-title { font-family:bookantiqua, timesnewroman, serif; font-size:18pt; font-weight:bold; margin:5mm 0 5mm; text-align:center; }
        .ojo-table { border-collapse:collapse; font-family:bookantiqua, timesnewroman, serif; font-size:10.5pt; table-layout:fixed; width:100%; }
        .ojo-table td, .ojo-table th { border:0.25mm solid #000; padding:1.8mm 2mm; vertical-align:middle; }
        .ojo-patient-label { font-weight:bold; width:30%; }
        .ojo-patient-value { width:70%; }
        .ojo-visual-table { margin-top:4mm; }
        .ojo-visual-table th { font-size:11pt; font-weight:bold; text-align:center; }
        .ojo-visual-label { font-weight:bold; width:44%; }
        .ojo-eye-value { text-align:center; width:28%; }
        .ojo-reference { line-height:1.4; }
        .ojo-finding { font-family:bookantiqua, timesnewroman, serif; font-size:11pt; margin:4.5mm 0 0 2mm; }
        .ojo-finding-label { font-weight:bold; text-decoration:underline; }
        .ojo-diagnosis { font-family:bookantiqua, timesnewroman, serif; font-size:11pt; margin:6mm 0 0 2mm; }
        .ojo-diagnosis-title { font-weight:bold; text-decoration:underline; }
        .ojo-diagnosis-line { margin:2.5mm 0 0 18mm; }
        .ojo-diagnosis-line.strong { font-weight:bold; }
    </style>';
}

function informeAgudezaVisualHtml(array $paciente, array $resultado): string
{
    return '<div class="ojo-page">'
        . '<div class="ojo-visual-title">INFORME DE AGUDEZA VISUAL</div>'
        . '<table class="ojo-table">'
        . filaDatoAgudezaOjo('Nombre', $paciente['nombre'])
        . filaDatoAgudezaOjo(etiquetaDocumento($paciente['ci'], 'Cédula de Identidad'), $paciente['ci'])
        . filaDatoAgudezaOjo('Edad', (string) $paciente['edad'] . ' años')
        . filaDatoAgudezaOjo('Fecha', $paciente['fecha'])
        . filaDatoAgudezaOjo('Código', $paciente['codigo_paciente'] ?? '')
        . filaDatoAgudezaOjo('Antecedentes', $resultado['antecedentes'] ?? '')
        . '</table>'
        . '<table class="ojo-table ojo-visual-table">'
        . '<tr><th class="ojo-visual-label">Agudeza Visual</th><th class="ojo-eye-value">O.D.</th><th class="ojo-eye-value">O.I.</th></tr>'
        . filaResultadoOjo('Visión Lejana', (string) ($resultado['vision_lejana_od'] ?? ''), (string) ($resultado['vision_lejana_oi'] ?? ''))
        . filaResultadoOjo('Visión Cercana (si corresponde)', (string) ($resultado['vision_cercana_od'] ?? ''), (string) ($resultado['vision_cercana_oi'] ?? ''))
        . filaResultadoOjo('Presión Ocular', (string) ($resultado['presion_od'] ?? '') . ' mmHg', (string) ($resultado['presion_oi'] ?? '') . ' mmHg')
        . '<tr><td class="ojo-visual-label">Referencias</td><td class="ojo-reference" colspan="2">' . nl2br(ojoHtml($resultado['referencias'] ?? '')) . '</td></tr>'
        . '</table>'
        . hallazgoOjo('Test de colores', (string) ($resultado['test_colores'] ?? ''))
        . hallazgoOjo('Fondo de Ojo', (string) ($resultado['fondo_ojo'] ?? ''))
        . hallazgoOjo('Punto próximo de convergencia', (string) ($resultado['convergencia'] ?? ''))
        . '<div class="ojo-diagnosis"><span class="ojo-diagnosis-title">Diagnóstico/s:</span>'
        . '<div class="ojo-diagnosis-line">' . nl2br(ojoHtml($resultado['diagnostico'] ?? '')) . '</div>'
        . '<div class="ojo-diagnosis-line strong">' . nl2br(ojoHtml($resultado['diagnostico_final'] ?? '')) . '</div></div>'
        . '</div>';
}

function filaDatoAgudezaOjo(string $etiqueta, $valor): string
{
    return '<tr><td class="ojo-patient-label">' . ojoHtml($etiqueta) . '</td><td class="ojo-patient-value">' . ojoHtml($valor) . '</td></tr>';
}

function filaResultadoOjo(string $etiqueta, string $derecho, string $izquierdo): string
{
    return '<tr><td class="ojo-visual-label">' . ojoHtml($etiqueta) . '</td><td class="ojo-eye-value">' . ojoHtml($derecho) . '</td><td class="ojo-eye-value">' . ojoHtml($izquierdo) . '</td></tr>';
}

function hallazgoOjo(string $etiqueta, string $valor): string
{
    return '<div class="ojo-finding"><span class="ojo-finding-label">' . ojoHtml($etiqueta) . ':</span> ' . ojoHtml($valor) . '</div>';
}

function ojoHtml($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
