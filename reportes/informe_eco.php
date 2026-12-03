<?php

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/informes_eco_service.php';
require_once __DIR__ . '/membrete_clinica.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}

$plantilla = plantillaInformeEco((string) ($_POST['estudio'] ?? ''));
if ($plantilla === null) exit('Estudio ECO no válido');

$incluirImagenes = (string) ($_POST['incluir_imagenes'] ?? '1') === '1';

$permisoReporte = 'reportes.eco.imprimir';
$id = $_POST['id'] ?? null;
$ids = $_POST['ids'] ?? [];
include __DIR__ . '/../backend/header_pacientes.php';

if ($plantilla['sexo'] !== null) {
    $pacientes = array_values(array_filter(
        $pacientes,
        static fn(array $paciente): bool => $paciente['sexo'] === $plantilla['sexo']
    ));
}
if ($pacientes === []) exit('No hay postulantes compatibles con el estudio seleccionado');

$configuracion = [
    'mode' => 'utf-8',
    'format' => $plantilla['formato'],
    'margin_top' => 4,
    'margin_right' => 15,
    'margin_bottom' => 20,
    'margin_left' => 15,
];

$configuracion = configurarFuentesInforme($configuracion);

$guardados = [];
$imagenesGuardadas = [];
$listaIds = array_map(static fn(array $paciente): int => (int) $paciente['id_paciente'], $pacientes);
if ($listaIds !== []) {
    $marcas = implode(',', array_fill(0, count($listaIds), '?'));
    $stmt = $conexion->prepare(
        "SELECT id_postulante, resultados, imagenes
         FROM postulantes_informes_eco
         WHERE codigo_estudio = ? AND id_postulante IN ({$marcas})"
    );
    $tipos = 's' . str_repeat('i', count($listaIds));
    $parametros = array_merge([$plantilla['codigo']], $listaIds);
    $stmt->bind_param($tipos, ...$parametros);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $decodificado = json_decode($fila['resultados'], true);
        if (is_array($decodificado)) $guardados[(int) $fila['id_postulante']] = $decodificado;
        $imagenesGuardadas[(int) $fila['id_postulante']] = imagenesInformeEco($fila['imagenes']);
    }
}

$mpdf = new \Mpdf\Mpdf($configuracion);
$mpdf->SetTitle($plantilla['nombre']);
$mpdf->SetAuthor('Clínica Médica Florentín');

