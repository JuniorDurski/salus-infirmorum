<?php

function plantillasInformeEco(): array
{
    static $plantillas;
    if ($plantillas !== null) return $plantillas;

    $plantillas = [
        'ABDOMINAL_URGENCIA' => [
            'nombre' => 'Abdominal',
            'titulo' => 'INFORME DE ECOGRAFIA ABDOMINAL',
            'color' => '#000000',
            'formato' => 'legal',
            'sexo' => null,
            'conclusion_recuadro' => true,
            'conclusion_lista' => false,
            'mostrar_firma' => true,
            'espacio_foto' => true,
            'motivo' => 'CONTROL',
            'introduccion' => "ESTIMADO (A) DOCTOR (A):\nHemos efectuado el estudio ultrasonográfico de acuerdo a sus indicaciones:\nSe observa:",
            'campos' => [
                ['clave' => 'higado', 'etiqueta' => 'HIGADO', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'ecoestructura homogénea, refringencia normal, lóbulo derecho normal, lóbulo izquierdo: normal, HILIO HEPATICO: normal, CONDUCTOS BILIARES INTRA HEPATICOS: normales, VENAS SUPRAS HEPATICAS: normales, no se observa dilatación de conductos ni lesiones ocupantes de espacio.'],
                ['clave' => 'vesicula_biliar', 'etiqueta' => 'VESICULA BILIAR', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'contornos nítidos, contenido homogéneo, sin sombras acústicas de litiasis en su interior.'],
                ['clave' => 'pancreas', 'etiqueta' => 'PANCREAS', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'no se observa por asas interpuestas.'],
                ['clave' => 'rinon_derecho', 'etiqueta' => 'RIÑON DERECHO', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'ecoestructura homogénea, RELACION CORTICO MEDULAR: normal, SENO RENAL: normal, PELVIS RENAL: normal, ausencia de sombras acústicas en su interior.'],
                ['clave' => 'rinon_izquierdo', 'etiqueta' => 'RIÑON IZQUIERDO', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'ecoestructura homogénea, RELACION CORTICO MEDULAR: normal, SENO RENAL: normal, PELVIS RENAL: normal, ausencia de sombras acústicas en su interior.'],
                ['clave' => 'bazo', 'etiqueta' => 'BAZO', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'homogéneo normal.'],
                ['clave' => 'asas_intestinales', 'etiqueta' => 'ASAS INTESTINALES', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'normales con peristaltismo conservado.'],
                ['clave' => 'vejiga', 'etiqueta' => 'VEJIGA', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'de contornos nítidos, contenido homogéneo.'],
                ['clave' => 'apendice', 'etiqueta' => 'APENDICE', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'Pared apendicular preservada.'],
            ],
            'conclusion' => 'ÓRGANOS ESTUDIADOS DENTRO DE PARÁMETROS NORMALES.',
        ],
        'MAMARIA' => [
            'nombre' => 'Mamaria',
            'titulo' => 'INFORME DE ECOGRAFIA MAMARIA',
            'color' => '#000000',
            'formato' => 'legal',
            'sexo' => 'FEMENINO',
            'conclusion_recuadro' => false,
            'conclusion_lista' => true,
            'mostrar_firma' => true,
            'espacio_foto' => false,
            'motivo' => 'CONTROL',
            'introduccion' => "ESTIMADO (A) DOCTOR (A):\nHemos efectuado el estudio ultrasonográfico mamario de acuerdo a sus indicaciones:",
            'campos' => [
                ['clave' => 'mama_derecha', 'etiqueta' => 'MAMA DERECHA', 'tipo' => 'seccion', 'subrayado' => true,
                    'valor' => 'Tejido mamario fibro-adiposo, heterogéneo normal, ausencia de lesiones ocupantes de espacio tipo sólido o quístico.'],
                ['clave' => 'retro_areolar_derecha', 'etiqueta' => 'REGION RETRO AREOLAR', 'tipo' => 'linea', 'subrayado' => true, 'valor' => 'NORMAL.'],
                ['clave' => 'axilar_derecha', 'etiqueta' => 'REGION AXILAR', 'tipo' => 'linea', 'subrayado' => true, 'valor' => 'normal.'],
                ['clave' => 'mama_izquierda', 'etiqueta' => 'MAMA IZQUIERDA', 'tipo' => 'seccion', 'subrayado' => true,
                    'valor' => 'Tejido mamario fibro-adiposo, heterogéneo normal, ausencia de lesiones ocupantes de espacio de tipo sólido o quístico.'],
                ['clave' => 'retro_areolar_izquierda', 'etiqueta' => 'REGION RETRO AREOLAR', 'tipo' => 'linea', 'subrayado' => true, 'valor' => 'normal.'],
                ['clave' => 'axilar_izquierda', 'etiqueta' => 'REGION AXILAR', 'tipo' => 'linea', 'subrayado' => true, 'valor' => 'normal.'],
            ],
            'conclusion' => "AMBAS MAMAS CON TEJIDO FIBRO ADIPOSO NORMAL.\nBIRADS I",
        ],
        'TESTICULAR' => [
            'nombre' => 'Testicular',
            'titulo' => 'ECOGRAFÍA TESTICULAR',
            'color' => '#000000',
            'formato' => 'legal',
            'sexo' => 'MASCULINO',
            'conclusion_recuadro' => false,
            'conclusion_lista' => false,
            'mostrar_firma' => true,
            'espacio_foto' => false,
            'motivo' => 'CONTROL',
            'introduccion' => "ESTIMADO (A) DOCTOR (A):\nHemos efectuado el estudio ultrasonográfico de acuerdo a sus indicaciones, se observa:",
            'campos' => [
                ['clave' => 'ubicacion', 'etiqueta' => 'Ubicación de testículos', 'tipo' => 'parrafo', 'subrayado' => false,
                    'valor' => 'Ambos testículos ubicados en bolsa.'],
                ['clave' => 'testiculo_derecho', 'etiqueta' => 'TESTICULO DERECHO', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'de bordes regulares, parénquima homogéneo.'],
                ['clave' => 'testiculo_izquierdo', 'etiqueta' => 'TESTICULO IZQUIERDO', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'de bordes regulares, parénquima homogéneo.'],
                ['clave' => 'epididimo_derecho', 'etiqueta' => 'EPIDÍDIMO DERECHO', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'tamaño y eco estructura conservada.'],
                ['clave' => 'epididimo_izquierdo', 'etiqueta' => 'EPIDÍDIMO IZQUIERDO', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'tamaño y ecoestructura conservada.'],
                ['clave' => 'tunica_derecha', 'etiqueta' => 'TÚNICA DERECHA', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'no se observa imagen de colección líquida.'],
                ['clave' => 'tunica_izquierda', 'etiqueta' => 'TÚNICA IZQUIERDA', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'no se observa imagen de colección líquida, NO HIDROCELE.'],
                ['clave' => 'cordon_espermatico', 'etiqueta' => 'Cordón espermático', 'tipo' => 'parrafo', 'subrayado' => false,
                    'valor' => 'Cordón espermático sin evidencia de dilatación varicosa. NO VARICOCELE.'],
                ['clave' => 'circulacion_doppler', 'etiqueta' => 'Circulación Doppler', 'tipo' => 'parrafo', 'subrayado' => false,
                    'valor' => 'CIRCULACION DOPPLER SIN PATOLOGIA.'],
                ['clave' => 'hernias', 'etiqueta' => 'Hernias inguinales', 'tipo' => 'parrafo', 'subrayado' => false,
                    'valor' => 'NO SE CONSTATA HERNIAS INGUINALES DERECHA NI IZQUIERDA.'],
            ],
            'conclusion' => '',
        ],
        'GINECOLOGICA' => [
            'nombre' => 'Ginecológica',
            'titulo' => 'INFORME DE ECOGRAFIA GINECOLOGICA',
            'color' => '#000000',
            'formato' => 'legal',
            'sexo' => 'FEMENINO',
            'conclusion_recuadro' => true,
            'conclusion_lista' => false,
            'mostrar_firma' => true,
            'espacio_foto' => false,
            'motivo' => 'CONTROL',
            'introduccion' => 'Hemos efectuado el estudio ultrasonografía de acuerdo a sus indicaciones, se observa:',
            'campos' => [
                ['clave' => 'utero', 'etiqueta' => 'UTERO', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'de bordes regulares, tamaño normal, situado en posición de AVF.'],
                ['clave' => 'cervix', 'etiqueta' => 'CERVIX', 'tipo' => 'linea', 'subrayado' => false, 'valor' => 'normal.'],
                ['clave' => 'endometrio', 'etiqueta' => 'ENDOMETRIO', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'con interfase endometrial lineal.'],
                ['clave' => 'miometrio', 'etiqueta' => 'MIOMETRIO', 'tipo' => 'linea', 'subrayado' => false, 'valor' => 'homogéneo.'],
                ['clave' => 'douglas', 'etiqueta' => 'E.S. DOUGLAS', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'no se observa líquido.'],
                ['clave' => 'vejiga', 'etiqueta' => 'VEJIGA', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'bordes nítidos, contenido homogéneo, pared fina, sedimento no visible.'],
            ],
            'conclusion' => 'UTERO EN AVF DE TAMAÑO NORMAL, CON INTERFASE ENDOMETRIAL NORMAL',
        ],
        // Mismo formato que la Ginecológica; el texto sigue el modelo de ecografía transvaginal.
        // No tiene imágenes propias: imprime y edita las de la Ginecológica ("imagenes_de").
        // Las medidas entre llaves se generan por edad (ver medidasTransvaginalEco()).
        'TRANSVAGINAL' => [
            'nombre' => 'Transvaginal',
            'titulo' => 'INFORME DE ECOGRAFIA TRANSVAGINAL',
            'color' => '#000000',
            'formato' => 'legal',
            'sexo' => 'FEMENINO',
            'conclusion_recuadro' => true,
            'conclusion_lista' => false,
            'mostrar_firma' => true,
            'espacio_foto' => false,
            'imagenes_de' => 'GINECOLOGICA',
            'generador' => 'medidasTransvaginalEco',
            'motivo' => 'CONTROL',
            'introduccion' => 'El estudio ultrasonográfico de la cavidad uterina realizado con un transductor de 6.5 MHz muestra:',
            'campos' => [
                ['clave' => 'vejiga', 'etiqueta' => 'VEJIGA', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'vacua, paredes delgadas, con bordes lisos, regulares, contenido anecogénico, sin evidencia de imágenes litiásicas en su interior.'],
                ['clave' => 'utero', 'etiqueta' => 'UTERO', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'piriforme, anteversoflexo, de tamaño y volumen conservado, con miometrio homogéneo, sin evidencia de imagen nodular en su interior.'],
                ['clave' => 'diametro_longitudinal', 'etiqueta' => 'LONGITUDINAL', 'tipo' => 'medida', 'grupo' => 'DIAMETROS UTERINOS',
                    'subrayado' => true, 'valor' => '{longitudinal} mm'],
                ['clave' => 'diametro_transverso', 'etiqueta' => 'TRANSVERSO', 'tipo' => 'medida', 'grupo' => 'DIAMETROS UTERINOS',
                    'subrayado' => true, 'valor' => '{transverso} mm'],
                ['clave' => 'diametro_anteroposterior', 'etiqueta' => 'ANTEROPOSTERIOR', 'tipo' => 'medida', 'grupo' => 'DIAMETROS UTERINOS',
                    'subrayado' => true, 'valor' => '{anteroposterior} mm'],
                ['clave' => 'cavidad_uterina', 'etiqueta' => 'CAVIDAD UTERINA', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'endometrio de {endometrio} mm, de aspecto y características normales, no se evidencian desviaciones de la línea endometrial, no imágenes sugerentes de pólipo y/o mioma submucoso.'],
                ['clave' => 'anexo_derecho', 'etiqueta' => 'ANEXO DERECHO', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'de forma y volumen normal, de {anexo_derecho} mm. No se evidencian masas, no quistes, no doloroso a la ecopulsión.'],
                ['clave' => 'anexo_izquierdo', 'etiqueta' => 'ANEXO IZQUIERDO', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'de forma y volumen normal, de {anexo_izquierdo} mm. No se evidencian masas, no quistes, no doloroso a la ecopulsión.'],
                ['clave' => 'douglas', 'etiqueta' => 'FONDO DE SACO DE DOUGLAS', 'tipo' => 'linea', 'subrayado' => false,
                    'valor' => 'no líquido libre en cavidad.'],
            ],
            'conclusion' => 'UTERO Y ANEXOS DE ASPECTO ECOGRAFICO CONSERVADO.',
        ],
    ];

    return $plantillas;
}

