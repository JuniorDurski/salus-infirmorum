<?php

/* Padrón de cédulas: búsqueda y limpieza de sus datos. */

require_once __DIR__ . '/../db/conexion_cedulas.php';

/** El padrón no está instalado o no responde: los datos se cargan a mano. */
class PadronNoDisponible extends RuntimeException
{
}

/**
 * Persona del padrón, o null si no figura. "bloqueados" son los datos confiables, que solo
 * corrige un administrador.
 */
function personaDelPadron(string $documento): ?array
{
    $cedula = normalizarCedula($documento);
    if (!preg_match('/\d/', $cedula)) return null;
    $db = conexionCedulas() ?? throw new PadronNoDisponible('El padrón de cédulas no está disponible.');
    try {
        $fila = $db->execute_query('SELECT cedula, nombre_completo, fecha_nacimiento, sexo, origen FROM cedulas WHERE cedula = ? LIMIT 1', [$cedula])->fetch_assoc();
    } catch (mysqli_sql_exception $e) {
        throw new PadronNoDisponible('El padrón de cédulas no está disponible.', 0, $e);
    }
    if (!$fila) return null;

    $persona = [
        'cedula' => $fila['cedula'],
        'nombre' => limpiarNombre($fila['nombre_completo']),
        'fecha_nacimiento' => limpiarFecha($fila['fecha_nacimiento']),
        'sexo' => in_array($fila['sexo'], ['F', 'M'], true) ? $fila['sexo'] : null,
        // principal: la persona está en el padrón con sus propios datos.
        // padre / madre / conyuge: se conoce por ser familiar de otra persona
        // (sin fecha de nacimiento y con el sexo deducido).
        'origen' => $fila['origen'],
    ];
    $persona['bloqueados'] = array_keys(array_filter([
        'nombre' => $persona['nombre'] !== null,
        'fecha_nacimiento' => $persona['fecha_nacimiento'] !== null,
        'es_femenino' => $persona['sexo'] !== null && $persona['origen'] === 'principal',
        'id_pais' => true,
    ]));
    return $persona;
}

/**
 * Deja la cédula como está guardada en el padrón:
 * sin espacios ni puntos ("4.085.254" -> "4085254") y sin ceros a la izquierda.
 */
function normalizarCedula(string $cedula): string
{
    $cedula = strtoupper(trim($cedula));
    $cedula = str_replace(['.', ' '], '', $cedula);

    if ($cedula !== '' && ctype_digit($cedula)) {
        $cedula = ltrim($cedula, '0');
    }

    return mb_substr($cedula, 0, 20);
}

/**
 * Quita del nombre lo que no es nombre: textos de relleno ("NO TIENE NOMBRE"),
 * palabras sin letras (números de teléfono o cédula pegados, "*****")
 * y palabras de solo X ("XXXX"). Devuelve null si no queda nada útil.
 */
function limpiarNombre(?string $nombre): ?string
{
    if ($nombre === null) {
        return null;
    }

    $nombre = mb_strtoupper($nombre, 'UTF-8');
    $nombre = str_replace(['NO TIENE NOMBRE', 'NO TIENE APELLIDO', 'SIN NOMBRE', 'SIN APELLIDO'], ' ', $nombre);

    $palabras = preg_split('/\s+/u', trim($nombre), -1, PREG_SPLIT_NO_EMPTY);
    $palabras = array_filter($palabras, static function (string $palabra): bool {
        return preg_match('/\p{L}/u', $palabra) === 1
            && preg_match('/^X+\.?$/u', $palabra) !== 1;
    });

    $nombre = trim(implode(' ', $palabras));

    return $nombre === '' ? null : mb_substr($nombre, 0, 250);
}

/**
 * Devuelve la fecha (YYYY-MM-DD) solo si es creíble. El padrón usa
 * 1900-01-01 y 1911-11-11 como relleno cuando no se conoce la fecha.
 */
function limpiarFecha(?string $fecha): ?string
{
    if ($fecha === null || $fecha === '') {
        return null;
    }

    if (in_array($fecha, ['1900-01-01', '1911-11-11'], true)) {
        return null;
    }

    $d = DateTime::createFromFormat('!Y-m-d', $fecha);

    if (!$d || $d->format('Y-m-d') !== $fecha || $d > new DateTime('today')) {
        return null;
    }

    return $fecha;
}
