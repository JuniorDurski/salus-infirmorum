<?php

/*
 * Diseño del PDF de recibos de postulantes: cuatro por hoja oficio (1/4 oficio
 * cada uno) con línea de corte. Lo usa reportes/recibos.php.
 */

require_once __DIR__ . '/../backend/recibos_service.php';
require_once __DIR__ . '/membrete_clinica.php';

// Hoja oficio (215,9 × 355,6 mm) dividida en cuatro ranuras fijas de recibo.
const RECIBOS_POR_PAGINA = 4;
const RECIBOS_MARGEN_SUPERIOR = 7;
const RECIBOS_MARGEN_IZQUIERDO = 9;
const RECIBOS_ANCHO = 197.9;
const RECIBOS_ALTO = 80;
const RECIBOS_SEPARACION = 6.8;

/** Arma el PDF: cuatro recibos por hoja, en el orden recibido. */
function pdfRecibos(array $recibos, string $fechaImpresion): \Mpdf\Mpdf
{
    $mpdf = new \Mpdf\Mpdf(configurarFuentesInforme([
        'mode' => 'utf-8',
        'format' => 'Legal',
        'margin_top' => RECIBOS_MARGEN_SUPERIOR,
        'margin_bottom' => 5,
        'margin_left' => RECIBOS_MARGEN_IZQUIERDO,
        'margin_right' => RECIBOS_MARGEN_IZQUIERDO,
        'margin_header' => 0,
        'margin_footer' => 0,
    ]));
    $mpdf->SetTitle(count($recibos) === 1 ? 'Recibo Nº ' . numeroRecibo($recibos[0]['numero']) : 'Recibos de postulantes');
    $mpdf->SetAuthor('Clínica Médica Florentín');
    $mpdf->SetDisplayMode('fullpage');

    $mpdf->WriteHTML(estilosRecibos(), \Mpdf\HTMLParserMode::HEADER_CSS);
    // Cada recibo se ubica en su ranura de 1/4 de hoja: aunque un texto sea largo,
    // siempre entran cuatro por página. Solo los recibos con textos largos usan
    // overflow:auto (mPDF reduce la letra hasta que entre), porque es diez veces
    // más lento; el resto entra en la ranura con el tamaño normal.
    foreach (array_chunk($recibos, RECIBOS_POR_PAGINA) as $indicePagina => $pagina) {
        if ($indicePagina > 0) {
            $mpdf->AddPage();
        }
        $html = '';
        foreach ($pagina as $posicion => $recibo) {
            $arriba = RECIBOS_MARGEN_SUPERIOR + $posicion * (RECIBOS_ALTO + RECIBOS_SEPARACION);
            if ($posicion > 0) {
                $html .= '<div class="corte" style="top:' . ($arriba - RECIBOS_SEPARACION / 2) . 'mm;"></div>';
            }
            $html .= '<div class="recibo-caja" style="top:' . $arriba . 'mm; overflow:'
                . (reciboNecesitaAjuste($recibo) ? 'auto' : 'hidden') . ';">'
                . reciboHtml($recibo, $fechaImpresion) . '</div>';
        }
        $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);
    }
    return $mpdf;
}

/**
 * Estima si el recibo ocupa más líneas que las previstas en su ranura: nombre o
 * descripción que pasan a dos renglones, o un pie con más de dos renglones.
 */
function reciboNecesitaAjuste(array $recibo): bool
{
    $largo = static fn(string $texto): int => mb_strlen(trim($texto), 'UTF-8');
    if ($largo((string) ($recibo['registro']['nombre'] ?? '')) > 44
        || $largo((string) ($recibo['descripcion'] ?? '')) > 72
        || $largo(recibosNumeroEnLetras((int) round((float) $recibo['monto']))) > 70) {
        return true;
    }
    $renglones = 0;
    foreach (reciboLineasPie($recibo) as $linea) {
        $renglones += (int) ceil($largo(html_entity_decode(strip_tags($linea), ENT_QUOTES, 'UTF-8')) / 92);
    }
    return $renglones > 2;
}

