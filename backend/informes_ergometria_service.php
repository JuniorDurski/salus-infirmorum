<?php

/*
 * Ergometría (prueba de esfuerzo, protocolo de Bruce) dentro de los informes de cardiología.
 *
 * El resultado se guarda como JSON en postulantes_informes_cardio con esta forma (todo texto,
 * editable tal cual se imprime):
 *   datos        datos del encabezado que no vienen del paciente (peso, doctor, motivo…)
 *   resumen      cuadro "Resultados" de la hoja 1
 *   etapas       filas de la tabla de etapas (reposo + esfuerzos)
 *   st_nivel     una fila por etapa con el nivel ST de cada derivación (mm)
 *   st_pendiente una fila por etapa con la pendiente ST de cada derivación (mm/seg)
 *   conclusion   texto de "Conclusiones"
 *
 * Mientras no se guarde, todo se genera dentro de rangos normales (con 10 puntos de margen
 * hacia adentro en cada extremo) y el resumen se calcula a partir de las etapas. El azar es
 * fijo por postulante, así la pantalla y las impresiones muestran lo mismo.
 */

const DERIVACIONES_ERGOMETRIA = ['I', 'II', 'III', 'aVR', 'aVL', 'aVF', 'V1', 'V2', 'V3', 'V4', 'V5', 'V6', 'CM5'];
const MAX_ETAPAS_ERGOMETRIA = 10;

/** Protocolo de Bruce como lo informa el equipo: [velocidad km/h, inclinación %, METS]. */
const ETAPAS_BRUCE_ERGOMETRIA = [
    ['1º Reposo', 0.0, 0.0, 1.0],
    ['1º Esfuerzo', 2.7, 10.0, 4.5],
    ['2º Esfuerzo', 4.0, 12.0, 7.0],
    ['3º Esfuerzo', 5.4, 14.0, 10.0],
    ['4º Esfuerzo', 6.7, 16.0, 13.0],
    ['5º Esfuerzo', 8.0, 18.0, 16.0],
];

/** Datos del encabezado que se completan a mano: [clave, etiqueta, valor por defecto]. */
function camposDatosErgometria(): array
{
    return [
        ['inicio_prueba', 'Fecha/hora inicio de la prueba', ''],
        ['peso', 'Peso', '---'],
        ['estatura', 'Estatura', '---'],
        ['imc', 'IMC', '---'],
        ['historia_clinica', 'Nº historia clínica', '---'],
        ['cobertura', 'Cobertura médica', '---'],
        ['direccion', 'Dirección', '---'],
        ['telefono', 'Teléfono', '---'],
        ['localidad', 'Localidad', '---'],
        ['provincia', 'Provincia', '---'],
        ['doctor', 'Doctor', '---'],
        ['referido_por', 'Referido por', '---'],
        ['indicacion', 'Indicación/motivo', 'POSTULANTE/CONTROL'],
        ['medicacion', 'Medicación/tratamiento', '---'],
        ['observaciones', 'Observaciones', '---'],
        ['factores_riesgo', 'Factores de Riesgo / Antecedentes', ''],
    ];
}

/** Cuadro "Resultados": [clave, etiqueta]. */
function camposResumenErgometria(): array
{
    return [
        ['protocolo', 'Protocolo'],
        ['fc_prevista', 'Frec. cardíaca prevista (máx./submáx.)'],
        ['fc_alcanzada', 'Máx. frec. cardíaca alcanzada'],
        ['doble_producto', 'Máx. Doble Producto'],
        ['pas_max', 'Máx. presión arterial sistólica'],
        ['pad_max', 'Máx. presión arterial diastólica'],
        ['mets_max', 'Máx. METS'],
        ['vo2_max', 'Máx. VO2'],
    ];
}

/** Columnas de la tabla de etapas: [clave, etiqueta]. */
function columnasEtapasErgometria(): array
{
    return [
        ['etapa', 'Etapa'],
        ['inicio', 'Inicio'],
        ['duracion', 'Durac.'],
        ['velocidad', 'Veloc. (km/h)'],
        ['inclinacion', 'Inclin. (%)'],
        ['mets', 'METS'],
        ['fc', 'FC (ppm)'],
        ['presion', 'PAS/PAD (mmHg)'],
        ['doble_producto', 'Doble Producto'],
        ['comentario', 'Comentario'],
    ];
}

