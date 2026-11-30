<?php

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/informes_ojo_service.php';

$identidad = requerirAutenticacion($conexion, 'reportes.ojo.imprimir', true);
$q = $_GET['q'] ?? '';

try {
    switch ($q) {
        case 'detalle':
            obtenerDetalleOjo($conexion, $identidad);
            break;
        case 'estados':
            listarEstadosOjo($conexion);
            break;
        case 'guardar':
            if (!tienePermiso($identidad, 'reportes.ojo.editar')) {
                responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para editar informes oftalmológicos.'], 403);
            }
            validarCsrf();
            guardarResultadoOjo($conexion, $identidad);
            break;
        default:
            responderJson(['status' => 'error', 'mensaje' => 'Operación no válida.'], 400);
    }
} catch (JsonException $e) {
    responderJson(['status' => 'error', 'mensaje' => 'Los resultados guardados no contienen un JSON válido.'], 422);
} catch (mysqli_sql_exception $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No se pudo guardar el informe oftalmológico.'], 422);
} catch (Throwable $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No se pudo procesar el informe oftalmológico.'], 500);
}

function obtenerDetalleOjo(mysqli $db, array $identidad): void
{
    $id = (int) ($_GET['id_postulante'] ?? 0);
    exigirPostulanteActivoOjo($db, $id);
    $resultado = obtenerOCrearResultadoOjo($db, $id, (int) $identidad['id_usuario']);
    responderJson(['status' => 'ok', 'guardado' => true, 'resultados' => $resultado]);
}

function listarEstadosOjo(mysqli $db): void
{
    $valores = $_GET['ids'] ?? [];
    if (!is_array($valores)) $valores = [$valores];
    $ids = array_slice(array_values(array_unique(array_filter(
        array_map('intval', $valores),
        static fn(int $id): bool => $id > 0
    ))), 0, 1000);
    if ($ids === []) responderJson(['status' => 'ok', 'guardados' => []]);

    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare("SELECT id_postulante FROM postulantes_informes_ojo WHERE id_postulante IN ({$marcas})");
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $guardados = array_map(
        static fn(array $fila): int => (int) $fila['id_postulante'],
        $stmt->get_result()->fetch_all(MYSQLI_ASSOC)
    );
    responderJson(['status' => 'ok', 'guardados' => $guardados]);
}

function guardarResultadoOjo(mysqli $db, array $identidad): void
{
    $id = (int) ($_POST['id_postulante'] ?? 0);
    exigirPostulanteActivoOjo($db, $id);

    $recibidos = [];
    foreach (array_keys(RESULTADOS_OJO_PREDETERMINADOS) as $clave) {
        $valor = normalizarTextoOjo((string) ($_POST[$clave] ?? ''));
        if ($valor === '') responderJson(['status' => 'error', 'mensaje' => 'Complete todos los campos del estudio.'], 400);
        if (mb_strlen($valor, 'UTF-8') > 4000) {
            responderJson(['status' => 'error', 'mensaje' => 'Cada campo admite hasta 4000 caracteres.'], 400);
        }
        $recibidos[$clave] = $valor;
    }
    foreach (['presion_od', 'presion_oi'] as $clave) {
        $presion = filter_var($_POST[$clave] ?? null, FILTER_VALIDATE_INT);
        if ($presion === false || $presion < 1 || $presion > 99) {
            responderJson(['status' => 'error', 'mensaje' => 'Las presiones oculares deben ser números entre 1 y 99.'], 400);
        }
        $recibidos[$clave] = $presion;
    }

    $resultado = normalizarResultadoOjo($recibidos, $recibidos);
    $json = codificarResultadoOjo($resultado);
    $actor = (int) $identidad['id_usuario'];
    $stmt = $db->prepare(
        'INSERT INTO postulantes_informes_ojo (id_postulante, resultados, actualizado_por)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE
            resultados = VALUES(resultados),
            actualizado_por = VALUES(actualizado_por),
            actualizado_en = CURRENT_TIMESTAMP'
    );
    $stmt->bind_param('isi', $id, $json, $actor);
    $stmt->execute();
    responderJson(['status' => 'ok', 'mensaje' => 'Informe oftalmológico guardado.']);
}

function exigirPostulanteActivoOjo(mysqli $db, int $id): void
{
    if ($id <= 0) responderJson(['status' => 'error', 'mensaje' => 'Postulante no válido.'], 400);
    $stmt = $db->prepare('SELECT 1 FROM pacientes WHERE id_paciente = ? AND activo = 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    if ($stmt->get_result()->fetch_row() === null) {
        responderJson(['status' => 'error', 'mensaje' => 'No se encontró el postulante activo.'], 404);
    }
}
