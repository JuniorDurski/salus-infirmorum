<?php

/*
 * Atención médica: inicio y fin de la consulta, borradores y documentos clínicos.
 *
 * - Escribe solo el profesional responsable, tomado siempre de la sesión.
 * - Con la consulta finalizada, un documento se corrige únicamente como rectificación: exige
 *   motivo y deja la versión anterior en consultas_documentos_versiones.
 */

require_once __DIR__ . '/agendamientos_service.php';
require_once __DIR__ . '/consultorio_ficha_service.php';
require_once __DIR__ . '/consultorio_plantillas_service.php';

/* ---------- Acceso ---------- */

/** El historial médico es completo: incluye lo que atendieron otros profesionales. Escribir sigue siendo del responsable. */
function puedeVerConsultasDe(array $identidad, int $idProfesional): bool
{
    return tienePermiso($identidad, 'historial_medico.ver')
        || (tienePermiso($identidad, 'consultorio.atender') && (int) $identidad['id_usuario'] === $idProfesional);
}

function sqlConsultas(): string
{
    return "SELECT c.id_consulta, c.id_agendamiento, c.id_paciente, c.id_profesional, c.iniciada_en, c.finalizada_en,
                   a.llegada_en, a.fecha AS fecha_agendada, TIME_FORMAT(a.hora, '%H:%i') AS hora_agendada, a.entrada_directa,
                   u.nombre AS profesional, t.abreviatura AS titulo_abreviatura, e.nombre AS especialidad,
                   p.nombre AS paciente
            FROM consultas c
            INNER JOIN agendamientos a ON a.id_agendamiento = c.id_agendamiento
            INNER JOIN pacientes p ON p.id_paciente = c.id_paciente
            INNER JOIN usuarios u ON u.id_usuario = c.id_profesional
            LEFT JOIN usuario_configuraciones uc ON uc.id_usuario = c.id_profesional
            LEFT JOIN titulos t ON t.id_titulo = uc.id_titulo
            LEFT JOIN especialidades e ON e.id_especialidad = uc.id_especialidad";
}

/** Consulta que la persona puede ver. */
function consultaVisible(mysqli $db, array $identidad, int $id): array
{
    $consulta = consultarFila($db, sqlConsultas() . ' WHERE c.id_consulta = ?', [$id]);
    if ($consulta === null || !puedeVerConsultasDe($identidad, (int) $consulta['id_profesional'])) {
        throw new ErrorConsultorio('La consulta no existe o no tiene acceso a ella.', 404);
    }
    return $consulta;
}

/** Consulta propia, para escribir en ella. Con $bloquear, dentro de una transacción. */
function consultaPropia(mysqli $db, array $identidad, int $id, bool $bloquear = false): array
{
    if ($bloquear) $db->execute_query('SELECT 1 FROM consultas WHERE id_consulta = ? FOR UPDATE', [$id]);
    $consulta = consultaVisible($db, $identidad, $id);
    if ((int) $consulta['id_profesional'] !== (int) $identidad['id_usuario']) {
        throw new ErrorConsultorio('Solo el profesional responsable puede modificar esta consulta.', 403);
    }
    return $consulta;
}

function exigirConsultaEnCurso(array $consulta): void
{
    if ($consulta['finalizada_en'] !== null) {
        throw new ErrorConsultorio('La consulta ya fue finalizada.', 409, ['codigo' => 'FINALIZADA']);
    }
}

/* ---------- Datos que se copian en cada documento ---------- */

function datosPacienteDocumento(mysqli $db, array $consulta): array
{
    $p = consultarFila($db, 'SELECT nombre, documento, fecha_nacimiento, es_femenino, telefono, direccion FROM pacientes WHERE id_paciente = ?', [$consulta['id_paciente']]);
    return [
        'nombre' => $p['nombre'], 'documento' => $p['documento'], 'fecha_nacimiento' => $p['fecha_nacimiento'],
        // La edad es la del día de la consulta, no la del día de la impresión.
        'edad' => edadEnTexto($p['fecha_nacimiento'], substr($consulta['iniciada_en'], 0, 10)),
        'sexo' => (int) $p['es_femenino'] === 1 ? 'Femenino' : 'Masculino',
        'telefono' => $p['telefono'] ?? '', 'direccion' => $p['direccion'] ?? '',
    ];
}

function datosProfesionalDocumento(mysqli $db, int $idProfesional): array
{
    $p = profesionalConsultorio($db, $idProfesional)
        ?? throw new ErrorConsultorio('Su usuario no está habilitado para atender. Consulte con administración.', 403);
    return [
        'id' => (int) $p['id_profesional'], 'nombre' => $p['nombre'], 'titulo' => $p['titulo'] ?? '',
        'titulo_abreviatura' => $p['titulo_abreviatura'] ?? '', 'especialidad' => $p['especialidad'] ?? '',
        'registro' => $p['registro'] ?? '',
    ];
}

/* ---------- Listado del día ---------- */

