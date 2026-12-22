<?php

/*
 * Plantillas de certificados y constancias, y el texto de los documentos.
 *
 * Estructura (JSON):
 *   campos:    [ { id, etiqueta, tipo, obligatorio, opciones?, predeterminado?, ayuda? } ]
 *   secciones: [ { id, titulo, editable, contenido } ]
 *   requiere_verificacion: el profesional declara que el hecho certificado es real y verificable
 *
 * En el contenido:
 *   {{paciente.nombre}}  dato automático
 *   {{campo.dias}}       dato que carga el profesional
 *   [[ ... ]]            tramo que desaparece si alguno de sus datos está vacío
 */

require_once __DIR__ . '/consultorio_comun.php';

const TIPOS_CAMPO_PLANTILLA = ['text', 'textarea', 'number', 'date', 'time', 'select'];
const NOMBRE_CLINICA = 'Clínica Médica Florentín';

/** Datos automáticos disponibles en las plantillas. */
function catalogoVariables(): array
{
    return [
        'paciente.nombre' => 'Nombre del paciente',
        'paciente.documento' => 'Documento del paciente',
        'paciente.edad' => 'Edad del paciente',
        'paciente.fecha_nacimiento' => 'Fecha de nacimiento',
        'paciente.sexo' => 'Sexo del paciente',
        'profesional.nombre' => 'Profesional, con su título abreviado',
        'profesional.titulo' => 'Título profesional',
        'profesional.especialidad' => 'Especialidad',
        'profesional.registro' => 'Registro profesional',
        'consulta.fecha' => 'Fecha de la consulta',
        'consulta.hora_entrada' => 'Hora de llegada (o de inicio de la atención)',
        'consulta.hora_inicio' => 'Hora de inicio de la atención',
        'emision.fecha' => 'Fecha de emisión',
        'emision.texto' => 'Fecha de emisión en palabras',
        'proximo.fecha' => 'Próximo agendamiento: fecha',
        'proximo.hora' => 'Próximo agendamiento: hora',
        'proximo.profesional' => 'Próximo agendamiento: profesional',
        'clinica.nombre' => 'Nombre de la clínica',
    ];
}

/** Valores de esos datos para una consulta. Las fechas van en ISO; se formatean en el texto. */
function variablesConsulta(mysqli $db, array $consulta, array $paciente, array $profesional, string $emision): array
{
    $proximo = consultarFila(
        $db,
        "SELECT a.fecha, TIME_FORMAT(a.hora, '%H:%i') AS hora, a.id_profesional
         FROM agendamientos a INNER JOIN agendamiento_estados e ON e.id_estado = a.id_estado
         WHERE a.id_paciente = ? AND a.id_agendamiento <> ? AND e.codigo IN ('PENDIENTE', 'CONFIRMADO')
           AND CONCAT(a.fecha, ' ', a.hora) >= ?
         ORDER BY a.fecha, a.hora LIMIT 1",
        [$consulta['id_paciente'], $consulta['id_agendamiento'], date('Y-m-d H:i:s')]
    );
    $profesionalProximo = $proximo === null ? null : profesionalConsultorio($db, (int) $proximo['id_profesional']);
    return [
        'paciente.nombre' => $paciente['nombre'],
        'paciente.documento' => formatearDocumento($paciente['documento']),
        'paciente.edad' => $paciente['edad'],
        'paciente.fecha_nacimiento' => $paciente['fecha_nacimiento'],
        'paciente.sexo' => $paciente['sexo'],
        'profesional.nombre' => nombreProfesional($profesional),
        'profesional.titulo' => $profesional['titulo'] ?? '',
        'profesional.especialidad' => $profesional['especialidad'] ?? '',
        'profesional.registro' => $profesional['registro'] ?? '',
        'consulta.fecha' => substr($consulta['iniciada_en'], 0, 10),
        'consulta.hora_entrada' => substr($consulta['llegada_en'] ?? $consulta['iniciada_en'], 11, 5),
        'consulta.hora_inicio' => substr($consulta['iniciada_en'], 11, 5),
        'emision.fecha' => $emision,
        'emision.texto' => fechaEnPalabras($emision),
        'proximo.fecha' => $proximo['fecha'] ?? '',
        'proximo.hora' => $proximo['hora'] ?? '',
        'proximo.profesional' => $profesionalProximo === null ? '' : nombreProfesional($profesionalProximo),
        'clinica.nombre' => NOMBRE_CLINICA,
    ];
}

