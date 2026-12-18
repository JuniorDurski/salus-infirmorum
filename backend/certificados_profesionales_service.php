<?php

/*
 * Profesionales que firman los certificados: nombre, registro (R.P.) y de qué certificados
 * son los predeterminados. Se eligen al imprimir.
 */

const LARGO_MAXIMO_NOMBRE_PROFESIONAL = 120;
const LARGO_MAXIMO_REGISTRO_PROFESIONAL = 30;

/** Todos los profesionales por nombre: [['id', 'nombre', 'registro', 'predeterminado_en' => [códigos]]]. */
function profesionalesCertificados(mysqli $db): array
{
    $predeterminados = [];
    foreach ($db->query('SELECT certificado, id_profesional FROM certificados_profesionales_predeterminados') as $fila) {
        $predeterminados[(int) $fila['id_profesional']][] = $fila['certificado'];
    }
    $profesionales = [];
    foreach ($db->query('SELECT id_profesional, nombre, registro FROM certificados_profesionales ORDER BY nombre, registro') as $fila) {
        $id = (int) $fila['id_profesional'];
        $profesionales[] = [
            'id' => $id,
            'nombre' => $fila['nombre'],
            'registro' => $fila['registro'],
            'predeterminado_en' => $predeterminados[$id] ?? [],
        ];
    }
    return $profesionales;
}

/**
 * Quién firma un certificado. $elegido es lo recibido al imprimir: un id, '' para dejar solo la
 * línea de firma, o null si no se eligió (firma el predeterminado). Devuelve null sin profesional.
 */
function profesionalFirmante(array $profesionales, string $certificado, ?string $elegido): ?array
{
    if ($elegido === '') return null;
    foreach ($profesionales as $profesional) {
        $coincide = $elegido === null
            ? in_array($certificado, $profesional['predeterminado_en'], true)
            : $profesional['id'] === (int) $elegido;
        if ($coincide) return $profesional;
    }
    if ($elegido !== null) throw new InvalidArgumentException('El profesional elegido ya no existe. Vuelva a elegirlo e imprima de nuevo.');
    return null;
}

function normalizarDatoProfesional($valor): string
{
    return is_scalar($valor) ? trim((string) preg_replace('/\s+/u', ' ', (string) $valor)) : '';
}

/** Acepta «R.P. 12783», «RP: 12783» o «12783» y deja solo el registro. */
function normalizarRegistroProfesional($valor): string
{
    return trim((string) preg_replace('/^R\.?\s*P\.?\s*(N[°º.]*\s*)?[:\-]?\s*(?=\S)/iu', '', normalizarDatoProfesional($valor)));
}
