<?php

/*
 * Diseño del PDF de recibos de postulantes: cuatro por hoja oficio (1/4 oficio
 * cada uno) con línea de corte. Lo usa reportes/recibos.php.
 */

require_once __DIR__ . '/../backend/recibos_service.php';
require_once __DIR__ . '/membrete_clinica.php';

// Hoja oficio de Paraguay (215,9 × 330 mm) dividida en cuatro ranuras fijas de
// recibo. Los cuatro terminan a 314,5 mm, con margen de sobra para la impresora.
const RECIBOS_HOJA = [215.9, 330];
const RECIBOS_POR_PAGINA = 4;
const RECIBOS_MARGEN_SUPERIOR = 5;
const RECIBOS_MARGEN_IZQUIERDO = 9;
const RECIBOS_ANCHO = 197.9;
const RECIBOS_ALTO = 74;
const RECIBOS_SEPARACION = 4.5;

/**
 * Arma el PDF: cuatro recibos por hoja, en el orden recibido. $fechaImpresion
 * va en formato Y-m-d H:i:s; $idImpresor es el usuario que imprime.
 */
function pdfRecibos(array $recibos, string $fechaImpresion, int $idImpresor = 0): \Mpdf\Mpdf
{
    $mpdf = new \Mpdf\Mpdf(configurarFuentesInforme([
        'mode' => 'utf-8',
        'format' => RECIBOS_HOJA,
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
                . reciboHtml($recibo, $fechaImpresion, $idImpresor) . '</div>';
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
    // Todo en negro y sin rellenos: el recibo se imprime en blanco y negro.
    return '
        body { color: #000000; font-family: calibri, winarial, freesans, sans-serif; font-size: 9pt; }
        .recibo-caja { border: 0.3mm solid #000000; height: ' . RECIBOS_ALTO . 'mm; left: ' . RECIBOS_MARGEN_IZQUIERDO . 'mm; overflow: hidden; position: absolute; width: ' . RECIBOS_ANCHO . 'mm; }
        table.recibo { border-collapse: collapse; width: 100%; }
        table.recibo td { vertical-align: top; }
        td.cab-logo { border-bottom: 0.3mm solid #000000; padding: 1.2mm 1mm 1mm 3mm; text-align: center; vertical-align: middle; width: 27mm; }
        td.cab-clinica { border-bottom: 0.3mm solid #000000; padding: 1.2mm 2mm 1mm 1.5mm; vertical-align: middle; }
        td.cab-numero { border-bottom: 0.3mm solid #000000; padding: 1.4mm 3.5mm 1.2mm 0; text-align: center; vertical-align: middle; width: 52mm; }
        table.caja-numero { border: 0.45mm solid #000000; border-collapse: collapse; width: 100%; }
        table.caja-numero td { padding: 0.4mm 2mm; text-align: center; }
        td.caja-titulo { font-size: 11.5pt; font-weight: bold; letter-spacing: 3pt; }
        .numero-recibo { font-size: 15pt; font-weight: bold; }
        table.caja-numero td.fecha-impresion { font-size: 7.4pt; padding: 0.5mm 1mm; }
        .clinica { font-family: timesnewroman, freeserif, serif; font-size: 15.5pt; font-weight: bold; letter-spacing: 0.3pt; }
        .clinica-dato { font-size: 7.8pt; line-height: 1.15; }
        .clinica-celular { font-size: 8pt; font-weight: bold; letter-spacing: 0.8pt; line-height: 1.2; }
        td.cuerpo { padding: 0.8mm 4mm 0.6mm 3mm; }
        table.campos { border-collapse: collapse; width: 100%; }
        table.campos td { padding: 0.8mm 0 0.5mm; vertical-align: bottom; }
        td.etiqueta { font-size: 8.6pt; white-space: nowrap; width: 23mm; }
        td.etiqueta-der { font-size: 8.6pt; padding-left: 3mm; text-align: right; white-space: nowrap; }
        td.valor { border-bottom: 0.15mm dotted #000000; font-size: 10.4pt; font-weight: bold; }
        td.valor-der { border-bottom: 0.15mm dotted #000000; font-size: 10.4pt; font-weight: bold; text-align: center; width: 30mm; }
        td.importes { padding: 0.4mm 4mm 0.5mm 3mm; }
        table.montos { border-collapse: collapse; width: 100%; }
        table.montos td { border: 0.2mm solid #000000; padding: 0.8mm 2mm; text-align: center; vertical-align: middle; width: 25%; }
        table.montos td.monto-actual { border: 0.5mm solid #000000; }
        .monto-etiqueta { font-size: 7pt; letter-spacing: 0.5pt; }
        .monto-valor { font-size: 11.5pt; font-weight: bold; }
        td.pie { padding: 0 4mm 0.4mm 3mm; }
        table.pie-tabla { border-collapse: collapse; width: 100%; }
        table.pie-tabla td { vertical-align: bottom; }
        .pie-dato { font-size: 7.8pt; line-height: 1.35; }
        td.firma { padding-left: 6mm; text-align: center; width: 60mm; }
        table.firma-tabla { border-collapse: collapse; width: 100%; }
        td.firma-espacio { height: 5.5mm; }
        td.control { font-family: dejavusansmono, freemono, monospace; font-size: 5.8pt; letter-spacing: 0.6pt; padding: 0 4mm 0.6mm; text-align: center; }
        td.firma-linea { border-top: 0.2mm solid #000000; font-size: 7.2pt; line-height: 1.2; padding-top: 0.4mm; text-align: center; }
        .corte { border-top: 0.2mm dashed #000000; height: 0.1mm; left: 3mm; position: absolute; width: 209.9mm; }
    ';
}

function reciboHtml(array $recibo, string $fechaImpresion, int $idImpresor): string
{
    $registro = $recibo['registro'];
    $imagenes = str_replace('\\', '/', dirname(__DIR__) . '/images/');
    $monto = (float) $recibo['monto'];
    $saldo = (float) $recibo['saldo'];
    $total = (float) ($registro['total'] ?? 0);

    $celdaSaldo = $saldo > 0
        ? '<td><div class="monto-etiqueta">SALDO PENDIENTE</div><div class="monto-valor">Gs. ' . recibosGuaranies($saldo) . '</div></td>'
        : '<td><div class="monto-etiqueta">SALDO</div><div class="monto-valor">CANCELADO</div></td>';
    $lineasPie = reciboLineasPie($recibo);

    return '<table class="recibo">'
        . '<tr>'
        . '<td class="cab-logo"><img src="' . h($imagenes . 'img_logo_negro.png') . '" style="height:16.5mm; width:20.6mm;"></td>'
        . '<td class="cab-clinica">'
        . '<div class="clinica">CLÍNICA MÉDICA FLORENTÍN</div>'
        . '<div class="clinica-dato">Villa Elisa: Calle 7 y Von Polesky</div>'
        . '<div class="clinica-dato">Guajayvi: Barrio Centro Santa Rosa</div>'
        . '<div class="clinica-celular">Celular: +595 987 67 88 88</div>'
        . '</td>'
        . '<td class="cab-numero">'
        . '<table class="caja-numero">'
        . '<tr><td class="caja-titulo">RECIBO</td></tr>'
        . '<tr><td class="numero-recibo">Nº ' . numeroRecibo($recibo['numero']) . '</td></tr>'
        . '<tr><td class="fecha-impresion">Fecha de impresión: ' . fechaHoraRecibo($fechaImpresion) . '</td></tr>'
        . '</table>'
        . '</td>'
        . '</tr>'
        . '<tr><td colspan="3" class="cuerpo"><table class="campos">'
        . '<tr><td class="etiqueta">Recibí de:</td><td class="valor">' . h($registro['nombre'] ?? '') . '</td>'
        . '<td class="etiqueta-der">Fecha realizada:</td><td class="valor-der">' . fechaRecibo($registro['fecha_estudio'] ?? '') . '</td></tr>'
        . '<tr><td class="etiqueta">' . etiquetaDocumento($registro['documento'] ?? '', 'C.I. Nº') . ':</td><td class="valor">' . h(cedulaRecibo((string) ($registro['documento'] ?? ''))) . '</td>'
        . '<td class="etiqueta-der">Fecha de pago:</td><td class="valor-der">' . fechaRecibo($recibo['fecha_pago']) . '</td></tr>'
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
        . '<td class="firma"><table class="firma-tabla"><tr><td class="firma-espacio"></td></tr><tr><td class="firma-linea">'
        . 'Firma autorizada<br>' . h(trim((string) ($recibo['emisor'] ?? '')) !== '' ? $recibo['emisor'] : 'SISTEMA') . ' - ' . $idImpresor . '</td></tr></table></td>'
        . '</tr></table></td></tr>'
        . '<tr><td colspan="3" class="control">' . h(recibosCodigoControl([
            'numero' => $recibo['numero'],
            'id_recibo' => $recibo['id_recibo'],
            'id_asignacion' => $recibo['id_arreador_postulante'] ?? 0,
            'emitido_por' => $recibo['emitido_por'] ?? 0,
            'impreso_por' => $idImpresor,
            'emitido_en' => $recibo['emitido_en'] ?? $fechaImpresion,
            'impreso_en' => $fechaImpresion,
            'impresiones' => $recibo['impresiones'] ?? 1,
            'monto' => $monto,
            'saldo' => $saldo,
            'documento' => preg_replace('/\D/', '', (string) ($registro['documento'] ?? '')),
        ])) . '</td></tr>'
        . '</table>';
}

/** Renglones del pie: forma de pago, historial (si pagó en varias veces) y observaciones. */
function reciboLineasPie(array $recibo): array
{
    $metodos = implode(' · ', array_map(
        static fn(array $m): string => h($m['metodo']) . ' Gs. ' . recibosGuaranies($m['monto']),
        $recibo['metodos']
    ));
    $lineas = [
        '<b>Forma de pago:</b> ' . ($metodos !== '' ? $metodos : '—'),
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

/** 'Y-m-d H:i:s' → 'dd/mm/aaaa HH:ii'. */
function fechaHoraRecibo(string $valor): string
{
    $hora = substr(trim($valor), 11, 5);
    return fechaRecibo($valor) . ($hora !== '' ? ' ' . h($hora) : '');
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