function nombreProfesional(array $profesional): string
{
    return trim(($profesional['titulo_abreviatura'] ?? '') . ' ' . $profesional['nombre']);
}

function fechaEnPalabras(string $iso): string
{
    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    [$anio, $mes, $dia] = array_map('intval', explode('-', $iso));
    return "{$dia} " . ($dia === 1 ? 'día' : 'días') . " del mes de {$meses[$mes - 1]} de {$anio}";
}

/** Reemplaza los datos en una sola pasada: lo que escribió el usuario nunca se vuelve a interpretar. */
function resolverTextoPlantilla(string $texto, array $valores): string
{
    $vacio = static fn(string $clave): bool => trim((string) ($valores[$clave] ?? '')) === '';
    $texto = preg_replace_callback('/\[\[(.*?)\]\]/su', static function (array $tramo) use ($vacio): string {
        preg_match_all('/\{\{\s*([a-z0-9_.]+)\s*\}\}/', $tramo[1], $claves);
        foreach ($claves[1] as $clave) if ($vacio($clave)) return '';
        return $tramo[1];
    }, $texto);
    // "C.I. N°" delante de un documento con letras pasa a "Documento N°".
    $texto = preg_replace_callback('/C\.\s?I\.(?=\s*N[°º]\s*\{\{\s*([a-z0-9_.]+)\s*\}\})/u',
        static fn(array $dato): string => etiquetaDocumento($valores[$dato[1]] ?? '', $dato[0]), $texto);
    $texto = preg_replace_callback('/\{\{\s*([a-z0-9_.]+)\s*\}\}(?=(.?))/su', static function (array $dato) use ($valores): string {
        $valor = trim((string) ($valores[$dato[1]] ?? ''));
        if (esFechaIso($valor)) $valor = fechaPantalla($valor);
        // "Fiebre." seguido del punto de la plantilla no debe quedar "Fiebre..".
        return in_array($dato[2] ?? '', ['.', ','], true) ? rtrim($valor, " .,;") : $valor;
    }, $texto);
    $lineas = array_filter(array_map('trim', explode("\n", $texto)), static fn(string $l): bool => $l !== '');
    return implode("\n", $lineas);
}

/** Plantilla lista para completar: campos con su valor inicial y datos automáticos resueltos. */
function plantillaParaConsulta(array $plantilla, array $variables): array
{
    $estructura = $plantilla['estructura'];
    foreach ($estructura['campos'] as &$campo) {
        $valor = '';
        if (preg_match('/^\{\{\s*([a-z0-9_.]+)\s*\}\}$/', $campo['predeterminado'] ?? '', $clave)) {
            $valor = $variables[$clave[1]] ?? '';
        } elseif (($campo['predeterminado'] ?? '') !== '') {
            $valor = resolverTextoPlantilla($campo['predeterminado'], $variables);
        }
        $campo['valor'] = $valor;
    }
    unset($campo);
    return ['id_plantilla' => (int) $plantilla['id_plantilla'], 'nombre' => $plantilla['nombre'], 'titulo' => $plantilla['titulo'],
        'estructura' => $estructura];
}

/**
 * Contenido final de un certificado. Guarda la estructura usada, lo cargado y el texto ya
 * resuelto: las modificaciones futuras de la plantilla no lo alteran.
 */
