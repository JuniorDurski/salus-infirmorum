<?php

function plantillasInformeEco(): array
{
    static $plantillas;
    if ($plantillas !== null) return $plantillas;

    // Textos predeterminados de versiones anteriores ("anteriores" de cada campo): los informes
    // creados al subir imágenes los guardaron tal cual; si siguen sin editar se muestra el texto nuevo.
    $rinonAnterior = 'ecoestructura homogénea, RELACION CORTICO MEDULAR: normal, SENO RENAL: normal, PELVIS RENAL: normal, ausencia de sombras acústicas en su interior.';
    $mamaNueva = ' Conductos galactóforos no dilatados. Región retroareolar sin alteraciones. Prolongación axilar sin adenomegalias.';
    $mamaDerechaAnterior = 'Tejido mamario fibro-adiposo, heterogéneo normal, ausencia de lesiones ocupantes de espacio tipo sólido o quístico.';
    $mamaIzquierdaAnterior = 'Tejido mamario fibro-adiposo, heterogéneo normal, ausencia de lesiones ocupantes de espacio de tipo sólido o quístico.';
    $testiculoAnterior = 'de bordes regulares, parénquima homogéneo.';

    // Medidas: "medidas" de un campo lista las que usa su texto ({clave} => etiqueta del editor).
    // Se guardan aparte del texto y se ponen en su lugar al imprimir; "generador" da los valores
    // por defecto según la edad y "ayuda_medidas" el valor normal que se muestra en el editor.
    // "medidas_de": el estudio que guarda las medidas (Ginecológica comparte las de Transvaginal).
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
            'generador' => 'medidasRenalesEco',
            'ayuda_medidas' => 'ayudaMedidasRenalesEco',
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
                    'medidas' => ['largo_derecho' => 'Largo (cm)', 'ancho_derecho' => 'Ancho (cm)'],
                    'valor' => 'ecoestructura homogénea, MEDIDAS: {largo_derecho}x{ancho_derecho}cm, RELACION CORTICO MEDULAR: normal, SENO RENAL: normal, PELVIS RENAL: normal, ausencia de sombras acústicas en su interior.',
                    'anteriores' => [$rinonAnterior]],
                ['clave' => 'rinon_izquierdo', 'etiqueta' => 'RIÑON IZQUIERDO', 'tipo' => 'linea', 'subrayado' => true,
                    'medidas' => ['largo_izquierdo' => 'Largo (cm)', 'ancho_izquierdo' => 'Ancho (cm)'],
                    'valor' => 'ecoestructura homogénea, MEDIDAS: {largo_izquierdo}x{ancho_izquierdo}cm, RELACION CORTICO MEDULAR: normal, SENO RENAL: normal, PELVIS RENAL: normal, ausencia de sombras acústicas en su interior.',
                    'anteriores' => [$rinonAnterior]],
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
                    'valor' => $mamaDerechaAnterior . $mamaNueva, 'anteriores' => [$mamaDerechaAnterior]],
                ['clave' => 'retro_areolar_derecha', 'etiqueta' => 'REGION RETRO AREOLAR', 'tipo' => 'linea', 'subrayado' => true, 'valor' => 'NORMAL.'],
                ['clave' => 'axilar_derecha', 'etiqueta' => 'REGION AXILAR', 'tipo' => 'linea', 'subrayado' => true, 'valor' => 'normal.'],
                ['clave' => 'mama_izquierda', 'etiqueta' => 'MAMA IZQUIERDA', 'tipo' => 'seccion', 'subrayado' => true,
                    'valor' => $mamaIzquierdaAnterior . $mamaNueva, 'anteriores' => [$mamaIzquierdaAnterior]],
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
            'generador' => 'medidasTesticularesEco',
            'ayuda_medidas' => 'ayudaMedidasTesticularesEco',
            'motivo' => 'CONTROL',
            'introduccion' => "ESTIMADO (A) DOCTOR (A):\nHemos efectuado el estudio ultrasonográfico de acuerdo a sus indicaciones, se observa:",
            'campos' => [
                ['clave' => 'ubicacion', 'etiqueta' => 'Ubicación de testículos', 'tipo' => 'parrafo', 'subrayado' => false,
                    'valor' => 'Ambos testículos ubicados en bolsa.'],
                ['clave' => 'testiculo_derecho', 'etiqueta' => 'TESTICULO DERECHO', 'tipo' => 'linea', 'subrayado' => false,
                    'medidas' => ['largo_derecho' => 'Largo (cm)', 'ancho_derecho' => 'Ancho (cm)', 'volumen_derecho' => 'Volumen (ml)'],
                    'valor' => 'de bordes regulares, parénquima homogéneo. MEDIDAS: {largo_derecho}x{ancho_derecho}cm: VOLUMEN: {volumen_derecho}ml.',
                    'anteriores' => [$testiculoAnterior]],
                ['clave' => 'testiculo_izquierdo', 'etiqueta' => 'TESTICULO IZQUIERDO', 'tipo' => 'linea', 'subrayado' => false,
                    'medidas' => ['largo_izquierdo' => 'Largo (cm)', 'ancho_izquierdo' => 'Ancho (cm)', 'volumen_izquierdo' => 'Volumen (ml)'],
                    'valor' => 'de bordes regulares, parénquima homogéneo. MEDIDAS: {largo_izquierdo}x{ancho_izquierdo}cm: VOLUMEN: {volumen_izquierdo}ml.',
                    'anteriores' => [$testiculoAnterior]],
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
            // Útero (longitudinal x transverso x anteroposterior) y endometrio son los mismos datos de la Transvaginal.
            'medidas_de' => 'TRANSVAGINAL',
            'motivo' => 'CONTROL',
            'introduccion' => 'Hemos efectuado el estudio ultrasonografía de acuerdo a sus indicaciones, se observa:',
            'campos' => [
                ['clave' => 'utero', 'etiqueta' => 'UTERO', 'tipo' => 'linea', 'subrayado' => false,
                    'medidas' => ['longitudinal' => 'Longitudinal (mm)', 'transverso' => 'Transverso (mm)', 'anteroposterior' => 'Anteroposterior (mm)'],
                    'valor' => 'de bordes regulares, tamaño normal, situado en posición de AVF. MEDIDAS: Longitudinal: {longitudinal} mm Transverso: {transverso} mm Anteroposterior: {anteroposterior} mm',
                    'anteriores' => ['de bordes regulares, tamaño normal, situado en posición de AVF.']],
                ['clave' => 'cervix', 'etiqueta' => 'CERVIX', 'tipo' => 'linea', 'subrayado' => false, 'valor' => 'normal.'],
                ['clave' => 'endometrio', 'etiqueta' => 'ENDOMETRIO', 'tipo' => 'linea', 'subrayado' => false,
                    'medidas' => ['endometrio' => 'Endometrio (mm)'],
                    'valor' => 'con interfase endometrial lineal {endometrio}mm.',
                    'anteriores' => ['con interfase endometrial lineal.']],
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
        // Guarda las medidas de útero y endometrio que también muestra la Ginecológica.
        // Los campos de tipo "medida" tienen texto fijo: solo se edita el número.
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
            'ayuda_medidas' => 'ayudaMedidasTransvaginalEco',
            'motivo' => 'CONTROL',
            'introduccion' => 'El estudio ultrasonográfico de la cavidad uterina realizado con un transductor de 6.5 MHz muestra:',
            'campos' => [
                ['clave' => 'vejiga', 'etiqueta' => 'VEJIGA', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'vacua, paredes delgadas, con bordes lisos, regulares, contenido anecogénico, sin evidencia de imágenes litiásicas en su interior.'],
                ['clave' => 'utero', 'etiqueta' => 'UTERO', 'tipo' => 'linea', 'subrayado' => true,
                    'valor' => 'piriforme, anteversoflexo, de tamaño y volumen conservado, con miometrio homogéneo, sin evidencia de imagen nodular en su interior.'],
                ['clave' => 'diametro_longitudinal', 'etiqueta' => 'LONGITUDINAL', 'tipo' => 'medida', 'grupo' => 'DIAMETROS UTERINOS',
                    'subrayado' => true, 'medidas' => ['longitudinal' => 'Longitudinal (mm)'], 'valor' => '{longitudinal} mm'],
                ['clave' => 'diametro_transverso', 'etiqueta' => 'TRANSVERSO', 'tipo' => 'medida', 'grupo' => 'DIAMETROS UTERINOS',
                    'subrayado' => true, 'medidas' => ['transverso' => 'Transverso (mm)'], 'valor' => '{transverso} mm'],
                ['clave' => 'diametro_anteroposterior', 'etiqueta' => 'ANTEROPOSTERIOR', 'tipo' => 'medida', 'grupo' => 'DIAMETROS UTERINOS',
                    'subrayado' => true, 'medidas' => ['anteroposterior' => 'Anteroposterior (mm)'], 'valor' => '{anteroposterior} mm'],
                ['clave' => 'cavidad_uterina', 'etiqueta' => 'CAVIDAD UTERINA', 'tipo' => 'linea', 'subrayado' => true,
                    'medidas' => ['endometrio' => 'Endometrio (mm)'],
                    'valor' => 'endometrio de {endometrio} mm, de aspecto y características normales, no se evidencian desviaciones de la línea endometrial, no imágenes sugerentes de pólipo y/o mioma submucoso.'],
                ['clave' => 'anexo_derecho', 'etiqueta' => 'ANEXO DERECHO', 'tipo' => 'linea', 'subrayado' => false,
                    'medidas' => ['anexo_derecho' => 'Ovario (mm)'],
                    'valor' => 'de forma y volumen normal, de {anexo_derecho} mm. No se evidencian masas, no quistes, no doloroso a la ecopulsión.'],
                ['clave' => 'anexo_izquierdo', 'etiqueta' => 'ANEXO IZQUIERDO', 'tipo' => 'linea', 'subrayado' => false,
                    'medidas' => ['anexo_izquierdo' => 'Ovario (mm)'],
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
    $valor = static fn(string $rango, string $semilla, int $decimales = 0): string =>
        number_format(enRangoNormalEco($rangos[$rango], azarEstableEco('TRANSVAGINAL', $id, $semilla)), $decimales, '.', '');
    return [
        'longitudinal' => $valor('longitudinal', 'longitudinal'),
        'transverso' => $valor('transverso', 'transverso'),
        'anteroposterior' => $valor('anteroposterior', 'anteroposterior'),
        'endometrio' => $valor('endometrio', 'endometrio', 1),
        'anexo_derecho' => $valor('ovario_ancho', 'derecho_ancho') . 'x' . $valor('ovario_largo', 'derecho_largo'),
        'anexo_izquierdo' => $valor('ovario_ancho', 'izquierdo_ancho') . 'x' . $valor('ovario_largo', 'izquierdo_largo'),
    ];
}

/** Texto de ayuda con el valor normal de cada medida, para el editor. */
function ayudaMedidasTransvaginalEco(int $edad): array
{
    $r = rangosTransvaginalEco($edad);
    $texto = static fn(string $clave): string => 'v.n. ' . rangoTextoEco($r[$clave]) . ' mm para ' . $edad . ' años';
    $ovario = 'Ovario v.n. ' . rangoTextoEco($r['ovario_ancho']) . ' x ' . rangoTextoEco($r['ovario_largo']) . ' mm (ancho x largo)';
    return [
        'longitudinal' => $texto('longitudinal'),
        'transverso' => $texto('transverso'),
        'anteroposterior' => $texto('anteroposterior'),
        'endometrio' => 'v.n. ' . rangoTextoEco($r['endometrio']) . ' mm' . ($edad >= 50 ? ' para ' . $edad . ' años' : ' según la fase del ciclo'),
        'anexo_derecho' => $ovario,
        'anexo_izquierdo' => $ovario,
    ];
}

/**
 * Riñones (cm, largo x ancho) según la edad:
 *   - menor de 18 años: adolescente, cerca del tamaño adulto;
 *   - 18 a 49: adulto (la mayoría de los postulantes);
 *   - 50 a 64 y 65 o más: el riñón se achica de a poco con los años.
 */
function rangosRenalesEco(int $edad): array
{
    if ($edad >= 65) return ['largo' => [8.5, 11.0], 'ancho' => [4.0, 5.5]];
    if ($edad >= 50) return ['largo' => [9.0, 11.5], 'ancho' => [4.5, 6.0]];
    if ($edad >= 18) return ['largo' => [9.5, 12.0], 'ancho' => [4.5, 6.5]];
    return ['largo' => [9.0, 11.5], 'ancho' => [4.0, 6.0]];
}

/**
 * Medidas renales normales (20 % de margen en cada extremo, como la Transvaginal).
 * El izquierdo siempre mide menos que el derecho: se elige el derecho dejando lugar para la
 * diferencia (0.2–0.6 cm de largo, 0.1–0.4 cm de ancho) y al izquierdo se le resta.
 */
function medidasRenalesEco(array $paciente): array
{
    $id = (int) ($paciente['id'] ?? 0);
    $rangos = rangosRenalesEco((int) ($paciente['edad'] ?? 0));
    $medidas = [];
    foreach (['largo' => [0.2, 0.6], 'ancho' => [0.1, 0.4]] as $medida => [$diferenciaMinima, $diferenciaMaxima]) {
        $diferencia = round($diferenciaMinima + azarEstableEco('RENAL', $id, 'diferencia_' . $medida) * ($diferenciaMaxima - $diferenciaMinima), 1);
        $minimo = enRangoNormalEco($rangos[$medida], 0);
        $maximo = enRangoNormalEco($rangos[$medida], 1);
        $derecho = round($minimo + $diferencia + azarEstableEco('RENAL', $id, $medida) * ($maximo - $minimo - $diferencia), 1);
        $medidas[$medida . '_derecho'] = number_format($derecho, 1, '.', '');
        $medidas[$medida . '_izquierdo'] = number_format($derecho - $diferencia, 1, '.', '');
    }
    return $medidas;
}

function ayudaMedidasRenalesEco(int $edad): array
{
    $r = rangosRenalesEco($edad);
    $largo = 'v.n. ' . rangoTextoEco($r['largo']) . ' cm para ' . $edad . ' años';
    $ancho = 'v.n. ' . rangoTextoEco($r['ancho']) . ' cm';
    return [
        'largo_derecho' => $largo,
        'ancho_derecho' => $ancho,
        'largo_izquierdo' => $largo . '; menor que el derecho',
        'ancho_izquierdo' => $ancho . '; menor que el derecho',
    ];
}

/**
 * Testículos (largo y ancho en cm, volumen en ml) según la edad. Adulto: largo 4–5,
 * ancho 2–3.5 y volumen 12–25; antes de los 18 (desarrollo puberal final) y desde los 60
 * (involución) se usan valores algo menores.
 */
function rangosTesticularesEco(int $edad): array
{
    if ($edad >= 18 && $edad < 60) return ['largo' => [4.0, 5.0], 'ancho' => [2.0, 3.5], 'volumen' => [12, 25]];
    return ['largo' => [3.5, 4.5], 'ancho' => [2.0, 3.0], 'volumen' => [10, 20]];
}

/**
 * Medidas testiculares normales (20 % de margen en cada extremo). Cada testículo tiene un
 * "tamaño" propio que mueve juntas sus tres medidas, así el volumen acompaña al largo y al ancho.
 */
function medidasTesticularesEco(array $paciente): array
{
    $id = (int) ($paciente['id'] ?? 0);
    $rangos = rangosTesticularesEco((int) ($paciente['edad'] ?? 0));
    $medidas = [];
    foreach (['derecho', 'izquierdo'] as $lado) {
        $tamano = azarEstableEco('TESTICULAR', $id, $lado);
        foreach (['largo' => 1, 'ancho' => 1, 'volumen' => 0] as $medida => $decimales) {
            $posicion = 0.6 * $tamano + 0.4 * azarEstableEco('TESTICULAR', $id, $lado . '_' . $medida);
            $medidas[$medida . '_' . $lado] = number_format(enRangoNormalEco($rangos[$medida], $posicion), $decimales, '.', '');
        }
    }
    return $medidas;
}

function ayudaMedidasTesticularesEco(int $edad): array
{
    $r = rangosTesticularesEco($edad);
    $ayuda = [];
    foreach (['derecho', 'izquierdo'] as $lado) {
        $ayuda['largo_' . $lado] = 'v.n. ' . rangoTextoEco($r['largo']) . ' cm para ' . $edad . ' años';
        $ayuda['ancho_' . $lado] = 'v.n. ' . rangoTextoEco($r['ancho']) . ' cm';
        $ayuda['volumen_' . $lado] = 'v.n. ' . rangoTextoEco($r['volumen']) . ' ml';
    }
    return $ayuda;
}

/** Azar en [0, 1) fijo por estudio, postulante y semilla: no cambia entre pantallas e impresiones. */
function azarEstableEco(string $estudio, int $id, string $semilla): float
{
    return hexdec(substr(md5('ECO|' . $estudio . '|' . $id . '|' . $semilla), 0, 8)) / 4294967296;
}

/** Valor del rango normal en $posicion (0 a 1), dejando un 20 % de margen en cada extremo. */
function enRangoNormalEco(array $rango, float $posicion): float
{
    [$minimo, $maximo] = $rango;
    $margen = ($maximo - $minimo) * 0.2;
    return $minimo + $margen + $posicion * ($maximo - $minimo - 2 * $margen);
}

/** "9.5–12" a partir de [9.5, 12.0]. */
function rangoTextoEco(array $rango): string
{
    $numero = static fn($valor): string => rtrim(rtrim(number_format((float) $valor, 1, '.', ''), '0'), '.');
    return $numero($rango[0]) . '–' . $numero($rango[1]);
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

/** Medidas que usan los textos de la plantilla, en orden: clave => etiqueta del editor. */
function medidasPlantillaInformeEco(array $plantilla): array
{
    $medidas = [];
    foreach ($plantilla['campos'] as $campo) $medidas += $campo['medidas'] ?? [];
    return $medidas;
}

/** Código del estudio que guarda y genera las medidas de la plantilla (el propio, o el de "medidas_de"). */
function codigoMedidasInformeEco(array $plantilla): string
{
    return (string) ($plantilla['medidas_de'] ?? $plantilla['codigo']);
}

/** Valores por defecto de las medidas para el postulante ($paciente: ['id' => int, 'edad' => int]). */
function medidasGeneradasInformeEco(array $plantilla, array $paciente): array
{
    $duena = plantillaInformeEco(codigoMedidasInformeEco($plantilla));
    return !empty($duena['generador']) ? ($duena['generador'])($paciente) : [];
}

/** Texto con el valor normal de cada medida, para el editor. */
function ayudaMedidasInformeEco(array $plantilla, int $edad): array
{
    $duena = plantillaInformeEco(codigoMedidasInformeEco($plantilla));
    return !empty($duena['ayuda_medidas']) ? ($duena['ayuda_medidas'])($edad) : [];
}

/** Medidas que el informe comparte con otros estudios: clave => nombres de esos estudios. */
function medidasCompartidasInformeEco(array $plantilla): array
{
    $codigoMedidas = codigoMedidasInformeEco($plantilla);
    $propias = medidasPlantillaInformeEco($plantilla);
    $compartidas = [];
    foreach (array_keys(plantillasInformeEco()) as $codigo) {
        $otra = plantillaInformeEco($codigo);
        if ($codigo === $plantilla['codigo'] || codigoMedidasInformeEco($otra) !== $codigoMedidas) continue;
        foreach (array_keys(array_intersect_key($propias, medidasPlantillaInformeEco($otra))) as $clave) {
            $compartidas[$clave][] = $otra['nombre'];
        }
    }
    return $compartidas;
}

/**
 * Valores por defecto del informe. Los textos conservan las medidas entre llaves
 * ({endometrio}…): se completan al imprimir con textoCampoInformeEco().
 */
function resultadoPredeterminadoInformeEco(array $plantilla): array
{
    $campos = [];
    foreach ($plantilla['campos'] as $campo) {
        $campos[$campo['clave']] = $campo['valor'];
    }
    return [
        'motivo' => $plantilla['motivo'],
        'introduccion' => $plantilla['introduccion'],
        'campos' => $campos,
        'conclusion' => $plantilla['conclusion'],
    ];
}

/**
 * Resultado completo del informe a partir de lo guardado (o recibido del editor).
 * $medidasGuardadas: medidas guardadas en el estudio que las guarda; si se omite se usan las
 * de $resultado (la Ginecológica recibe las de la Transvaginal). Las que falten se generan.
 */
function normalizarResultadoInformeEco(array $plantilla, array $resultado, array $paciente = [], ?array $medidasGuardadas = null): array
{
    $predeterminado = resultadoPredeterminadoInformeEco($plantilla);
    $normalizado = [
        'motivo' => textoInformeEco($resultado['motivo'] ?? $predeterminado['motivo'], 500),
        'introduccion' => textoInformeEco($resultado['introduccion'] ?? $predeterminado['introduccion'], 5000),
        'campos' => [],
        'medidas' => [],
        'conclusion' => textoInformeEco($resultado['conclusion'] ?? $predeterminado['conclusion'], 8000),
    ];
    $recibidos = is_array($resultado['campos'] ?? null) ? $resultado['campos'] : [];
    foreach ($plantilla['campos'] as $campo) {
        $clave = $campo['clave'];
        $valor = is_scalar($recibidos[$clave] ?? null) ? textoInformeEco($recibidos[$clave], 8000) : null;
        // Las medidas sueltas (diámetros) tienen texto fijo; un texto predeterminado viejo se actualiza.
        if ($valor === null || $campo['tipo'] === 'medida' || in_array($valor, $campo['anteriores'] ?? [], true)) {
            $valor = $predeterminado['campos'][$clave];
        }
        $normalizado['campos'][$clave] = $valor;
    }

    $guardadas = $medidasGuardadas ?? (is_array($resultado['medidas'] ?? null) ? $resultado['medidas'] : []);
    $generadas = null;
    foreach (array_keys(medidasPlantillaInformeEco($plantilla)) as $clave) {
        $valor = is_scalar($guardadas[$clave] ?? null) ? textoInformeEco($guardadas[$clave], 30) : '';
        if ($valor === '') {
            $generadas ??= medidasGeneradasInformeEco($plantilla, $paciente);
            $valor = (string) ($generadas[$clave] ?? '');
        }
        $normalizado['medidas'][$clave] = $valor;
    }
    return $normalizado;
}

/** true si alguna medida del informe todavía no fue guardada (se muestra la generada). */
function medidasSinGuardarInformeEco(array $plantilla, ?array $medidasGuardadas): bool
{
    foreach (array_keys(medidasPlantillaInformeEco($plantilla)) as $clave) {
        $valor = $medidasGuardadas[$clave] ?? null;
        if (!is_scalar($valor) || trim((string) $valor) === '') return true;
    }
    return false;
}

/** Texto del campo con sus medidas puestas, listo para imprimir. */
function textoCampoInformeEco(array $resultado, string $clave): string
{
    $reemplazos = [];
    foreach ($resultado['medidas'] ?? [] as $medida => $valor) {
        $reemplazos['{' . $medida . '}'] = (string) $valor;
    }
    return strtr((string) ($resultado['campos'][$clave] ?? ''), $reemplazos);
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