/** Código del estudio cuyas imágenes usa la plantilla (el propio, o el de "imagenes_de"). */
function codigoImagenesInformeEco(array $plantilla): string
{
    return (string) ($plantilla['imagenes_de'] ?? $plantilla['codigo']);
}

/**
 * Rangos normales (mm) de la ecografía transvaginal según la edad, con las referencias
 * habituales en Paraguay para útero no grávido y ovarios:
 *   - menor de 18 años: útero post-menarca, todavía en crecimiento;
 *   - 18 a 39: útero adulto de nulípara (la mayoría de las postulantes);
 *   - 40 a 49: útero adulto, algo mayor;
 *   - 50 o más: útero y ovarios posmenopáusicos, endometrio fino.
 * El endometrio premenopáusico varía con el ciclo (4–12 mm entre fase proliferativa y secretora).
 * Anexos: ancho x largo del ovario.
 */
function rangosTransvaginalEco(int $edad): array
{
    if ($edad >= 50) {
        return ['longitudinal' => [45, 75], 'transverso' => [30, 45], 'anteroposterior' => [20, 35],
            'endometrio' => [2.0, 4.0], 'ovario_ancho' => [10, 18], 'ovario_largo' => [15, 25]];
    }
    if ($edad >= 40) {
        return ['longitudinal' => [65, 90], 'transverso' => [45, 60], 'anteroposterior' => [30, 45],
            'endometrio' => [4.0, 12.0], 'ovario_ancho' => [18, 28], 'ovario_largo' => [25, 40]];
    }
    if ($edad >= 18) {
        return ['longitudinal' => [60, 85], 'transverso' => [40, 55], 'anteroposterior' => [25, 40],
            'endometrio' => [4.0, 12.0], 'ovario_ancho' => [18, 28], 'ovario_largo' => [25, 40]];
    }
    return ['longitudinal' => [55, 75], 'transverso' => [35, 50], 'anteroposterior' => [22, 35],
        'endometrio' => [4.0, 12.0], 'ovario_ancho' => [15, 25], 'ovario_largo' => [22, 35]];
}

