<?php

/*
 * Arma el PDF de los documentos del consultorio. La receta usa hojas propias: dos mitades con
 * línea de corte, arriba la prescripción y abajo las indicaciones.
 */

require_once __DIR__ . '/consultorio_html.php';

// Mitad de una hoja A4, en milímetros. El contenido va entre los datos del paciente y la firma.
const RECETA_ALTO_MITAD = 148.5;
const RECETA_MARGEN = 20;
const RECETA_ANCHO = 170;
const RECETA_CONTENIDO_DESDE = 53;
const RECETA_CONTENIDO_ALTO = 60;
const RECETA_FIRMA_DESDE = 112;
const RECETA_PIE_DESDE = 139;

/** Un único PDF: cada documento empieza en una página nueva y numera las suyas. */
function pdfConsultorio(string $titulo, array $documentos, string $portada): string
{
    $margenes = ['margin-left' => 20, 'margin-right' => 20, 'margin-top' => 35, 'margin-bottom' => 18];
    $mpdf = new \Mpdf\Mpdf(configurarFuentesInforme([
        'mode' => 'utf-8', 'format' => 'A4',
        'margin_left' => 20, 'margin_right' => 20, 'margin_top' => 35, 'margin_bottom' => 18,
        'margin_header' => 9, 'margin_footer' => 8,
    ]));
    $mpdf->SetTitle($titulo);
    $mpdf->SetAuthor(NOMBRE_CLINICA);
    $mpdf->jSWord = 1; // Al justificar se separan las palabras, no las letras.
    $mpdf->WriteHTML(strip_tags(estilosDocumentoConsultorio()), \Mpdf\HTMLParserMode::HEADER_CSS);

    $paginas = $portada === '' ? [] : [['html' => $portada, 'nota' => '', 'anulado' => false]];
    foreach ($documentos as $documento) {
        $pagina = [
            'nota' => $documento['rectificado_en'] === null ? '' : "Versión {$documento['version']}, rectificada el " . fechaPantalla($documento['rectificado_en']),
            'anulado' => $documento['anulado_en'] !== null,
        ];
        if ($documento['tipo'] === 'RECETA') {
            foreach (hojasReceta($documento, $pagina['nota']) as $hoja) $paginas[] = ['html' => $hoja, 'receta' => true] + $pagina;
        } else {
            $paginas[] = ['html' => documentoConsultorioHtml($documento)] + $pagina;
        }
    }
    foreach ($paginas as $pagina) {
        // La receta lleva el membrete y el número de página dentro de cada mitad.
        $esReceta = !empty($pagina['receta']);
        $mpdf->SetHTMLHeader($esReceta ? '' : membreteClinicaHtml(true));
        $mpdf->AddPageByArray(['resetpagenum' => 1] + ($esReceta ? array_fill_keys(array_keys($margenes), 0) : $margenes));
        $mpdf->SetHTMLFooter($esReceta ? '' : '<table style="' . FUENTE_DOCUMENTO . ' font-size:9pt; width:100%;"><tr><td style="text-align:left;">' . $pagina['nota'] . '</td><td style="text-align:right;">Página {PAGENO} de {nbpg}</td></tr></table>');
        $mpdf->SetWatermarkText($pagina['anulado'] ? 'ANULADO' : '');
        $mpdf->showWatermarkText = $pagina['anulado'];
        $mpdf->WriteHTML($pagina['html'], \Mpdf\HTMLParserMode::HTML_BODY);
    }
    return $mpdf->Output('', 'S');
}

/**
 * Hojas de una receta. Si la prescripción o las indicaciones no entran en su mitad, siguen en
 * otra: cada parte numera las suyas, porque al cortar la hoja quedan separadas.
 */
