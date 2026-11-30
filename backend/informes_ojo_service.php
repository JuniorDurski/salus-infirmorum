<?php

/** Resultados sanos propuestos. Las presiones se completan al crear cada informe. */
const RESULTADOS_OJO_PREDETERMINADOS = [
    'certificacion_introduccion' => 'Se certifica que el/la paciente ha sido evaluado/a en consulta oftalmológica completa en esta fecha, con la siguiente conclusión:',
    'certificacion_conclusion' => 'Los hallazgos obtenidos en la evaluación oftalmológica no evidencian alteraciones funcionales ni estructurales en el sistema visual. La agudeza visual, la integridad del segmento anterior, la presión intraocular y el fondo de ojo se encuentran dentro de los parámetros fisiológicos normales. No se identificaron signos de ametropías significativas, patologías retinianas, alteraciones del nervio óptico ni otras condiciones que comprometan la salud visual del paciente en la fecha de la evaluación.',
    'antecedentes' => 'NIEGA PATOLOGÍAS DE BASE',
    'vision_lejana_od' => '20/20 SC',
    'vision_lejana_oi' => '20/20 SC',
    'vision_cercana_od' => '-',
    'vision_cercana_oi' => '-',
    'referencias' => "SC: SIN CORRECCIÓN ÓPTICA\nCC: CON CORRECCIÓN ÓPTICA",
    'test_colores' => 'SIN ALTERACIONES.',
    'fondo_ojo' => 'NORMAL',
    'convergencia' => 'CONSERVADO.',
    'diagnostico' => 'EMETROPÍA (VISIÓN LEJANA Y CERCANA NORMAL EN AMBOS OJOS)',
    'diagnostico_final' => 'EXAMEN DE VISTA NORMAL',
];

/** Genera los valores iniciales; cada presión queda entre 12 y 18 mmHg. */
function resultadoOjoPredeterminado(): array
{
    return RESULTADOS_OJO_PREDETERMINADOS + [
        'presion_od' => random_int(12, 18),
        'presion_oi' => random_int(12, 18),
    ];
}

function normalizarTextoOjo(string $valor): string
{
    $valor = str_replace(["\r\n", "\r"], "\n", $valor);
    $lineas = array_map(
        static fn(string $linea): string => trim((string) preg_replace('/[ \t]+/', ' ', $linea)),
        explode("\n", $valor)
    );
    return trim(implode("\n", $lineas));
}

/** Completa y normaliza un JSON de resultados manteniendo las presiones ya guardadas. */
function normalizarResultadoOjo(array $valores, ?array $base = null): array
{
    $base ??= resultadoOjoPredeterminado();
    $resultado = [];
    foreach (RESULTADOS_OJO_PREDETERMINADOS as $clave => $predeterminado) {
        $valor = normalizarTextoOjo((string) ($valores[$clave] ?? ''));
        $resultado[$clave] = $valor !== '' ? $valor : (string) ($base[$clave] ?? $predeterminado);
    }
    foreach (['presion_od', 'presion_oi'] as $clave) {
        $presion = filter_var($valores[$clave] ?? null, FILTER_VALIDATE_INT);
        $resultado[$clave] = $presion !== false && $presion >= 1 && $presion <= 99
            ? $presion
            : (int) ($base[$clave] ?? random_int(12, 18));
    }
    return $resultado;
}

function codificarResultadoOjo(array $resultado): string
{
    return json_encode($resultado, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function decodificarResultadoOjo(?string $json): array
{
    if ($json === null || trim($json) === '') return resultadoOjoPredeterminado();
    $valores = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($valores)) throw new JsonException('El resultado oftalmológico no contiene un objeto JSON.');
    return normalizarResultadoOjo($valores);
}

/** Obtiene el resultado persistido o crea una única vez los valores sanos aleatorios. */
function obtenerOCrearResultadoOjo(mysqli $db, int $idPostulante, ?int $actor): array
{
    $stmt = $db->prepare('SELECT resultados FROM postulantes_informes_ojo WHERE id_postulante = ?');
    $stmt->bind_param('i', $idPostulante);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    if ($fila !== null) return decodificarResultadoOjo((string) $fila['resultados']);

    $resultado = resultadoOjoPredeterminado();
    $json = codificarResultadoOjo($resultado);
    $stmt = $db->prepare(
        'INSERT IGNORE INTO postulantes_informes_ojo (id_postulante, resultados, actualizado_por)
         VALUES (?, ?, ?)'
    );
    $stmt->bind_param('isi', $idPostulante, $json, $actor);
    $stmt->execute();

    // Si dos impresiones intentaron crear el mismo resultado, se conserva el primero.
    $stmt = $db->prepare('SELECT resultados FROM postulantes_informes_ojo WHERE id_postulante = ?');
    $stmt->bind_param('i', $idPostulante);
    $stmt->execute();
    $guardado = $stmt->get_result()->fetch_assoc();
    return decodificarResultadoOjo((string) ($guardado['resultados'] ?? $json));
}