/**
 * Medidas normales para la edad de la postulante. El azar es fijo por postulante y medida
 * (md5), así la pantalla y todas las impresiones muestran lo mismo mientras no se edite.
 * Los rangos son de pocos milímetros: se deja un margen proporcional (20 % del rango) hacia
 * adentro en cada extremo para que ningún valor quede al borde de lo normal.
 */
function medidasTransvaginalEco(array $paciente): array
{
    $id = (int) ($paciente['id'] ?? 0);
    $rangos = rangosTransvaginalEco((int) ($paciente['edad'] ?? 0));
    // $semilla distingue medidas del mismo rango (ovario derecho e izquierdo no miden igual).
    $valor = static function (string $rango, string $semilla, int $decimales = 0) use ($id, $rangos): string {
        [$minimo, $maximo] = $rangos[$rango];
        $margen = ($maximo - $minimo) * 0.2;
        $azar = hexdec(substr(md5('ECO|TRANSVAGINAL|' . $id . '|' . $semilla), 0, 8)) / 4294967296;
        return number_format($minimo + $margen + $azar * ($maximo - $minimo - 2 * $margen), $decimales, '.', '');
    };
    return [
        'longitudinal' => $valor('longitudinal', 'longitudinal'),
        'transverso' => $valor('transverso', 'transverso'),
        'anteroposterior' => $valor('anteroposterior', 'anteroposterior'),
        'endometrio' => $valor('endometrio', 'endometrio', 1),
        'anexo_derecho' => $valor('ovario_ancho', 'derecho_ancho') . 'x' . $valor('ovario_largo', 'derecho_largo'),
        'anexo_izquierdo' => $valor('ovario_ancho', 'izquierdo_ancho') . 'x' . $valor('ovario_largo', 'izquierdo_largo'),
    ];
}

