<?php

/*
 * Ficha médica: plantilla inicial (la del formulario en papel de la clínica) y validación
 * del JSON. Cada campo guarda su definición y su valor, así la ficha se reconstruye igual
 * aunque la plantilla cambie después.
 *
 * { schema_version, sections: [ { id, title, custom?, fields: [
 *     { id, label, type, value, unit?, custom?, required?, min?, max?, hint? } ] } ] }
 */

require_once __DIR__ . '/consultorio_comun.php';
require_once __DIR__ . '/consultorio_plantillas_service.php';

const TIPOS_CAMPO_FICHA = ['text', 'textarea', 'number', 'date', 'boolean'];
// Para elegir en "Motivo de consulta": consultas habituales en atención primaria en Paraguay.
const MOTIVOS_FRECUENTES = [
    'Acidez o ardor de estómago', 'Alergia', 'Ansiedad o insomnio', 'Ardor al orinar', 'Cansancio o decaimiento', 'Certificado médico',
    'Control de diabetes', 'Control de embarazo', 'Control de niño sano', 'Control de presión arterial', 'Control de rutina',
    'Control de tratamiento', 'Diarrea', 'Dificultad para respirar', 'Dolor abdominal', 'Dolor articular', 'Dolor de cabeza',
    'Dolor de cintura o espalda', 'Dolor de garganta', 'Dolor de oído', 'Dolor de pecho', 'Dolor muscular', 'Dolor pélvico o menstrual',
    'Estreñimiento', 'Evaluación preoperatoria', 'Fiebre', 'Golpe o caída', 'Gripe o resfrío', 'Herida o corte', 'Lectura de estudios',
    'Lesión o erupción en la piel', 'Mareos o vértigo', 'Náuseas o vómitos', 'Palpitaciones', 'Picadura o mordedura',
    'Renovación de receta', 'Sospecha de chikungunya', 'Sospecha de dengue', 'Tos',
];
const MAXIMO_SECCIONES_FICHA = 30;
const MAXIMO_CAMPOS_SECCION = 60;

function plantillaFicha(): array
{
    $campo = static fn(string $id, string $label, string $type = 'textarea', array $extra = []): array
        => ['id' => $id, 'label' => $label, 'type' => $type, 'value' => $type === 'boolean' ? null : ''] + $extra;

    return ['schema_version' => 1, 'sections' => [
        ['id' => 'antropometria', 'title' => 'Datos antropométricos', 'fields' => [
            $campo('peso', 'Peso', 'number', ['unit' => 'kg', 'min' => 0.3, 'max' => 500]),
            $campo('talla', 'Talla', 'number', ['unit' => 'cm', 'min' => 20, 'max' => 250]),
            $campo('imc', 'IMC', 'number', ['unit' => 'kg/m²', 'min' => 4, 'max' => 150, 'hint' => 'Se calcula con el peso y la talla']),
            $campo('imc_edad', 'IMC/E', 'number', ['unit' => 'DE', 'min' => -15, 'max' => 15, 'hint' => 'IMC para la edad']),
            $campo('talla_edad', 'T/E', 'number', ['unit' => 'DE', 'min' => -15, 'max' => 15, 'hint' => 'Talla para la edad']),
        ]],
        ['id' => 'consulta', 'title' => 'Consulta', 'fields' => [
            $campo('motivo_consulta', 'Motivo de consulta', 'textarea', ['required' => true]),
        ]],
        ['id' => 'examen_fisico', 'title' => 'Exámenes físicos', 'fields' => [
            $campo('mucosa', 'Mucosa', 'text'),
            $campo('tcs', 'Tejido celular subcutáneo (TCS)', 'text'),
            $campo('ar', 'Aparato respiratorio (AR)'),
            $campo('acv', 'Sistema cardiovascular (ACV)'),
            $campo('digestivo', 'Aparato digestivo'),
            $campo('soma', 'Sistema osteomioarticular (SOMA)'),
            $campo('snc', 'Sistema nervioso central (SNC)'),
        ]],
        ['id' => 'conclusion', 'title' => 'Diagnóstico y conducta', 'fields' => [
            $campo('dx', 'Diagnóstico (DX)'),
            $campo('cas', 'Conducta a seguir (CAS)'),
        ]],
    ]];
}

/**
 * Reconstruye la ficha recibida sobre la definición conocida: los campos de la plantilla
 * no pueden cambiar de nombre ni faltar; los agregados por el profesional se validan.
 * $estricto valida los valores (Guardar); sin él se acepta lo que se esté escribiendo (borrador).
 */