function contenidoCertificado(array $plantilla, array $recibido, array $variables, bool $estricto = true): array
{
    $estructura = $plantilla['estructura'];
    $campos = is_array($recibido['campos'] ?? null) ? $recibido['campos'] : [];
    $manuales = is_array($recibido['manuales'] ?? null) ? $recibido['manuales'] : [];

    // Lo permanente no tiene fecha de fin, aunque la pantalla la envíe.
    if (($campos['caracter'] ?? '') === 'Permanente') unset($campos['hasta']);
    $valores = [];
    foreach ($estructura['campos'] as $campo) {
        $valor = textoLimitado($campos[$campo['id']] ?? '', $campo['tipo'] === 'textarea' ? 3000 : 250, $campo['etiqueta']);
        if ($valor === '' && !empty($campo['obligatorio']) && $estricto) {
            throw new ErrorConsultorio("Complete «{$campo['etiqueta']}».", 422, ['campo' => $campo['id']]);
        }
        $valido = $valor === '' || match ($campo['tipo']) {
            'number' => preg_match('/^\d{1,6}([.,]\d{1,2})?$/', $valor) === 1,
            'date' => esFechaIso($valor),
            'time' => esHora($valor),
            'select' => in_array($valor, $campo['opciones'] ?? [], true),
            default => true,
        };
        if (!$valido) {
            if ($estricto) throw new ErrorConsultorio("«{$campo['etiqueta']}» no es válido.", 422, ['campo' => $campo['id']]);
            $valor = '';
        }
        $valores[$campo['id']] = $valor;
    }
    if ($estricto && !empty($estructura['requiere_verificacion']) && empty($recibido['verificado'])) {
        throw new ErrorConsultorio('Confirme que la información es real y verificable antes de emitir la constancia.', 422, ['campo' => 'verificado']);
    }

    $todos = $variables;
    foreach ($valores as $id => $valor) $todos["campo.{$id}"] = $valor;
    $secciones = [];
    $editadas = [];
    foreach ($estructura['secciones'] as $seccion) {
        $texto = resolverTextoPlantilla($seccion['contenido'], $todos);
        if (!empty($seccion['editable']) && is_string($manuales[$seccion['id']] ?? null)) {
            $texto = textoLimitado($manuales[$seccion['id']], 8000, $seccion['titulo'] ?: 'Texto del documento');
            $editadas[$seccion['id']] = $texto;
        }
        $secciones[] = ['id' => $seccion['id'], 'titulo' => $seccion['titulo'] ?? '', 'texto' => $texto];
    }
    if ($estricto && trim(implode('', array_column($secciones, 'texto'))) === '') {
        throw new ErrorConsultorio('El documento no tiene texto.');
    }

    return [
        'schema_version' => 1,
        'plantilla' => [
            'id' => (int) $plantilla['id_plantilla'], 'nombre' => $plantilla['nombre'], 'titulo' => $plantilla['titulo'],
            'version' => (int) ($plantilla['version'] ?? 1), 'estructura' => $estructura,
        ],
        'campos' => (object) $valores,
        'manuales' => (object) $editadas,
        'verificado' => !empty($estructura['requiere_verificacion']) && !empty($recibido['verificado']),
        'secciones' => $secciones,
    ];
}