/** Texto de ayuda con el valor normal de una medida, para el editor. */
function ayudaMedidasTransvaginalEco(int $edad): array
{
    $r = rangosTransvaginalEco($edad);
    $texto = static fn(string $clave): string => 'v.n. ' . $r[$clave][0] . '–' . $r[$clave][1] . ' mm para ' . $edad . ' años';
    $ovario = 'v.n. ' . $r['ovario_ancho'][0] . '–' . $r['ovario_ancho'][1] . ' x ' . $r['ovario_largo'][0] . '–' . $r['ovario_largo'][1] . ' mm';
    return [
        'diametro_longitudinal' => $texto('longitudinal'),
        'diametro_transverso' => $texto('transverso'),
        'diametro_anteroposterior' => $texto('anteroposterior'),
        'cavidad_uterina' => 'Endometrio v.n. ' . $r['endometrio'][0] . '–' . $r['endometrio'][1] . ' mm según la fase del ciclo',
        'anexo_derecho' => 'Ovario ' . $ovario,
        'anexo_izquierdo' => 'Ovario ' . $ovario,
    ];
}

function plantillaInformeEco(string $codigo): ?array
{
    $codigo = strtoupper(trim($codigo));
    $plantillas = plantillasInformeEco();
    if (!isset($plantillas[$codigo])) return null;
    $plantilla = $plantillas[$codigo];
    $plantilla['codigo'] = $codigo;
    return $plantilla;
}