function normalizarFicha(array $entrada, array $base, bool $estricto): array
{
    if ((int) ($entrada['schema_version'] ?? 0) !== 1 || !is_array($entrada['sections'] ?? null)) {
        throw new ErrorConsultorio('La estructura de la ficha no es válida.', 400);
    }
    if (count($entrada['sections']) > MAXIMO_SECCIONES_FICHA) throw new ErrorConsultorio('La ficha tiene demasiadas secciones.');

    $recibidas = [];
    foreach ($entrada['sections'] as $seccion) {
        $id = idFicha(is_array($seccion) ? ($seccion['id'] ?? null) : null);
        if (isset($recibidas[$id])) throw new ErrorConsultorio('La ficha tiene secciones repetidas.', 400);
        if (!is_array($seccion['fields'] ?? null) || count($seccion['fields']) > MAXIMO_CAMPOS_SECCION) {
            throw new ErrorConsultorio('Una sección de la ficha no es válida.', 400);
        }
        $recibidas[$id] = $seccion;
    }

    $usados = [];
    $secciones = [];
    foreach ($base['sections'] as $definicion) {
        if (!empty($definicion['custom'])) continue;
        $campos = [];
        $valores = array_column($recibidas[$definicion['id']]['fields'] ?? [], null, 'id');
        foreach ($definicion['fields'] as $campo) {
            if (!empty($campo['custom'])) continue;
            $campo['value'] = valorFicha($campo, $valores[$campo['id']]['value'] ?? null, $estricto);
            $campos[] = $campo;
            $usados[$campo['id']] = true;
        }
        array_push($campos, ...camposPropiosFicha($recibidas[$definicion['id']]['fields'] ?? [], $usados, $estricto));
        // El motivo de consulta y lo que se le agregue van siempre en mayúsculas.
        if ($definicion['id'] === 'consulta') {
            foreach ($campos as &$campo) if (in_array($campo['type'], ['text', 'textarea'], true)) $campo['value'] = mayusculasClinicas($campo['value']);
            unset($campo);
        }
        $secciones[] = ['id' => $definicion['id'], 'title' => $definicion['title'], 'fields' => $campos];
        unset($recibidas[$definicion['id']]);
    }
    foreach ($recibidas as $id => $seccion) {
        $titulo = textoLimitado($seccion['title'] ?? '', 120, 'Título de la sección');
        if ($titulo === '') {
            if ($estricto) throw new ErrorConsultorio('Escriba el título de todas las secciones agregadas.');
            $titulo = 'Sección sin título';
        }
        $secciones[] = [
            'id' => $id, 'title' => $titulo, 'custom' => true,
            'fields' => camposPropiosFicha($seccion['fields'], $usados, $estricto),
        ];
    }

    $ficha = ['schema_version' => 1, 'sections' => $secciones];
    if (strlen(jsonGuardar($ficha)) > 400000) throw new ErrorConsultorio('La ficha es demasiado larga.', 413);
    return $ficha;
}

/** Campos agregados por el profesional dentro de una sección. */
function camposPropiosFicha(array $recibidos, array &$usados, bool $estricto): array
{
    $campos = [];
    foreach ($recibidos as $recibido) {
        if (!is_array($recibido) || empty($recibido['custom'])) continue;
        $id = idFicha($recibido['id'] ?? null);
        if (isset($usados[$id])) throw new ErrorConsultorio('La ficha tiene campos repetidos.', 400);
        $usados[$id] = true;
        $tipo = (string) ($recibido['type'] ?? '');
        if (!in_array($tipo, TIPOS_CAMPO_FICHA, true)) throw new ErrorConsultorio('Un campo agregado tiene un tipo no válido.', 400);
        $etiqueta = textoLimitado($recibido['label'] ?? '', 120, 'Nombre del dato');
        if ($etiqueta === '') throw new ErrorConsultorio('Escriba el nombre de todos los datos agregados.');
        $campo = ['id' => $id, 'label' => $etiqueta, 'type' => $tipo, 'value' => null, 'custom' => true];
        $unidad = textoLimitado($recibido['unit'] ?? '', 30, 'Unidad de medida');
        if ($unidad !== '') $campo['unit'] = $unidad;
        $campo['value'] = valorFicha($campo, $recibido['value'] ?? null, $estricto);
        $campos[] = $campo;
    }
    return $campos;
}

function idFicha($id): string
{
    if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{0,59}$/', $id)) {
        throw new ErrorConsultorio('La estructura de la ficha no es válida.', 400);
    }
    return $id;
}

function valorFicha(array $campo, $valor, bool $estricto): string|int|float|bool|null
{
    $nombre = $campo['label'];
    if ($campo['type'] === 'boolean') {
        return is_bool($valor) ? $valor : null;
    }
    $texto = textoLimitado($valor, $campo['type'] === 'textarea' ? 8000 : 500, $nombre);
    if ($texto === '') {
        if ($estricto && !empty($campo['required'])) throw new ErrorConsultorio("Complete «{$nombre}».", 422, ['campo' => $campo['id']]);
        return '';
    }
    if ($campo['type'] === 'number') {
        $numero = str_replace(',', '.', $texto);
        if (!preg_match('/^-?\d{1,9}(\.\d{1,4})?$/', $numero)) {
            if ($estricto) throw new ErrorConsultorio("«{$nombre}» debe ser un número.", 422, ['campo' => $campo['id']]);
            return $texto;
        }
        $numero += 0;
        if ($estricto && ((isset($campo['min']) && $numero < $campo['min']) || (isset($campo['max']) && $numero > $campo['max']))) {
            throw new ErrorConsultorio("«{$nombre}» debe estar entre {$campo['min']} y {$campo['max']}.", 422, ['campo' => $campo['id']]);
        }
        return $numero;
    }
    if ($campo['type'] === 'date' && !esFechaIso($texto)) {
        if ($estricto) throw new ErrorConsultorio("«{$nombre}» debe ser una fecha.", 422, ['campo' => $campo['id']]);
        return '';
    }
    return $texto;
}

/** ¿No tiene ningún dato cargado? */
function fichaVacia(array $ficha): bool
{
    foreach ($ficha['sections'] as $seccion) {
        foreach ($seccion['fields'] as $campo) {
            if ($campo['value'] !== '' && $campo['value'] !== null) return false;
        }
    }
    return true;
}
