<?php

/*
 * PDF de la ergometría (modelo doc/ERGOMETRIA.docx), incluido por reportes/informe_cardio.php.
 *   Hoja 1: membrete, datos del estudio, resultados y conclusiones.
 *   Hoja 2: tabla de etapas, nivel y pendiente ST, y gráficos de tendencias calculados
 *           a partir de la tabla de etapas.
 *   Hojas siguientes: una por cada imagen adjunta (trazados del equipo); sin imágenes,
 *   los trazados del modelo de Word.
 * La numeración "Hoja N" empieza de nuevo en cada postulante.
 */

const FUENTE_ERGO = 'font-family:winarial, freesans, sans-serif; color:#000;';

function imprimirErgometria(array $plantilla, array $pacientes, array $guardados, array $imagenesGuardadas): void
{
    $configuracion = configurarFuentesInforme([
        'mode' => 'utf-8',
        'format' => $plantilla['formato'],
        'margin_top' => 4,
        'margin_right' => 12,
        'margin_bottom' => 16,
        'margin_left' => 18,
        'margin_footer' => 6,
    ]);
    if (is_file('C:/Windows/Fonts/tahoma.ttf') && isset($configuracion['fontdata'])) {
        $configuracion['fontdata']['wintahoma'] = ['R' => 'tahoma.ttf', 'B' => 'tahomabd.ttf'];
    }

    $mpdf = new \Mpdf\Mpdf($configuracion);
    $mpdf->SetTitle($plantilla['nombre']);
    $mpdf->SetAuthor('Clínica Médica Florentín');
    $mpdf->WriteHTML('<style>body { ' . FUENTE_ERGO . ' font-size:9pt; }</style>');
    $membrete = membreteClinicaHtml();

    foreach ($pacientes as $indice => $paciente) {
        $resultado = normalizarResultadoInformeCardio(
            $plantilla,
            $guardados[(int) $paciente['id_paciente']] ?? [],
            contextoPacienteCardio($paciente)
        );
        $etapas = etapasConDatosErgometria($resultado);

        // Cada postulante es un grupo de páginas propio: {PAGENO} cuenta solo sus hojas.
        if ($indice > 0) $mpdf->AddPage('', '', 1);
        $mpdf->SetHTMLFooter('<div style="border-top:0.3mm solid #000; ' . FUENTE_ERGO . ' font-size:9pt; font-weight:bold; padding-top:1mm; text-align:right;">Hoja {PAGENO}</div>');

        $mpdf->WriteHTML($membrete . htmlHoja1Ergometria($plantilla, $paciente, $resultado));

        $mpdf->AddPage();
        $clave = 'ergo_' . $indice;
        foreach (graficosErgometria($etapas) as $nombre => $png) $mpdf->imageVars[$clave . '_' . $nombre] = $png;
        $mpdf->WriteHTML(htmlCabeceraContinuacionErgometria($paciente) . htmlHoja2Ergometria($resultado, $etapas, $clave));

        $trazados = array_values(array_filter(array_map(
            'rutaLocalImagenCardio',
            $imagenesGuardadas[(int) $paciente['id_paciente']] ?? []
        )));
        // Sin trazados subidos se usan los del modelo (hojas 3 y 4), hasta que se generen solos.
        if ($trazados === []) $trazados = trazadosModeloErgometria();
        foreach ($trazados as $local) {
            $mpdf->AddPage();
            $mpdf->WriteHTML(htmlCabeceraContinuacionErgometria($paciente) . htmlImagenErgometria($local, $mpdf));
        }
    }

    $mpdf->Output('Informes_ERGOMETRIA.pdf', 'I');
}