function estilosRecibos(): string
{
    // Azul del logo de la clínica.
    return '
        body { color: #1d2733; font-family: calibri, winarial, freesans, sans-serif; font-size: 9pt; }
        .recibo-caja { border: 0.35mm solid #0b3d91; height: ' . RECIBOS_ALTO . 'mm; left: ' . RECIBOS_MARGEN_IZQUIERDO . 'mm; overflow: hidden; position: absolute; width: ' . RECIBOS_ANCHO . 'mm; }
        table.recibo { border-collapse: collapse; width: 100%; }
        table.recibo td { vertical-align: top; }
        td.cab-logo { border-bottom: 0.35mm solid #0b3d91; padding: 1.8mm 1mm 1.4mm 3mm; text-align: center; vertical-align: middle; width: 30mm; }
        td.cab-clinica { border-bottom: 0.35mm solid #0b3d91; padding: 1.8mm 2mm 1.4mm 1.5mm; vertical-align: middle; }
        td.cab-numero { background-color: #0b3d91; border-bottom: 0.35mm solid #0b3d91; color: #ffffff; padding: 1.6mm 3mm; text-align: center; vertical-align: middle; width: 50mm; }
        .clinica { color: #0b3d91; font-family: timesnewroman, freeserif, serif; font-size: 15.5pt; font-weight: bold; letter-spacing: 0.3pt; }
        .clinica-sub { color: #0b3d91; font-size: 8pt; font-weight: bold; letter-spacing: 0.8pt; }
        .clinica-dato { color: #3c4a59; font-size: 8pt; }
        .titulo-recibo { font-size: 14pt; font-weight: bold; letter-spacing: 2.5pt; }
        .numero-recibo { font-size: 16pt; font-weight: bold; padding: 0.3mm 0; }
        .fecha-impresion { font-size: 7.8pt; }
        td.cuerpo { padding: 1.8mm 4mm 1mm; }
        table.campos { border-collapse: collapse; width: 100%; }
        table.campos td { padding: 1mm 0 0.6mm; vertical-align: bottom; }
        td.etiqueta { color: #51606f; font-size: 8.6pt; white-space: nowrap; width: 30mm; }
        td.etiqueta-der { color: #51606f; font-size: 8.6pt; padding-left: 4mm; text-align: right; white-space: nowrap; }
        td.valor { border-bottom: 0.2mm dotted #9aa7b5; font-size: 10.4pt; font-weight: bold; }
        td.valor-der { border-bottom: 0.2mm dotted #9aa7b5; font-size: 10.4pt; font-weight: bold; text-align: center; width: 30mm; }
        td.importes { padding: 0.6mm 4mm 1.6mm; }
        table.montos { border-collapse: collapse; width: 100%; }
        table.montos td { border: 0.25mm solid #c9d3e3; padding: 1.4mm 2mm; text-align: center; vertical-align: middle; width: 25%; }
        .monto-etiqueta { color: #51606f; font-size: 7.2pt; font-weight: bold; letter-spacing: 0.4pt; }
        .monto-valor { font-size: 11.5pt; font-weight: bold; }
        td.monto-actual { background-color: #eaf0fb; color: #0b3d91; }
        td.saldo-pendiente { background-color: #fdecea; color: #b42318; }
        td.saldo-cancelado { background-color: #e7f5ec; color: #1a7f37; }
        td.pie { padding: 0 4mm 1.8mm; }
        table.pie-tabla { border-collapse: collapse; width: 100%; }
        table.pie-tabla td { vertical-align: bottom; }
        .pie-dato { color: #3c4a59; font-size: 7.8pt; line-height: 1.35; }
        .pie-dato b { color: #1d2733; }
        td.firma { padding-left: 8mm; width: 62mm; }
        table.firma-tabla { border-collapse: collapse; width: 100%; }
        td.firma-espacio { height: 8mm; }
        td.firma-linea { border-top: 0.25mm solid #1d2733; color: #51606f; font-size: 7.6pt; padding-top: 0.8mm; text-align: center; }
        .corte { border-top: 0.25mm dashed #8a96a3; height: 0.1mm; left: 3mm; position: absolute; width: 209.9mm; }
    ';
}

function reciboHtml(array $recibo, string $fechaImpresion): string
{
    $registro = $recibo['registro'];
    $logo = h(str_replace('\\', '/', dirname(__DIR__) . '/images/img_logo.png'));
    $monto = (float) $recibo['monto'];
    $saldo = (float) $recibo['saldo'];
    $total = (float) ($registro['total'] ?? 0);

    $celdaSaldo = $saldo > 0
        ? '<td class="saldo-pendiente"><div class="monto-etiqueta">SALDO PENDIENTE</div><div class="monto-valor">Gs. ' . recibosGuaranies($saldo) . '</div></td>'
        : '<td class="saldo-cancelado"><div class="monto-etiqueta">SALDO</div><div class="monto-valor">CANCELADO</div></td>';
    $lineasPie = reciboLineasPie($recibo);

    return '<table class="recibo">'
        . '<tr>'
        . '<td class="cab-logo"><img src="' . $logo . '" style="height:17mm; width:21.2mm;"></td>'
        . '<td class="cab-clinica">'
        . '<div class="clinica">CLÍNICA MÉDICA FLORENTÍN</div>'
        . '<div class="clinica-sub">CENTRO DE ANÁLISIS CLÍNICOS</div>'
        . '<div class="clinica-dato">Villa Elisa: Calle 7 y Von Polesky · Guajayvi: Barrio Centro Santa Rosa</div>'
        . '<div class="clinica-dato">Celular: +595 987 67 88 88</div>'
        . '</td>'
        . '<td class="cab-numero">'
        . '<div class="titulo-recibo">RECIBO</div>'
        . '<div class="numero-recibo">Nº ' . numeroRecibo($recibo['numero']) . '</div>'
        . '<div class="fecha-impresion">Fecha de impresión: ' . h($fechaImpresion) . '</div>'
        . '</td>'
        . '</tr>'
        . '<tr><td colspan="3" class="cuerpo"><table class="campos">'
        . '<tr><td class="etiqueta">Recibí de:</td><td class="valor">' . h($registro['nombre'] ?? '') . '</td>'
        . '<td class="etiqueta-der">C.I. Nº:</td><td class="valor-der">' . h(cedulaRecibo((string) ($registro['documento'] ?? ''))) . '</td></tr>'
        . '<tr><td class="etiqueta">Código postulante:</td><td class="valor">' . h($registro['codigo_informe'] ?? '') . '</td>'
        . '<td class="etiqueta-der">Fecha del estudio médico:</td><td class="valor-der">' . fechaRecibo($registro['fecha_estudio'] ?? '') . '</td></tr>'
        . '<tr><td class="etiqueta">La suma de:</td><td class="valor" colspan="3">GUARANÍES ' . h(recibosNumeroEnLetras((int) round($monto))) . '</td></tr>'
        . '<tr><td class="etiqueta">En concepto de:</td><td class="valor" colspan="3">' . h($recibo['descripcion']) . '</td></tr>'
        . '</table></td></tr>'
        . '<tr><td colspan="3" class="importes"><table class="montos"><tr>'
        . '<td><div class="monto-etiqueta">TOTAL DEL ESTUDIO</div><div class="monto-valor">Gs. ' . recibosGuaranies($total) . '</div></td>'
        . '<td><div class="monto-etiqueta">PAGOS ANTERIORES</div><div class="monto-valor">Gs. ' . recibosGuaranies($recibo['anterior']) . '</div></td>'
        . '<td class="monto-actual"><div class="monto-etiqueta">IMPORTE DE ESTE RECIBO</div><div class="monto-valor">Gs. ' . recibosGuaranies($monto) . '</div></td>'
        . $celdaSaldo
        . '</tr></table></td></tr>'
        . '<tr><td colspan="3" class="pie"><table class="pie-tabla"><tr>'
        . '<td><div class="pie-dato">' . implode('<br>', $lineasPie) . '</div></td>'
        . '<td class="firma"><table class="firma-tabla"><tr><td class="firma-espacio"></td></tr><tr><td class="firma-linea">Firma y aclaración</td></tr></table></td>'
        . '</tr></table></td></tr>'
        . '</table>';
}

/** Renglones del pie: forma y fecha de pago, historial (si pagó en varias veces) y observaciones. */
function reciboLineasPie(array $recibo): array
{
    $metodos = implode(' · ', array_map(
        static fn(array $m): string => h($m['metodo']) . ' Gs. ' . recibosGuaranies($m['monto']),
        $recibo['metodos']
    ));
    $lineas = [
        '<b>Forma de pago:</b> ' . ($metodos !== '' ? $metodos : '—')
        . ' &nbsp;·&nbsp; <b>Fecha de pago:</b> ' . fechaRecibo($recibo['fecha_pago']),
    ];
    // Historial del registro cuando pagó en más de una vez (los últimos cuatro).
    if (count($recibo['historial']) > 1) {
        $actual = (int) $recibo['id_recibo'];
        $lineas[] = '<b>Historial de pagos:</b> '
            . (count($recibo['historial']) > 4 ? '… ' : '')
            . implode(' · ', array_map(
                static fn(array $h): string => ((int) $h['id_recibo'] === $actual ? '<b>' : '')
                    . 'Nº ' . numeroRecibo($h['numero']) . ' (' . fechaRecibo($h['fecha']) . ') Gs. ' . recibosGuaranies($h['monto'])
                    . ((int) $h['id_recibo'] === $actual ? '</b>' : ''),
                array_slice($recibo['historial'], -4)
            ));
    }
    $observaciones = array_unique($recibo['observaciones'] ?? []);
    if ($observaciones !== []) {
        $lineas[] = '<b>Obs.:</b> ' . h(mb_strimwidth(implode(' · ', $observaciones), 0, 140, '…', 'UTF-8'));
    }
    return $lineas;
}

function numeroRecibo($numero): string
{
    return str_pad((string) (int) $numero, 6, '0', STR_PAD_LEFT);
}

function fechaRecibo($valor): string
{
    $fecha = substr(trim((string) $valor), 0, 10);
    $partes = explode('-', $fecha);
    return count($partes) === 3 ? "{$partes[2]}/{$partes[1]}/{$partes[0]}" : h($valor);
}

function cedulaRecibo(string $documento): string
{
    $original = trim($documento);
    return preg_match('/^\d+$/', $original) === 1
        ? (preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $original) ?? $original)
        : $original;
}

function h($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
