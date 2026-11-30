<?php

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/informes_odonto_service.php';

$identidad = requerirAutenticacion($conexion, 'reportes.odonto.imprimir', true);
$q = $_GET['q'] ?? '';

try {
    switch ($q) {
        case 'detalle':
            obtenerDetalleOdonto($conexion);
            break;
        case 'estados':
            listarEstadosOdonto($conexion);
            break;
        case 'guardar':
            if (!tienePermiso($identidad, 'reportes.odonto.editar')) {
                responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para editar informes odontológicos.'], 403);
            }
            validarCsrf();
            guardarFichaOdonto($conexion, $identidad);
            break;
        default:
            responderJson(['status' => 'error', 'mensaje' => 'Operación no válida.'], 400);
    }
} catch (JsonException $e) {
    responderJson(['status' => 'error', 'mensaje' => 'La ficha odontológica guardada no contiene un JSON válido.'], 422);
} catch (mysqli_sql_exception $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No se pudo guardar la ficha odontológica.'], 422);
} catch (Throwable $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No se pudo procesar la ficha odontológica.'], 500);
}

function obtenerDetalleOdonto(mysqli $db): void
{
    $id = (int) ($_GET['id_postulante'] ?? 0);
    exigirPostulanteActivoOdonto($db, $id);
    $stmt = $db->prepare(
        'SELECT resultados, actualizado_en
         FROM postulantes_informes_odonto
         WHERE id_postulante = ?'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $valores = [];
    if ($fila !== null) {
        $decodificado = json_decode((string) $fila['resultados'], true, 512, JSON_THROW_ON_ERROR);
        if (is_array($decodificado)) $valores = $decodificado;
    }
    $campos = camposFichaOdonto($valores);
    $campos['informe_radiografia'] = resultadoInformePanoramicoOdonto($valores);
    responderJson([
        'status' => 'ok',
        'guardado' => $fila !== null,
        'actualizado_en' => $fila['actualizado_en'] ?? null,
        'campos' => $campos,
    ]);
}

/** Indica qué postulantes ya tienen una ficha personalizada guardada. */
function listarEstadosOdonto(mysqli $db): void
{
    $valores = $_GET['ids'] ?? [];
    if (!is_array($valores)) $valores = [$valores];
    $ids = array_slice(array_values(array_unique(array_filter(
        array_map('intval', $valores),
        static fn(int $id): bool => $id > 0
    ))), 0, 1000);
    if ($ids === []) responderJson(['status' => 'ok', 'guardados' => []]);

    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare("SELECT id_postulante FROM postulantes_informes_odonto WHERE id_postulante IN ({$marcas})");
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $guardados = array_map(
        static fn(array $fila): int => (int) $fila['id_postulante'],
        $stmt->get_result()->fetch_all(MYSQLI_ASSOC)
    );
    responderJson(['status' => 'ok', 'guardados' => $guardados]);
}

function guardarFichaOdonto(mysqli $db, array $identidad): void
{
    $id = (int) ($_POST['id_postulante'] ?? 0);
    exigirPostulanteActivoOdonto($db, $id);

    $campos = [];
    foreach (array_keys(FICHA_ODONTO_PREDETERMINADA) as $clave) {
        $campos[$clave] = normalizarCampoFichaOdonto((string) ($_POST[$clave] ?? ''));
        if ($campos[$clave] === '') {
            responderJson(['status' => 'error', 'mensaje' => 'Complete todos los campos de la ficha.'], 400);
        }
        if (mb_strlen($campos[$clave], 'UTF-8') > 1000) {
            responderJson(['status' => 'error', 'mensaje' => 'Cada campo admite hasta 1000 caracteres.'], 400);
        }
    }
    $campos['informe_radiografia'] = normalizarCampoFichaOdonto(
        (string) ($_POST['informe_radiografia'] ?? '')
    );
    if (mb_strlen($campos['informe_radiografia'], 'UTF-8') > 5000) {
        responderJson(['status' => 'error', 'mensaje' => 'El resultado panorámico admite hasta 5000 caracteres.'], 400);
    }

    $json = json_encode($campos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $actor = (int) $identidad['id_usuario'];
    $stmt = $db->prepare(
        'INSERT INTO postulantes_informes_odonto
            (id_postulante, resultados, actualizado_por)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE
            resultados = VALUES(resultados),
            actualizado_por = VALUES(actualizado_por),
            actualizado_en = CURRENT_TIMESTAMP'
    );
    $stmt->bind_param('isi', $id, $json, $actor);
    $stmt->execute();
    responderJson(['status' => 'ok', 'mensaje' => 'Datos odontológicos guardados.']);
}

function exigirPostulanteActivoOdonto(mysqli $db, int $id): void
{
    if ($id <= 0) responderJson(['status' => 'error', 'mensaje' => 'Postulante no válido.'], 400);
    $stmt = $db->prepare('SELECT 1 FROM pacientes WHERE id_paciente = ? AND activo = 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    if ($stmt->get_result()->fetch_row() === null) {
        responderJson(['status' => 'error', 'mensaje' => 'No se encontró el postulante activo.'], 404);
    }
}
