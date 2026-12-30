<?php

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';

$q = $_GET['q'] ?? '';

if (in_array($q, ['resumen', 'configuracion', 'pagos', 'observaciones'], true)) {
    $identidadFinanzas = requerirAutenticacion($conexion, 'pacientes.ver', true);
} else {
    $identidadFinanzas = requerirAutenticacion($conexion, 'pacientes.editar', true);
    validarCsrf();
}

try {
    switch ($q) {
        case 'resumen':
            resumenFinanciero($conexion);
            break;
        case 'configuracion':
            configuracionFinanciera($conexion);
            break;
        case 'pagos':
            listarPagos($conexion);
            break;
        case 'guardar_arreador':
            guardarArreador($conexion);
            break;
        case 'estado_arreador':
            cambiarEstadoArreador($conexion);
            break;
        case 'guardar_convenio':
            guardarConvenio($conexion);
            break;
        case 'estado_convenio':
            cambiarEstadoConvenio($conexion);
            break;
        case 'asignar':
            asignarPostulante($conexion);
            break;
        case 'pagar':
            registrarPago($conexion);
            break;
        case 'registrar_cobro':
            registrarCobroCompleto($conexion);
            break;
        case 'editar_pago':
            editarPago($conexion);
            break;
        case 'reasignar_registro':
            reasignarRegistro($conexion, $identidadFinanzas);
            break;
        case 'desactivar_registro':
            desactivarRegistro($conexion);
            break;
        case 'observaciones':
            listarObservacionesRegistro($conexion);
            break;
        case 'comentar':
            comentarRegistro($conexion, $identidadFinanzas);
            break;
        default:
            errorFinanzas('Operación no válida.');
    }
} catch (mysqli_sql_exception $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No fue posible guardar la operación: ' . $e->getMessage()], 422);
}