/**
 * Rangos normales de reposo por derivación, en décimas: nivel ST (mm) y pendiente ST (mm/seg).
 * En esfuerzo el nivel varía poco (sin infradesnivel significativo: prueba negativa) y la
 * pendiente crece de forma ascendente con la frecuencia, como en una respuesta normal.
 */
function rangosStErgometria(): array
{
    return [
        //        nivel ST      pendiente ST
        'I'   => [[3, 10],     [40, 100]],
        'II'  => [[3, 10],     [60, 120]],
        'III' => [[-3, 5],     [0, 50]],
        'aVR' => [[-10, -3],   [-100, -50]],
        'aVL' => [[0, 6],      [0, 40]],
        'aVF' => [[0, 8],      [30, 80]],
        'V1'  => [[-3, 4],     [0, 50]],
        'V2'  => [[8, 20],     [100, 180]],
        'V3'  => [[6, 18],     [80, 160]],
        'V4'  => [[4, 14],     [60, 120]],
        'V5'  => [[2, 10],     [40, 90]],
        'V6'  => [[1, 8],      [20, 60]],
        'CM5' => [[3, 10],     [50, 100]],
    ];
}

/**
 * Azar estable por postulante: cada clave da siempre el mismo número en [0, 1).
 * Se usa md5 y no crc32: crc32 es lineal y claves parecidas darían números correlacionados.
 */
function azarFijoErgometria(int $idPostulante): callable
{
    return static fn(string $clave): float => hexdec(substr(md5('ERGOMETRIA|' . $idPostulante . '|' . $clave), 0, 8)) / 4294967296;
}

/** Azar nuevo en cada llamada (botón "Generar otros valores"). */
function azarNuevoErgometria(): callable
{
    return static fn(string $clave): float => random_int(0, PHP_INT_MAX - 1) / PHP_INT_MAX;
}

function enteroErgometria(callable $azar, string $clave, int $minimo, int $maximo): int
{
    if ($maximo < $minimo) return $minimo;
    return $minimo + (int) floor($azar($clave) * ($maximo - $minimo + 1));
}

function decimalErgometria(float $valor): string
{
    $valor = round($valor, 1);
    if (abs($valor) < 0.05) $valor = 0.0;
    return number_format($valor, 1, ',', '');
}

function tiempoErgometria(int $segundos): string
{
    return sprintf('%02d:%02d', intdiv($segundos, 60), $segundos % 60);
}

/** Número de un texto como "16,0", "140/80" (toma el primero) o "175 lpm". */
function numeroErgometria(string $texto): ?float
{
    return preg_match('/-?\d+(?:[.,]\d+)?/', $texto, $m) ? (float) str_replace(',', '.', $m[0]) : null;
}

/** Frecuencia máxima prevista (220 - edad) y submáxima (85 %). */
function frecuenciasPrevistasErgometria(int $edad): array
{
    $maxima = 220 - max(0, $edad);
    return [$maxima, (int) round($maxima * 0.85)];
}

/**
 * Genera una prueba normal completa. $fijos permite imponer valores de pico
 * (fc_pico, pas_pico, pad_pico) y deja que el resto se calcule alrededor de ellos.
 */
