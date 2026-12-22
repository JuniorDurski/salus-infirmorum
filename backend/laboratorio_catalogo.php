<?php

/*
 * Qué exámenes de laboratorio lleva cada informe. La lista sale de reportes/examenes/, la misma
 * que imprime el PDF, así que un examen agregado ahí aparece solo en el editor de resultados.
 */

/** Escuela => informe que le corresponde (reportes/informe_<nombre>.php). */
const INFORMES_LABORATORIO = [
    'ACADEMIL' => 'academil',
    'ISEPOL' => 'isepol',
    'ACADEPOL' => 'colepol',
    'COLEPOL' => 'colepol',
    'DISERGEMIL' => 'disergemil',
    'DISERSANFA' => 'disersanfa',
    'LICEMIL' => 'licemil',
    'LICEMIL | CARDENAS' => 'licemil',
    'LICEMIL | SANTOS' => 'licemil',
    'COMISOE' => 'comisoe',
    'DIGETREN' => 'digetren',
    'DROGAS' => 'drogas',
    'EMABEL' => 'emabel',
];

function informeLaboratorioDeEscuela(string $escuela): ?string
{
    return INFORMES_LABORATORIO[strtoupper(trim($escuela))] ?? null;
}

/**
 * Exámenes que se le imprimen a un postulante: los del informe de su escuela y los de 5 Drogas,
 * que se puede imprimir para cualquier escuela.
 *
 * Si el informe de la escuela ya trae una droga con otra clave (ACADEPOL, COLEPOL), se carga una sola
 * vez: `copias` tiene las otras claves que deben guardar el mismo valor, para que ningún PDF contradiga al otro.
 *
 * @return array<string, array> clave del resultado => examen, seccion, nombre, unidad, referencia, copias
 */
function catalogoLaboratorio(string $escuela, bool $esMujer): array
{
    $catalogo = [];
    $clavePorNombre = [];
    $informes = array_unique(array_filter([informeLaboratorioDeEscuela($escuela), 'drogas']));
    foreach ($informes as $informe) {
        foreach (examenesDeInforme($informe) as $examen => $secciones) {
            foreach ($secciones as $seccion => $filas) {
                foreach ($filas as $fila) {
                    // Mismos exámenes que cada informe omite en hombres.
                    $soloMujer = $fila[0] === 'BHCG - CUANTITATIVA - SANGRE'
                        || ($fila[0] === 'B-HCG (gonadotropina corionica humana)' && $informe !== 'isepol');
                    if ($soloMujer && !$esMujer) continue;

                    $nombre = trim($fila[0]);
                    $clave = "{$examen} | {$seccion} | {$nombre}";
                    if (isset($catalogo[$clave])) continue;
                    if ($informe === 'drogas' && isset($clavePorNombre[$nombre])) {
                        $catalogo[$clavePorNombre[$nombre]]['copias'][] = $clave;
                        continue;
                    }
                    $clavePorNombre[$nombre] = $clave;
                    $catalogo[$clave] = [
                        'examen' => $examen,
                        'seccion' => $seccion,
                        'nombre' => textoLaboratorio($nombre),
                        'unidad' => textoLaboratorio($fila[2]),
                        'referencia' => textoLaboratorio($fila[3], "\n"),
                        'copias' => [],
                    ];
                }
            }
        }
    }
    return $catalogo;
}

function examenesDeInforme(string $informe): array
{
    // Los archivos esperan las variables de asignacion_valor.php. Acá no se generan valores:
    // quedan vacías a propósito y se silencia el aviso de variable no definida.
    $nivel = error_reporting(error_reporting() & ~E_WARNING);
    try {
        $examenes = [];
        include __DIR__ . "/../reportes/examenes/{$informe}.php";
        return $examenes;
    } finally {
        error_reporting($nivel);
    }
}

/** Los informes guardan fragmentos HTML; en pantalla se trabaja con texto común. */
function textoLaboratorio(string $html, string $salto = ' '): string
{
    $partes = preg_split('/<br\s*\/?>/i', $html);
    $partes = array_filter(array_map(
        static fn(string $parte): string => trim(preg_replace('/\s+/u', ' ', $parte)),
        $partes
    ), static fn(string $parte): bool => $parte !== '');
    return html_entity_decode(implode($salto, $partes), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
