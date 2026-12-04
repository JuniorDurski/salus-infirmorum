<?php

/*
 * Ecocardiograma Doppler color dentro de los informes de cardiología
 * (modelo doc/Modelo Ecocardio Dr. Meza.xls).
 *
 * Se guardan solo los valores medidos (campos editables, como texto) y la conclusión:
 *   {"campos": {"aorta": "30", "onda_e": "0,95", …}, "conclusion": "…"}
 * Los valores derivados (superficie corporal, volúmenes, fracciones, masa, E/A…) no se
 * guardan: se calculan siempre con las fórmulas del Excel a partir de los medidos.
 *
 * Mientras no se guarde, los medidos se generan dentro de los valores normales con margen
 * hacia adentro en cada extremo (10 puntos donde el rango lo permite; en los rangos de pocos
 * milímetros, un margen proporcional), cuidando que los derivados también queden normales.
 * El azar es fijo por postulante, así la pantalla y las impresiones muestran lo mismo.
 */

/**
 * Campos medidos: [clave, etiqueta, unidad, sección, valor normal (texto de ayuda)].
 * Altura y peso no se imprimen (filas ocultas del Excel), solo dan la superficie corporal.
 */
function camposEcocardio(): array
{
    return [
        ['motivo', 'Motivo del estudio', '', 'datos', ''],
        ['altura', 'Altura', 'cm', 'datos', 'No se imprime: calcula la superficie corporal'],
        ['peso', 'Peso', 'kg', 'datos', 'No se imprime: calcula la superficie corporal'],
        ['aorta', 'Aorta (AO)', 'mm', 'dimensiones', 'v.n.: 20 - 37'],
        ['auricula_izquierda', 'Aurícula izquierda (AI)', 'mm', 'dimensiones', 'v.n.: 20 - 40'],
        ['ventriculo_derecho', 'Ventrículo derecho', 'mm', 'dimensiones', 'v.n.: 09 - 26'],
        ['vi_diastole', 'Ventrículo izquierdo · Diástole', 'mm', 'dimensiones', 'v.n.: 37 - 56'],
        ['vi_sistole', 'Ventrículo izquierdo · Sístole', 'mm', 'dimensiones', 'v.n.: 27 - 37'],
        ['tabique', 'Espesor del tabique interventricular', 'mm', 'dimensiones', 'v.n.: 7 - 11'],
        ['pared_posterior', 'Espesor de la pared posterior del VI', 'mm', 'dimensiones', 'v.n.: 7 - 11'],
        ['flujo_mitral', 'Flujo mitral', '', 'doppler', ''],
        ['onda_e', 'Onda E', 'm/seg', 'doppler', ''],
        ['onda_a', 'Onda A', 'm/seg', 'doppler', ''],
        ['flujo_tricuspideo', 'Flujo tricuspídeo', '', 'doppler', ''],
        ['gradiente_vd_ad', 'Gradiente VD/AD', 'mmHg', 'doppler', ''],
        ['flujo_pulmonar', 'Flujo pulmonar', '', 'doppler', ''],
        ['presion_pulmonar', 'Presión pulmonar sistólica', 'mmHg', 'doppler', ''],
        ['pre_eyeccion', 'Tiempo de pre-eyección', 'ms', 'doppler', ''],
        ['aceleracion', 'Tiempo de aceleración', 'ms', 'doppler', ''],
    ];
}

/** Valores derivados que se muestran en pantalla: [clave, etiqueta, valor normal]. */
function calculadosEcocardio(): array
{
    return [
        ['superficie', 'Superficie corporal (m²)', 'Fila oculta del Excel'],
        ['volumen_diastole', 'Volumen de fin de diástole del VI (ml · ml/m²)', ''],
        ['volumen_sistole', 'Volumen de fin de sístole del VI (ml · ml/m²)', ''],
        ['fraccion_acortamiento', 'Fracción de acortamiento', 'v.n.: 28 - 40 %'],
        ['fraccion_eyeccion', 'Fracción de eyección', 'v.n.: 55 - 70 %'],
        ['espesor_relativo', 'Espesor parietal relativo', 'HVI concéntrica >0.42'],
        ['masa', 'Masa del VI (g)', ''],
        ['indice_masa', 'Índice de masa del VI (g/m²)', 'v.n.: <125 (hombres) - <95 (mujeres)'],
        ['e_a', 'E/A', 'v.n. según edad'],
    ];
}

function estructuraEcocardio(): array
{
    return [
        'campos' => array_map(static fn(array $c): array => [
            'clave' => $c[0], 'etiqueta' => $c[1], 'unidad' => $c[2], 'seccion' => $c[3], 'ayuda' => $c[4],
        ], camposEcocardio()),
        'calculados' => array_map(static fn(array $c): array => [
            'clave' => $c[0], 'etiqueta' => $c[1], 'ayuda' => $c[2],
        ], calculadosEcocardio()),
    ];
}

