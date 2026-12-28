<?php

/** Estilo común de RX: títulos centrados y hallazgos con viñetas en negrita cursiva. */
function estilosInformeRx(string $fuenteFirma): string
{
    return '<style>
        body { color: #000; font-family: "Times New Roman", freeserif, serif; font-size: 10pt; }
        .rx-content { margin: 4mm 0 0; width: 100%; }
        .rx-patient { border-collapse: collapse; font-family: "Times New Roman", freeserif, serif; font-size: 12pt; line-height: 1.1; margin: 0; table-layout: fixed; width: 100%; }
        .rx-patient td { height: 6mm; padding: 0; vertical-align: middle; white-space: nowrap; }
        .rx-patient-label { width: 35%; }
        .rx-patient-separator { width: 3%; }
        .rx-patient-value { width: 17%; }
        .rx-patient-secondary-label { width: 9%; }
        .rx-patient-secondary-separator { width: 3%; }
        .rx-patient-secondary-value { width: 33%; }
        .rx-patient-rule { border-top: 0.25mm solid #000; margin: 1mm 0 0; width: 100%; }
        .rx-study-title { font-size: 14pt; font-weight: normal; margin: 19mm 0 11mm; text-align: center; }
        .rx-report-title { font-size: 11pt; font-weight: bold; margin: 0 0 5mm; text-decoration: underline; }
        .rx-findings { font-size: 11.5pt; font-style: italic; font-weight: bold; line-height: 1.25; margin: 0 0 0 9mm; padding-left: 4mm; }
        .rx-findings li { padding: 0 0 1mm 1.5mm; }
        .rx-study { margin-top: 13mm; }
        .rx-study-following { margin-top: 10mm; }
        .rx-secondary-title { font-size: 14pt; font-weight: normal; margin: 0 0 7mm; text-align: center; }
        .rx-signature { font-size: 10pt; line-height: 1.15; margin: 12mm 0 0; }
        .rx-signature-name { font-family: ' . $fuenteFirma . ', freeserif, serif; font-size: 26pt; line-height: 1; margin: 1mm 0 0; }
        .rx-registration { font-family: "Times New Roman", freeserif, serif; font-size: 12pt; margin: 1.5mm 0 0 9.5mm; }
        .rx-bottom-rule { border-top: 0.25mm solid #000; margin: 5mm 0 0; width: 100%; }
        .rx-disc-space { height: 8mm; }
    </style>';
}

/** Textos de cada escuela, separados del formato común del PDF. */
function estudiosInformeRx(string $escuela): array
{
    $escuela = mb_strtoupper(trim($escuela), 'UTF-8');
    $torax = [
        'titulo' => 'RADIOGRAFÍA DE TÓRAX PA',
        'hallazgos' => [
            'Pulmones aireados, hilos simétricos, trama hiliar e hilo basal conservada.',
            'Índice cardiopulmonar conservado.',
            'Mediastino no ensanchado.',
            'Senos cardio y costofrénicos libres.',
            'No se identifican signos de consolidación.',
        ],
    ];
    $lumbar = [
        'titulo' => 'RADIOGRAFIA DE COLUMNA LUMBAR AP Y LATERAL',
        'hallazgos' => [
            'Alineacion sagital y altura de los cuerpos vertebrales conservados',
            'Mineralización osea conservada',
            'No se aprecian trazos de fracturas',
        ],
    ];
    $senos = [
        'titulo' => 'RADIOGRAFÍA DE SENOS PARANASALES.',
        'hallazgos' => [
            'Senos frontales bien aireados.',
            'Antros maxilares libres.',
            'Tabique nasal conservado.',
        ],
    ];

    switch ($escuela) {
        case 'LICEMIL':
        case 'LICEMIL | CARDENAS':
        case 'LICEMIL | SANTOS':
            $torax['titulo'] = 'RADIOGRAFÍA DE TÓRAX PA Y LATERAL';
            $senos['titulo'] = 'RADIOGRAFÍA DE SENOS PARANASALES';
            $senos['hallazgos'][0] = 'Senos nasales bien aireados.';
            return [$torax, $senos];

        case 'ACADEMIL':
        case 'EMABEL':
            $torax['titulo'] = 'RADIOGRAFÍA DE TÓRAX PA. Y LATERAL.';
            $torax['hallazgos'][0] = 'Pulmones aireados, hilios simétricos, trama hiliar e hilio basal conservada.';
            if ($escuela === 'ACADEMIL') {
                $torax['hallazgos'][4] = 'Material de osteosíntesis a nivel de la clavícula derecha.';
            }
            $lumbar = [
                'titulo' => 'RADIOGRAFÍA DE COLUMNA LUMBO SACRA AP. LAT.',
                'hallazgos' => [
                    'Alineación sagital y altura de los cuerpos vertebrales conservados.',
                    'Mineralización ósea conservada.',
                    'No se aprecian trazos de fractura.',
                ],
            ];
            return [$torax, $lumbar, $senos];

        case 'DISERSANFA':
            $torax['titulo'] = 'RADIOGRAFÍA DE TÓRAX PA.';
            $torax['hallazgos'][0] = 'Pulmones aireados, hilios simétricos, trama hiliar e hilio basal conservada.';
            return [$torax, [
                'titulo' => 'RADIOGRAFÍA DE CRÁNEO AP.',
                'hallazgos' => [
                    'Mineralización ósea conservada.',
                    'No se aprecian trazos de fractura por este método.',
                    'Antros maxilares libres.',
                ],
            ]];

        case 'DISERGEMIL':
            $torax['titulo'] = 'RADIOGRAFÍA DE TÓRAX PA Y LATERAL';
            break;
    }

    return [$torax, $lumbar];
}

/** Todas las variantes comparten los mismos títulos, viñetas y espaciados. */
function estudiosInformeRxHtml(string $escuela): string
{
    $html = '';
    foreach (estudiosInformeRx($escuela) as $indice => $estudio) {
        $titulo = htmlspecialchars($estudio['titulo'], ENT_QUOTES, 'UTF-8');
        if ($indice === 0) {
            $html .= '<div class="rx-study-title">' . $titulo . '</div>'
                . '<div class="rx-report-title">INFORME RADIOLÓGICO:</div>';
        } else {
            $clase = $indice > 1 ? 'rx-study rx-study-following' : 'rx-study';
            $html .= '<div class="' . $clase . '"><div class="rx-secondary-title">' . $titulo . '</div>';
        }

        $html .= '<ul class="rx-findings">';
        foreach ($estudio['hallazgos'] as $hallazgo) {
            $html .= '<li>' . htmlspecialchars($hallazgo, ENT_QUOTES, 'UTF-8') . '</li>';
        }
        $html .= '</ul>' . ($indice > 0 ? '</div>' : '');
    }
    return $html;
}