/** Confirmados de hoy, propios o sin asignar, y la consulta en curso aunque se haya iniciado otro día. */
function pacientesDelDia(mysqli $db, int $idProfesional): array
{
    $filas = consultarFilas(
        $db,
        sqlAgendamientos() . " WHERE (a.id_profesional = ? AND es.codigo = 'ATENDIENDO')
            OR ((a.id_profesional = ? OR a.id_profesional IS NULL) AND es.codigo = 'CONFIRMADO' AND a.fecha = ?)
            ORDER BY es.codigo = 'ATENDIENDO' DESC, a.hora, a.id_agendamiento",
        [$idProfesional, $idProfesional, date('Y-m-d')]
    );
    $consultas = array_column(consultarFilas(
        $db,
        sqlConsultas() . ' WHERE c.id_profesional = ? AND c.finalizada_en IS NULL',
        [$idProfesional]
    ), null, 'id_agendamiento');

    return array_map(static function (array $fila) use ($db, $consultas): array {
        $consulta = $consultas[$fila['id_agendamiento']] ?? null;
        return [
            'id_agendamiento' => (int) $fila['id_agendamiento'], 'id_paciente' => (int) $fila['id_paciente'],
            'paciente' => $fila['paciente'], 'documento' => $fila['documento'], 'edad' => edadEnTexto($fila['fecha_nacimiento']),
            'fecha' => $fila['fecha'], 'hora' => $fila['hora'], 'llegada' => $fila['llegada'],
            'sin_asignar' => $fila['id_profesional'] === null,
            'entrada_directa' => (bool) $fila['entrada_directa'], 'observaciones' => $fila['observaciones'],
            'estado' => $fila['estado'], 'estado_codigo' => $fila['estado_codigo'], 'estado_color' => $fila['estado_color'],
            'consulta' => $consulta === null ? null : resumenConsulta($db, $consulta),
        ];
    }, $filas);
}

/** Documentos emitidos y borrador pendiente de una consulta. */
function resumenConsulta(mysqli $db, array $consulta): array
{
    $id = (int) $consulta['id_consulta'];
    return [
        'id_consulta' => $id,
        'iniciada' => substr($consulta['iniciada_en'], 11, 5),
        'iniciada_fecha' => fechaPantalla($consulta['iniciada_en']),
        'finalizada' => $consulta['finalizada_en'] !== null,
        'borrador' => borradorPendiente($db, $id) !== null,
        'documentos' => documentosDeConsultas($db, [$id])[$id] ?? [],
    ];
}

/** Documentos agrupados por consulta, sin su contenido: ficha, certificados y recetas. */
function documentosDeConsultas(mysqli $db, array $ids): array
{
    if ($ids === []) return [];
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $grupos = [];
    foreach (consultarFilas(
        $db,
        "SELECT id_documento, id_consulta, tipo, titulo, fecha_emision, version, actualizado_en, rectificado_en, anulado_en, motivo_anulacion
         FROM consultas_documentos WHERE id_consulta IN ({$marcas}) ORDER BY tipo, id_documento",
        $ids
    ) as $d) {
        $grupos[(int) $d['id_consulta']][] = [
            'id_documento' => (int) $d['id_documento'], 'tipo' => $d['tipo'], 'titulo' => $d['titulo'],
            'fecha' => fechaPantalla($d['fecha_emision']), 'version' => (int) $d['version'],
            'actualizado' => date('d/m/Y H:i', strtotime($d['actualizado_en'])),
            'rectificado' => $d['rectificado_en'] !== null, 'anulado' => $d['anulado_en'] !== null,
            'motivo_anulacion' => $d['motivo_anulacion'],
        ];
    }
    return $grupos;
}

/* ---------- Inicio ---------- */

/**
 * Crea la consulta o recupera la que ya estaba en curso para ese agendamiento. Uno sin
 * profesional queda asignado a quien lo inicia; el bloqueo evita que lo tomen dos.
 */