/** Azar estable por postulante (md5, como la ergometría): cada clave da siempre el mismo número en [0, 1). */
function azarFijoEcocardio(int $idPostulante): callable
{
    return static fn(string $clave): float => hexdec(substr(md5('ECOCARDIO|' . $idPostulante . '|' . $clave), 0, 8)) / 4294967296;
}

/** Fórmula de DuBois (G9 del Excel): peso^0,425 · altura^0,725 · 71,84 / 10000. */
function superficieCorporalEcocardio(float $peso, float $altura): float
{
    return $peso > 0 && $altura > 0 ? $peso ** 0.425 * $altura ** 0.725 * 71.84 / 10000 : 0.0;
}

/** Volumen de Teichholz (D26/D27 del Excel), con el diámetro en mm: 7 / (D + 2,4) · D³, D en cm. */
function volumenTeichholzEcocardio(float $diametroMm): float
{
    $cm = $diametroMm / 10;
    return $cm > 0 ? 7 / ($cm + 2.4) * $cm ** 3 : 0.0;
}

/** Fracción de eyección de Teichholz (D29 del Excel). */
function fraccionEyeccionEcocardio(float $diastole, float $sistole): float
{
    $vd = volumenTeichholzEcocardio($diastole);
    return $vd > 0 ? ($vd - volumenTeichholzEcocardio($sistole)) / $vd : 0.0;
}

/** Masa del VI (Devereux, ASE), medidas en mm: 0,8 · 1,04 · ((DD + TIV + PP)³ − DD³) + 0,6, en cm. */
function masaVentricularEcocardio(float $diastole, float $tabique, float $pared): float
{
    if ($diastole <= 0) return 0.0;
    return 0.8 * 1.04 * ((($diastole + $tabique + $pared) / 10) ** 3 - ($diastole / 10) ** 3) + 0.6;
}

function numeroEcocardio($texto): ?float
{
    return preg_match('/-?\d+(?:[.,]\d+)?/', (string) $texto, $m) ? (float) str_replace(',', '.', $m[0]) : null;
}

function formatoEcocardio(float $valor, int $decimales): string
{
    return number_format($valor, $decimales, ',', '');
}

/**
 * Valores derivados con las fórmulas del Excel, ya formateados como se imprimen.
 * Un derivado queda vacío si falta alguno de los valores de los que depende.
 */
function calcularEcocardio(array $campos): array
{
    $n = static fn(string $clave): ?float => numeroEcocardio($campos[$clave] ?? '');
    $altura = $n('altura');
    $peso = $n('peso');
    $diastole = $n('vi_diastole');
    $sistole = $n('vi_sistole');
    $tabique = $n('tabique');
    $pared = $n('pared_posterior');
    $ondaE = $n('onda_e');
    $ondaA = $n('onda_a');

    $sc = ($altura && $peso) ? superficieCorporalEcocardio($peso, $altura) : 0.0;
    $r = array_fill_keys(['superficie', 'volumen_diastole', 'volumen_diastole_indexado', 'volumen_sistole',
        'volumen_sistole_indexado', 'fraccion_acortamiento', 'fraccion_eyeccion', 'espesor_relativo', 'masa',
        'indice_masa', 'e_a'], '');
    if ($sc > 0) $r['superficie'] = formatoEcocardio($sc, 2);
    if ($diastole) {
        $vd = volumenTeichholzEcocardio($diastole);
        $r['volumen_diastole'] = (string) round($vd);
        if ($sc > 0) $r['volumen_diastole_indexado'] = (string) round($vd / $sc);
    }
    if ($sistole) {
        $vs = volumenTeichholzEcocardio($sistole);
        $r['volumen_sistole'] = (string) round($vs);
        if ($sc > 0) $r['volumen_sistole_indexado'] = (string) round($vs / $sc);
    }
    if ($diastole && $sistole !== null) {
        $r['fraccion_acortamiento'] = round(($diastole - $sistole) / $diastole * 100) . '%';
        $r['fraccion_eyeccion'] = round(fraccionEyeccionEcocardio($diastole, $sistole) * 100) . '%';
    }
    if ($diastole && $pared !== null) $r['espesor_relativo'] = formatoEcocardio(2 * $pared / $diastole, 2);
    if ($diastole && $tabique !== null && $pared !== null) {
        $masa = masaVentricularEcocardio($diastole, $tabique, $pared);
        $r['masa'] = (string) round($masa);
        if ($sc > 0) $r['indice_masa'] = (string) round($masa / $sc);
    }
    if ($ondaE !== null && $ondaA) $r['e_a'] = formatoEcocardio($ondaE / $ondaA, 2);
    return $r;
}

/**
 * Genera un estudio normal. Los rangos son los del Excel con margen hacia adentro:
 * así ningún valor queda al borde de lo normal.
 */