function generarResultadoErgometria(array $plantilla, array $paciente, callable $azar, array $fijos = []): array
{
    [$fcMaxima, $fcSubmaxima] = frecuenciasPrevistasErgometria((int) $paciente['edad']);

    // Rangos normales con 10 puntos de margen hacia adentro.
    $fcReposo = enteroErgometria($azar, 'fc_reposo', 70, 90);                 // normal 60-100
    $fcPico = (int) ($fijos['fc_pico'] ?? enteroErgometria($azar, 'fc_pico', $fcSubmaxima + 10, $fcMaxima - 10)); // normal submáx.-máx.
    $pasReposo = 10 * enteroErgometria($azar, 'pas_reposo', 10, 13);          // normal 90-140
    $padReposo = 10 * enteroErgometria($azar, 'pad_reposo', 7, 8);            // normal 60-90
    $pasPico = (int) ($fijos['pas_pico'] ?? enteroErgometria($azar, 'pas_pico', 140, 180)); // normal 130-190
    $padPico = (int) ($fijos['pad_pico'] ?? max($padReposo, 10 * enteroErgometria($azar, 'pad_pico', 7, 8)));
    $pasPico = max($pasPico, $pasReposo + 10);

    // Progresión de cada etapa hacia el pico (con una variación chica, siempre creciente).
    $pesosFc = [0.0, 0.30, 0.52, 0.72, 0.86, 1.0];
    $pesosPas = [0.0, 0.10, 0.35, 0.60, 0.80, 1.0];
    $ultima = count(ETAPAS_BRUCE_ERGOMETRIA) - 1;
    $etapas = [];
    $inicio = 0;
    $fcAnterior = 0;
    $pasAnterior = 0;
    foreach (ETAPAS_BRUCE_ERGOMETRIA as $i => [$nombre, $velocidad, $inclinacion, $mets]) {
        $variacion = ($i === 0 || $i === $ultima) ? 0 : (enteroErgometria($azar, "peso_fc_$i", -4, 4) / 100);
        $fc = (int) round($fcReposo + ($fcPico - $fcReposo) * ($pesosFc[$i] + $variacion));
        $fc = $i === $ultima ? $fcPico : max($fc, $fcAnterior + 3);
        $pas = $i === $ultima ? $pasPico : (int) (10 * round(($pasReposo + ($pasPico - $pasReposo) * $pesosPas[$i]) / 10));
        $pas = max($pas, $pasAnterior);
        $pad = $i === 0 ? $padReposo : ($i === $ultima ? $padPico : 10 * enteroErgometria($azar, "pad_$i", (int) ($padReposo / 10), (int) ($padPico / 10)));
        $duracion = $i === 0 ? enteroErgometria($azar, 'duracion_0', 40, 60) : enteroErgometria($azar, "duracion_$i", 15, 40);
        $etapas[] = [
            'etapa' => $nombre,
            'inicio' => tiempoErgometria($inicio),
            'duracion' => tiempoErgometria($duracion),
            'velocidad' => decimalErgometria($velocidad),
            'inclinacion' => decimalErgometria($inclinacion),
            'mets' => decimalErgometria($mets),
            'fc' => (string) $fc,
            'presion' => $pas . '/' . $pad,
            'doble_producto' => (string) ($fc * $pas),
            'comentario' => '',
        ];
        $inicio += $duracion;
        $fcAnterior = $fc;
        $pasAnterior = $pas;
    }

    [$stNivel, $stPendiente] = generarStErgometria($azar, count($etapas));
    $datos = [];
    foreach (camposDatosErgometria() as [$clave, , $valor]) $datos[$clave] = $valor;

    return [
        'datos' => $datos,
        'resumen' => calcularResumenErgometria($etapas, (int) $paciente['edad']),
        'etapas' => $etapas,
        'st_nivel' => $stNivel,
        'st_pendiente' => $stPendiente,
        'conclusion' => $plantilla['conclusion'],
    ];
}

function generarStErgometria(callable $azar, int $cantidadEtapas): array
{
    $nivel = [];
    $pendiente = [];
    for ($i = 0; $i < $cantidadEtapas; $i++) {
        $filaNivel = [];
        $filaPendiente = [];
        foreach (rangosStErgometria() as $derivacion => [[$nMin, $nMax], [$pMin, $pMax]]) {
            $nivelReposo = enteroErgometria($azar, "st_n_$derivacion", $nMin, $nMax) / 10;
            $pendienteReposo = enteroErgometria($azar, "st_p_$derivacion", $pMin, $pMax) / 10;
            $deltaNivel = $i === 0 ? 0 : enteroErgometria($azar, "st_n_{$derivacion}_$i", -3, 4) / 10;
            // La pendiente crece ~25 % por etapa (± 5 %), ascendente como en una respuesta normal.
            $factor = 1 + $i * (0.25 + enteroErgometria($azar, "st_p_{$derivacion}_$i", -5, 5) / 100);
            $filaNivel[] = decimalErgometria($nivelReposo + $deltaNivel);
            $filaPendiente[] = decimalErgometria($pendienteReposo * $factor);
        }
        $nivel[] = $filaNivel;
        $pendiente[] = $filaPendiente;
    }
    return [$nivel, $pendiente];
}