function iniciarAtencion(mysqli $db, array $identidad, int $idAgendamiento): int
{
    $idProfesional = (int) $identidad['id_usuario'];
    exigirProfesionalConsultorio($db, $idProfesional);
    try {
        return enTransaccion($db, static function () use ($db, $idAgendamiento, $idProfesional): int {
            $agendamiento = bloquearAgendamiento($db, $idAgendamiento);
            if ($agendamiento['id_profesional'] !== null && (int) $agendamiento['id_profesional'] !== $idProfesional) {
                throw new ErrorConsultorio('El paciente está asignado a otro profesional.', 403);
            }
            $enCurso = consultarFila($db, sqlConsultas() . ' WHERE c.id_profesional = ? AND c.finalizada_en IS NULL', [$idProfesional]);
            if ($enCurso !== null) {
                if ((int) $enCurso['id_agendamiento'] === $idAgendamiento) return (int) $enCurso['id_consulta'];
                throw new ErrorConsultorio("Tiene una consulta en curso con {$enCurso['paciente']}. Finalícela antes de atender a otro paciente.", 409, ['codigo' => 'EN_CURSO']);
            }
            if ($agendamiento['estado_codigo'] === 'CONFIRMADO' && $agendamiento['fecha'] !== date('Y-m-d')) {
                throw new ErrorConsultorio('Solo se atienden agendamientos del día actual.', 409);
            }
            avanzarEstadoConsultorio($db, $agendamiento, 'ATENDIENDO', ['id_profesional' => $idProfesional]);
            $db->execute_query(
                'INSERT INTO consultas (id_agendamiento, id_paciente, id_profesional, iniciada_en) VALUES (?, ?, ?, ?)',
                [$idAgendamiento, $agendamiento['id_paciente'], $idProfesional, date('Y-m-d H:i:s')]
            );
            $id = (int) $db->insert_id;
            registrarAuditoria($db, 'CONSULTORIO', 'consultas', 'INICIAR', $id, null, [
                'id_agendamiento' => $idAgendamiento, 'id_paciente' => (int) $agendamiento['id_paciente'],
            ]);
            return $id;
        });
    } catch (mysqli_sql_exception $e) {
        // Dos ventanas iniciaron a la vez: la clave única deja pasar una sola.
        if ($e->getCode() === 1062) throw new ErrorConsultorio('Ya tiene una consulta en curso. Actualice la página.', 409, ['codigo' => 'EN_CURSO']);
        throw $e;
    }
}

/* ---------- Ficha médica y borrador ---------- */

function documentoFicha(mysqli $db, int $idConsulta): ?array
{
    return decodificarDocumento(consultarFila($db, "SELECT * FROM consultas_documentos WHERE id_consulta = ? AND tipo = 'FICHA'", [$idConsulta]));
}

function decodificarDocumento(?array $fila): ?array
{
    if ($fila === null) return null;
    foreach (['contenido', 'paciente_datos', 'profesional_datos'] as $campo) {
        $fila[$campo] = json_decode($fila[$campo], true, 64, JSON_THROW_ON_ERROR);
    }
    return $fila;
}

/** Borrador con cambios que todavía no están en la ficha guardada, o null. */
function borradorPendiente(mysqli $db, int $idConsulta): ?array
{
    $borrador = consultarFila($db, 'SELECT * FROM consultas_borradores WHERE id_consulta = ?', [$idConsulta]);
    if ($borrador === null) return null;
    $borrador['contenido'] = json_decode($borrador['contenido'], true, 64, JSON_THROW_ON_ERROR);
    $ficha = documentoFicha($db, $idConsulta);
    if ($ficha === null) return fichaVacia($borrador['contenido']) ? null : $borrador;
    return jsonGuardar($ficha['contenido']) === jsonGuardar($borrador['contenido']) ? null : $borrador;
}

/** Todo lo que necesita la pantalla de la ficha. El borrador tiene prioridad sobre lo guardado. */
function abrirFicha(mysqli $db, array $identidad, int $idConsulta): array
{
    $consulta = consultaVisible($db, $identidad, $idConsulta);
    $esPropia = (int) $consulta['id_profesional'] === (int) $identidad['id_usuario'];
    $enCurso = $consulta['finalizada_en'] === null;
    $ficha = documentoFicha($db, $idConsulta);
    $borrador = $esPropia && $enCurso ? consultarFila($db, 'SELECT * FROM consultas_borradores WHERE id_consulta = ?', [$idConsulta]) : null;
    $pendiente = $borrador !== null && borradorPendiente($db, $idConsulta) !== null;
    if (!$esPropia || !$enCurso) registrarAuditoria($db, 'CONSULTORIO', 'consultas', 'VER_FICHA', $idConsulta);

    return [
        'status' => 'ok',
        'consulta' => ['id_consulta' => $idConsulta, 'fecha' => fechaPantalla($consulta['iniciada_en']), 'hora' => substr($consulta['iniciada_en'], 11, 5), 'finalizada' => !$enCurso],
        'paciente' => $ficha !== null && !$enCurso ? $ficha['paciente_datos'] : datosPacienteDocumento($db, $consulta),
        'profesional' => $ficha !== null && !$enCurso ? $ficha['profesional_datos'] : (profesionalConsultorio($db, (int) $consulta['id_profesional']) ?? ['nombre' => $consulta['profesional']]),
        'contenido' => $pendiente ? json_decode($borrador['contenido'], true) : ($ficha['contenido'] ?? plantillaFicha()),
        'id_documento' => $ficha === null ? null : (int) $ficha['id_documento'],
        'version' => (int) ($ficha['version'] ?? 0),
        'revision' => (int) ($borrador['revision'] ?? 0),
        'es_borrador' => $pendiente,
        'editable' => $esPropia && $enCurso,
        'rectificable' => $esPropia && !$enCurso && $ficha !== null && tienePermiso($identidad, 'consultorio.rectificar'),
    ];
}

