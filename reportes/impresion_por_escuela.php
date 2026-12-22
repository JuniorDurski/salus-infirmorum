<?php

/*
 * Imprime a cada postulante con el informe de la escuela en la que está registrado.
 * La escuela sale siempre de la base, nunca del filtro de la pantalla.
 */

require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/codigos_pacientes.php';

/**
 * Archivo de reportes/ que le toca a cada postulante, agrupado por escuela.
 *
 * @param array<string, string> $archivos escuela => archivo de reportes/
 * @return array<string, array{archivo: string, ids: int[]}>
 */
function agruparPorEscuela(mysqli $conexion, array $archivos): array
{
    $recibidos = is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [];
    $recibidos[] = $_POST['id'] ?? 0;
    $ids = array_values(array_unique(array_filter(array_map('intval', $recibidos), static fn($id) => $id > 0)));
    if ($ids === []) exit('No se recibieron pacientes válidos');

    $consulta = $conexion->prepare(
        "SELECT p.id_paciente, p.nombre, COALESCE(e.nombre, '') AS escuela
           FROM pacientes p
           LEFT JOIN escuelas e ON e.id_escuela = " . sqlIdEscuelaPaciente('p') . "
          WHERE p.id_paciente IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
            AND p.activo = 1
            AND " . sqlVisibleEnPostulantes('p') . "
          ORDER BY e.nombre, p.id_paciente"
    );
    $consulta->bind_param(str_repeat('i', count($ids)), ...$ids);
    $consulta->execute();

    $grupos = [];
    $sinInforme = [];
    foreach ($consulta->get_result() as $fila) {
        $escuela = mb_strtoupper(trim($fila['escuela']), 'UTF-8');
        if (!isset($archivos[$escuela])) {
            $sinInforme[] = $fila['nombre'] . ' (' . ($escuela === '' ? 'sin escuela' : $escuela) . ')';
            continue;
        }
        $grupos[$escuela]['archivo'] = $archivos[$escuela];
        $grupos[$escuela]['ids'][] = (int) $fila['id_paciente'];
    }
    // La pantalla ya los separa y avisa. Si igual llega alguno, no se omite en silencio.
    if ($sinInforme !== []) {
        exit('No hay un informe para la escuela de: ' . htmlspecialchars(implode(', ', $sinInforme), ENT_QUOTES, 'UTF-8'));
    }
    if ($grupos === []) exit('No se encontraron pacientes activos');
    return $grupos;
}

/** Genera el informe de un grupo y devuelve el PDF. Cada llamada aísla las variables del informe. */
function pdfDeEscuela(mysqli $conexion, string $archivo, array $ids): string
{
    unset($_POST['id']);
    $_POST['ids'] = $ids;
    $destinoPdf = 'S';
    ob_start(); // Los informes dejan saltos de línea después de la etiqueta de cierre de PHP.
    include __DIR__ . '/' . $archivo;
    ob_end_clean();
    return $pdf;
}

/** Une los PDF en uno solo, conservando el tamaño de cada hoja. */
function unirPdf(array $documentos, string $nombre): void
{
    $union = new \Mpdf\Mpdf(['mode' => 'utf-8', 'format' => 'legal']);
    foreach ($documentos as $documento) {
        $paginas = $union->setSourceFile(\setasign\Fpdi\PdfParser\StreamReader::createByString($documento));
        for ($pagina = 1; $pagina <= $paginas; $pagina++) {
            $hoja = $union->importPage($pagina);
            $medidas = $union->getTemplateSize($hoja);
            $union->AddPageByArray(['orientation' => 'P', 'sheet-size' => [$medidas['width'], $medidas['height']]]);
            $union->useTemplate($hoja);
        }
    }
    $union->Output($nombre, 'I');
}
