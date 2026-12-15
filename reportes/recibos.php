<?php

/*
 * Recibos de postulantes en PDF: cuatro por hoja oficio (1/4 oficio cada uno),
 * con línea de corte entre ellos. Recibe por POST:
 *   - asignaciones (ids de registro) + modo ("ultimo" | "todos"), o
 *   - recibos (ids de recibo) para reimprimir recibos puntuales;
 *   - id_descripcion: plantilla de la descripción a imprimir y guardar.
 * Antes de imprimir emite, en una transacción, los recibos de los cobros que
 * todavía no tienen y registra la impresión.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/seguridad.php';
require_once __DIR__ . '/recibos_plantilla.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}

requerirAutenticacion($conexion, 'reportes.recibos.imprimir');
validarCsrf();

// Ver impresión: reconstruye la copia descripta por un código de control (metadata)
// con su fecha, impresor y número de impresión. Solo muestra: no registra nada.
if (trim((string) ($_POST['codigo'] ?? '')) !== '') {
    $datos = recibosDecodificarControl(strtoupper((string) preg_replace('/\s+/', '', (string) $_POST['codigo'])));
    $recibo = $datos === null ? null : (recibosCargar($conexion, [$datos['id_recibo']])[0] ?? null);
    if ($recibo === null || (int) $recibo['numero'] !== $datos['numero']) {
        http_response_code(404);
        exit('La metadata no es válida, fue alterada o el recibo ya no existe.');
    }
    $recibo['impresiones'] = $datos['impresiones'];
    $mpdf = pdfRecibos([$recibo], $datos['impreso_en'] . ':00', (int) $datos['impreso_por']);
    $mpdf->Output('Recibo_' . numeroRecibo($recibo['numero']) . '_vista.pdf', 'I');
    exit;
}

$idsAsignacion = recibosIdsValidos(preg_split('/\s*,\s*/', trim((string) ($_POST['asignaciones'] ?? '')), -1, PREG_SPLIT_NO_EMPTY));
$idsRecibo = recibosIdsValidos(preg_split('/\s*,\s*/', trim((string) ($_POST['recibos'] ?? '')), -1, PREG_SPLIT_NO_EMPTY));
$modo = ($_POST['modo'] ?? '') === 'todos' ? 'todos' : 'ultimo';
$actor = usuarioSesionId();

if ($idsAsignacion === [] && $idsRecibo === []) {
    http_response_code(400);
    exit('Seleccione al menos un postulante o recibo.');
}

$conexion->begin_transaction();
try {
    $descripcion = recibosDescripcionElegida($conexion, (int) ($_POST['id_descripcion'] ?? 0));

    // Solo registros activos de postulantes activos.
    $registros = array_filter(
        recibosDatosRegistros($conexion, $idsAsignacion),
        static fn(array $registro): bool => (int) $registro['activo'] === 1
    );
    if ($registros !== []) {
        recibosEmitirPendientes($conexion, array_keys($registros), $descripcion, $actor);
        $idsRecibo = array_merge($idsRecibo, recibosParaImprimir($conexion, array_keys($registros), $modo));
    }
    $idsRecibo = recibosIdsValidos($idsRecibo);

    $recibos = array_values(array_filter(
        recibosCargar($conexion, $idsRecibo),
        static fn(array $recibo): bool => (int) ($recibo['registro']['activo'] ?? 0) === 1
    ));
    if ($recibos === []) {
        $conexion->rollback();
        http_response_code(404);
        exit('Los postulantes seleccionados no tienen pagos registrados: no hay recibos para imprimir.');
    }

    // La descripción elegida se imprime y queda guardada en el recibo.
    $actualizar = $conexion->prepare(
        'UPDATE postulantes_recibo
         SET id_descripcion = ?, descripcion = ?, impreso_en = NOW(), impreso_por = ?,
             impresiones = impresiones + 1
         WHERE id_recibo = ?'
    );
    $idDescripcion = $descripcion['id_descripcion'] === null ? null : (int) $descripcion['id_descripcion'];
    foreach ($recibos as &$recibo) {
        $recibo['descripcion'] = recibosResolverDescripcion(
            $descripcion['plantilla'],
            (string) $recibo['registro']['escuela'],
            (string) $recibo['registro']['arreador']
        );
        $idRecibo = (int) $recibo['id_recibo'];
        $actualizar->bind_param('isii', $idDescripcion, $recibo['descripcion'], $actor, $idRecibo);
        $actualizar->execute();
        $recibo['impresiones'] = (int) $recibo['impresiones'] + 1;
    }
    unset($recibo);
    $fechaImpresion = (string) $conexion->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s') AS ahora")->fetch_assoc()['ahora'];
    $conexion->commit();
} catch (Throwable $e) {
    $conexion->rollback();
    http_response_code(500);
    exit('No fue posible preparar los recibos: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

$mpdf = pdfRecibos($recibos, $fechaImpresion, (int) $actor);
$nombreArchivo = count($recibos) === 1
    ? 'Recibo_' . numeroRecibo($recibos[0]['numero']) . '.pdf'
    : 'Recibos_postulantes.pdf';
$mpdf->Output($nombreArchivo, 'I');
