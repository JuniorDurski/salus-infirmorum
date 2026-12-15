<?php

/*
 * Plantillas de los informes de cardiología. Cada plantilla es un estudio con sus
 * campos editables; los resultados guardados viven en postulantes_informes_cardio
 * (un registro por postulante y estudio, con los valores como JSON).
 *
 * Los campos con "rango" se completan, mientras no se guarden, con un valor al azar
 * dentro de ese rango. El azar es fijo por postulante y campo (se deriva de un hash),
 * así el valor no cambia entre la pantalla y las distintas impresiones.
 *
 * "tipo" indica cómo se edita e imprime: "parametros" (lista de campos, como el ECG),
 * "ergometria" (prueba de esfuerzo; ver informes_ergometria_service.php) o "ecocardio"
 * (ecocardiograma Doppler; ver informes_ecocardio_service.php).
 * "imagenes" habilita adjuntar imágenes (los trazados del equipo) que se imprimen al final.
 */

require_once __DIR__ . '/informes_ergometria_service.php';
require_once __DIR__ . '/informes_ecocardio_service.php';

function plantillasInformeCardio(): array
{
    static $plantillas;
    if ($plantillas !== null) return $plantillas;

    $plantillas = [
        'ELECTROCARDIOGRAMA' => [
            'nombre' => 'Electrocardiograma',
            'tipo' => 'parametros',
            'titulo' => 'INFORME ELECTROCARDIOGRAMA',
            'formato' => 'legal',
            'sexo' => null,
            'imagenes' => false,
            'campos' => [
                ['clave' => 'ritmo', 'etiqueta' => 'Ritmo', 'valor' => 'Sinusal'],
                // Rangos normales con un margen de 10 puntos hacia adentro en cada extremo.
                ['clave' => 'frecuencia_cardiaca', 'etiqueta' => 'Frecuencia cardiaca', 'unidad' => 'lpm',
                    'rango' => [70, 90]],
                ['clave' => 'intervalo_pr', 'etiqueta' => 'Intervalo PR', 'unidad' => 'ms',
                    'rango' => [130, 190]],
                ['clave' => 'onda_p', 'etiqueta' => 'Duración de la onda P', 'unidad' => 'ms',
                    'rango' => [70, 130]],
                ['clave' => 'qrs', 'etiqueta' => 'Duración del QRS', 'unidad' => 'ms',
                    'rango' => [70, 100]],
                ['clave' => 'qtc', 'etiqueta' => 'Intervalo QTc', 'unidad' => 'ms',
                    'rango' => ['MASCULINO' => [360, 440], 'FEMENINO' => [360, 450]]],
            ],
            'conclusion' => 'Ritmo sinusal, eje conservado, ECG normal para la edad',
            'firma' => ['nombre' => 'Dr. Alfredo Meza', 'especialidad' => 'Cardiología', 'registro' => 'R.P. 12783'],
        ],
        'ERGOMETRIA' => [
            'nombre' => 'Ergometría',
            'tipo' => 'ergometria',
            'titulo' => 'Estudio CardioVex Ergometría',
            'formato' => 'A4',
            'sexo' => null,
            'imagenes' => true,
            'conclusion' => "PRUEBA ERGOMETRICA NEGATIVA PARA ISQUEMIA\nBUENA CAPACIDAD FISICA\nNO ARRITMIAS\nBUEN CONTROL TENSIONAL",
        ],
        'ECOCARDIO_DOPPLER' => [
            // "nombre" es el texto del botón; el PDF usa "titulo".
            'nombre' => 'Doppler',
            'tipo' => 'ecocardio',
            'titulo' => 'Informe de Ecocardiografía-Doppler-Color',
            'formato' => 'A4',
            'sexo' => null,
            'imagenes' => false,
            // Texto del cuadro de conclusión del modelo Excel del Dr. Meza.
            'conclusion' => "Cavidades cardiacas de dimensiones conservadas\n"
                . "Buena función sistólica ventricular izquierda.\n"
                . "Motilidad segmentaria normal en reposo.\n"
                . "Alteración de la relajación ventricular izquierda con presiones de llenado normales\n"
                . "Parámetros de función diastólica dentro de límites normales\n"
                . "Ausencia de anomalías valvulares significativas.\n"
                . "Presiones pulmonares normales.\n"
                . "ECOCARDIOGRAMA NORMAL",
            'firma' => ['nombre' => 'Dr. Alfredo Meza', 'especialidad' => 'Cardiólogo', 'registro' => 'RP 12783'],
        ],
    ];

    return $plantillas;
}