/** Guardado automático. Si la ficha está abierta en otra ventana que ya escribió, avisa y no la pisa. */
function guardarBorrador(mysqli $db, array $identidad, int $idConsulta): array
{
    $ventana = uuidRecibido('ventana');
    $recibido = jsonRecibido('contenido');
    $revision = (int) ($_POST['revision'] ?? 0);
    $versionBase = (int) ($_POST['version'] ?? 0);

    return enTransaccion($db, static function () use ($db, $identidad, $idConsulta, $ventana, $recibido, $revision, $versionBase): array {
        $consulta = consultaPropia($db, $identidad, $idConsulta, true);
        exigirConsultaEnCurso($consulta);
        $ficha = documentoFicha($db, $idConsulta);
        $borrador = consultarFila($db, 'SELECT revision, ventana FROM consultas_borradores WHERE id_consulta = ?', [$idConsulta]);
        $otraVentana = $borrador !== null && $borrador['ventana'] !== $ventana && (int) $borrador['revision'] !== $revision;
        if ($otraVentana || $versionBase !== (int) ($ficha['version'] ?? 0)) {
            throw new ErrorConsultorio('La ficha se modificó en otra ventana. Recargue la página para ver la última versión.', 409, ['codigo' => 'OTRA_VENTANA']);
        }
        $contenido = jsonGuardar(normalizarFicha($recibido, $ficha['contenido'] ?? plantillaFicha(), false));
        $nueva = (int) ($borrador['revision'] ?? 0) + 1;
        $db->execute_query(
            'INSERT INTO consultas_borradores (id_consulta, id_profesional, contenido, version_base, revision, ventana)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE contenido = VALUES(contenido), version_base = VALUES(version_base),
                revision = VALUES(revision), ventana = VALUES(ventana), actualizado_en = CURRENT_TIMESTAMP',
            [$idConsulta, (int) $identidad['id_usuario'], $contenido, $versionBase, $nueva, $ventana]
        );
        return ['status' => 'ok', 'revision' => $nueva, 'hora' => date('H:i')];
    });
}

/**
 * Guardar o Imprimir la ficha. Al guardar se borra el borrador, ya confirmado; al imprimir
 * queda, apuntando a la nueva versión, porque el profesional sigue en la página.
 */
function guardarFicha(mysqli $db, array $identidad, int $idConsulta): array
{
    $recibido = jsonRecibido('contenido');
    $conservarBorrador = ($_POST['conservar_borrador'] ?? '') === '1';
    return enTransaccion($db, static function () use ($db, $identidad, $idConsulta, $recibido, $conservarBorrador): array {
        $consulta = consultaPropia($db, $identidad, $idConsulta, true);
        $actual = documentoFicha($db, $idConsulta);
        $contenido = normalizarFicha($recibido, $actual['contenido'] ?? plantillaFicha(), true);
        $documento = guardarDocumento($db, $identidad, $consulta, 'FICHA', 'Ficha médica', $contenido, $actual);
        if ($conservarBorrador) {
            $db->execute_query('UPDATE consultas_borradores SET contenido = ?, version_base = ? WHERE id_consulta = ?', [jsonGuardar($contenido), $documento['version'], $idConsulta]);
        } else {
            $db->execute_query('DELETE FROM consultas_borradores WHERE id_consulta = ?', [$idConsulta]);
        }
        return ['status' => 'ok', 'contenido' => $contenido] + $documento;
    });
}

/* ---------- Certificados y recetas ---------- */

function guardarCertificadoConsulta(mysqli $db, array $identidad, int $idConsulta): array
{
    $recibido = jsonRecibido('contenido');
    return enTransaccion($db, static function () use ($db, $identidad, $idConsulta, $recibido): array {
        $consulta = consultaPropia($db, $identidad, $idConsulta, true);
        $actual = documentoRecibido($db, $idConsulta, 'CERTIFICADO');
        $plantilla = $actual === null
            ? plantillaCertificado($db, (int) ($_POST['id_plantilla'] ?? 0), true)
            : plantillaDeDocumento($actual);
        $contenido = contenidoCertificado($plantilla, $recibido, variablesDeConsulta($db, $consulta, $actual));
        return ['status' => 'ok'] + guardarDocumento($db, $identidad, $consulta, 'CERTIFICADO', $plantilla['titulo'], $contenido, $actual, (int) $plantilla['id_plantilla']);
    });
}

function guardarRecetaConsulta(mysqli $db, array $identidad, int $idConsulta): array
{
    $contenido = contenidoReceta(jsonRecibido('contenido'));
    $emision = (string) ($_POST['fecha_emision'] ?? '');
    return enTransaccion($db, static function () use ($db, $identidad, $idConsulta, $contenido, $emision): array {
        $consulta = consultaPropia($db, $identidad, $idConsulta, true);
        $actual = documentoRecibido($db, $idConsulta, 'RECETA');
        $vigente = $actual['fecha_emision'] ?? date('Y-m-d');
        if ($emision !== '' && $emision !== $vigente) exigirFechaRecetaEditable($identidad, $emision);
        return ['status' => 'ok'] + guardarDocumento($db, $identidad, $consulta, 'RECETA', 'Receta médica', $contenido, $actual, null, $emision ?: $vigente);
    });
}