function resumenFinanciero(mysqli $db): void
{
    $anio = anioActualDb($db);
    $arreadores = $db->query(
        'SELECT a.id_arreador, a.id_pais, a.nombre, a.institucion, a.telefono, a.correo, a.activo,
                COALESCE(p.nombre, \'\') AS pais
         FROM postulantes_arreadores a
         LEFT JOIN paises p ON p.id_pais = a.id_pais
         ORDER BY a.activo DESC, a.nombre'
    )->fetch_all(MYSQLI_ASSOC);

    $convenios = listarConvenios($db);

    // Se listan los registros de convenios vigentes (de cualquier año), los del año en curso
    // y los que todavía deben, aunque su convenio ya esté finalizado.
    $stmt = $db->prepare(
        'SELECT ap.id_arreador_postulante, ap.id_paciente, ae.id_arreador,
                ap.id_arreador_escuela, ap.derivado_en, ap.orden, ap.codigo,
                COALESCE(JSON_LENGTH(ap.observacion), 0) AS observaciones,
                p.nombre AS postulante, p.documento, ae.id_escuela,
                ae.id_escuela AS id_escuela_convenio,
                DATE(ap.derivado_en) AS fecha_registro,
                a.nombre AS arreador, e.nombre AS escuela,
                ae.anio, ae.activo AS convenio_activo, p.es_femenino,
                CASE WHEN p.es_femenino = 1
                     THEN ae.monto_total_mujer ELSE ae.monto_total_hombre END AS monto_total,
                ae.comision_arreador, ae.monto_clinica,
                COALESCE(SUM(pg.monto), 0) AS pagado,
                GREATEST(
                    CASE WHEN p.es_femenino = 1
                         THEN ae.monto_total_mujer ELSE ae.monto_total_hombre END
                    - COALESCE(SUM(pg.monto), 0), 0
                ) AS saldo,
                MAX(pg.fecha) AS ultimo_pago
         FROM postulantes_arreador_postulante ap
         INNER JOIN pacientes p ON p.id_paciente = ap.id_paciente
         INNER JOIN postulantes_arreador_escuela ae
                 ON ae.id_arreador_escuela = ap.id_arreador_escuela
         INNER JOIN postulantes_arreadores a ON a.id_arreador = ae.id_arreador
         INNER JOIN escuelas e ON e.id_escuela = ae.id_escuela
         LEFT JOIN postulantes_pago pg
                ON pg.id_arreador_postulante = ap.id_arreador_postulante
         WHERE p.activo = 1 AND ap.activo = 1
         GROUP BY ap.id_arreador_postulante, ap.id_paciente, ae.id_arreador,
                  ap.id_arreador_escuela, ap.derivado_en, ap.orden, ap.codigo, ap.observacion,
                  p.nombre, p.documento, a.nombre, e.nombre,
                  ae.id_escuela, ae.anio, ae.activo, p.es_femenino, ae.monto_total_hombre,
                  ae.monto_total_mujer, ae.comision_arreador, ae.monto_clinica
         HAVING convenio_activo = 1 OR anio = ? OR YEAR(derivado_en) = ? OR saldo > 0
         ORDER BY p.nombre, ap.derivado_en DESC, ap.id_arreador_postulante DESC'
    );
    $stmt->bind_param('ii', $anio, $anio);
    $stmt->execute();
    $asignaciones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Orden fijo de uso: efectivo (predeterminado), transferencia, tarjeta, cheque;
    // cualquier método nuevo va después, por nombre.
    $metodos = $db->query(
        "SELECT id_metodo_pago, codigo, nombre
         FROM metodos_pago WHERE activo = 1
         ORDER BY FIELD(codigo, 'EFECTIVO', 'TRANSFERENCIA', 'TARJETA', 'CHEQUE') = 0,
                  FIELD(codigo, 'EFECTIVO', 'TRANSFERENCIA', 'TARJETA', 'CHEQUE'),
                  nombre"
    )->fetch_all(MYSQLI_ASSOC);

    responderJson([
        'status' => 'ok',
        'anio' => $anio,
        'arreadores' => $arreadores,
        'convenios' => $convenios,
        'asignaciones' => $asignaciones,
        'metodos_pago' => $metodos,
    ]);
}

function listarPagos(mysqli $db): void
{
    $id = enteroPositivo($_GET['id'] ?? 0, 'Asignación no válida.');
    $stmt = $db->prepare(
        'SELECT pg.id_pago, pg.id_metodo_pago, pg.fecha, pg.monto, pg.saldo, pg.observacion,
                mp.nombre AS metodo_pago, COALESCE(u.nombre, \'SISTEMA\') AS registrado_por,
                pg.modificado_en, um.nombre AS modificado_por
         FROM postulantes_pago pg
         INNER JOIN metodos_pago mp ON mp.id_metodo_pago = pg.id_metodo_pago
         LEFT JOIN usuarios u ON u.id_usuario = pg.registrado_por
         LEFT JOIN usuarios um ON um.id_usuario = pg.modificado_por
         WHERE pg.id_arreador_postulante = ?
         ORDER BY pg.fecha DESC, pg.id_pago DESC'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    responderJson(['status' => 'ok', 'pagos' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
}

/** Convenios de todos los años. activo = 1: vigente; 0: finalizado. */
function listarConvenios(mysqli $db): array
{
    return $db->query(
        'SELECT ae.id_arreador_escuela, ae.id_arreador, ae.id_escuela, ae.anio, ae.orden_inicio,
                ae.monto_total_hombre, ae.monto_total_mujer,
                ae.comision_arreador, ae.monto_clinica, ae.activo,
                a.nombre AS arreador, e.nombre AS escuela
         FROM postulantes_arreador_escuela ae
         INNER JOIN postulantes_arreadores a ON a.id_arreador = ae.id_arreador
         INNER JOIN escuelas e ON e.id_escuela = ae.id_escuela
         ORDER BY ae.anio DESC, ae.activo DESC, e.nombre, a.nombre'
    )->fetch_all(MYSQLI_ASSOC);
}

function configuracionFinanciera(mysqli $db): void
{
    $anio = anioActualDb($db);
    $arreadores = $db->query(
        'SELECT a.id_arreador, a.id_pais, a.nombre, a.institucion, a.telefono, a.correo, a.activo,
                COALESCE(p.nombre, \'\') AS pais
         FROM postulantes_arreadores a
         LEFT JOIN paises p ON p.id_pais = a.id_pais
         ORDER BY a.activo DESC, a.nombre'
    )->fetch_all(MYSQLI_ASSOC);
    $convenios = listarConvenios($db);

    responderJson([
        'status' => 'ok',
        'anio' => $anio,
        'arreadores' => $arreadores,
        'convenios' => $convenios,
    ]);
}

function guardarArreador(mysqli $db): void
{
    $id = (int) ($_POST['id_arreador'] ?? 0);
    $nombre = mb_strtoupper(trim((string) ($_POST['nombre'] ?? '')), 'UTF-8');
    $institucion = textoNullable($_POST['institucion'] ?? null, true);
    $telefono = textoNullable($_POST['telefono'] ?? null);
    $correo = textoNullable($_POST['correo'] ?? null);
    $idPais = ($_POST['id_pais'] ?? '') === '' ? null : (int) $_POST['id_pais'];

    if ($nombre === '') {
        errorFinanzas('El nombre del arreador es obligatorio.');
    }
    if ($telefono !== null && !preg_match('/^\+[1-9][0-9]{7,14}$/', $telefono)) {
        errorFinanzas('El teléfono debe usar formato internacional, por ejemplo +595981123456.');
    }
    if ($correo !== null && filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
        errorFinanzas('El correo no es válido.');
    }

    if ($id > 0) {
        $stmt = $db->prepare(
            'UPDATE postulantes_arreadores
             SET nombre = ?, institucion = ?, telefono = ?, correo = ?, id_pais = ?
             WHERE id_arreador = ?'
        );
        $stmt->bind_param('ssssii', $nombre, $institucion, $telefono, $correo, $idPais, $id);
    } else {
        $stmt = $db->prepare(
            'INSERT INTO postulantes_arreadores (nombre, institucion, telefono, correo, id_pais)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('ssssi', $nombre, $institucion, $telefono, $correo, $idPais);
    }
    $stmt->execute();
    responderJson(['status' => 'ok', 'id_arreador' => $id > 0 ? $id : $db->insert_id]);
}

function cambiarEstadoArreador(mysqli $db): void
{
    $id = enteroPositivo($_POST['id_arreador'] ?? 0, 'Arreador no válido.');
    $activo = !empty($_POST['activo']) ? 1 : 0;
    $stmt = $db->prepare('UPDATE postulantes_arreadores SET activo = ? WHERE id_arreador = ?');
    $stmt->bind_param('ii', $activo, $id);
    $stmt->execute();
    responderJson(['status' => 'ok']);
}

function guardarConvenio(mysqli $db): void
{
    $id = (int) ($_POST['id_arreador_escuela'] ?? 0);
    $idArreador = enteroPositivo($_POST['id_arreador'] ?? 0, 'Seleccione un arreador.');
    $idEscuela = enteroPositivo($_POST['id_escuela'] ?? 0, 'Seleccione una escuela.');
    // Se admite 0: los convenios PARTICULAR nacen sin tarifa (V70).
    $totalHombre = montoValido($_POST['monto_total_hombre'] ?? '', 'El cobro para hombres', true);
    $totalMujer = montoValido($_POST['monto_total_mujer'] ?? '', 'El cobro para mujeres', true);
    $comision = montoValido($_POST['comision_arreador'] ?? '', 'La comisión', true);
    $clinica = montoValido($_POST['monto_clinica'] ?? '', 'El importe para la clínica', true);
    $ordenInicio = trim((string) ($_POST['orden_inicio'] ?? '1'));
    $anio = anioActualDb($db);

    if (!preg_match('/^\d{1,5}$/', $ordenInicio) || (int) $ordenInicio < 1 || (int) $ordenInicio > 60000) {
        errorFinanzas('El orden de inicio debe ser un número entre 1 y 60000.');
    }
    $ordenInicio = (int) $ordenInicio;
    if (montoCentavos($comision) > montoCentavos($totalHombre)
        || montoCentavos($comision) > montoCentavos($totalMujer)) {
        errorFinanzas('La comisión no puede superar el cobro de hombres ni el de mujeres.');
    }
    $cambiaOrden = true;
    if ($id > 0) {
        $stmt = $db->prepare(
            'SELECT ae.id_arreador, ae.id_escuela, ae.anio, ae.activo, ae.orden_inicio,
                    ae.monto_total_hombre, ae.monto_total_mujer,
                    COUNT(DISTINCT ap.id_arreador_postulante) AS asignaciones,
                    COUNT(pg.id_pago) AS pagos
             FROM postulantes_arreador_escuela ae
             LEFT JOIN postulantes_arreador_postulante ap
                    ON ap.id_arreador_escuela = ae.id_arreador_escuela
             LEFT JOIN postulantes_pago pg
                    ON pg.id_arreador_postulante = ap.id_arreador_postulante
             WHERE ae.id_arreador_escuela = ?
             GROUP BY ae.id_arreador_escuela, ae.id_arreador, ae.id_escuela, ae.anio, ae.activo, ae.orden_inicio,
                      ae.monto_total_hombre, ae.monto_total_mujer'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $actual = $stmt->get_result()->fetch_assoc();
        if ($actual === null) {
            errorFinanzas('No se encontró el convenio.');
        }
        if ((int) $actual['activo'] !== 1) {
            errorFinanzas('El convenio está finalizado. Reábralo para poder editarlo.');
        }
        $anio = (int) $actual['anio']; // Al editar conserva su año.
        $cambiaCobro = montoCentavos($actual['monto_total_hombre']) !== montoCentavos($totalHombre)
            || montoCentavos($actual['monto_total_mujer']) !== montoCentavos($totalMujer);
        // El cobro define el saldo de los postulantes: con pagos registrados queda fijo.
        // La comisión y lo que queda para la clínica no afectan el saldo y siguen editables.
        if ((int) $actual['pagos'] > 0 && $cambiaCobro) {
            errorFinanzas('El convenio ya tiene pagos: el cobro a hombres y mujeres no puede modificarse. La comisión y lo que queda para la clínica sí.');
        }
        if ((int) $actual['asignaciones'] > 0
            && ((int) $actual['id_arreador'] !== $idArreador || (int) $actual['id_escuela'] !== $idEscuela)) {
            errorFinanzas('Un convenio con postulantes asignados no puede cambiar de arreador ni de escuela.');
        }
        exigirConvenioUnico($db, $idArreador, $idEscuela, $anio, $id);
        $cambiaOrden = (int) $actual['orden_inicio'] !== $ordenInicio && (int) $actual['asignaciones'] > 0;
        $stmt = $db->prepare(
            'UPDATE postulantes_arreador_escuela
             SET id_arreador = ?, id_escuela = ?, orden_inicio = ?, monto_total_hombre = ?,
                 monto_total_mujer = ?, comision_arreador = ?, monto_clinica = ?
             WHERE id_arreador_escuela = ?'
        );
        $stmt->bind_param(
            'iiissssi',
            $idArreador, $idEscuela, $ordenInicio, $totalHombre, $totalMujer,
            $comision, $clinica, $id
        );
    } else {
        $cambiaOrden = false;
        exigirConvenioUnico($db, $idArreador, $idEscuela, $anio);
        $stmt = $db->prepare(
            'INSERT INTO postulantes_arreador_escuela
                (id_arreador, id_escuela, anio, orden_inicio, monto_total_hombre,
                 monto_total_mujer, comision_arreador, monto_clinica)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param(
            'iiiissss',
            $idArreador, $idEscuela, $anio, $ordenInicio, $totalHombre,
            $totalMujer, $comision, $clinica
        );
    }
    $stmt->execute();
    if ($cambiaOrden) {
        require_once __DIR__ . '/codigos_pacientes.php';
        recalcularOrdenPacientes($db);
    }
    responderJson(['status' => 'ok']);
}

/** Un solo convenio por arreador, escuela y año, aunque esté finalizado (lo respalda un índice único). */
function exigirConvenioUnico(mysqli $db, int $idArreador, int $idEscuela, int $anio, int $idPropio = 0): void
{
    $stmt = $db->prepare(
        'SELECT ae.activo, a.nombre AS arreador, e.nombre AS escuela
         FROM postulantes_arreador_escuela ae
         INNER JOIN postulantes_arreadores a ON a.id_arreador = ae.id_arreador
         INNER JOIN escuelas e ON e.id_escuela = ae.id_escuela
         WHERE ae.id_arreador = ? AND ae.id_escuela = ? AND ae.anio = ? AND ae.id_arreador_escuela <> ?'
    );
    $stmt->bind_param('iiii', $idArreador, $idEscuela, $anio, $idPropio);
    $stmt->execute();
    $existente = $stmt->get_result()->fetch_assoc();
    if ($existente !== null) {
        errorFinanzas("Ya existe un convenio {$anio} de {$existente['arreador']} con {$existente['escuela']}. "
            . ((int) $existente['activo'] === 1 ? 'Edite el que ya está cargado.' : 'Está finalizado: reábralo si quiere volver a usarlo.'));
    }
}

/** Finaliza (activo = 0) o reabre (activo = 1) un convenio de cualquier año. */
function cambiarEstadoConvenio(mysqli $db): void
{
    $id = enteroPositivo($_POST['id_arreador_escuela'] ?? 0, 'Convenio no válido.');
    $activo = !empty($_POST['activo']) ? 1 : 0;
    $stmt = $db->prepare(
        'UPDATE postulantes_arreador_escuela SET activo = ?
         WHERE id_arreador_escuela = ?'
    );
    $stmt->bind_param('ii', $activo, $id);
    $stmt->execute();
    responderJson(['status' => 'ok']);
}

function asignarPostulante(mysqli $db): void
{
    $idPaciente = enteroPositivo($_POST['id_paciente'] ?? 0, 'Postulante no válido.');
    $idConvenio = enteroPositivo($_POST['id_arreador_escuela'] ?? 0, 'Seleccione un convenio.');
    $textoObservacion = textoNullable($_POST['observacion'] ?? null);
    // Se guarda como lista JSON de comentarios (ver comentarRegistro).
    $observacion = $textoObservacion === null ? null : json_encode(
        [comentarioObservacion($textoObservacion, $GLOBALS['identidadFinanzas'])],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    $anio = anioActualDb($db);
    $actor = usuarioSesionId();

    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            'SELECT ae.id_arreador, ae.id_escuela
             FROM postulantes_arreador_escuela ae
             INNER JOIN postulantes_arreadores a ON a.id_arreador = ae.id_arreador
             INNER JOIN escuelas e ON e.id_escuela = ae.id_escuela
             INNER JOIN pacientes p ON p.id_paciente = ?
             WHERE ae.id_arreador_escuela = ?
               AND ae.activo = 1 AND a.activo = 1 AND e.activo = 1 AND p.activo = 1
             FOR UPDATE'
        );
        $stmt->bind_param('ii', $idPaciente, $idConvenio);
        $stmt->execute();
        $convenio = $stmt->get_result()->fetch_assoc();
        if ($convenio === null) {
            errorFinanzas('El convenio debe estar vigente, con su arreador y su escuela activos.');
        }

        $stmt = $db->prepare(
            'SELECT ap.id_arreador_postulante,
                    EXISTS(SELECT 1 FROM postulantes_pago pg
                           WHERE pg.id_arreador_postulante = ap.id_arreador_postulante) AS tiene_pagos
             FROM postulantes_arreador_postulante ap
             INNER JOIN postulantes_arreador_escuela ae
                     ON ae.id_arreador_escuela = ap.id_arreador_escuela
             WHERE ap.id_paciente = ? AND ap.activo = 1
               AND (ap.id_arreador_escuela = ? OR ae.anio = ? OR YEAR(ap.derivado_en) = ?)
             ORDER BY ap.id_arreador_escuela = ? DESC, ap.derivado_en DESC
             LIMIT 1 FOR UPDATE'
        );
        $stmt->bind_param('iiiii', $idPaciente, $idConvenio, $anio, $anio, $idConvenio);
        $stmt->execute();
        $actual = $stmt->get_result()->fetch_assoc();

        if ($actual !== null) {
            if ((int) $actual['tiene_pagos'] === 1) {
                errorFinanzas('La asignación ya tiene pagos y no puede cambiarse de convenio.');
            }
            $idAsignacion = (int) $actual['id_arreador_postulante'];
            $stmt = $db->prepare(
                'UPDATE postulantes_arreador_postulante
                 SET id_arreador_escuela = ?,
                     observacion = IF(? IS NULL, observacion,
                         JSON_MERGE_PRESERVE(COALESCE(observacion, JSON_ARRAY()), ?)),
                     derivado_en = NOW(), registrado_por = ?
                 WHERE id_arreador_postulante = ?'
            );
            $stmt->bind_param('issii', $idConvenio, $observacion, $observacion, $actor, $idAsignacion);
        } else {
            $stmt = $db->prepare(
                'INSERT INTO postulantes_arreador_postulante
                    (id_arreador_escuela, id_paciente, observacion, registrado_por)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->bind_param('iisi', $idConvenio, $idPaciente, $observacion, $actor);
        }
        $stmt->execute();
        $db->commit();
        responderJson(['status' => 'ok']);
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

function registrarPago(mysqli $db): void
{
    $idAsignacion = enteroPositivo($_POST['id_arreador_postulante'] ?? 0, 'Asignación no válida.');
    $idMetodo = enteroPositivo($_POST['id_metodo_pago'] ?? 0, 'Seleccione un método de pago.');
    $monto = montoValido($_POST['monto'] ?? '', 'El importe', true);
    $fechaRecibida = trim((string) ($_POST['fecha'] ?? ''));
    $observacion = textoNullable($_POST['observacion'] ?? null);
    $actor = usuarioSesionId();

    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaRecibida);
    if ($fecha === false || $fecha->format('Y-m-d') !== $fechaRecibida || $fechaRecibida > fechaActualDb($db)) {
        errorFinanzas('La fecha de pago no es válida ni puede estar en el futuro.');
    }
    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            'SELECT CASE WHEN p.es_femenino = 1
                         THEN ae.monto_total_mujer ELSE ae.monto_total_hombre END AS monto_total
             FROM postulantes_arreador_postulante ap
             INNER JOIN postulantes_arreador_escuela ae
                     ON ae.id_arreador_escuela = ap.id_arreador_escuela
             INNER JOIN pacientes p ON p.id_paciente = ap.id_paciente
             WHERE ap.id_arreador_postulante = ? AND ap.activo = 1
             FOR UPDATE'
        );
        $stmt->bind_param('i', $idAsignacion);
        $stmt->execute();
        $asignacion = $stmt->get_result()->fetch_assoc();
        if ($asignacion === null) {
            errorFinanzas('No se encontró la asignación del postulante.');
        }

        $stmt = $db->prepare('SELECT id_metodo_pago FROM metodos_pago WHERE id_metodo_pago = ? AND activo = 1');
        $stmt->bind_param('i', $idMetodo);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc() === null) {
            errorFinanzas('El método de pago no está disponible.');
        }

        $stmt = $db->prepare(
            'SELECT COALESCE(SUM(monto), 0) AS pagado
             FROM postulantes_pago WHERE id_arreador_postulante = ?'
        );
        $stmt->bind_param('i', $idAsignacion);
        $stmt->execute();
        $pagado = $stmt->get_result()->fetch_assoc()['pagado'];
        $saldoCentavos = montoCentavos($asignacion['monto_total'])
            - montoCentavos($pagado)
            - montoCentavos($monto);
        if ($saldoCentavos < 0) {
            errorFinanzas('El importe supera el saldo pendiente.');
        }
        $saldo = number_format($saldoCentavos / 100, 2, '.', '');

        $stmt = $db->prepare(
            'INSERT INTO postulantes_pago
                (id_arreador_postulante, id_metodo_pago, fecha, monto, saldo, observacion, registrado_por)
             VALUES (?, ?, CONCAT(?, \' \', DATE_FORMAT(NOW(), \'%H:%i:%s\')), ?, ?, ?, ?)'
        );
        $stmt->bind_param('iissssi', $idAsignacion, $idMetodo, $fechaRecibida, $monto, $saldo, $observacion, $actor);
        $stmt->execute();
        $db->commit();
        responderJson(['status' => 'ok', 'saldo' => $saldo]);
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

function registrarCobroCompleto(mysqli $db): void
{
    $idPaciente = enteroPositivo($_POST['id_paciente'] ?? 0, 'Seleccione un postulante.');
    $idConvenio = enteroPositivo($_POST['id_arreador_escuela'] ?? 0, 'Seleccione un convenio.');
    $pagosRecibidos = json_decode((string) ($_POST['pagos'] ?? '[]'), true);
    // Código cargado a mano en el formulario; se guarda al crear el registro.
    $codigoRegistro = textoNullable(mb_substr((string) ($_POST['codigo'] ?? ''), 0, 20, 'UTF-8'));
    $actor = usuarioSesionId();
    $anio = anioActualDb($db);
    $hoy = fechaActualDb($db);

    // Sin pagos se permite: el postulante queda registrado con el saldo total.
    if (!is_array($pagosRecibidos) || count($pagosRecibidos) > 20) {
        errorFinanzas('Agregue como máximo veinte métodos de pago.');
    }

    $pagos = [];
    $metodosUsados = [];
    foreach (array_values($pagosRecibidos) as $posicion => $pago) {
        if (!is_array($pago)) {
            errorFinanzas('Los datos de pago no son válidos.');
        }
        $idMetodo = enteroPositivo($pago['id_metodo_pago'] ?? 0, 'Seleccione el método de cada pago.');
        if (isset($metodosUsados[$idMetodo])) {
            errorFinanzas('Cada método de pago debe aparecer una sola vez.');
        }
        $metodosUsados[$idMetodo] = true;
        $pagos[] = [
            'id_metodo_pago' => $idMetodo,
            'monto' => montoValido($pago['monto'] ?? '', 'El importe del pago ' . ($posicion + 1), true),
            'observacion' => textoNullable(mb_substr((string) ($pago['observacion'] ?? ''), 0, 500, 'UTF-8')),
        ];
    }

    $db->begin_transaction();
    try {
        // El convenio define la escuela del postulante.
        $stmt = $db->prepare(
            'SELECT ae.id_arreador, ae.id_escuela,
                    ae.activo AND a.activo AND e.activo AS disponible,
                    CASE WHEN p.es_femenino = 1
                         THEN ae.monto_total_mujer ELSE ae.monto_total_hombre END AS monto_total
             FROM postulantes_arreador_escuela ae
             INNER JOIN postulantes_arreadores a ON a.id_arreador = ae.id_arreador
             INNER JOIN escuelas e ON e.id_escuela = ae.id_escuela
             INNER JOIN pacientes p ON p.id_paciente = ?
             WHERE ae.id_arreador_escuela = ? AND p.activo = 1
             FOR UPDATE'
        );
        $stmt->bind_param('ii', $idPaciente, $idConvenio);
        $stmt->execute();
        $convenio = $stmt->get_result()->fetch_assoc();
        if ($convenio === null) {
            errorFinanzas('No se encontró el convenio o el postulante está desactivado.');
        }

        // Su registro en este convenio (de cualquier año) o, si no tiene, otro de este año.
        $stmt = $db->prepare(
            'SELECT ap.id_arreador_postulante, ap.id_arreador_escuela,
                    COALESCE(SUM(pg.monto), 0) AS pagado
             FROM postulantes_arreador_postulante ap
             INNER JOIN postulantes_arreador_escuela ae
                     ON ae.id_arreador_escuela = ap.id_arreador_escuela
             LEFT JOIN postulantes_pago pg
                    ON pg.id_arreador_postulante = ap.id_arreador_postulante
             WHERE ap.id_paciente = ? AND ap.activo = 1
               AND (ap.id_arreador_escuela = ? OR ae.anio = ? OR YEAR(ap.derivado_en) = ?)
             GROUP BY ap.id_arreador_postulante, ap.id_arreador_escuela, ap.derivado_en
             ORDER BY ap.id_arreador_escuela = ? DESC, ap.derivado_en DESC
             LIMIT 1 FOR UPDATE'
        );
        $stmt->bind_param('iiiii', $idPaciente, $idConvenio, $anio, $anio, $idConvenio);
        $stmt->execute();
        $asignacion = $stmt->get_result()->fetch_assoc();
        $nuevo = $asignacion === null;

        // Un convenio finalizado no recibe postulantes nuevos, pero sí el saldo de los que ya tiene.
        if ($nuevo && (int) $convenio['disponible'] !== 1) {
            errorFinanzas('El convenio debe estar vigente, con su arreador y su escuela activos.');
        }
        if (!$nuevo) {
            if ((int) $asignacion['id_arreador_escuela'] !== $idConvenio) {
                errorFinanzas('El postulante ya está registrado con otro convenio este año.');
            }
            if ($pagos === []) {
                errorFinanzas('El postulante ya está registrado en este convenio. No hay pagos para guardar.');
            }
            $idAsignacion = (int) $asignacion['id_arreador_postulante'];
            $pagadoCentavos = montoCentavos($asignacion['pagado']);
        } else {
            $stmt = $db->prepare(
                'INSERT INTO postulantes_arreador_postulante
                    (id_arreador_escuela, id_paciente, codigo, registrado_por)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->bind_param('iisi', $idConvenio, $idPaciente, $codigoRegistro, $actor);
            $stmt->execute();
            $idAsignacion = (int) $db->insert_id;
            $pagadoCentavos = 0;
        }

        $saldoCentavos = montoCentavos($convenio['monto_total']) - $pagadoCentavos;
        $stmtMetodo = $db->prepare(
            'SELECT id_metodo_pago FROM metodos_pago WHERE id_metodo_pago = ? AND activo = 1'
        );
        $stmtPago = $db->prepare(
            'INSERT INTO postulantes_pago
                (id_arreador_postulante, id_metodo_pago, fecha, monto, saldo, observacion, registrado_por)
             VALUES (?, ?, CONCAT(?, \' \', DATE_FORMAT(NOW(), \'%H:%i:%s\')), ?, ?, ?, ?)'
        );
        foreach ($pagos as $pago) {
            $idMetodo = $pago['id_metodo_pago'];
            $stmtMetodo->bind_param('i', $idMetodo);
            $stmtMetodo->execute();
            if ($stmtMetodo->get_result()->fetch_assoc() === null) {
                errorFinanzas('Uno de los métodos de pago ya no está disponible.');
            }

            $saldoCentavos -= montoCentavos($pago['monto']);
            if ($saldoCentavos < 0) {
                errorFinanzas('La suma de los pagos supera el saldo pendiente.');
            }
            $saldo = number_format($saldoCentavos / 100, 2, '.', '');
            $monto = $pago['monto'];
            $observacion = $pago['observacion'];
            $stmtPago->bind_param(
                'iissssi',
                $idAsignacion, $idMetodo, $hoy, $monto, $saldo, $observacion, $actor
            );
            $stmtPago->execute();
        }

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }

    if ($nuevo) {
        require_once __DIR__ . '/codigos_pacientes.php';
        recalcularOrdenPacientes($db);
    }
    responderJson([
        'status' => 'ok',
        'nuevo' => $nuevo,
        'id_arreador_postulante' => $idAsignacion,
        'saldo' => number_format($saldoCentavos / 100, 2, '.', ''),
    ]);
}

/**
 * Corrige método, importe u observación de un pago ya registrado, aunque el
 * postulante tenga el saldo cancelado. La suma de pagos no puede superar la
 * tarifa; después se recalcula el saldo acumulado de cada pago de la asignación.
 */
function editarPago(mysqli $db): void
{
    $idPago = enteroPositivo($_POST['id_pago'] ?? 0, 'Pago no válido.');
    $idMetodo = enteroPositivo($_POST['id_metodo_pago'] ?? 0, 'Seleccione un método de pago.');
    $monto = montoValido($_POST['monto'] ?? '', 'El importe', true);
    $observacion = textoNullable(mb_substr((string) ($_POST['observacion'] ?? ''), 0, 500, 'UTF-8'));
    $actor = usuarioSesionId();

    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            'SELECT pg.id_arreador_postulante, pg.id_metodo_pago,
                    CASE WHEN p.es_femenino = 1
                         THEN ae.monto_total_mujer ELSE ae.monto_total_hombre END AS monto_total
             FROM postulantes_pago pg
             INNER JOIN postulantes_arreador_postulante ap ON ap.id_arreador_postulante = pg.id_arreador_postulante
             INNER JOIN postulantes_arreador_escuela ae ON ae.id_arreador_escuela = ap.id_arreador_escuela
             INNER JOIN pacientes p ON p.id_paciente = ap.id_paciente
             WHERE pg.id_pago = ? AND ap.activo = 1
             FOR UPDATE'
        );
        $stmt->bind_param('i', $idPago);
        $stmt->execute();
        $pago = $stmt->get_result()->fetch_assoc();
        if ($pago === null) {
            errorFinanzas('No se encontró el pago.');
        }
        $idAsignacion = (int) $pago['id_arreador_postulante'];

        // Un método desactivado se acepta solo si es el que el pago ya tenía.
        $stmt = $db->prepare('SELECT activo FROM metodos_pago WHERE id_metodo_pago = ?');
        $stmt->bind_param('i', $idMetodo);
        $stmt->execute();
        $metodo = $stmt->get_result()->fetch_assoc();
        if ($metodo === null || ((int) $metodo['activo'] !== 1 && $idMetodo !== (int) $pago['id_metodo_pago'])) {
            errorFinanzas('El método de pago no está disponible.');
        }

        $stmt = $db->prepare(
            'SELECT id_pago, monto FROM postulantes_pago
             WHERE id_arreador_postulante = ?
             ORDER BY fecha, id_pago
             FOR UPDATE'
        );
        $stmt->bind_param('i', $idAsignacion);
        $stmt->execute();
        $pagos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $saldoCentavos = montoCentavos($pago['monto_total']);
        $saldos = [];
        foreach ($pagos as $fila) {
            $importe = (int) $fila['id_pago'] === $idPago ? $monto : $fila['monto'];
            $saldoCentavos -= montoCentavos($importe);
            if ($saldoCentavos < 0) {
                errorFinanzas('Con ese importe la suma de los pagos supera la tarifa del postulante.');
            }
            $saldos[(int) $fila['id_pago']] = number_format($saldoCentavos / 100, 2, '.', '');
        }

        $stmt = $db->prepare(
            'UPDATE postulantes_pago
             SET id_metodo_pago = ?, monto = ?, observacion = ?, modificado_por = ?, modificado_en = NOW()
             WHERE id_pago = ?'
        );
        $stmt->bind_param('issii', $idMetodo, $monto, $observacion, $actor, $idPago);
        $stmt->execute();

        $stmt = $db->prepare('UPDATE postulantes_pago SET saldo = ? WHERE id_pago = ?');
        foreach ($saldos as $id => $saldo) {
            $stmt->bind_param('si', $saldo, $id);
            $stmt->execute();
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    responderJson([
        'status' => 'ok',
        'id_arreador_postulante' => $idAsignacion,
        'saldo' => number_format($saldoCentavos / 100, 2, '.', ''),
    ]);
}

/**
 * Cambia la fecha del estudio (pasada o futura) y/o el convenio (escuela y
 * arreador) de un registro activo, en una sola operación. Conserva la hora del
 * registro, adapta los pagos a la tarifa nueva (ver más abajo), deja
 * constancia del cambio en las observaciones y renumera el orden por convenio y día.
 */
function reasignarRegistro(mysqli $db, array $identidad): void
{
    $id = enteroPositivo($_POST['id_arreador_postulante'] ?? 0, 'Registro no válido.');
    $idConvenio = enteroPositivo($_POST['id_arreador_escuela'] ?? 0, 'Seleccione escuela y arreador.');
    $fechaRecibida = trim((string) ($_POST['fecha'] ?? ''));
    $motivo = textoNullable(mb_substr((string) ($_POST['motivo'] ?? ''), 0, 500, 'UTF-8'));
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaRecibida);
    if ($fecha === false || $fecha->format('Y-m-d') !== $fechaRecibida
        || $fechaRecibida < '2000-01-01' || $fechaRecibida > '2200-12-31') {
        errorFinanzas('La fecha del estudio no es válida.');
    }

    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            'SELECT ap.id_arreador_postulante, ap.id_paciente, ap.id_arreador_escuela, ap.derivado_en,
                    DATE_FORMAT(ap.derivado_en, \'%Y-%m-%d\') AS fecha_actual, p.es_femenino,
                    a.nombre AS arreador, e.nombre AS escuela, ae.anio,
                    IF(p.es_femenino = 1, ae.monto_total_mujer, ae.monto_total_hombre) AS tarifa_actual
             FROM postulantes_arreador_postulante ap
             INNER JOIN pacientes p ON p.id_paciente = ap.id_paciente
             INNER JOIN postulantes_arreador_escuela ae ON ae.id_arreador_escuela = ap.id_arreador_escuela
             INNER JOIN postulantes_arreadores a ON a.id_arreador = ae.id_arreador
             INNER JOIN escuelas e ON e.id_escuela = ae.id_escuela
             WHERE ap.id_arreador_postulante = ? AND ap.activo = 1 AND p.activo = 1
             FOR UPDATE'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $registro = $stmt->get_result()->fetch_assoc();
        if ($registro === null) {
            errorFinanzas('No se encontró el registro activo del postulante.');
        }
        $mismoConvenio = (int) $registro['id_arreador_escuela'] === $idConvenio;

        // El convenio nuevo debe estar vigente, sea del año que sea (el actual se acepta tal cual).
        $stmt = $db->prepare(
            'SELECT ae.id_arreador_escuela, ae.anio, ae.activo AND a.activo AND e.activo AS disponible,
                    ae.monto_total_hombre, ae.monto_total_mujer, a.nombre AS arreador, e.nombre AS escuela
             FROM postulantes_arreador_escuela ae
             INNER JOIN postulantes_arreadores a ON a.id_arreador = ae.id_arreador
             INNER JOIN escuelas e ON e.id_escuela = ae.id_escuela
             WHERE ae.id_arreador_escuela = ?
             FOR UPDATE'
        );
        $stmt->bind_param('i', $idConvenio);
        $stmt->execute();
        $convenio = $stmt->get_result()->fetch_assoc();
        if ($convenio === null || (!$mismoConvenio && (int) $convenio['disponible'] !== 1)) {
            errorFinanzas('No hay un convenio vigente para esa escuela y arreador.');
        }
        if (!$mismoConvenio) {
            $stmt = $db->prepare(
                'SELECT 1 FROM postulantes_arreador_postulante
                 WHERE id_paciente = ? AND id_arreador_escuela = ? AND activo = 1'
            );
            $stmt->bind_param('ii', $registro['id_paciente'], $idConvenio);
            $stmt->execute();
            if ($stmt->get_result()->fetch_row() !== null) {
                errorFinanzas('El postulante ya tiene otro registro en ese convenio.');
            }
        }
        if ($mismoConvenio && $fechaRecibida === $registro['fecha_actual']) {
            errorFinanzas('No hay cambios para guardar.');
        }

        // Cambiar de convenio corrige un error de carga. Si la tarifa nueva es mayor,
        // los pagos no cambian y queda saldo pendiente por la diferencia. Si lo pagado
        // supera la tarifa nueva, se baja lo pagado hasta la tarifa: el saldo queda en
        // 0 sin saldo a favor del postulante. El ajuste queda en las observaciones.
        $tarifa = (int) $registro['es_femenino'] === 1 ? $convenio['monto_total_mujer'] : $convenio['monto_total_hombre'];
        $tarifaCentavos = montoCentavos($tarifa);
        $stmt = $db->prepare(
            'SELECT id_pago, monto FROM postulantes_pago
             WHERE id_arreador_postulante = ? ORDER BY fecha, id_pago FOR UPDATE'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $pagos = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $pago) {
            $pagos[(int) $pago['id_pago']] = montoCentavos($pago['monto']);
        }
        $pagadoCentavos = array_sum($pagos);
        $objetivoCentavos = $pagadoCentavos;
        if (!$mismoConvenio && $pagadoCentavos > $tarifaCentavos) {
            $objetivoCentavos = $tarifaCentavos;
        }
        $montosNuevos = $pagos;
        $diferencia = $objetivoCentavos - $pagadoCentavos;
        if ($diferencia < 0) {
            // Se descuenta desde el último pago hacia atrás.
            $restante = -$diferencia;
            foreach (array_reverse(array_keys($montosNuevos)) as $idPago) {
                $descuento = min($restante, $montosNuevos[$idPago]);
                $montosNuevos[$idPago] -= $descuento;
                $restante -= $descuento;
                if ($restante === 0) {
                    break;
                }
            }
        }
        $saldoCentavos = $tarifaCentavos;
        $saldos = [];
        foreach ($montosNuevos as $idPago => $montoCentavos) {
            $saldoCentavos -= $montoCentavos;
            $saldos[$idPago] = number_format(max($saldoCentavos, 0) / 100, 2, '.', '');
        }

        $cambios = [];
        if ($fechaRecibida !== $registro['fecha_actual']) {
            $cambios[] = 'fecha del estudio ' . $fecha->format('d/m/Y') . ' (antes '
                . DateTimeImmutable::createFromFormat('!Y-m-d', $registro['fecha_actual'])->format('d/m/Y') . ')';
        }
        if (!$mismoConvenio) {
            $cambios[] = 'convenio ' . $convenio['escuela'] . ' - ' . $convenio['arreador'] . ' ' . $convenio['anio']
                . ' (antes ' . $registro['escuela'] . ' - ' . $registro['arreador'] . ' ' . $registro['anio'] . ')';
        }
        $ajuste = '';
        if ($diferencia !== 0) {
            $gs = static fn(int $centavos): string => 'Gs. ' . number_format($centavos / 100, 0, ',', '.');
            $ajuste = ' Lo pagado superaba la tarifa nueva: los pagos bajan de ' . $gs($pagadoCentavos)
                . ' a ' . $gs($objetivoCentavos) . ' y el saldo queda en Gs. 0.';
        } elseif (!$mismoConvenio && $saldoCentavos > 0 && $tarifaCentavos > montoCentavos($registro['tarifa_actual'])) {
            $gs = static fn(int $centavos): string => 'Gs. ' . number_format($centavos / 100, 0, ',', '.');
            $ajuste = ' La tarifa nueva es mayor: queda un saldo pendiente de ' . $gs($saldoCentavos) . '.';
        }
        $texto = 'Cambio de ' . implode(' y ', $cambios) . '.' . $ajuste . ($motivo !== null ? ' Motivo: ' . $motivo : '');
        $comentario = json_encode(comentarioObservacion($texto, $identidad), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Se conserva la hora del registro para no alterar el orden dentro del día.
        $stmt = $db->prepare(
            'UPDATE postulantes_arreador_postulante
             SET id_arreador_escuela = ?,
                 derivado_en = CONCAT(?, \' \', DATE_FORMAT(derivado_en, \'%H:%i:%s\')),
                 observacion = JSON_ARRAY_APPEND(COALESCE(observacion, JSON_ARRAY()), \'$\', JSON_EXTRACT(?, \'$\'))
             WHERE id_arreador_postulante = ?'
        );
        $stmt->bind_param('issi', $idConvenio, $fechaRecibida, $comentario, $id);
        $stmt->execute();

        $stmt = $db->prepare('UPDATE postulantes_pago SET saldo = ? WHERE id_pago = ?');
        $ajustar = $db->prepare('UPDATE postulantes_pago SET monto = ?, modificado_por = ?, modificado_en = NOW() WHERE id_pago = ?');
        $actor = usuarioSesionId();
        foreach ($saldos as $idPago => $saldo) {
            $stmt->bind_param('si', $saldo, $idPago);
            $stmt->execute();
            if ($montosNuevos[$idPago] !== $pagos[$idPago]) {
                $monto = number_format($montosNuevos[$idPago] / 100, 2, '.', '');
                $ajustar->bind_param('sii', $monto, $actor, $idPago);
                $ajustar->execute();
            }
        }

        require_once __DIR__ . '/codigos_pacientes.php';
        recalcularOrdenPacientes($db);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    responderJson(['status' => 'ok', 'mensaje' => 'Registro actualizado: ' . implode(' y ', $cambios) . '.' . $ajuste]);
}

/**
 * Desactiva solo el registro del postulante (el paciente sigue activo). El
 * registro deja de aparecer en los módulos de postulantes, informes y totales, y
 * se renumera el orden de su convenio y día.
 */
function desactivarRegistro(mysqli $db): void
{
    $id = enteroPositivo($_POST['id_arreador_postulante'] ?? 0, 'Registro no válido.');
    $actor = usuarioSesionId();
    $stmt = $db->prepare(
        'UPDATE postulantes_arreador_postulante
         SET activo = 0, eliminado_en = NOW(), eliminado_por = ?
         WHERE id_arreador_postulante = ? AND activo = 1'
    );
    $stmt->bind_param('ii', $actor, $id);
    $stmt->execute();
    if ($stmt->affected_rows !== 1) {
        errorFinanzas('El registro no existe o ya estaba desactivado.');
    }
    require_once __DIR__ . '/codigos_pacientes.php';
    recalcularOrdenPacientes($db);
    responderJson(['status' => 'ok', 'mensaje' => 'Postulante desactivado.']);
}

/** Comentario con autor y fecha, en el mismo formato que las observaciones de atención. */
function comentarioObservacion(string $texto, array $identidad): array
{
    return [
        'id' => bin2hex(random_bytes(8)),
        'texto' => $texto,
        'id_usuario' => (int) $identidad['id_usuario'],
        'usuario' => (string) $identidad['nombre'],
        'fecha' => date(DATE_ATOM),
    ];
}

/** Comentarios del registro del postulante, del más antiguo al más nuevo. */
function listarObservacionesRegistro(mysqli $db): void
{
    $id = enteroPositivo($_GET['id'] ?? 0, 'Registro no válido.');
    $stmt = $db->prepare('SELECT observacion FROM postulantes_arreador_postulante WHERE id_arreador_postulante = ? AND activo = 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    if ($fila === null) {
        errorFinanzas('No se encontró el registro del postulante.');
    }
    $comentarios = json_decode((string) $fila['observacion'], true);
    responderJson(['status' => 'ok', 'comentarios' => is_array($comentarios) ? array_values($comentarios) : []]);
}

/** Agrega un comentario a nombre del usuario actual. Los anteriores no se modifican. */
function comentarRegistro(mysqli $db, array $identidad): void
{
    $id = enteroPositivo($_POST['id_arreador_postulante'] ?? 0, 'Registro no válido.');
    $texto = trim((string) ($_POST['texto'] ?? ''));
    if ($texto === '' || mb_strlen($texto, 'UTF-8') > 1500) {
        errorFinanzas('Escriba una observación de hasta 1500 caracteres.');
    }
    $comentario = json_encode(comentarioObservacion($texto, $identidad), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt = $db->prepare(
        'UPDATE postulantes_arreador_postulante
         SET observacion = JSON_ARRAY_APPEND(COALESCE(observacion, JSON_ARRAY()), \'$\', JSON_EXTRACT(?, \'$\'))
         WHERE id_arreador_postulante = ? AND activo = 1'
    );
    $stmt->bind_param('si', $comentario, $id);
    $stmt->execute();
    if ($stmt->affected_rows !== 1) {
        errorFinanzas('No se encontró el registro del postulante.');
    }
    responderJson(['status' => 'ok', 'mensaje' => 'Observación agregada.']);
}

function montoValido($valor, string $campo, bool $permiteCero = false): string
{
    $normalizado = preg_replace('/\s+/', '', trim((string) $valor));
    if (preg_match('/^\d{1,10}$/', $normalizado)) {
        $unidades = $normalizado;
    } elseif (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $normalizado)) {
        $unidades = str_replace('.', '', $normalizado);
    } elseif (preg_match('/^(\d{1,10})\.00$/', $normalizado, $partes)) {
        $unidades = $partes[1];
    } else {
        errorFinanzas("{$campo} debe ser un importe entero válido.");
    }
    $monto = number_format((int) $unidades, 2, '.', '');
    if ((!$permiteCero && montoCentavos($monto) <= 0) || ($permiteCero && montoCentavos($monto) < 0)) {
        errorFinanzas($permiteCero ? "{$campo} no puede ser negativa." : "{$campo} debe ser mayor que cero.");
    }
    return $monto;
}

function anioActualDb(mysqli $db): int
{
    return (int) $db->query('SELECT YEAR(CURDATE()) AS anio')->fetch_assoc()['anio'];
}

function fechaActualDb(mysqli $db): string
{
    return (string) $db->query("SELECT DATE_FORMAT(CURDATE(), '%Y-%m-%d') AS hoy")->fetch_assoc()['hoy'];
}

function montoCentavos($valor): int
{
    return (int) round(((float) $valor) * 100);
}

function enteroPositivo($valor, string $mensaje): int
{
    $id = (int) $valor;
    if ($id <= 0) {
        errorFinanzas($mensaje);
    }
    return $id;
}

function textoNullable($valor, bool $mayusculas = false): ?string
{
    $texto = trim((string) ($valor ?? ''));
    if ($texto === '') {
        return null;
    }
    return $mayusculas ? mb_strtoupper($texto, 'UTF-8') : $texto;
}

function errorFinanzas(string $mensaje): void
{
    responderJson(['status' => 'error', 'mensaje' => $mensaje], 400);
}
