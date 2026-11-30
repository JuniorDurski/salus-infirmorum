<?php

/**
 * Catálogo central de formatos de rótulo.
 *
 * La pantalla usa código y nombre para crear los botones. El reporte usa los
 * campos y el tamaño de letra para construir el PDF. Para agregar otro formato
 * alcanza con incorporarlo aquí, sin duplicar el flujo de selección e impresión.
 *
 * Cada formato puede sobrescribir medidas de página y tipografía; las claves
 * ausentes conservan el diseño histórico de ACADEPOL y LICEMIL.
 */
function formatosRotulos(): array
{
    return [
        'acadepol' => [
            'codigo' => 'acadepol',
            'nombre' => 'Rótulo ACADEPOL',
            'campos' => ['nombre', 'cedula'],
            'tamano_letra' => 25,
        ],
        'licemil' => [
            'codigo' => 'licemil',
            'nombre' => 'Rótulo LICEMIL',
            'campos' => ['codigo', 'nombre', 'cedula'],
            'tamano_letra' => 25,
        ],
        'disersanfa' => [
            'codigo' => 'disersanfa',
            'nombre' => 'Rótulo DISERSANFA',
            'campos' => ['codigo_disersanfa', 'nombre', 'cedula_disersanfa'],
            // Medidas del Word: rectángulo 199,85 × 87,84 mm, borde de 6 pt.
            'tamano_letra' => 28,
            'pagina' => 'Letter',
            'margen_superior' => 25,
            'margen_derecho' => 10,
            'margen_inferior' => 25,
            'margen_izquierdo' => 6,
            'alto' => 87.84,
            // mPDF incluye el borde dentro de la altura de celda: 86,06 + bordes = 87,84 mm.
            'alto_celda' => 86.06,
            'borde' => 2.12,
            'separacion_rotulos' => 8,
            'separacion_lineas' => 1,
            'padding_vertical' => 4,
            'padding_horizontal' => 2,
            'line_height' => 1,
            'fuente' => 'timesnewroman',
            'negrita' => true,
        ],
    ];
}

/** @return array<string,mixed>|null */
function obtenerFormatoRotulo(string $codigo): ?array
{
    $formatos = formatosRotulos();
    return $formatos[strtolower(trim($codigo))] ?? null;
}

/** @return array<int, array{codigo:string,nombre:string}> */
function catalogoPublicoFormatosRotulos(): array
{
    return array_values(array_map(
        static fn(array $formato): array => [
            'codigo' => $formato['codigo'],
            'nombre' => $formato['nombre'],
        ],
        formatosRotulos()
    ));
}