function exigirFechaRecetaEditable(array $identidad, string $fecha): void
{
    if (!tienePermiso($identidad, 'consultorio.recetas.fecha')) {
        throw new ErrorConsultorio('No tiene permiso para cambiar la fecha de emisión.', 403);
    }
    if (!esFechaIso($fecha) || abs(strtotime($fecha) - time()) > 366 * 86400) {
        throw new ErrorConsultorio('La fecha de emisión no es válida.');
    }
}

/** Vista previa con el mismo diseño del PDF, sin guardar nada. */
function vistaPreviaDocumento(mysqli $db, array $identidad, int $idConsulta): array
{
    $consulta = consultaPropia($db, $identidad, $idConsulta);
    $recibido = jsonRecibido('contenido');
    $tipo = (string) ($_POST['tipo'] ?? '');
    $actual = documentoRecibido($db, $idConsulta, $tipo);
    if ($tipo === 'CERTIFICADO') {
        $plantilla = $actual === null ? plantillaCertificado($db, (int) ($_POST['id_plantilla'] ?? 0), true) : plantillaDeDocumento($actual);
        $titulo = $plantilla['titulo'];
        $contenido = contenidoCertificado($plantilla, $recibido, variablesDeConsulta($db, $consulta, $actual), false);
    } else {
        $titulo = 'Receta médica';
        $contenido = contenidoReceta($recibido, false);
    }
    $emision = (string) ($_POST['fecha_emision'] ?? '');
    return [
        'tipo' => $tipo, 'titulo' => $titulo, 'contenido' => $contenido,
        'paciente_datos' => datosPacienteDocumento($db, $consulta),
        'profesional_datos' => datosProfesionalDocumento($db, (int) $consulta['id_profesional']),
        'fecha_emision' => esFechaIso($emision) ? $emision : ($actual['fecha_emision'] ?? date('Y-m-d')),
        'version' => 1, 'rectificado_en' => null, 'anulado_en' => null,
    ];
}

/** Datos automáticos. Al volver a guardar un certificado se respeta su fecha de emisión original. */
function variablesDeConsulta(mysqli $db, array $consulta, ?array $documento = null): array
{
    return variablesConsulta(
        $db,
        $consulta,
        datosPacienteDocumento($db, $consulta),
        datosProfesionalDocumento($db, (int) $consulta['id_profesional']),
        $documento['fecha_emision'] ?? date('Y-m-d')
    );
}

/** El certificado se vuelve a editar con la plantilla que usó, no con la actual. */
function plantillaDeDocumento(array $documento): array
{
    $usada = $documento['contenido']['plantilla'];
    return ['id_plantilla' => $usada['id'], 'nombre' => $usada['nombre'], 'titulo' => $usada['titulo'], 'version' => $usada['version'], 'estructura' => $usada['estructura']];
}

/** Documento que se está editando: por su id o, si la respuesta anterior se perdió, por su token. */
function documentoRecibido(mysqli $db, int $idConsulta, string $tipo): ?array
{
    if (!in_array($tipo, ['CERTIFICADO', 'RECETA'], true)) throw new ErrorConsultorio('El tipo de documento no es válido.', 400);
    $id = (int) ($_POST['id_documento'] ?? 0);
    if ($id > 0) {
        return decodificarDocumento(consultarFila($db, 'SELECT * FROM consultas_documentos WHERE id_documento = ? AND id_consulta = ? AND tipo = ?', [$id, $idConsulta, $tipo]))
            ?? throw new ErrorConsultorio('El documento no existe.', 404);
    }
    return decodificarDocumento(consultarFila($db, 'SELECT * FROM consultas_documentos WHERE token = ? AND id_consulta = ? AND tipo = ?', [uuidRecibido('token'), $idConsulta, $tipo]));
}

/**
 * Guarda el documento y su versión. Si nada cambió no crea una versión nueva: imprimir varias
 * veces no genera duplicados. Se llama dentro de la transacción, con la consulta bloqueada.
 */