/**
 * Valores por defecto del informe. Si la plantilla tiene "generador", las medidas entre
 * llaves de sus campos ({endometrio}…) se completan para la postulante.
 * $paciente: ['id' => int, 'edad' => int].
 */
function resultadoPredeterminadoInformeEco(array $plantilla, array $paciente = []): array
{
    $medidas = [];
    if (!empty($plantilla['generador'])) {
        foreach (($plantilla['generador'])($paciente) as $clave => $numero) {
            $medidas['{' . $clave . '}'] = $numero;
        }
    }
    $campos = [];
    foreach ($plantilla['campos'] as $campo) {
        $campos[$campo['clave']] = strtr($campo['valor'], $medidas);
    }
    return [
        'motivo' => $plantilla['motivo'],
        'introduccion' => $plantilla['introduccion'],
        'campos' => $campos,
        'conclusion' => $plantilla['conclusion'],
    ];
}

function normalizarResultadoInformeEco(array $plantilla, array $resultado, array $paciente = []): array
{
    $predeterminado = resultadoPredeterminadoInformeEco($plantilla, $paciente);
    $normalizado = [
        'motivo' => textoInformeEco($resultado['motivo'] ?? $predeterminado['motivo'], 500),
        'introduccion' => textoInformeEco($resultado['introduccion'] ?? $predeterminado['introduccion'], 5000),
        'campos' => [],
        'conclusion' => textoInformeEco($resultado['conclusion'] ?? $predeterminado['conclusion'], 8000),
    ];
    $recibidos = is_array($resultado['campos'] ?? null) ? $resultado['campos'] : [];
    foreach ($plantilla['campos'] as $campo) {
        $clave = $campo['clave'];
        $normalizado['campos'][$clave] = textoInformeEco(
            $recibidos[$clave] ?? $predeterminado['campos'][$clave],
            8000
        );
    }
    return $normalizado;
}

function textoInformeEco($valor, int $maximo): string
{
    $texto = str_replace(["\r\n", "\r"], "\n", trim((string) $valor));
    return mb_substr($texto, 0, $maximo, 'UTF-8');
}


/** Patrón de las rutas de imágenes ECO guardadas en uploads/. */
const PATRON_RUTA_IMAGEN_ECO = '#^uploads/informes_eco/[0-9]+/[A-Z0-9_]+/[a-f0-9]{32}\.(jpg|png|webp)$#';

/**
 * Convierte la columna JSON `imagenes` en una lista ordenada de rutas válidas.
 */
function imagenesInformeEco($json): array
{
    $lista = is_string($json) && $json !== '' ? json_decode($json, true) : [];
    if (!is_array($lista)) return [];
    return array_values(array_filter(
        array_map('strval', $lista),
        static fn(string $ruta): bool => preg_match(PATRON_RUTA_IMAGEN_ECO, $ruta) === 1
    ));
}

/** Tope de imágenes por estudio ECO (solo para evitar cargas accidentales enormes). */
const MAX_IMAGENES_INFORME_ECO = 30;