function hojasReceta(array $documento, string $nota): array
{
    $partes = [];
    foreach (partesReceta($documento['contenido']) as $titulo => $renglones) {
        $grupos = repartirReceta($renglones);
        foreach ($grupos as $i => $html) {
            $partes[$i][] = [$titulo, $html, 'Página ' . ($i + 1) . ' de ' . count($grupos)];
        }
    }
    $hojas = [];
    foreach (array_chunk(array_merge(...$partes), 2) as $mitades) {
        $html = '<div style="border-top:0.2mm dashed #000; height:0.1mm; left:3mm; position:absolute; top:' . RECETA_ALTO_MITAD . 'mm; width:204mm;"></div>';
        foreach ($mitades as $i => [$titulo, $contenido, $numero]) {
            $caja = static fn(float $desde, string $interior): string => '<div style="left:' . RECETA_MARGEN . 'mm; position:absolute; top:'
                . ($i * RECETA_ALTO_MITAD + $desde) . 'mm; width:' . RECETA_ANCHO . 'mm;">' . $interior . '</div>';
            $html .= $caja(6, encabezadoRecetaHtml($documento, $titulo))
                . $caja(RECETA_CONTENIDO_DESDE, $contenido)
                . $caja(RECETA_FIRMA_DESDE, tablaFirmaHtml($documento['profesional_datos'], 10))
                . $caja(RECETA_PIE_DESDE, '<table style="' . FUENTE_DOCUMENTO . ' font-size:9pt; width:100%;"><tr><td style="text-align:left;">'
                    . $nota . '</td><td style="text-align:right;">' . $numero . '</td></tr></table>');
        }
        $hojas[] = $html;
    }
    return $hojas;
}

/** Reparte los renglones en grupos que entran en media hoja; uno muy largo se parte entre palabras. */
function repartirReceta(array $renglones): array
{
    static $medidor = null;
    $medidor ??= new \Mpdf\Mpdf(configurarFuentesInforme([
        'mode' => 'utf-8', 'format' => [RECETA_ANCHO, 2000],
        'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0,
    ]));
    $medidor->jSWord = 1;
    $medidor->WriteHTML(strip_tags(estilosDocumentoConsultorio()), \Mpdf\HTMLParserMode::HEADER_CSS);
    $alto = static function (string $html) use ($medidor): float {
        $medidor->AddPage();
        $medidor->WriteHTML($html . '<div style="font-size:1pt; line-height:1;">&nbsp;</div>', \Mpdf\HTMLParserMode::HTML_BODY);
        return $medidor->y;
    };
    $entra = static fn(string $html): bool => $alto($html) <= RECETA_CONTENIDO_ALTO;

    $grupos = [];
    $actual = '';
    while ($renglones !== []) {
        [$destacado, $texto] = array_shift($renglones);
        $html = renglonRecetaHtml($destacado, $texto);
        if ($entra($actual . $html)) {
            $actual .= $html;
        } elseif ($actual !== '') {
            $grupos[] = $actual;
            $actual = '';
            array_unshift($renglones, [$destacado, $texto]);
        } else {
            // Un solo renglón más alto que la mitad: va lo que entra y sigue en la próxima.
            // Nunca se corta después de un número: "5" y "ml" van siempre juntos.
            $palabras = preg_split('/(?<=[^\d\s]\s)/u', $texto);
            $desde = 1;
            $hasta = count($palabras) - 1;
            while ($desde < $hasta) {
                $medio = intdiv($desde + $hasta + 1, 2);
                if ($entra(renglonRecetaHtml($destacado, implode('', array_slice($palabras, 0, $medio))))) $desde = $medio;
                else $hasta = $medio - 1;
            }
            $grupos[] = renglonRecetaHtml($destacado, implode('', array_slice($palabras, 0, $desde)));
            $resto = implode('', array_slice($palabras, $desde));
            $sigue = $destacado === '' || str_ends_with($destacado, ' (continuación):') ? $destacado : rtrim($destacado, ':') . ' (continuación):';
            if (trim($resto) !== '') array_unshift($renglones, [$sigue, $resto]);
        }
    }
    if ($actual !== '') $grupos[] = $actual;
    return $grupos;
}