function guardarDocumento(
    mysqli $db,
    array $identidad,
    array $consulta,
    string $tipo,
    string $titulo,
    array $contenido,
    ?array $actual,
    ?int $idPlantilla = null,
    ?string $emision = null,
    ?int $versionVista = null
): array {
    $finalizada = $consulta['finalizada_en'] !== null;
    $motivo = null;
    if ($finalizada) {
        if ($actual === null) throw new ErrorConsultorio('La consulta ya fue finalizada: no admite documentos nuevos.', 409, ['codigo' => 'FINALIZADA']);
        if (!tienePermiso($identidad, 'consultorio.rectificar')) throw new ErrorConsultorio('No tiene permiso para rectificar consultas finalizadas.', 403);
        $motivo = textoLimitado($_POST['motivo'] ?? '', 500, 'Motivo');
        if (mb_strlen($motivo) < 5) throw new ErrorConsultorio('Escriba el motivo de la rectificación.', 422, ['campo' => 'motivo']);
    }
    if ($actual !== null && $actual['anulado_en'] !== null) throw new ErrorConsultorio('El documento está anulado.', 409);

    $profesional = datosProfesionalDocumento($db, (int) $consulta['id_profesional']);
    if ($tipo !== 'FICHA' && $profesional['registro'] === '') {
        throw new ErrorConsultorio('Cargue su número de registro profesional en Mi perfil para emitir documentos.', 422, ['codigo' => 'SIN_REGISTRO']);
    }
    $contenidoJson = jsonGuardar($contenido);
    $pacienteJson = jsonGuardar(datosPacienteDocumento($db, $consulta));
    $profesionalJson = jsonGuardar($profesional);
    $emision ??= $actual['fecha_emision'] ?? date('Y-m-d');
    $actor = (int) $identidad['id_usuario'];

    if ($actual !== null) {
        $id = (int) $actual['id_documento'];
        // Se comparan ya decodificados: un objeto vacío y una lista vacía son lo mismo.
        $igual = jsonGuardar(json_decode($contenidoJson, true)) === jsonGuardar($actual['contenido']) && $emision === $actual['fecha_emision'];
        if ($igual && ($finalizada || ($pacienteJson === jsonGuardar($actual['paciente_datos']) && $profesionalJson === jsonGuardar($actual['profesional_datos'])))) {
            if ($finalizada) throw new ErrorConsultorio('No hay cambios para rectificar.');
            return ['id_documento' => $id, 'version' => (int) $actual['version'], 'cambios' => false];
        }
        if (($versionVista ?? (int) ($_POST['version'] ?? 0)) !== (int) $actual['version']) {
            throw new ErrorConsultorio('El documento se modificó en otra ventana. Vuelva a abrirlo para ver la última versión.', 409, ['codigo' => 'OTRA_VENTANA']);
        }
        $version = (int) $actual['version'] + 1;
        $db->execute_query(
            'UPDATE consultas_documentos SET titulo = ?, contenido = ?, paciente_datos = ?, profesional_datos = ?, fecha_emision = ?,
                    version = ?, actualizado_por = ?, actualizado_en = NOW(), rectificado_en = IF(? = 1, NOW(), rectificado_en)
             WHERE id_documento = ?',
            [$titulo, $contenidoJson, $pacienteJson, $profesionalJson, $emision, $version, $actor, (int) $finalizada, $id]
        );
    } else {
        $version = 1;
        $token = $tipo === 'FICHA' ? sprintf('00000000-0000-0000-0000-%012d', (int) $consulta['id_consulta']) : uuidRecibido('token');
        $db->execute_query(
            'INSERT INTO consultas_documentos (id_consulta, tipo, id_plantilla, titulo, contenido, paciente_datos, profesional_datos,
                    fecha_emision, version, token, creado_por, actualizado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)',
            [$consulta['id_consulta'], $tipo, $idPlantilla, $titulo, $contenidoJson, $pacienteJson, $profesionalJson, $emision, $token, $actor, $actor]
        );
        $id = (int) $db->insert_id;
    }
    $db->execute_query(
        'INSERT INTO consultas_documentos_versiones (id_documento, version, contenido, paciente_datos, profesional_datos,
                fecha_emision, es_rectificacion, motivo, guardado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$id, $version, $contenidoJson, $pacienteJson, $profesionalJson, $emision, (int) $finalizada, $motivo, $actor]
    );
    // En la auditoría va qué se hizo, no el contenido clínico: ese queda en la versión.
    registrarAuditoria($db, 'CONSULTORIO', 'consultas_documentos', $finalizada ? 'RECTIFICAR' : ($version === 1 ? 'EMITIR' : 'MODIFICAR'), $id,
        $version === 1 ? null : ['version' => $version - 1, 'fecha_emision' => $actual['fecha_emision']],
        ['version' => $version, 'fecha_emision' => $emision],
        ['id_consulta' => (int) $consulta['id_consulta'], 'tipo' => $tipo, 'titulo' => $titulo] + ($motivo === null ? [] : ['motivo' => $motivo]));
    return ['id_documento' => $id, 'version' => $version, 'cambios' => true];
}