function plantillaInformeCardio(string $codigo): ?array
{
    $codigo = strtoupper(trim($codigo));
    $plantillas = plantillasInformeCardio();
    if (!isset($plantillas[$codigo])) return null;
    $plantilla = $plantillas[$codigo];
    $plantilla['codigo'] = $codigo;
    return $plantilla;
}

/** Rango [mínimo, máximo] del campo para el sexo dado, o null si el campo no se genera. */
function rangoCampoCardio(array $campo, string $sexo): ?array
{
    $rango = $campo['rango'] ?? null;
    if (!is_array($rango)) return null;
    if (isset($rango[0], $rango[1])) return [(int) $rango[0], (int) $rango[1]];
    $porSexo = $rango[$sexo] ?? $rango['MASCULINO'] ?? null;
    return is_array($porSexo) ? [(int) $porSexo[0], (int) $porSexo[1]] : null;
}

/** Texto del campo con su unidad: "87 lpm". */
function valorConUnidadCardio(array $campo, int $numero): string
{
    return trim($numero . ' ' . ($campo['unidad'] ?? ''));
}

/** Valor predeterminado del campo: fijo o generado (estable) dentro de su rango. */
function valorPredeterminadoCampoCardio(array $plantilla, array $campo, int $idPostulante, string $sexo): string
{
    $rango = rangoCampoCardio($campo, $sexo);
    if ($rango === null) return (string) ($campo['valor'] ?? '');
    [$minimo, $maximo] = $rango;
    $semilla = crc32($plantilla['codigo'] . '|' . $idPostulante . '|' . $campo['clave']);
    return valorConUnidadCardio($campo, $minimo + ($semilla % ($maximo - $minimo + 1)));
}

function resultadoPredeterminadoInformeCardio(array $plantilla, int $idPostulante, string $sexo): array
{
    $campos = [];
    foreach ($plantilla['campos'] as $campo) {
        $campos[$campo['clave']] = valorPredeterminadoCampoCardio($plantilla, $campo, $idPostulante, $sexo);
    }
    return ['campos' => $campos, 'conclusion' => $plantilla['conclusion']];
}

/**
 * Completa lo guardado (o recibido) con los valores predeterminados y limita los largos.
 * $paciente: ['id' => int, 'sexo' => 'MASCULINO'|'FEMENINO', 'edad' => int].
 */
function normalizarResultadoInformeCardio(array $plantilla, array $resultado, array $paciente): array
{
    if ($plantilla['tipo'] === 'ergometria') return normalizarResultadoErgometria($plantilla, $resultado, $paciente);
    if ($plantilla['tipo'] === 'ecocardio') return normalizarResultadoEcocardio($plantilla, $resultado, $paciente);
    $idPostulante = (int) $paciente['id'];
    $sexo = (string) $paciente['sexo'];
    $predeterminado = resultadoPredeterminadoInformeCardio($plantilla, $idPostulante, $sexo);
    $recibidos = is_array($resultado['campos'] ?? null) ? $resultado['campos'] : [];
    $normalizado = ['campos' => []];
    foreach ($plantilla['campos'] as $campo) {
        $clave = $campo['clave'];
        $normalizado['campos'][$clave] = textoInformeCardio($recibidos[$clave] ?? $predeterminado['campos'][$clave], 500);
    }
    $normalizado['conclusion'] = textoInformeCardio($resultado['conclusion'] ?? $predeterminado['conclusion'], 5000);
    return $normalizado;
}

function textoInformeCardio($valor, int $maximo): string
{
    $texto = str_replace(["\r\n", "\r"], "\n", trim((string) $valor));
    return mb_substr($texto, 0, $maximo, 'UTF-8');
}
