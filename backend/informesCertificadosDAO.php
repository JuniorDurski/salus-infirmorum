<?php

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/codigos_pacientes.php';
require_once __DIR__ . '/informes_certificados_service.php';
require_once __DIR__ . '/certificados_profesionales_service.php';

$identidad = requerirAutenticacion($conexion, 'reportes.certificados.imprimir', true);
$q = $_GET['q'] ?? '';

try {
    switch ($q) {
        case 'estados':
            listarEstadosCertificados($conexion);
            break;
        case 'detalle':
            obtenerDetalleCertificados($conexion);
            break;
        case 'guardar':
            exigirEdicionCertificados($identidad);
            guardarCertificado($conexion, $identidad);
            break;
        case 'restablecer':
            exigirEdicionCertificados($identidad);
            restablecerCertificado($conexion);
            break;
        case 'profesionales':
            responderProfesionales($conexion);
            break;
        case 'guardar_profesional':
            exigirEdicionCertificados($identidad);
            guardarProfesional($conexion, $identidad);
            break;
        case 'predeterminar_profesional':
            exigirEdicionCertificados($identidad);
            predeterminarProfesional($conexion);
            break;
        case 'quitar_profesional':
            exigirEdicionCertificados($identidad);
            quitarProfesional($conexion);
            break;
        default:
            responderJson(['status' => 'error', 'mensaje' => 'Operación no válida.'], 400);
    }
} catch (JsonException $e) {
    responderJson(['status' => 'error', 'mensaje' => 'El certificado guardado no contiene un JSON válido.'], 422);
} catch (mysqli_sql_exception $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No se pudo guardar el certificado.'], 422);
} catch (Throwable $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No se pudo procesar el certificado.'], 500);
}

function exigirEdicionCertificados(array $identidad): void
{
    if (!tienePermiso($identidad, 'reportes.certificados.editar')) {
        responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para editar certificados.'], 403);
    }
    validarCsrf();
}

/** Certificados con cambios guardados de cada postulante de la búsqueda. */
function listarEstadosCertificados(mysqli $db): void
{
    $valores = $_GET['ids'] ?? [];
    if (!is_array($valores)) $valores = [$valores];
    $ids = array_slice(array_values(array_unique(array_filter(
        array_map('intval', $valores),
        static fn(int $id): bool => $id > 0
    ))), 0, 1000);

    $editados = array_map(
        static fn(array $certificados): array => array_values(array_intersect(array_keys(plantillasCertificados()), array_keys($certificados))),
        certificadosGuardados($db, $ids)
    );
    responderJson(['status' => 'ok', 'editados' => (object) $editados]);
}

/** Todos los certificados que corresponden al postulante, con sus textos propuestos y lo guardado. */
function obtenerDetalleCertificados(mysqli $db): void
{
    $paciente = pacienteCertificado($db, (int) ($_GET['id_postulante'] ?? 0));
    $guardados = certificadosGuardados($db, [$paciente['id_paciente']])[$paciente['id_paciente']] ?? [];

    $certificados = [];
    foreach (plantillasCertificados() as $codigo => $plantilla) {
        if (!certificadoAplicaAlSexo($plantilla, $paciente['sexo'])) continue;
        $predeterminados = [];
        foreach (variantesCertificado($plantilla) ?: [null] as $variante) {
            $predeterminados[] = predeterminadoCertificado($plantilla, $variante, $paciente)
                + ['nombre' => $plantilla['variantes'][$variante ?? '']['nombre'] ?? ''];
        }
        $certificados[] = [
            'codigo' => $codigo,
            'nombre' => $plantilla['nombre'],
            'editado' => isset($guardados[$codigo]),
            'etiqueta_variantes' => $plantilla['etiqueta_variantes'] ?? '',
            'predeterminados' => $predeterminados,
            'resultado' => resultadoCertificado($plantilla, $guardados[$codigo] ?? [], $paciente),
        ];
    }
    responderJson(['status' => 'ok', 'certificados' => $certificados]);
}