/** Un documento emitido por error se anula: sigue en el historial, marcado. */
function anularDocumento(mysqli $db, array $identidad, int $idDocumento): void
{
    $motivo = textoLimitado($_POST['motivo'] ?? '', 250, 'Motivo');
    if (mb_strlen($motivo) < 5) throw new ErrorConsultorio('Escriba el motivo de la anulación.');
    enTransaccion($db, static function () use ($db, $identidad, $idDocumento, $motivo): void {
        $documento = documentoVisible($db, $identidad, $idDocumento);
        $consulta = consultaPropia($db, $identidad, (int) $documento['id_consulta'], true);
        if ($documento['tipo'] === 'FICHA') throw new ErrorConsultorio('La ficha médica no se anula: se corrige.');
        if ($consulta['finalizada_en'] !== null && !tienePermiso($identidad, 'consultorio.rectificar')) {
            throw new ErrorConsultorio('No tiene permiso para rectificar consultas finalizadas.', 403);
        }
        $db->execute_query(
            'UPDATE consultas_documentos SET anulado_en = NOW(), anulado_por = ?, motivo_anulacion = ? WHERE id_documento = ? AND anulado_en IS NULL',
            [(int) $identidad['id_usuario'], $motivo, $idDocumento]
        );
        if ($db->affected_rows === 0) throw new ErrorConsultorio('El documento ya estaba anulado.', 409);
        registrarAuditoria($db, 'CONSULTORIO', 'consultas_documentos', 'ANULAR', $idDocumento, null, ['motivo' => $motivo], ['id_consulta' => (int) $consulta['id_consulta'], 'tipo' => $documento['tipo']]);
    });
}

/** Con el permiso: en las recetas propias, o en las de cualquiera si además ve las consultas de todos. */
function puedeCambiarFechaReceta(array $identidad, int $idProfesional): bool
{
    return tienePermiso($identidad, 'consultorio.recetas.fecha')
        && ((int) $identidad['id_usuario'] === $idProfesional || tienePermiso($identidad, 'consultorio.ver_todos'));
}

/** Cambio administrativo de la fecha de una receta ya emitida (permiso consultorio.recetas.fecha). */
function cambiarFechaReceta(mysqli $db, array $identidad, int $idDocumento): void
{
    $fecha = (string) ($_POST['fecha_emision'] ?? '');
    exigirFechaRecetaEditable($identidad, $fecha);
    enTransaccion($db, static function () use ($db, $identidad, $idDocumento, $fecha): void {
        $db->execute_query('SELECT 1 FROM consultas_documentos WHERE id_documento = ? FOR UPDATE', [$idDocumento]);
        $documento = documentoVisible($db, $identidad, $idDocumento);
        $consulta = consultaVisible($db, $identidad, (int) $documento['id_consulta']);
        if (!puedeCambiarFechaReceta($identidad, (int) $consulta['id_profesional'])) throw new ErrorConsultorio('La receta es de otro profesional.', 403);
        if ($documento['tipo'] !== 'RECETA' || $documento['anulado_en'] !== null) throw new ErrorConsultorio('Solo se cambia la fecha de recetas vigentes.');
        if ($documento['fecha_emision'] === $fecha) return;
        $version = (int) $documento['version'] + 1;
        $actor = (int) $identidad['id_usuario'];
        $motivo = 'Cambio de fecha de emisión';
        $db->execute_query('UPDATE consultas_documentos SET fecha_emision = ?, version = ?, actualizado_por = ?, actualizado_en = NOW() WHERE id_documento = ?', [$fecha, $version, $actor, $idDocumento]);
        $db->execute_query(
            'INSERT INTO consultas_documentos_versiones (id_documento, version, contenido, paciente_datos, profesional_datos, fecha_emision, es_rectificacion, motivo, guardado_por)
             SELECT id_documento, version, contenido, paciente_datos, profesional_datos, fecha_emision, 1, ?, ? FROM consultas_documentos WHERE id_documento = ?',
            [$motivo, $actor, $idDocumento]
        );
        registrarAuditoria($db, 'CONSULTORIO', 'consultas_documentos', 'CAMBIAR_FECHA', $idDocumento, ['fecha_emision' => $documento['fecha_emision']], ['fecha_emision' => $fecha], ['id_consulta' => (int) $documento['id_consulta'], 'tipo' => 'RECETA']);
    });
}

function documentoVisible(mysqli $db, array $identidad, int $id): array
{
    $documento = decodificarDocumento(consultarFila($db, 'SELECT * FROM consultas_documentos WHERE id_documento = ?', [$id]))
        ?? throw new ErrorConsultorio('El documento no existe o no tiene acceso a él.', 404);
    consultaVisible($db, $identidad, (int) $documento['id_consulta']);
    return $documento;
}

/* ---------- Fin ---------- */