$color = htmlspecialchars($plantilla['color'], ENT_QUOTES, 'UTF-8');
$css = '<style>
    body { color: #000; font-family: timesnewroman, freeserif, serif; }
    .eco-page { color: ' . $color . '; font-family: timesnewroman, freeserif, serif; font-size: 11pt; line-height: 1.1; }
    .eco-patient { border-collapse: collapse; font-size: 11pt; font-weight: bold; line-height: 1.08; width: 100%; }
    .eco-patient td { padding: 0 0 1.2mm; vertical-align: top; }
    .eco-patient .right { text-align: left; width: 31%; }
    .eco-ci-age { border-collapse: collapse; table-layout: fixed; width: 96%; }
    .eco-ci-age td { padding: 0; width: 50%; }
    .eco-label { text-decoration: underline; }
    .eco-reason { font-weight: bold; margin-top: 1mm; }
    .eco-title { border: 1mm solid #000; border-radius: 4mm; color: ' . $color . '; font-size: 14pt; font-weight: bold; margin: 10mm auto 8mm; padding: 4mm 5mm; text-align: center; width: 72%; }
    .eco-introduction { font-weight: bold; margin-bottom: 5mm; white-space: pre-line; }
    .eco-field { margin: 0 0 2mm; text-align: justify; }
    .eco-field-label { font-weight: bold; }
    .eco-field-label.underlined { text-decoration: underline; }
    .eco-section-heading { font-size: 14pt; font-weight: bold; margin: 5mm 0 3mm; text-decoration: underline; }
    .eco-conclusion-title { font-size: 13pt; font-weight: bold; margin: 7mm 0 5mm; text-decoration: underline; }
    .eco-conclusion-title.boxed { border: 1mm solid #000; border-radius: 4mm; margin-left: auto; margin-right: auto; padding: 3mm 8mm; text-align: center; text-decoration: none; width: 34%; }
    .eco-conclusion-list { font-weight: bold; margin: 0 0 7mm 9mm; padding-left: 6mm; }
    .eco-conclusion-list li { margin-bottom: 1.5mm; }
    .eco-conclusion-text { font-weight: bold; margin: 0 0 8mm; text-align: justify; white-space: pre-line; }
    .eco-signoff { margin-top: 6mm; text-align: center; }
    .eco-signature { margin: 4mm 0 0 auto; page-break-inside: avoid; width: 38%; }
    .eco-photo-row { border-collapse: collapse; margin-top: 3mm; page-break-inside: avoid; table-layout: fixed; width: 100%; }
    .eco-photo-row td { padding: 0; }
    .eco-photo-space { height: 38mm; width: 62%; }
    .eco-photo-signature { text-align: center; vertical-align: bottom; width: 34%; }
    .eco-images { border-collapse: collapse; margin-top: 4mm; page-break-inside: avoid; table-layout: fixed; width: 100%; }
    .eco-images td { padding: 0 2mm; text-align: center; vertical-align: top; width: 50%; }
    .eco-images img { border: 0.2mm solid #555; }
    .eco-images-continuacion td { padding-bottom: 3mm; }
    .eco-image-caption { color: #000; font-size: 9pt; margin-top: 1mm; }
    .eco-continuation-title { margin: 6mm auto 6mm; }
    .eco-continuation-sub { font-size: 11pt; }
</style>';
$mpdf->WriteHTML($css);

$membrete = membreteClinicaHtml();
// Documento auxiliar (no se imprime) para medir cuántas hojas ocupa cada informe antes de escribirlo.
$medidor = null;

foreach ($pacientes as $indice => $paciente) {
    $resultado = normalizarResultadoInformeEco(
        $plantilla,
        $guardados[(int) $paciente['id_paciente']] ?? []
    );
    $imagenesPaciente = [];
    if ($incluirImagenes) {
        foreach ($imagenesGuardadas[(int) $paciente['id_paciente']] ?? [] as $rutaImagen) {
            $rutaLocal = rutaLocalImagenEco($rutaImagen);
            if ($rutaLocal !== null) $imagenesPaciente[] = $rutaLocal;
        }
    }

    $cuerpo = htmlCuerpoEco($plantilla, $paciente, $resultado, $membrete);
    $cierre = htmlCierreEco($plantilla, $imagenesPaciente !== []);
    $cabeceraContinuacion = htmlCabeceraContinuacionEco($plantilla, $paciente, $membrete);

    // Distribución de imágenes: hasta 2 bajo el sello y el resto en hojas de continuación.
    // Se mide siempre, así también se numera un informe cuyo texto ocupa más de una hoja.
    if ($medidor === null) {
        $medidor = new \Mpdf\Mpdf($configuracion);
        $medidor->WriteHTML($css);
    }
    $plan = planImagenesEco($medidor, $imagenesPaciente, $cuerpo, $cierre, $cabeceraContinuacion);

    // Cada postulante es un grupo de páginas propio: {PAGENO}/{nbpg} cuentan solo sus hojas.
    // Si el informe ocupa más de una hoja (por texto o por imágenes) se numeran todas.
    if ($indice > 0) $mpdf->AddPage('', '', 1);
    $mpdf->SetHTMLFooter($plan['total'] > 1
        ? '<div style="color:#000; font-family:timesnewroman, freeserif, serif; font-size:9pt; text-align:right;">Página {PAGENO} de {nbpg}</div>'
        : '');

    $mpdf->WriteHTML($cuerpo);
    $mpdf->WriteHTML($cierre);
    if ($plan['primera'] !== []) {
        $mpdf->WriteHTML(htmlImagenesEco($plan['primera'], $mpdf->pgwidth, $plan['altoPrimera'], 0, false));
    }
    $numero = count($plan['primera']);
    foreach ($plan['continuacion'] as $hoja) {
        $mpdf->AddPage();
        $mpdf->WriteHTML($cabeceraContinuacion);
        $mpdf->WriteHTML(htmlImagenesEco($hoja, $mpdf->pgwidth, $plan['altoContinuacion'], $numero, true));
        $numero += count($hoja);
    }
}

$mpdf->Output('Informes_ECO.pdf', 'I');

function htmlCuerpoEco(array $plantilla, array $paciente, array $resultado, string $membrete): string
{
    $html = '<div class="eco-page">' . $membrete . htmlDatosPacienteEco($paciente) . '
        <div class="eco-reason"><span class="eco-label">MOTIVO DEL PRESENTE ESTUDIO:</span>&nbsp;&nbsp;&nbsp; ' . ecoHtml($resultado['motivo']) . '</div>
        <div class="eco-title">' . ecoHtml($plantilla['titulo']) . '</div>
        <div class="eco-introduction">' . nl2br(ecoHtml($resultado['introduccion'])) . '</div>';

    foreach ($plantilla['campos'] as $campo) {
        $valor = nl2br(ecoHtml($resultado['campos'][$campo['clave']] ?? ''));
        $etiqueta = ecoHtml($campo['etiqueta']);
        if ($campo['tipo'] === 'seccion') {
            $html .= '<div class="eco-section-heading">' . $etiqueta . ':</div><div class="eco-field">' . $valor . '</div>';
        } elseif ($campo['tipo'] === 'parrafo') {
            $html .= '<div class="eco-field">' . $valor . '</div>';
        } else {
            $clase = !empty($campo['subrayado']) ? ' underlined' : '';
            $html .= '<div class="eco-field"><span class="eco-field-label' . $clase . '">' . $etiqueta . ':</span> ' . $valor . '</div>';
        }
    }

    if ($resultado['conclusion'] !== '') {
        $claseTitulo = !empty($plantilla['conclusion_recuadro']) ? ' boxed' : '';
        $html .= '<div class="eco-conclusion-title' . $claseTitulo . '">CONCLUSION</div>';
        $lineas = array_values(array_filter(array_map('trim', explode("\n", $resultado['conclusion'])), static fn(string $linea): bool => $linea !== ''));
        if (!empty($plantilla['conclusion_lista'])) {
            $html .= '<ul class="eco-conclusion-list">';
            foreach ($lineas as $linea) $html .= '<li>' . ecoHtml($linea) . '</li>';
            $html .= '</ul>';
        } else {
            $html .= '<div class="eco-conclusion-text">' . nl2br(ecoHtml(implode("\n", $lineas))) . '</div>';
        }
    }

    return $html . '</div>';
}

function htmlDatosPacienteEco(array $paciente): string
{
    return '<table class="eco-patient">
            <tr><td><span class="eco-label">PACIENTE:</span> ' . ecoHtml($paciente['nombre']) . '</td><td class="right"><span class="eco-label">FECHA:</span> ' . ecoHtml($paciente['fecha']) . '</td></tr>
            <tr><td><table class="eco-ci-age"><tr>
                <td><span class="eco-label">CI:</span> ' . ecoHtml($paciente['ci']) . '</td>
                <td><span class="eco-label">EDAD:</span> ' . ecoHtml($paciente['edad']) . ' AÑOS</td>
            </tr></table></td><td class="right"><span class="eco-label">CÓDIGO:</span> ' . ecoHtml($paciente['codigo_paciente']) . '</td></tr>
        </table>';
}

function htmlCierreEco(array $plantilla, bool $tieneImagenes): string
{
    $mostrarFirma = !empty($plantilla['mostrar_firma']);
    // Estilos en línea: mPDF no aplica las clases anidadas del sello dentro de celdas.
    $sello = '<div style="color:#000; font-family:calibri, freesans, sans-serif; font-size:10pt; font-weight:normal; line-height:1.05; text-align:center;">'
        . '<span style="font-family:timesnewroman, freeserif, serif; font-size:13pt; font-weight:bold;">Dr. Carlos Florentín Báez</span><br>'
        . 'Medicina Familiar<br>Esp. Ecografía - Imagen<br>Reg. Prof. Nº 12.713</div>';
    $cierre = '<div class="eco-page"><div class="eco-signoff">Atentamente.</div>';
    if ($mostrarFirma && !$tieneImagenes && !empty($plantilla['espacio_foto'])) {
        $cierre .= '<table class="eco-photo-row"><tr><td class="eco-photo-space">&nbsp;</td><td class="eco-photo-signature">' . $sello . '</td></tr></table>';
    } elseif ($mostrarFirma) {
        $cierre .= '<div class="eco-signature">' . $sello . '</div>';
    }
    return $cierre . '</div>';
}

/** Encabezado de las hojas extra: membrete, datos del paciente y aviso de continuación. */
function htmlCabeceraContinuacionEco(array $plantilla, array $paciente, string $membrete): string
{
    return '<div class="eco-page">' . $membrete . htmlDatosPacienteEco($paciente) . '
        <div class="eco-title eco-continuation-title">' . ecoHtml($plantilla['titulo']) . '<br><span class="eco-continuation-sub">(CONTINUACIÓN · IMÁGENES)</span></div>
    </div>';
}

/**
 * Mide en el documento auxiliar cuánto lugar queda tras el informe y tras el encabezado de
 * continuación, y reparte las imágenes. Devuelve también el total de hojas del postulante.
 */
function planImagenesEco(\Mpdf\Mpdf $medidor, array $imagenes, string $cuerpo, string $cierre, string $cabecera): array
{
    $margenSuperior = 7; // margen de .eco-images + holgura
    $medidor->AddPage();
    $inicio = $medidor->page;
    $medidor->WriteHTML($cuerpo);
    $medidor->WriteHTML($cierre);
    $libreInforme = $medidor->h - $medidor->bMargin - $medidor->y - $margenSuperior;

    // Si debajo del sello no entran con un tamaño legible, todas pasan a continuación.
    $primera = $libreInforme >= 45 ? array_slice($imagenes, 0, 2) : [];
    $altoPrimera = min($libreInforme, 100);
    if ($primera !== []) {
        // Se escriben también en el medidor: si por algún milímetro saltan de hoja, se cuenta.
        $medidor->WriteHTML(htmlImagenesEco($primera, $medidor->pgwidth, $altoPrimera, 0, false));
    }
    $hojasInforme = $medidor->page - $inicio + 1;
    $resto = array_slice($imagenes, count($primera));
    if ($resto === []) {
        return ['primera' => $primera, 'altoPrimera' => $altoPrimera, 'continuacion' => [], 'altoContinuacion' => 0, 'total' => $hojasInforme];
    }

    $medidor->AddPage();
    $medidor->WriteHTML($cabecera);
    $libreContinuacion = $medidor->h - $medidor->bMargin - $medidor->y - $margenSuperior;

    // Hojas de continuación: 2 columnas y tantas filas como entren con imágenes de buen tamaño.
    $anchoCelda = ($medidor->pgwidth / 2) - 5;
    $altoFilaIdeal = $anchoCelda * 0.75 + 9; // imagen 4:3 + leyenda + separación
    $filas = max(1, (int) floor($libreContinuacion / $altoFilaIdeal));
    $altoImagen = min($anchoCelda * 0.75, ($libreContinuacion / $filas) - 9);

    return [
        'primera' => $primera,
        'altoPrimera' => $altoPrimera,
        'continuacion' => array_chunk($resto, $filas * 2),
        'altoContinuacion' => $altoImagen,
        'total' => $hojasInforme + (int) ceil(count($resto) / ($filas * 2)),
    ];
}

/**
 * Arma filas de dos celdas con las imágenes, cada una ajustada a media hoja
 * ($anchoTotal / 2) y a $altoMax mm de alto, respetando su proporción original.
 * Con $numerar se agrega la leyenda "Imagen N" (N empieza en $desde + 1).
 */
function htmlImagenesEco(array $rutas, float $anchoTotal, float $altoMax, int $desde, bool $numerar): string
{
    $anchoCaja = ($anchoTotal / 2) - 5;
    $filas = '';
    foreach (array_chunk($rutas, 2) as $f => $par) {
        $celdas = '';
        foreach ($par as $c => $ruta) {
            $info = @getimagesize($ruta);
            $proporcion = ($info && $info[0] > 0 && $info[1] > 0) ? $info[0] / $info[1] : 4 / 3;
            $ancho = $anchoCaja;
            $alto = $ancho / $proporcion;
            if ($alto > $altoMax) {
                $alto = $altoMax;
                $ancho = $alto * $proporcion;
            }
            $leyenda = $numerar
                ? '<div class="eco-image-caption">Imagen ' . ($desde + $f * 2 + $c + 1) . '</div>'
                : '';
            $celdas .= sprintf(
                '<td><img src="%s" style="width:%.1fmm;height:%.1fmm">%s</td>',
                ecoHtml($ruta),
                $ancho,
                $alto,
                $leyenda
            );
        }
        // Siempre dos celdas de igual ancho: con una sola imagen la derecha queda vacía.
        if (count($par) === 1) $celdas .= '<td>&nbsp;</td>';
        $filas .= '<tr>' . $celdas . '</tr>';
    }
    return '<table class="eco-images' . ($numerar ? ' eco-images-continuacion' : '') . '">' . $filas . '</table>';
}

function rutaLocalImagenEco($rutaRelativa): ?string
{
    $rutaRelativa = (string) $rutaRelativa;
    if (!preg_match(PATRON_RUTA_IMAGEN_ECO, $rutaRelativa)) {
        return null;
    }

    $raizImagenes = realpath(dirname(__DIR__) . '/uploads/informes_eco');
    $rutaAbsoluta = realpath(dirname(__DIR__) . '/' . $rutaRelativa);
    if ($raizImagenes === false || $rutaAbsoluta === false || !is_file($rutaAbsoluta)) return null;

    $prefijo = rtrim($raizImagenes, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strncasecmp($rutaAbsoluta, $prefijo, strlen($prefijo)) !== 0) return null;
    return str_replace('\\', '/', $rutaAbsoluta);
}

function ecoHtml($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