/** Receta: cada medicamento con su indicación, y las indicaciones generales. */
function contenidoReceta(array $recibido, bool $estricto = true): array
{
    $medicamentos = [];
    foreach (array_slice(is_array($recibido['medicamentos'] ?? null) ? $recibido['medicamentos'] : [], 0, 60) as $medicamento) {
        if (!is_array($medicamento)) continue;
        $nombre = textoLimitado($medicamento['nombre'] ?? '', 250, 'Medicamento');
        $indicacion = textoLimitado($medicamento['indicacion'] ?? '', 1500, "Indicación de {$nombre}");
        if ($nombre === '') {
            if ($indicacion === '' || !$estricto) continue;
            throw new ErrorConsultorio('Hay una indicación sin medicamento.');
        }
        $medicamentos[] = ['id' => 'm' . (count($medicamentos) + 1), 'nombre' => $nombre, 'indicacion' => $indicacion];
    }
    $generales = textoLimitado($recibido['indicaciones_generales'] ?? '', 4000, 'Indicaciones generales');
    if ($estricto && $medicamentos === [] && $generales === '') {
        throw new ErrorConsultorio('Agregue al menos un medicamento o una indicación.');
    }
    if ($estricto && $generales === '') {
        foreach ($medicamentos as $m) {
            if ($m['indicacion'] === '') throw new ErrorConsultorio("Escriba cómo tomar «{$m['nombre']}» o complete las indicaciones generales.");
        }
    }
    return ['schema_version' => 1, 'medicamentos' => $medicamentos, 'indicaciones_generales' => $generales];
}

/**
 * Mayúsculas sin alterar unidades ("500 mg", "5 mL/kg"), letras griegas ni expresiones cuya
 * escritura importa ("pH", "HbA1c", "SpO2").
 */
function mayusculasClinicas(string $texto): string
{
    static $patron = null;
    if ($patron === null) {
        $unidad = '(?:mmHg|cmH2O|mcg|[µμ]g|ug|ng|pg|mg|kg|gr|g|mL|ml|dL|dl|cL|cl|[µμ]L|L|l|cc|mUI|UI|mU|mEq|mmol|[µμ]mol|nmol|mOsm|mol'
            . '|kcal|cal|kJ|mm[²³]?|cm[²³]?|km|m[²³]?|mSv|Gy|MHz|kHz|Hz|lpm|rpm|lat|resp|min|seg|hs|h|s|°C)';
        $expresiones = '(?:HbA1c|pH|p[OC]O?2|PaO2|PaCO2|FiO2|SpO2|SatO2|mmHg|cmH2O|mEq|mcg|Ig[AGMED]|HCO3|(?:Na|K|Ca|Mg|Cl)\+{1,2}|Rh)';
        $patron = "/(?<=\\d)\\s*{$unidad}(?:\\/{$unidad})*(?![\\p{L}\\d])"
            . "|(?<![\\p{L}\\d]){$expresiones}(?![\\p{L}\\d])"
            . '|[α-ωµ]/u';
    }
    $resultado = '';
    $posicion = 0;
    preg_match_all($patron, $texto, $protegidos, PREG_OFFSET_CAPTURE);
    foreach ($protegidos[0] as [$tramo, $desde]) {
        $resultado .= mb_strtoupper(substr($texto, $posicion, $desde - $posicion), 'UTF-8') . $tramo;
        $posicion = $desde + strlen($tramo);
    }
    return $resultado . mb_strtoupper(substr($texto, $posicion), 'UTF-8');
}

/* ---------- Administración ---------- */

function plantillaCertificado(mysqli $db, int $id, bool $soloActiva = false): array
{
    $fila = consultarFila($db, 'SELECT * FROM certificado_plantillas WHERE id_plantilla = ?' . ($soloActiva ? ' AND activo = 1' : ''), [$id])
        ?? throw new ErrorConsultorio('La plantilla no existe o está inactiva.', 404);
    $fila['estructura'] = json_decode($fila['estructura'], true, 32, JSON_THROW_ON_ERROR);
    return $fila;
}