/** Persiste lo pendiente, cierra la consulta y libera al profesional. Todo o nada. */
function finalizarConsulta(mysqli $db, array $identidad, int $idConsulta): void
{
    enTransaccion($db, static function () use ($db, $identidad, $idConsulta): void {
        $consulta = consultaPropia($db, $identidad, $idConsulta, true);
        exigirConsultaEnCurso($consulta);

        $pendiente = borradorPendiente($db, $idConsulta);
        $ficha = documentoFicha($db, $idConsulta);
        if ($pendiente !== null) {
            if ((int) $pendiente['version_base'] !== (int) ($ficha['version'] ?? 0)) {
                throw new ErrorConsultorio('El borrador de la ficha quedó desactualizado. Ábrala, revísela y guárdela antes de finalizar.', 409, ['codigo' => 'FICHA_PENDIENTE']);
            }
            try {
                $contenido = normalizarFicha($pendiente['contenido'], $ficha['contenido'] ?? plantillaFicha(), true);
            } catch (ErrorConsultorio $e) {
                throw new ErrorConsultorio('La ficha médica tiene cambios sin guardar: ' . $e->getMessage() . ' Ábrala y guárdela antes de finalizar.', 409, ['codigo' => 'FICHA_PENDIENTE']);
            }
            $ficha = guardarDocumento($db, $identidad, $consulta, 'FICHA', 'Ficha médica', $contenido, $ficha, versionVista: (int) ($ficha['version'] ?? 0));
        }
        if ($ficha === null && ($_POST['sin_ficha'] ?? '') !== '1') {
            throw new ErrorConsultorio('La consulta no tiene ficha médica.', 409, ['codigo' => 'SIN_FICHA']);
        }

        $ahora = date('Y-m-d H:i:s');
        $db->execute_query('UPDATE consultas SET finalizada_en = ?, finalizada_por = ? WHERE id_consulta = ?', [$ahora, (int) $identidad['id_usuario'], $idConsulta]);
        avanzarEstadoConsultorio($db, bloquearAgendamiento($db, (int) $consulta['id_agendamiento']), 'FINALIZADO');
        $db->execute_query('DELETE FROM consultas_borradores WHERE id_consulta = ?', [$idConsulta]);
        registrarAuditoria($db, 'CONSULTORIO', 'consultas', 'FINALIZAR', $idConsulta, ['finalizada_en' => null], ['finalizada_en' => $ahora], [
            'documentos' => count(documentosDeConsultas($db, [$idConsulta])[$idConsulta] ?? []),
        ]);
    });
}

/* ---------- Historial médico ---------- */

/** Consultas del paciente, de la más reciente a la más antigua, con sus documentos. */
function historialMedico(mysqli $db, array $identidad, int $idPaciente): array
{
    $paciente = consultarFila($db, 'SELECT id_paciente, nombre, documento, fecha_nacimiento, url_foto FROM pacientes WHERE id_paciente = ?', [$idPaciente])
        ?? throw new ErrorConsultorio('El paciente no existe.', 404);
    $paciente['edad'] = edadEnTexto($paciente['fecha_nacimiento']);
    $paciente['foto'] = direccionFotoPaciente($idPaciente, $paciente['url_foto']);
    $todas = consultarFilas($db, sqlConsultas() . ' WHERE c.id_paciente = ? ORDER BY c.iniciada_en DESC, c.id_consulta DESC', [$idPaciente]);
    $visibles = array_values(array_filter($todas, static fn(array $c): bool => puedeVerConsultasDe($identidad, (int) $c['id_profesional'])));
    $documentos = documentosDeConsultas($db, array_map('intval', array_column($visibles, 'id_consulta')));

    return [
        'paciente' => $paciente,
        'consultas' => array_map(static fn(array $c): array => [
            'id_consulta' => (int) $c['id_consulta'],
            'fecha' => fechaPantalla($c['iniciada_en']),
            'hora' => substr($c['iniciada_en'], 11, 5),
            'finalizada' => $c['finalizada_en'] !== null,
            'hora_fin' => $c['finalizada_en'] === null ? '' : substr($c['finalizada_en'], 11, 5),
            'profesional' => trim(($c['titulo_abreviatura'] ?? '') . ' ' . $c['profesional']),
            'especialidad' => $c['especialidad'] ?? '',
            'editable' => (int) $c['id_profesional'] === (int) $identidad['id_usuario']
                && tienePermiso($identidad, $c['finalizada_en'] === null ? 'consultorio.atender' : 'consultorio.rectificar'),
            'documentos' => $documentos[(int) $c['id_consulta']] ?? [],
        ], $visibles),
    ];
}

function versionesDocumento(mysqli $db, int $idDocumento): array
{
    return consultarFilas(
        $db,
        "SELECT v.version, v.es_rectificacion, v.motivo, DATE_FORMAT(v.guardado_en, '%d/%m/%Y %H:%i') AS guardado, u.nombre AS usuario
         FROM consultas_documentos_versiones v INNER JOIN usuarios u ON u.id_usuario = v.guardado_por
         WHERE v.id_documento = ? ORDER BY v.version DESC",
        [$idDocumento]
    );
}

/** El documento tal como quedó en una versión anterior. */
function documentoEnVersion(mysqli $db, array $documento, int $version): array
{
    $fila = decodificarDocumento(consultarFila(
        $db,
        'SELECT version, contenido, paciente_datos, profesional_datos, fecha_emision, es_rectificacion, guardado_en
         FROM consultas_documentos_versiones WHERE id_documento = ? AND version = ?',
        [$documento['id_documento'], $version]
    )) ?? throw new ErrorConsultorio('La versión no existe.', 404);
    return ['rectificado_en' => (int) $fila['es_rectificacion'] === 1 ? $fila['guardado_en'] : null] + $fila + $documento;
}