/** Cuadro "Resultados" calculado a partir de la tabla de etapas. */
function calcularResumenErgometria(array $etapas, int $edad): array
{
    [$fcMaxima, $fcSubmaxima] = frecuenciasPrevistasErgometria($edad);
    $fc = $pas = $pad = $mets = $doble = 0.0;
    foreach ($etapas as $etapa) {
        $fc = max($fc, (float) numeroErgometria((string) ($etapa['fc'] ?? '')));
        $mets = max($mets, (float) numeroErgometria((string) ($etapa['mets'] ?? '')));
        $doble = max($doble, (float) numeroErgometria((string) ($etapa['doble_producto'] ?? '')));
        $presion = explode('/', (string) ($etapa['presion'] ?? ''));
        $pas = max($pas, (float) numeroErgometria($presion[0] ?? ''));
        $pad = max($pad, (float) numeroErgometria($presion[1] ?? ''));
    }
    return [
        'protocolo' => 'Bruce',
        'fc_prevista' => $fcMaxima . ' / ' . $fcSubmaxima . ' lpm',
        'fc_alcanzada' => round($fc) . ' lpm (' . round($fc * 100 / $fcMaxima) . '% / ' . round($fc * 100 / $fcSubmaxima) . '%)',
        'doble_producto' => (string) round($doble),
        'pas_max' => (string) round($pas),
        'pad_max' => (string) round($pad),
        'mets_max' => decimalErgometria($mets),
        'vo2_max' => decimalErgometria($mets * 3.5),
    ];
}

/** Completa lo guardado con lo generado y limita largos y cantidad de filas. */
function normalizarResultadoErgometria(array $plantilla, array $resultado, array $paciente): array
{
    $base = generarResultadoErgometria($plantilla, $paciente, azarFijoErgometria((int) $paciente['id']));
    $texto = static fn($valor, int $maximo = 300): string => textoInformeCardio($valor, $maximo);

    $datos = [];
    foreach (camposDatosErgometria() as [$clave]) {
        $datos[$clave] = $texto($resultado['datos'][$clave] ?? $base['datos'][$clave], 1000);
    }
    $resumen = [];
    foreach (camposResumenErgometria() as [$clave]) {
        $resumen[$clave] = $texto($resultado['resumen'][$clave] ?? $base['resumen'][$clave]);
    }

    $etapasRecibidas = is_array($resultado['etapas'] ?? null) ? array_values($resultado['etapas']) : $base['etapas'];
    $etapas = [];
    foreach (array_slice($etapasRecibidas, 0, MAX_ETAPAS_ERGOMETRIA) as $fila) {
        $normalizada = [];
        foreach (columnasEtapasErgometria() as [$clave]) {
            $normalizada[$clave] = $texto(is_array($fila) ? ($fila[$clave] ?? '') : '', $clave === 'comentario' ? 300 : 40);
        }
        $etapas[] = $normalizada;
    }

    $tabla = static function (string $nombre) use ($resultado, $base, $etapas, $texto): array {
        $recibida = is_array($resultado[$nombre] ?? null) ? array_values($resultado[$nombre]) : [];
        $filas = [];
        foreach (array_keys($etapas) as $i) {
            $fila = is_array($recibida[$i] ?? null) ? array_values($recibida[$i]) : ($base[$nombre][$i] ?? []);
            $celdas = [];
            foreach (array_keys(DERIVACIONES_ERGOMETRIA) as $j) $celdas[] = $texto($fila[$j] ?? '', 20);
            $filas[] = $celdas;
        }
        return $filas;
    };

    return [
        'datos' => $datos,
        'resumen' => $resumen,
        'etapas' => $etapas,
        'st_nivel' => $tabla('st_nivel'),
        'st_pendiente' => $tabla('st_pendiente'),
        'conclusion' => $texto($resultado['conclusion'] ?? $base['conclusion'], 5000),
    ];
}

/** Estructura que necesita el editor de la pantalla. */
function estructuraErgometria(): array
{
    $pares = static fn(array $lista): array => array_map(
        static fn(array $campo): array => ['clave' => $campo[0], 'etiqueta' => $campo[1]],
        $lista
    );
    return [
        'datos' => $pares(camposDatosErgometria()),
        'resumen' => $pares(camposResumenErgometria()),
        'columnas' => $pares(columnasEtapasErgometria()),
        'derivaciones' => DERIVACIONES_ERGOMETRIA,
        'max_etapas' => MAX_ETAPAS_ERGOMETRIA,
    ];
}