/** Valida la estructura que se guarda desde la administración de plantillas. */
function normalizarEstructuraPlantilla(array $recibida): array
{
    $campos = [];
    foreach (array_slice(is_array($recibida['campos'] ?? null) ? $recibida['campos'] : [], 0, 40) as $campo) {
        $etiqueta = textoLimitado($campo['etiqueta'] ?? '', 120, 'Nombre del campo');
        $id = (string) ($campo['id'] ?? '');
        $tipo = (string) ($campo['tipo'] ?? '');
        if ($etiqueta === '') throw new ErrorConsultorio('Todos los campos necesitan un nombre.');
        if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $id)) throw new ErrorConsultorio("El código del campo «{$etiqueta}» no es válido: use minúsculas, números y guion bajo.");
        if (isset($campos[$id])) throw new ErrorConsultorio("El código «{$id}» está repetido.");
        if (!in_array($tipo, TIPOS_CAMPO_PLANTILLA, true)) throw new ErrorConsultorio("El tipo del campo «{$etiqueta}» no es válido.");
        $limpio = ['id' => $id, 'etiqueta' => $etiqueta, 'tipo' => $tipo, 'obligatorio' => !empty($campo['obligatorio'])];
        if ($tipo === 'select') {
            $opciones = array_values(array_unique(array_filter(array_map(
                static fn($o): string => textoLimitado($o, 150, 'Opción'),
                is_array($campo['opciones'] ?? null) ? $campo['opciones'] : []
            ), static fn(string $o): bool => $o !== '')));
            if (count($opciones) < 2) throw new ErrorConsultorio("El campo «{$etiqueta}» necesita al menos dos opciones.");
            $limpio['opciones'] = $opciones;
        }
        $predeterminado = textoLimitado($campo['predeterminado'] ?? '', 250, "Valor inicial de «{$etiqueta}»");
        if ($predeterminado !== '') {
            validarVariablesPlantilla($predeterminado, [], "el valor inicial de «{$etiqueta}»");
            $limpio['predeterminado'] = $predeterminado;
        }
        $ayuda = textoLimitado($campo['ayuda'] ?? '', 200, "Ayuda de «{$etiqueta}»");
        if ($ayuda !== '') $limpio['ayuda'] = $ayuda;
        $campos[$id] = $limpio;
    }

    $secciones = [];
    $texto = '';
    foreach (array_slice(is_array($recibida['secciones'] ?? null) ? $recibida['secciones'] : [], 0, 20) as $i => $seccion) {
        $contenido = textoLimitado($seccion['contenido'] ?? '', 8000, 'Contenido');
        if ($contenido === '') continue;
        $id = 'seccion_' . ($i + 1);
        validarVariablesPlantilla($contenido, array_keys($campos), 'el contenido');
        $secciones[] = [
            'id' => $id, 'titulo' => textoLimitado($seccion['titulo'] ?? '', 120, 'Título de la sección'),
            'editable' => !empty($seccion['editable']), 'contenido' => $contenido,
        ];
        $texto .= $contenido;
    }
    if ($secciones === []) throw new ErrorConsultorio('Escriba el contenido de la plantilla.');
    foreach ($campos as $id => $campo) {
        if (!preg_match('/\{\{\s*campo\.' . $id . '\s*\}\}/', $texto)) {
            throw new ErrorConsultorio("El campo «{$campo['etiqueta']}» no se usa en el contenido: agregue {{campo.{$id}}} o quítelo.");
        }
    }
    return ['schema_version' => 1, 'requiere_verificacion' => !empty($recibida['requiere_verificacion']),
        'campos' => array_values($campos), 'secciones' => $secciones];
}

function validarVariablesPlantilla(string $texto, array $campos, string $lugar): void
{
    preg_match_all('/\{\{(.*?)\}\}/su', $texto, $usadas);
    $validas = array_merge(array_keys(catalogoVariables()), array_map(static fn(string $id): string => "campo.{$id}", $campos));
    foreach ($usadas[1] as $clave) {
        if (!in_array(trim($clave), $validas, true)) {
            throw new ErrorConsultorio('No existe el dato {{' . trim($clave) . "}} usado en {$lugar}.");
        }
    }
    if (substr_count($texto, '{{') !== count($usadas[0]) || substr_count($texto, '[[') !== substr_count($texto, ']]')) {
        throw new ErrorConsultorio("Hay llaves o corchetes sin cerrar en {$lugar}.");
    }
}