function guardarCertificado(mysqli $db, array $identidad): void
{
    $paciente = pacienteCertificado($db, (int) ($_POST['id_postulante'] ?? 0));
    [$codigo, $plantilla] = plantillaRecibida($paciente);

    $recibido = json_decode((string) ($_POST['resultado'] ?? ''), true);
    if (!is_array($recibido) || !is_string($recibido['texto'] ?? null)) {
        responderJson(['status' => 'error', 'mensaje' => 'No se recibió el texto del certificado.'], 400);
    }
    if (strlen($recibido['texto']) > 200000) {
        responderJson(['status' => 'error', 'mensaje' => 'El texto del certificado es demasiado largo.'], 400);
    }

    $texto = sanearHtmlCertificado($recibido['texto']);
    if ($texto === '') responderJson(['status' => 'error', 'mensaje' => 'Escriba el texto del certificado.'], 400);
    if (mb_strlen($texto, 'UTF-8') > LARGO_MAXIMO_TEXTO_CERTIFICADO) {
        responderJson(['status' => 'error', 'mensaje' => 'El texto del certificado es demasiado largo.'], 400);
    }

    $diferencias = diferenciasCertificado($plantilla, $recibido, $paciente);
    if ($diferencias === []) {
        // Igual a la plantilla: no hace falta guardar una copia.
        borrarCertificado($db, $paciente['id_paciente'], $codigo);
        responderJson(['status' => 'ok', 'editado' => false, 'resultado' => resultadoCertificado($plantilla, [], $paciente)]);
    }

    $json = json_encode($diferencias, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $actor = (int) $identidad['id_usuario'];
    $stmt = $db->prepare(
        'INSERT INTO postulantes_informes_certificados (id_postulante, certificado, resultados, actualizado_por)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            resultados = VALUES(resultados),
            actualizado_por = VALUES(actualizado_por),
            actualizado_en = CURRENT_TIMESTAMP'
    );
    $stmt->bind_param('issi', $paciente['id_paciente'], $codigo, $json, $actor);
    $stmt->execute();
    responderJson(['status' => 'ok', 'editado' => true, 'resultado' => resultadoCertificado($plantilla, $diferencias, $paciente)]);
}

function restablecerCertificado(mysqli $db): void
{
    $paciente = pacienteCertificado($db, (int) ($_POST['id_postulante'] ?? 0));
    [$codigo, $plantilla] = plantillaRecibida($paciente);
    borrarCertificado($db, $paciente['id_paciente'], $codigo);
    responderJson(['status' => 'ok', 'editado' => false, 'resultado' => resultadoCertificado($plantilla, [], $paciente)]);
}

function borrarCertificado(mysqli $db, int $idPostulante, string $codigo): void
{
    $stmt = $db->prepare('DELETE FROM postulantes_informes_certificados WHERE id_postulante = ? AND certificado = ?');
    $stmt->bind_param('is', $idPostulante, $codigo);
    $stmt->execute();
}

/** Valida el certificado pedido y que corresponda al sexo del postulante. */
function plantillaRecibida(array $paciente): array
{
    $codigo = (string) ($_POST['certificado'] ?? '');
    $plantilla = plantillasCertificados()[$codigo] ?? null;
    if ($plantilla === null || !certificadoAplicaAlSexo($plantilla, $paciente['sexo'])) {
        responderJson(['status' => 'error', 'mensaje' => 'El certificado no corresponde a este postulante.'], 400);
    }
    return [$codigo, $plantilla];
}

function pacienteCertificado(mysqli $db, int $id): array
{
    if ($id <= 0) responderJson(['status' => 'error', 'mensaje' => 'Postulante no válido.'], 400);
    $stmt = $db->prepare(
        "SELECT p.id_paciente, IF(p.es_femenino = 1, 'FEMENINO', 'MASCULINO') AS sexo,
                DATE_FORMAT(" . sqlMomentoRegistroPaciente('p') . ", '%d/%m/%Y') AS fecha
         FROM pacientes p WHERE p.id_paciente = ? AND p.activo = 1"
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $paciente = $stmt->get_result()->fetch_assoc();
    if ($paciente === null) {
        responderJson(['status' => 'error', 'mensaje' => 'No se encontró el postulante activo.'], 404);
    }
    $paciente['id_paciente'] = (int) $paciente['id_paciente'];
    return $paciente;
}

/* ---------- Profesionales que firman ---------- */

function responderProfesionales(mysqli $db, array $extra = []): void
{
    responderJson(['status' => 'ok', 'profesionales' => profesionalesCertificados($db)] + $extra);
}

/** Alta (sin id) o edición. Los certificados recibidos pasan a tenerlo como predeterminado. */
function guardarProfesional(mysqli $db, array $identidad): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $nombre = normalizarDatoProfesional($_POST['nombre'] ?? '');
    $registro = normalizarRegistroProfesional($_POST['registro'] ?? '');
    if ($nombre === '') responderJson(['status' => 'error', 'mensaje' => 'Escriba el nombre del profesional.'], 400);
    if (!preg_match('/\d/', $registro)) responderJson(['status' => 'error', 'mensaje' => 'Escriba el número de registro profesional (R.P.).'], 400);
    if (mb_strlen($nombre, 'UTF-8') > LARGO_MAXIMO_NOMBRE_PROFESIONAL || mb_strlen($registro, 'UTF-8') > LARGO_MAXIMO_REGISTRO_PROFESIONAL) {
        responderJson(['status' => 'error', 'mensaje' => 'El nombre o el registro profesional es demasiado largo.'], 400);
    }
    $certificados = json_decode((string) ($_POST['predeterminado_en'] ?? '[]'), true);
    $certificados = array_values(array_intersect(array_keys(plantillasCertificados()), is_array($certificados) ? $certificados : []));

    $stmt = $db->prepare('SELECT 1 FROM certificados_profesionales WHERE nombre = ? AND registro = ? AND id_profesional <> ?');
    $stmt->bind_param('ssi', $nombre, $registro, $id);
    $stmt->execute();
    if ($stmt->get_result()->fetch_row() !== null) {
        responderJson(['status' => 'error', 'mensaje' => 'Ese profesional ya está cargado.'], 422);
    }

    $actor = (int) $identidad['id_usuario'];
    $db->begin_transaction();
    try {
        if ($id > 0) {
            exigirProfesional($db, $id);
            $stmt = $db->prepare('UPDATE certificados_profesionales SET nombre = ?, registro = ?, actualizado_por = ? WHERE id_profesional = ?');
            $stmt->bind_param('ssii', $nombre, $registro, $actor, $id);
            $stmt->execute();
        } else {
            $stmt = $db->prepare('INSERT INTO certificados_profesionales (nombre, registro, actualizado_por) VALUES (?, ?, ?)');
            $stmt->bind_param('ssi', $nombre, $registro, $actor);
            $stmt->execute();
            $id = (int) $db->insert_id;
        }
        $stmt = $db->prepare('DELETE FROM certificados_profesionales_predeterminados WHERE id_profesional = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        foreach ($certificados as $certificado) marcarProfesionalPredeterminado($db, $certificado, $id);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    responderProfesionales($db, ['id' => $id]);
}

/** Deja al profesional como predeterminado de un certificado; sin profesional, le saca el que tenía. */
function predeterminarProfesional(mysqli $db): void
{
    $certificado = (string) ($_POST['certificado'] ?? '');
    if (!isset(plantillasCertificados()[$certificado])) {
        responderJson(['status' => 'error', 'mensaje' => 'El certificado no es válido.'], 400);
    }
    $id = (int) ($_POST['id'] ?? 0);
    if ($id > 0) {
        exigirProfesional($db, $id);
        marcarProfesionalPredeterminado($db, $certificado, $id);
    } else {
        $stmt = $db->prepare('DELETE FROM certificados_profesionales_predeterminados WHERE certificado = ?');
        $stmt->bind_param('s', $certificado);
        $stmt->execute();
    }
    responderProfesionales($db);
}

function quitarProfesional(mysqli $db): void
{
    $id = (int) ($_POST['id'] ?? 0);
    exigirProfesional($db, $id);
    $stmt = $db->prepare('DELETE FROM certificados_profesionales WHERE id_profesional = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    responderProfesionales($db);
}

function marcarProfesionalPredeterminado(mysqli $db, string $certificado, int $id): void
{
    $stmt = $db->prepare(
        'INSERT INTO certificados_profesionales_predeterminados (certificado, id_profesional) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE id_profesional = VALUES(id_profesional)'
    );
    $stmt->bind_param('si', $certificado, $id);
    $stmt->execute();
}

function exigirProfesional(mysqli $db, int $id): void
{
    $stmt = $db->prepare('SELECT 1 FROM certificados_profesionales WHERE id_profesional = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    if ($stmt->get_result()->fetch_row() === null) {
        responderJson(['status' => 'error', 'mensaje' => 'El profesional ya no existe.'], 404);
    }
}