function ergoHtml($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/** Etapas con al menos un dato (una fila vaciada en el editor no se imprime), con sus filas ST. */
function etapasConDatosErgometria(array $resultado): array
{
    $etapas = [];
    foreach ($resultado['etapas'] as $i => $etapa) {
        if (implode('', $etapa) === '') continue;
        $etapas[] = $etapa + [
            '_st_nivel' => $resultado['st_nivel'][$i] ?? [],
            '_st_pendiente' => $resultado['st_pendiente'][$i] ?? [],
        ];
    }
    return $etapas;
}

/** Fila de pares etiqueta / valor con anchos fijos en mm: [[etiqueta, valor, mmEtiqueta, mmValor], …]. */
function filaDatosErgometria(array $celdas, string $extra = ''): string
{
    $html = '';
    foreach ($celdas as [$etiqueta, $valor, $anchoEtiqueta, $anchoValor]) {
        $html .= '<td style="' . FUENTE_ERGO . ' font-size:9pt; font-weight:bold; padding:0.4mm 0; vertical-align:top; width:' . $anchoEtiqueta . 'mm;">' . $etiqueta . '</td>'
            . '<td style="' . FUENTE_ERGO . ' font-size:9pt; padding:0.4mm 0; vertical-align:top; width:' . $anchoValor . 'mm;">' . nl2br(ergoHtml($valor)) . '</td>';
    }
    return '<table style="border-collapse:collapse; table-layout:fixed; width:100%; ' . $extra . '"><tr>' . $html . '</tr></table>';
}

function htmlHoja1Ergometria(array $plantilla, array $paciente, array $resultado): string
{
    $d = $resultado['datos'];
    $r = $resultado['resumen'];
    $sexo = ucfirst(strtolower((string) $paciente['sexo']));
    $linea = 'border-bottom:0.25mm solid #000;';

    $html = '<div style="' . FUENTE_ERGO . ' font-size:12pt; font-weight:bold; border-bottom:0.7mm solid #000; margin-top:4mm; padding-bottom:1mm;">' . ergoHtml($plantilla['titulo']) . '</div>'
        . '<div style="margin-top:1mm;">'
        . filaDatosErgometria([['Paciente', $paciente['nombre'], 21, 108], ['Fecha', $paciente['fecha'], 15, 36]])
        . filaDatosErgometria([['Sexo', $sexo, 12, 25], ['Edad', $paciente['edad'], 11, 23], ['Peso', $d['peso'], 11, 22], ['Estatura', $d['estatura'], 17, 22], ['IMC', $d['imc'], 9, 28]])
        . filaDatosErgometria([['Nº historia clínica', $d['historia_clinica'], 35, 37], ['Cobertura médica', $d['cobertura'], 24, 36], ['Doc. Nº', $paciente['ci'], 20, 28]])
        . filaDatosErgometria([['Dirección', $d['direccion'], 21, 99], ['Localidad', $d['localidad'], 22, 38]])
        . filaDatosErgometria([['Teléfono', $d['telefono'], 21, 99], ['Provincia', $d['provincia'], 22, 38]], $linea . ' padding-bottom:1mm;')
        . filaDatosErgometria([['Doctor', $d['doctor'], 18, 77], ['Referido por', $d['referido_por'], 26, 59]], $linea . ' margin-top:1.5mm;')
        . '</div><div style="margin-top:2mm;">'
        . filaDatosErgometria([['Indicación/motivo', $d['indicacion'], 43, 137]])
        . filaDatosErgometria([['Medicación/tratamiento', $d['medicacion'], 43, 137]])
        . filaDatosErgometria([['Observaciones', $d['observaciones'], 43, 137]], 'margin-top:3mm;')
        . '</div>'
        // Factores de riesgo: recuadro con título subrayado.
        . '<table style="border:0.25mm solid #000; border-collapse:collapse; margin-top:1mm; width:100%;"><tr><td style="' . FUENTE_ERGO . ' font-size:9pt; font-weight:bold; ' . $linea . ' padding:1mm 2mm;">Factores de Riesgo / Antecedentes</td></tr>'
        . '<tr><td style="' . FUENTE_ERGO . ' font-size:9pt; height:6mm; padding:1mm 2mm; vertical-align:top;">' . nl2br(ergoHtml($d['factores_riesgo'])) . '</td></tr></table>'
        . '<div style="border-bottom:0.7mm solid #000; border-top:0.3mm solid #000; height:0.6mm; margin-top:1.5mm;"></div>'
        . filaDatosErgometria([['Fecha/hora inicio de la prueba', $d['inicio_prueba'] !== '' ? $d['inicio_prueba'] : $paciente['fecha'], 55, 125]], 'border-bottom:0.25mm solid #000; margin-top:5mm;');

    // Resultados: dos columnas separadas por una línea vertical.
    $celda = FUENTE_ERGO . ' font-size:9pt; padding:1mm 2mm; vertical-align:top; width:50%;';
    $izquierda = ['Protocolo: ' . $r['protocolo'], 'Frec. cardíaca prevista (máx./submáx.): ' . $r['fc_prevista'],
        'Máx. frec. cardíaca alcanzada: ' . $r['fc_alcanzada'], 'Máx. Doble Producto: ' . $r['doble_producto']];
    $derecha = ['Máx. presión arterial sistólica: ' . $r['pas_max'], 'Máx. presión arterial diastólica: ' . $r['pad_max'],
        'Máx. METS: ' . $r['mets_max'], 'Máx. VO2: ' . $r['vo2_max']];
    $html .= '<table style="border:0.25mm solid #000; border-collapse:collapse; margin-top:3mm; width:100%;">'
        . '<tr><td colspan="2" style="' . FUENTE_ERGO . ' font-size:10pt; font-weight:bold; ' . $linea . ' padding:0.8mm 2mm;">Resultados</td></tr>'
        . '<tr><td style="' . $celda . ' border-right:0.25mm solid #000; line-height:1.6;">' . implode('<br>', array_map('ergoHtml', $izquierda)) . '</td>'
        . '<td style="' . $celda . ' line-height:1.6;">' . implode('<br>', array_map('ergoHtml', $derecha)) . '</td></tr></table>';

    // Conclusiones: recuadro alto hasta el final de la hoja.
    $html .= '<table style="border:0.25mm solid #000; border-collapse:collapse; margin-top:1.5mm; width:100%;">'
        . '<tr><td style="' . FUENTE_ERGO . ' font-size:10pt; font-weight:bold; ' . $linea . ' padding:0.8mm 2mm;">Conclusiones</td></tr>'
        . '<tr><td style="color:#000; font-family:wintahoma, freesans, sans-serif; font-size:8pt; height:112mm; padding:1mm 1mm; vertical-align:top;">'
        . nl2br(ergoHtml($resultado['conclusion'])) . '</td></tr></table>';

    return $html;
}

/** Encabezado de las hojas 2 en adelante: "CardioVex Ergometría" y el estudio. */
function htmlCabeceraContinuacionErgometria(array $paciente): string
{
    return '<table style="border-bottom:0.3mm solid #000; border-collapse:collapse; margin:4mm 0 4mm; width:100%;"><tr>'
        . '<td style="' . FUENTE_ERGO . ' font-size:9pt; font-weight:bold; padding-bottom:1mm;">CardioVex Ergometría</td>'
        . '<td style="' . FUENTE_ERGO . ' font-size:9pt; font-weight:bold; padding-bottom:1mm; text-align:right;">Estudio: '
        . ergoHtml($paciente['nombre']) . ' &nbsp;- &nbsp;' . ergoHtml($paciente['fecha']) . '</td></tr></table>';
}

function htmlHoja2Ergometria(array $resultado, array $etapas, string $claveGraficos): string
{
    $borde = 'border:0.25mm solid #000;';
    $th = FUENTE_ERGO . ' ' . $borde . ' font-size:8pt; font-weight:bold; padding:0.6mm 1mm; text-align:center; vertical-align:middle;';
    $td = FUENTE_ERGO . ' ' . $borde . ' font-size:8pt; padding:0.5mm 1mm; text-align:center;';
    $tdIzquierda = FUENTE_ERGO . ' ' . $borde . ' font-size:8pt; padding:0.5mm 1mm; text-align:left;';

    // Tabla de etapas.
    $cabeceras = ['Etapa', 'Inicio', 'Durac.', 'Veloc.<br>(km/h)', 'Inclin.<br>(%)', 'METS', 'FC<br>(ppm)', 'PAS/PAD<br>(mmHg)', 'Doble<br>Producto', 'Comentario'];
    $anchos = [17, 6.5, 6.5, 7.5, 7.5, 6, 6, 8, 7.5, 27.5]; // % del ancho
    $html = '<table style="border-collapse:collapse; width:100%;"><tr>';
    foreach ($cabeceras as $i => $cabecera) {
        $html .= '<th style="' . $th . ' width:' . $anchos[$i] . '%;' . ($i === 0 || $i === 9 ? ' text-align:left;' : '') . '">' . $cabecera . '</th>';
    }
    $html .= '</tr>';
    foreach ($etapas as $etapa) {
        $html .= '<tr>';
        foreach (array_column(columnasEtapasErgometria(), 0) as $j => $clave) {
            $html .= '<td style="' . ($j === 0 || $j === 9 ? $tdIzquierda : $td) . '">' . ergoHtml($etapa[$clave]) . '</td>';
        }
        $html .= '</tr>';
    }
    $html .= '</table>';

    // Nivel y pendiente ST.
    foreach (['_st_nivel' => 'Nivel ST promedio (mm.)', '_st_pendiente' => 'Pendiente ST promedio (mm/seg.)'] as $clave => $titulo) {
        $html .= '<table style="border-collapse:collapse; margin-top:4mm; width:100%;">'
            . '<tr><td colspan="2" style="border:0; width:30%;"></td><th colspan="13" style="' . $th . '">' . $titulo . '</th></tr>'
            . '<tr><th style="' . $th . ' text-align:left; width:20%;">Etapa</th><th style="' . $th . ' width:10%;">FC</th>';
        foreach (DERIVACIONES_ERGOMETRIA as $derivacion) $html .= '<th style="' . $th . '">' . ergoHtml($derivacion) . '</th>';
        $html .= '</tr>';
        foreach ($etapas as $etapa) {
            $html .= '<tr><td style="' . $tdIzquierda . '">' . ergoHtml($etapa['etapa']) . '</td><td style="' . $td . '">' . ergoHtml($etapa['fc']) . '</td>';
            foreach (array_keys(DERIVACIONES_ERGOMETRIA) as $j) $html .= '<td style="' . $td . '">' . ergoHtml($etapa[$clave][$j] ?? '') . '</td>';
            $html .= '</tr>';
        }
        $html .= '</table>';
    }

    // Tendencias: 2 x 2 gráficos.
    $img = static fn(string $nombre): string => '<img src="var:' . $claveGraficos . '_' . $nombre . '" style="width:84mm; height:52mm;">';
    $html .= '<table style="' . $borde . ' border-collapse:collapse; margin-top:7mm; width:100%;">'
        . '<tr><td colspan="2" style="' . FUENTE_ERGO . ' font-size:10pt; font-weight:bold; border-bottom:0.25mm solid #000; padding:0.8mm 2mm;">Tendencias</td></tr>'
        . '<tr><td style="padding:1mm; text-align:center;">' . $img('fc') . '</td><td style="padding:1mm; text-align:center;">' . $img('mets') . '</td></tr>'
        . '<tr><td style="padding:1mm; text-align:center;">' . $img('presion') . '</td><td style="padding:1mm; text-align:center;">' . $img('doble') . '</td></tr>'
        . '</table>';
    return $html;
}

/** Trazados de las hojas 3 y 4 del modelo de Word (images/ergometria_trazado_hoja*.png). */
function trazadosModeloErgometria(): array
{
    $rutas = [];
    foreach (['hoja3', 'hoja4'] as $hoja) {
        $ruta = str_replace('\\', '/', dirname(__DIR__) . "/images/ergometria_trazado_$hoja.png");
        if (is_file($ruta)) $rutas[] = $ruta;
    }
    return $rutas;
}

/** Hoja con una imagen adjunta, ajustada al espacio libre conservando su proporción. */
function htmlImagenErgometria(string $ruta, \Mpdf\Mpdf $mpdf): string
{
    $info = @getimagesize($ruta);
    $proporcion = ($info && $info[0] > 0 && $info[1] > 0) ? $info[0] / $info[1] : 0.62;
    $anchoMaximo = $mpdf->pgwidth;
    $altoMaximo = $mpdf->h - $mpdf->bMargin - $mpdf->y - 22; // espacio bajo el encabezado
    $ancho = $anchoMaximo;
    $alto = $ancho / $proporcion;
    if ($alto > $altoMaximo) {
        $alto = $altoMaximo;
        $ancho = $alto * $proporcion;
    }
    return sprintf('<div style="text-align:center;"><img src="%s" style="width:%.1fmm; height:%.1fmm;"></div>', ergoHtml($ruta), $ancho, $alto);
}

// ---------------------------------------------------------------------------------------
// Gráficos de tendencias (PNG con GD), a partir de la tabla de etapas.
// ---------------------------------------------------------------------------------------

function segundosErgometria(string $tiempo): int
{
    $partes = array_map('intval', explode(':', trim($tiempo)));
    $segundos = 0;
    foreach ($partes as $parte) $segundos = $segundos * 60 + $parte;
    return $segundos;
}

/** Series de las etapas: tiempos de inicio/fin y valores numéricos. */
function seriesErgometria(array $etapas): array
{
    $series = [];
    $fin = 0;
    foreach ($etapas as $etapa) {
        $inicio = $etapa['inicio'] !== '' ? segundosErgometria($etapa['inicio']) : $fin;
        $fin = $inicio + segundosErgometria($etapa['duracion']);
        $presion = explode('/', (string) $etapa['presion']);
        $series[] = [
            'inicio' => $inicio,
            'fin' => max($fin, $inicio + 1),
            'fc' => numeroErgometria((string) $etapa['fc']),
            'mets' => numeroErgometria((string) $etapa['mets']),
            'pas' => numeroErgometria($presion[0] ?? ''),
            'pad' => numeroErgometria($presion[1] ?? ''),
            'doble' => numeroErgometria((string) $etapa['doble_producto']),
        ];
    }
    return $series;
}

function graficosErgometria(array $etapas): array
{
    $series = seriesErgometria($etapas);
    $total = max(60, (int) ceil((end($series)['fin'] ?? 60) / 60) * 60);
    $techo = static function (array $valores, float $paso, float $minimo) {
        $maximo = $valores ? max($valores) : 0;
        return max($minimo, ceil($maximo / $paso) * $paso);
    };
    $valores = static fn(string $clave): array => array_values(array_filter(array_column($series, $clave), static fn($v) => $v !== null));

    // FC: línea que une el valor de cada etapa (en la mitad de la etapa) hasta el final de la prueba.
    $puntosFc = [];
    foreach ($series as $i => $s) {
        if ($s['fc'] === null) continue;
        if ($i === 0) $puntosFc[] = [$s['inicio'], $s['fc']];
        $puntosFc[] = [$i === count($series) - 1 ? $s['fin'] : ($s['inicio'] + $s['fin']) / 2, $s['fc']];
    }
    // METS: escalones por etapa.
    $puntosMets = [];
    foreach ($series as $s) {
        if ($s['mets'] === null) continue;
        $puntosMets[] = [$s['inicio'], $s['mets']];
        $puntosMets[] = [$s['fin'], $s['mets']];
    }
    // Doble producto: valor de cada etapa al final de la etapa.
    $puntosDoble = [];
    foreach ($series as $s) if ($s['doble'] !== null) $puntosDoble[] = [$s['fin'], $s['doble']];
    // Presión: barra PAD-PAS al final de cada etapa.
    $barras = [];
    foreach ($series as $s) if ($s['pas'] !== null && $s['pad'] !== null) $barras[] = [$s['fin'], $s['pad'], $s['pas']];

    return [
        'fc' => graficoErgometria('FC', $total, $techo($valores('fc'), 50, 200), 50, ['linea' => $puntosFc]),
        'mets' => graficoErgometria('METS', $total, $techo($valores('mets'), 5, 20), 5, ['linea' => $puntosMets], true),
        'presion' => graficoErgometria('PAS/PAD', $total, $techo($valores('pas'), 50, 300), 50, ['barras' => $barras]),
        'doble' => graficoErgometria('Doble Producto', $total, $techo($valores('doble'), 5000, 30000), 5000, ['linea' => $puntosDoble]),
    ];
}

/**
 * Dibuja un gráfico (PNG) con eje Y de 0 a $maximoY, eje X de 0 a $totalSegundos (marcas por
 * minuto) y el título del eje Y vertical, como los de la hoja 2 del modelo.
 */
function graficoErgometria(string $titulo, int $totalSegundos, float $maximoY, float $pasoY, array $datos, bool $decimales = false): string
{
    $escala = 3; // se dibuja grande para que se vea nítido en el PDF
    [$ancho, $alto] = [420 * $escala, 260 * $escala];
    $imagen = imagecreatetruecolor($ancho, $alto);
    $blanco = imagecolorallocate($imagen, 255, 255, 255);
    $negro = imagecolorallocate($imagen, 0, 0, 0);
    $gris = imagecolorallocate($imagen, 190, 190, 190);
    $linea = imagecolorallocate($imagen, 30, 30, 30);
    imagefill($imagen, 0, 0, $blanco);

    $fuente = 'C:/Windows/Fonts/arial.ttf';
    $fuenteNegrita = 'C:/Windows/Fonts/arialbd.ttf';
    $hayFuentes = function_exists('imagettftext') && is_file($fuente) && is_file($fuenteNegrita);
    $texto = static function (string $cadena, float $x, float $y, float $tamano, bool $negrita = false, float $angulo = 0, string $alinear = 'izquierda')
        use ($imagen, $negro, $fuente, $fuenteNegrita, $hayFuentes, $escala) {
        if (!$hayFuentes) {
            imagestring($imagen, 3, (int) $x, (int) ($y - 12), $cadena, $negro);
            return;
        }
        $archivo = $negrita ? $fuenteNegrita : $fuente;
        $caja = imagettfbbox($tamano * $escala, 0, $archivo, $cadena);
        $anchoTexto = $caja[2] - $caja[0];
        if ($angulo === 0.0 || $angulo === 0) {
            if ($alinear === 'derecha') $x -= $anchoTexto;
            if ($alinear === 'centro') $x -= $anchoTexto / 2;
        } else {
            $y += $anchoTexto / 2; // centrado vertical del texto rotado
        }
        imagettftext($imagen, $tamano * $escala, $angulo, (int) $x, (int) $y, $negro, $archivo, $cadena);
    };

    // Área del gráfico.
    $izquierda = 78 * $escala;
    $derecha = $ancho - 14 * $escala;
    $arriba = 12 * $escala;
    $abajo = $alto - 30 * $escala;
    $x = static fn(float $segundos): float => $izquierda + ($derecha - $izquierda) * min(1, max(0, $segundos / $totalSegundos));
    $y = static fn(float $valor): float => $abajo - ($abajo - $arriba) * min(1, max(0, $valor / $maximoY));

    // Grilla horizontal punteada y escala Y.
    imagesetstyle($imagen, array_merge(array_fill(0, 3 * $escala, $gris), array_fill(0, 3 * $escala, IMG_COLOR_TRANSPARENT)));
    for ($valor = 0; $valor <= $maximoY + 0.001; $valor += $pasoY) {
        $yy = (int) $y($valor);
        if ($valor > 0) imageline($imagen, (int) $izquierda, $yy, (int) $derecha, $yy, IMG_COLOR_STYLED);
        $etiqueta = $decimales ? number_format($valor, 1, ',', '') : (string) (int) $valor;
        $texto($etiqueta, $izquierda - 5 * $escala, $yy + 4 * $escala, 8, false, 0, 'derecha');
    }
    // Ejes y escala X (una marca por minuto).
    imagesetthickness($imagen, $escala);
    imageline($imagen, (int) $izquierda, (int) $arriba, (int) $izquierda, (int) $abajo, $negro);
    imageline($imagen, (int) $izquierda, (int) $abajo, (int) $derecha, (int) $abajo, $negro);
    $pasoX = $totalSegundos > 600 ? 120 : 60;
    for ($segundos = 0; $segundos <= $totalSegundos; $segundos += $pasoX) {
        $xx = $x($segundos);
        imageline($imagen, (int) $xx, (int) $abajo, (int) $xx, (int) ($abajo + 3 * $escala), $negro);
        $etiqueta = sprintf('%02d:%02d:%02d', intdiv($segundos, 3600), intdiv($segundos % 3600, 60), $segundos % 60);
        $alinear = $segundos === 0 ? 'izquierda' : ($segundos + $pasoX > $totalSegundos ? 'derecha' : 'centro');
        $texto($etiqueta, $xx, $abajo + 15 * $escala, 8, false, 0, $alinear);
    }
    // Título del eje Y, vertical.
    $texto($titulo, 22 * $escala, ($arriba + $abajo) / 2, 10, true, 90);

    // Datos.
    imagesetthickness($imagen, (int) round(1.4 * $escala));
    $puntos = $datos['linea'] ?? [];
    for ($i = 1; $i < count($puntos); $i++) {
        imageline($imagen, (int) $x($puntos[$i - 1][0]), (int) $y($puntos[$i - 1][1]), (int) $x($puntos[$i][0]), (int) $y($puntos[$i][1]), $linea);
    }
    foreach ($datos['barras'] ?? [] as [$segundos, $minimo, $maximo]) {
        $xx = (int) $x($segundos);
        imageline($imagen, $xx, (int) $y($minimo), $xx, (int) $y($maximo), $linea);
        foreach ([$minimo, $maximo] as $valor) {
            imagefilledellipse($imagen, $xx, (int) $y($valor), 7 * $escala, 7 * $escala, $linea);
            imagefilledellipse($imagen, $xx, (int) $y($valor), 4 * $escala, 4 * $escala, $blanco);
        }
    }

    ob_start();
    imagepng($imagen);
    imagedestroy($imagen);
    return (string) ob_get_clean();
}