function generarResultadoEcocardio(array $plantilla, array $paciente, callable $azar): array
{
    $entero = static fn(string $clave, int $minimo, int $maximo): int
        => $minimo + (int) floor($azar($clave) * ($maximo - $minimo + 1));
    $femenino = ($paciente['sexo'] ?? '') === 'FEMENINO';
    $edad = (int) ($paciente['edad'] ?? 0);

    // Altura y peso de referencia (el Excel usa 170 cm y 70 kg en las filas ocultas).
    $altura = $femenino ? 160 : 170;
    $peso = $femenino ? 60 : 70;
    $sc = superficieCorporalEcocardio($peso, $altura);

    $diastole = $entero('vi_diastole', 42, $femenino ? 48 : 51);   // v.n. 37-56
    $tabique = $entero('tabique', 8, 10);                           // v.n. 7-11
    $pared = $entero('pared_posterior', 8, 10);                     // v.n. 7-11
    // Índice de masa 10 puntos debajo del límite y espesor relativo lejos de 0,42.
    $limiteIndice = ($femenino ? 95 : 125) - 10;
    while (true) {
        $indice = masaVentricularEcocardio($diastole, $tabique, $pared) / $sc;
        $relativo = 2 * $pared / $diastole;
        if ($indice <= $limiteIndice && $relativo <= 0.40) break;
        if ($relativo > 0.40 && $pared > 8) $pared--;
        elseif ($tabique > 8) $tabique--;
        elseif ($pared > 8) $pared--;
        elseif ($diastole > 42) $diastole--;
        else break;
    }

    // Sístole (v.n. 27-37) tal que acortamiento y eyección queden lejos de sus límites
    // (v.n. 28-40 % y 55-70 %).
    $opciones = [];
    for ($sistole = 29; $sistole <= 35; $sistole++) {
        $acortamiento = ($diastole - $sistole) / $diastole;
        $eyeccion = fraccionEyeccionEcocardio($diastole, $sistole);
        if ($acortamiento >= 0.30 && $acortamiento <= 0.38 && $eyeccion >= 0.58 && $eyeccion <= 0.67) $opciones[] = $sistole;
    }
    $sistole = $opciones !== [] ? $opciones[(int) floor($azar('vi_sistole') * count($opciones))] : (int) round($diastole * 0.66);

    // E/A dentro de lo normal para la edad (v.n. <40: 1,5±0,40; <60: 1,3±0,25; ≥60: 0,96±0,18).
    [$relacionMin, $relacionMax] = $edad < 40 ? [120, 180] : ($edad < 60 ? [110, 150] : [85, 105]);
    $ondaE = $entero('onda_e', 75, 95) / 100;
    $ondaA = round($ondaE / ($entero('relacion_e_a', $relacionMin, $relacionMax) / 100), 2);

    $gradiente = $entero('gradiente_vd_ad', 14, 22);

    return [
        'campos' => [
            'motivo' => motivoEcocardio((string) ($paciente['escuela'] ?? '')),
            'altura' => (string) $altura,
            'peso' => (string) $peso,
            'aorta' => (string) $entero('aorta', 24, 33),                       // v.n. 20-37
            'auricula_izquierda' => (string) $entero('auricula_izquierda', 25, 35), // v.n. 20-40
            'ventriculo_derecho' => (string) $entero('ventriculo_derecho', 13, 22), // v.n. 9-26
            'vi_diastole' => (string) $diastole,
            'vi_sistole' => (string) $sistole,
            'tabique' => (string) $tabique,
            'pared_posterior' => (string) $pared,
            'flujo_mitral' => 'no se observa regurgitación',
            'onda_e' => formatoEcocardio($ondaE, 2),
            'onda_a' => formatoEcocardio($ondaA, 2),
            'flujo_tricuspideo' => 'normal.',
            'gradiente_vd_ad' => (string) $gradiente,
            'flujo_pulmonar' => 'normal.',
            // Gradiente VD/AD más la presión estimada de aurícula derecha (3 mmHg), como en el modelo.
            'presion_pulmonar' => (string) ($gradiente + 3),
            'pre_eyeccion' => (string) $entero('pre_eyeccion', 100, 120),
            'aceleracion' => (string) $entero('aceleracion', 135, 160),
        ],
        'conclusion' => $plantilla['conclusion'],
    ];
}

/** Motivo formal según la escuela a la que se postula. */
function motivoEcocardio(string $escuela): string
{
    $escuela = trim($escuela);
    return $escuela === ''
        ? 'Evaluación para ingreso institucional'
        : 'Evaluación para ingreso a ' . $escuela;
}

/** Completa lo guardado (o recibido) con los valores generados y limita los largos. */
function normalizarResultadoEcocardio(array $plantilla, array $resultado, array $paciente): array
{
    $predeterminado = generarResultadoEcocardio($plantilla, $paciente, azarFijoEcocardio((int) $paciente['id']));
    $recibidos = is_array($resultado['campos'] ?? null) ? $resultado['campos'] : [];
    $campos = [];
    foreach (camposEcocardio() as [$clave]) {
        $campos[$clave] = textoInformeCardio($recibidos[$clave] ?? $predeterminado['campos'][$clave], 300);
    }
    return [
        'campos' => $campos,
        'conclusion' => textoInformeCardio($resultado['conclusion'] ?? $predeterminado['conclusion'], 5000),
    ];
}
