<?php

/*
 * Reglas de los agendamientos: estados, transiciones, altas, cambios, llegadas e ingresos.
 *
 * Los estados se reconocen siempre por su código (agendamiento_estados.codigo). El
 * consultorio es el único que pasa a ATENDIENDO y FINALIZADO.
 */

require_once __DIR__ . '/consultorio_comun.php';
require_once __DIR__ . '/pacientes_service.php';

const DURACION_AGENDAMIENTO = 15;

/** Transiciones que se hacen desde la agenda. */
const TRANSICIONES_AGENDA = [
    'PENDIENTE' => ['CONFIRMADO', 'CANCELADO'],
    'CONFIRMADO' => ['CANCELADO'],
    'ATENDIENDO' => [],
    'FINALIZADO' => [],
    'CANCELADO' => [],
];

/** Transiciones exclusivas de la atención médica. */
const TRANSICIONES_CONSULTORIO = [
    'CONFIRMADO' => ['ATENDIENDO'],
    'ATENDIENDO' => ['FINALIZADO'],
];

/** Estados en los que el agendamiento ocupa el horario del profesional. */
const ESTADOS_QUE_OCUPAN = "'PENDIENTE', 'CONFIRMADO', 'ATENDIENDO'";

/** Sin permiso para la agenda de todos, cada persona ve y agenda solamente lo suyo. */
function soloAgendaPropia(array $identidad): bool
{
    return !tienePermiso($identidad, 'agendamientos.todos');
}

function estadosAgendamiento(mysqli $db): array
{
    $estados = [];
    foreach (consultarFilas($db, 'SELECT * FROM agendamiento_estados ORDER BY orden, nombre') as $estado) {
        $estados[$estado['codigo']] = $estado;
    }
    return $estados;
}

/**
 * ¿Se puede pasar de un estado a otro desde la agenda? Los estados que agregue la clínica
 * (p. ej. "No asistió") se alternan con Pendiente y Confirmado, y se pueden cancelar.
 */
function transicionAgendaPermitida(array $actual, array $nuevo): bool
{
    if ((int) $nuevo['activo'] !== 1 || $actual['codigo'] === $nuevo['codigo']) return false;
    $propioActual = (int) $actual['es_sistema'] !== 1;
    $propioNuevo = (int) $nuevo['es_sistema'] !== 1;
    if ($propioActual) return $propioNuevo || in_array($nuevo['codigo'], ['PENDIENTE', 'CONFIRMADO', 'CANCELADO'], true);
    if ($propioNuevo) return in_array($actual['codigo'], ['PENDIENTE', 'CONFIRMADO'], true);
    return in_array($nuevo['codigo'], TRANSICIONES_AGENDA[$actual['codigo']] ?? [], true);
}

/** Pendiente, Confirmado o un estado propio de la clínica: todavía se puede modificar. */
function agendamientoEditable(array $agendamiento): bool
{
    return in_array($agendamiento['estado_codigo'], ['PENDIENTE', 'CONFIRMADO'], true)
        || (int) $agendamiento['estado_sistema'] !== 1;
}

function sqlAgendamientos(): string
{
    return "SELECT a.id_agendamiento, a.id_paciente, a.id_profesional, a.fecha,
                   TIME_FORMAT(a.hora, '%H:%i') AS hora, a.duracion_min, a.observaciones,
                   a.entrada_directa, TIME_FORMAT(a.llegada_en, '%H:%i') AS llegada, a.llegada_en,
                   a.id_agendamiento_origen, a.motivo_cancelacion, a.version,
                   es.codigo AS estado_codigo, es.nombre AS estado, es.color AS estado_color,
                   es.es_sistema AS estado_sistema,
                   p.nombre AS paciente, p.documento, p.telefono, p.fecha_nacimiento, p.es_femenino,
                   COALESCE(u.nombre, 'Sin asignar') AS profesional, esp.nombre AS especialidad,
                   DATE_FORMAT(a.creado_en, '%d/%m/%Y %H:%i') AS creado_en, cr.nombre AS creado_por,
                   DATE_FORMAT(a.actualizado_en, '%d/%m/%Y %H:%i') AS actualizado_en, ac.nombre AS actualizado_por,
                   (SELECT n.id_agendamiento FROM agendamientos n
                     WHERE n.id_agendamiento_origen = a.id_agendamiento) AS id_reagendado
            FROM agendamientos a
            INNER JOIN agendamiento_estados es ON es.id_estado = a.id_estado
            INNER JOIN pacientes p ON p.id_paciente = a.id_paciente
            LEFT JOIN usuarios u ON u.id_usuario = a.id_profesional
            LEFT JOIN usuario_configuraciones uc ON uc.id_usuario = a.id_profesional
            LEFT JOIN especialidades esp ON esp.id_especialidad = uc.id_especialidad
            LEFT JOIN usuarios cr ON cr.id_usuario = a.creado_por
            LEFT JOIN usuarios ac ON ac.id_usuario = a.actualizado_por";
}

function obtenerAgendamiento(mysqli $db, int $id): array
{
    $fila = consultarFila($db, sqlAgendamientos() . ' WHERE a.id_agendamiento = ?', [$id])
        ?? throw new ErrorConsultorio('El agendamiento no existe.', 404);
    $fila['edad'] = edadEnTexto($fila['fecha_nacimiento']);
    $fila['editable'] = agendamientoEditable($fila);
    return $fila;
}

/** Bloquea el agendamiento dentro de la transacción y devuelve sus datos actuales. */
function bloquearAgendamiento(mysqli $db, int $id): array
{
    $db->execute_query('SELECT 1 FROM agendamientos WHERE id_agendamiento = ? FOR UPDATE', [$id]);
    return obtenerAgendamiento($db, $id);
}

/** Rechaza el cambio si otra persona modificó el agendamiento desde que se abrió. */
function exigirVersionAgendamiento(array $agendamiento): void
{
    if ((int) ($_POST['version'] ?? 0) !== (int) $agendamiento['version']) {
        throw new ErrorConsultorio('Otra persona modificó este agendamiento. Se actualizaron los datos: revíselos e intente de nuevo.', 409, ['codigo' => 'DESACTUALIZADO']);
    }
}

/**
 * Ordena las operaciones sobre la agenda de un profesional: evita dos altas simultáneas
 * iguales. Sin profesional, el orden lo da el paciente.
 */
function bloquearAgenda(mysqli $db, ?int $idProfesional, int $idPaciente): void
{
    if ($idProfesional !== null) $db->execute_query('SELECT 1 FROM usuarios WHERE id_usuario = ? FOR UPDATE', [$idProfesional]);
    else $db->execute_query('SELECT 1 FROM pacientes WHERE id_paciente = ? FOR UPDATE', [$idPaciente]);
}

/** Profesional elegido, o null si queda sin asignar. */
function profesionalRecibido(mysqli $db): ?int
{
    $id = (int) ($_POST['id_profesional'] ?? 0);
    return $id === 0 ? null : (int) exigirProfesionalConsultorio($db, $id)['id_profesional'];
}

function idPacienteDeAgendamiento(mysqli $db, int $id): int
{
    return (int) (consultarFila($db, 'SELECT id_paciente FROM agendamientos WHERE id_agendamiento = ?', [$id])['id_paciente'] ?? 0);
}

/** El celular es obligatorio para agendar. Si cambió, se actualiza en los datos del paciente. */
function actualizarCelularPaciente(mysqli $db, int $idPaciente, string $celular): void
{
    $anterior = datosAuditoriaPaciente($db, $idPaciente);
    if (trim((string) $anterior['documento']) === '') throw new ErrorConsultorio('El paciente no tiene cédula cargada. Complétela en Pacientes.');
    if ($anterior['telefono'] === $celular) return;
    $db->execute_query('UPDATE pacientes SET telefono = ?, actualizado_por = ? WHERE id_paciente = ?', [$celular, usuarioSesionId(), $idPaciente]);
    auditarPaciente($db, $idPaciente, $anterior);
}

function exigirPacienteActivo(mysqli $db, int $idPaciente): void
{
    if (consultarFila($db, 'SELECT 1 FROM pacientes WHERE id_paciente = ? AND activo = 1', [$idPaciente]) === null) {
        throw new ErrorConsultorio('Seleccione un paciente activo.');
    }
}

/** Profesional, hora, duración y observaciones recibidos. La fecha va aparte. */
function datosAgendaRecibidos(mysqli $db): array
{
    $hora = substr((string) ($_POST['hora'] ?? ''), 0, 5);
    $duracion = (int) (($_POST['duracion_min'] ?? '') !== '' ? $_POST['duracion_min'] : DURACION_AGENDAMIENTO);
    if (!esHora($hora)) throw new ErrorConsultorio('Indique una hora válida.');
    if ($duracion < 5 || $duracion > 480) throw new ErrorConsultorio('La duración debe estar entre 5 y 480 minutos.');
    if (minutosDelDia($hora) + $duracion > 1440) throw new ErrorConsultorio('El agendamiento no puede pasar de la medianoche.');
    return [
        'id_profesional' => profesionalRecibido($db),
        'hora' => $hora,
        'duracion_min' => $duracion,
        'observaciones' => textoLimitado($_POST['observaciones'] ?? '', 500, 'Observaciones') ?: null,
    ];
}

function fechaAgendaRecibida(): string
{
    $fecha = (string) ($_POST['fecha'] ?? '');
    if (!esFechaIso($fecha)) throw new ErrorConsultorio('Indique una fecha válida.');
    if ($fecha < date('Y-m-d')) throw new ErrorConsultorio('No se puede agendar en una fecha pasada.');
    if ($fecha > date('Y-m-d', strtotime('+2 years'))) throw new ErrorConsultorio('La fecha es demasiado lejana.');
    return $fecha;
}

function minutosDelDia(string $hora): int
{
    [$h, $m] = array_map('intval', explode(':', $hora));
    return $h * 60 + $m;
}

/**
 * Un paciente no puede tener dos turnos vigentes con el mismo profesional (o sin asignar) el mismo
 * día. Los ingresos sin turno son consultas aparte: no cuentan.
 */
function exigirSinDuplicado(mysqli $db, int $idPaciente, ?int $idProfesional, string $fecha, int $excepto = 0): void
{
    if ($excepto > 0 && consultarFila($db, 'SELECT 1 FROM agendamientos WHERE id_agendamiento = ? AND entrada_directa = 1', [$excepto]) !== null) return;
    $existente = agendamientoVigenteDelDia($db, $idPaciente, $idProfesional, $fecha, $excepto);
    if ($existente !== null) {
        throw new ErrorConsultorio(
            'El paciente ya tiene un agendamiento ' . ($idProfesional === null ? 'sin profesional asignado' : 'con ese profesional') . " ese día, a las {$existente['hora']}.",
            409,
            ['codigo' => 'DUPLICADO', 'id_agendamiento' => (int) $existente['id_agendamiento']]
        );
    }
}

/** Turno vigente de ese día o, con $directo, ingreso sin turno. */
function agendamientoVigenteDelDia(mysqli $db, int $idPaciente, ?int $idProfesional, string $fecha, int $excepto = 0, bool $directo = false): ?array
{
    return consultarFila(
        $db,
        sqlAgendamientos() . ' WHERE a.id_paciente = ? AND a.id_profesional <=> ? AND a.fecha = ? AND a.id_agendamiento <> ? AND a.entrada_directa = ?
            AND es.codigo IN (' . ESTADOS_QUE_OCUPAN . ') ORDER BY a.hora LIMIT 1',
        [$idPaciente, $idProfesional, $fecha, $excepto, (int) $directo]
    );
}

/** Avisa si el horario ya está ocupado. La pantalla puede insistir (sobreturno). */
function exigirHorarioLibre(mysqli $db, array $datos, string $fecha, int $excepto = 0): void
{
    if ($datos['id_profesional'] === null || ($_POST['permitir_superposicion'] ?? '') === '1') return;
    $inicio = minutosDelDia($datos['hora']);
    $ocupados = consultarFilas(
        $db,
        sqlAgendamientos() . ' WHERE a.id_profesional = ? AND a.fecha = ? AND a.id_agendamiento <> ?
            AND es.codigo IN (' . ESTADOS_QUE_OCUPAN . ') ORDER BY a.hora',
        [$datos['id_profesional'], $fecha, $excepto]
    );
    foreach ($ocupados as $otro) {
        $desde = minutosDelDia($otro['hora']);
        if ($inicio < $desde + (int) $otro['duracion_min'] && $desde < $inicio + $datos['duracion_min']) {
            throw new ErrorConsultorio(
                "El profesional ya tiene a {$otro['paciente']} a las {$otro['hora']} ({$otro['duracion_min']} min).",
                409,
                ['codigo' => 'SUPERPOSICION']
            );
        }
    }
}

function insertarAgendamiento(mysqli $db, array $columnas): int
{
    $estados = estadosAgendamiento($db);
    $columnas['id_estado'] = (int) $estados[$columnas['estado']]['id_estado'];
    $estado = $columnas['estado'];
    unset($columnas['estado']);
    $columnas['creado_por'] = usuarioSesionId();
    $marcas = implode(', ', array_fill(0, count($columnas), '?'));
    $db->execute_query('INSERT INTO agendamientos (' . implode(', ', array_keys($columnas)) . ") VALUES ({$marcas})", array_values($columnas));
    $id = (int) $db->insert_id;
    unset($columnas['id_estado'], $columnas['creado_por']);
    registrarAuditoria($db, 'CONSULTORIO', 'agendamientos', $columnas['entrada_directa'] ?? 0 ? 'REGISTRAR_ENTRADA' : 'CREAR', $id, null, ['estado' => $estado] + $columnas);
    return $id;
}

/** Aplica cambios de columnas, incrementa la versión y audita solo lo que cambió. */
function modificarAgendamiento(mysqli $db, array $actual, array $cambios, string $accion): void
{
    $anterior = [
        'estado' => $actual['estado_codigo'], 'id_profesional' => $actual['id_profesional'], 'hora' => $actual['hora'],
        'duracion_min' => $actual['duracion_min'], 'observaciones' => $actual['observaciones'],
        'llegada_en' => $actual['llegada_en'], 'motivo_cancelacion' => $actual['motivo_cancelacion'],
    ];
    [$antes, $despues] = cambiosAuditoria($anterior, $cambios);
    if ($despues === []) return;

    $columnas = $despues;
    if (isset($columnas['estado'])) {
        $columnas['id_estado'] = (int) estadosAgendamiento($db)[$columnas['estado']]['id_estado'];
        unset($columnas['estado']);
    }
    if (isset($columnas['llegada_en'])) $columnas['llegada_por'] = usuarioSesionId();
    $asignaciones = implode(', ', array_map(static fn(string $c): string => "{$c} = ?", array_keys($columnas)));
    $db->execute_query(
        "UPDATE agendamientos SET {$asignaciones}, version = version + 1, actualizado_por = ?, actualizado_en = NOW() WHERE id_agendamiento = ?",
        [...array_values($columnas), usuarioSesionId(), $actual['id_agendamiento']]
    );
    registrarAuditoria($db, 'CONSULTORIO', 'agendamientos', $accion, (int) $actual['id_agendamiento'], $antes, $despues);
}

/** Cambio de estado hecho por la atención médica. Se llama con el agendamiento ya bloqueado. */
function avanzarEstadoConsultorio(mysqli $db, array $agendamiento, string $nuevo, array $cambios = []): void
{
    if (!in_array($nuevo, TRANSICIONES_CONSULTORIO[$agendamiento['estado_codigo']] ?? [], true)) {
        throw new ErrorConsultorio("El agendamiento está {$agendamiento['estado']} y no admite este cambio.", 409);
    }
    modificarAgendamiento($db, $agendamiento, ['estado' => $nuevo] + $cambios, $nuevo === 'ATENDIENDO' ? 'INICIAR_ATENCION' : 'FINALIZAR_ATENCION');
}

/* ---------- Operaciones de la agenda ---------- */

function crearAgendamiento(mysqli $db): int
{
    $fecha = fechaAgendaRecibida();
    $datos = datosAgendaRecibidos($db);
    $celular = exigirCelular($db, $_POST['telefono'] ?? '');
    $idPaciente = (int) ($_POST['id_paciente'] ?? 0);
    return enTransaccion($db, static function () use ($db, $datos, $fecha, $celular, $idPaciente): int {
        bloquearAgenda($db, $datos['id_profesional'], $idPaciente);
        exigirPacienteActivo($db, $idPaciente);
        actualizarCelularPaciente($db, $idPaciente, $celular);
        exigirSinDuplicado($db, $idPaciente, $datos['id_profesional'], $fecha);
        exigirHorarioLibre($db, $datos, $fecha);
        return insertarAgendamiento($db, ['id_paciente' => $idPaciente, 'fecha' => $fecha, 'estado' => 'PENDIENTE'] + $datos);
    });
}

/** Edita sin cambiar el día. Para otra fecha se reagenda. */
function editarAgendamiento(mysqli $db, int $id): int
{
    $datos = datosAgendaRecibidos($db);
    $celular = exigirCelular($db, $_POST['telefono'] ?? '');
    $idPaciente = idPacienteDeAgendamiento($db, $id);
    enTransaccion($db, static function () use ($db, $id, $datos, $celular, $idPaciente): void {
        bloquearAgenda($db, $datos['id_profesional'], $idPaciente);
        $actual = bloquearAgendamiento($db, $id);
        exigirVersionAgendamiento($actual);
        if (!agendamientoEditable($actual)) throw new ErrorConsultorio("Un agendamiento {$actual['estado']} no se puede editar.", 409);
        if ($actual['fecha'] < date('Y-m-d')) throw new ErrorConsultorio('El agendamiento es de una fecha pasada: use Reagendar.', 409);
        exigirSinDuplicado($db, $idPaciente, $datos['id_profesional'], $actual['fecha'], $id);
        $cambiaHorario = $datos['hora'] !== $actual['hora'] || $datos['duracion_min'] !== (int) $actual['duracion_min']
            || $datos['id_profesional'] !== $actual['id_profesional'];
        if ($cambiaHorario) exigirHorarioLibre($db, $datos, $actual['fecha'], $id);
        actualizarCelularPaciente($db, $idPaciente, $celular);
        modificarAgendamiento($db, $actual, $datos, 'MODIFICAR');
    });
    return $id;
}

/** Cancela el actual y crea otro en Pendiente, enlazado al anterior. */
function reagendarAgendamiento(mysqli $db, int $id): int
{
    $fecha = fechaAgendaRecibida();
    $datos = datosAgendaRecibidos($db);
    $celular = exigirCelular($db, $_POST['telefono'] ?? '');
    $idPaciente = idPacienteDeAgendamiento($db, $id);
    return enTransaccion($db, static function () use ($db, $id, $fecha, $datos, $celular, $idPaciente): int {
        bloquearAgenda($db, $datos['id_profesional'], $idPaciente);
        $actual = bloquearAgendamiento($db, $id);
        exigirVersionAgendamiento($actual);
        if (!agendamientoEditable($actual)) throw new ErrorConsultorio("Un agendamiento {$actual['estado']} no se puede reagendar.", 409);
        if ($actual['llegada_en'] !== null) throw new ErrorConsultorio('El paciente ya llegó: no se puede reagendar esta consulta.', 409);
        exigirPacienteActivo($db, $idPaciente);
        actualizarCelularPaciente($db, $idPaciente, $celular);
        exigirSinDuplicado($db, $idPaciente, $datos['id_profesional'], $fecha, $id);
        exigirHorarioLibre($db, $datos, $fecha, $id);
        modificarAgendamiento($db, $actual, [
            'estado' => 'CANCELADO',
            'motivo_cancelacion' => 'Reagendado para el ' . fechaPantalla($fecha) . ' a las ' . $datos['hora'],
        ], 'REAGENDAR');
        return insertarAgendamiento($db, [
            'id_paciente' => $idPaciente, 'fecha' => $fecha, 'estado' => 'PENDIENTE', 'id_agendamiento_origen' => $id,
        ] + $datos);
    });
}

function cambiarEstadoAgendamiento(mysqli $db, int $id): int
{
    enTransaccion($db, static function () use ($db, $id): void {
        $actual = bloquearAgendamiento($db, $id);
        exigirVersionAgendamiento($actual);
        $estados = estadosAgendamiento($db);
        $nuevo = $estados[(string) ($_POST['estado'] ?? '')] ?? throw new ErrorConsultorio('El estado no es válido.', 400);
        if (!transicionAgendaPermitida($estados[$actual['estado_codigo']], $nuevo)) {
            throw new ErrorConsultorio("No se puede pasar de {$actual['estado']} a {$nuevo['nombre']} desde la agenda.", 409);
        }
        $cambios = ['estado' => $nuevo['codigo']];
        if ($nuevo['codigo'] === 'CANCELADO') {
            $cambios['motivo_cancelacion'] = textoLimitado($_POST['motivo'] ?? '', 250, 'Motivo') ?: null;
        } elseif (in_array($nuevo['codigo'], ['PENDIENTE', 'CONFIRMADO'], true) && (int) $actual['estado_sistema'] !== 1) {
            // Vuelve a ocupar el horario: no puede chocar con otro que se haya cargado mientras tanto.
            exigirSinDuplicado($db, (int) $actual['id_paciente'], $actual['id_profesional'], $actual['fecha'], $id);
        }
        modificarAgendamiento($db, $actual, $cambios, 'CAMBIAR_ESTADO');
    });
    return $id;
}

/** Turnos e ingresos vigentes de hoy del paciente. */
function agendamientosDeHoy(mysqli $db, int $idPaciente): array
{
    return consultarFilas(
        $db,
        sqlAgendamientos() . ' WHERE a.id_paciente = ? AND a.fecha = ? AND es.codigo IN (' . ESTADOS_QUE_OCUPAN . ') ORDER BY a.hora',
        [$idPaciente, date('Y-m-d')]
    );
}

/**
 * Con id_agendamiento registra la llegada a ese turno: lo confirma y permite cambiar el
 * profesional. Sin él registra un ingreso: una consulta sin agendar, aparte de los turnos que
 * el paciente tenga hoy, que quedan como están. Sin profesional, lo toma quien lo atienda.
 */
function registrarEntrada(mysqli $db): array
{
    $idPaciente = (int) ($_POST['id_paciente'] ?? 0);
    $idAgendamiento = (int) ($_POST['id_agendamiento'] ?? 0);
    $idProfesional = profesionalRecibido($db);
    $observaciones = textoLimitado($_POST['observaciones'] ?? '', 500, 'Observaciones') ?: null;
    // Desde la ventana de agendamiento llega también el celular.
    $celular = isset($_POST['telefono']) ? exigirCelular($db, $_POST['telefono']) : null;
    $hoy = date('Y-m-d');

    return enTransaccion($db, static function () use ($db, $idPaciente, $idAgendamiento, $idProfesional, $observaciones, $celular, $hoy): array {
        bloquearAgenda($db, $idProfesional, $idPaciente);
        exigirPacienteActivo($db, $idPaciente);
        if ($celular !== null) actualizarCelularPaciente($db, $idPaciente, $celular);
        if ($idAgendamiento === 0) {
            $abierto = agendamientoVigenteDelDia($db, $idPaciente, $idProfesional, $hoy, 0, true);
            if ($abierto !== null) {
                throw new ErrorConsultorio('El paciente ya tiene un ingreso ' . ($idProfesional === null ? 'sin profesional asignado' : 'con ese profesional') . " a las {$abierto['llegada']}, sin finalizar.", 409, ['codigo' => 'YA_REGISTRADA']);
            }
            $id = insertarAgendamiento($db, [
                'id_paciente' => $idPaciente, 'id_profesional' => $idProfesional, 'fecha' => $hoy, 'hora' => date('H:i'),
                'duracion_min' => DURACION_AGENDAMIENTO, 'observaciones' => $observaciones, 'entrada_directa' => 1,
                'llegada_en' => date('Y-m-d H:i:s'), 'llegada_por' => usuarioSesionId(), 'estado' => 'CONFIRMADO',
            ]);
            return ['id_agendamiento' => $id, 'creado' => true];
        }

        $actual = bloquearAgendamiento($db, $idAgendamiento);
        if ((int) $actual['id_paciente'] !== $idPaciente) throw new ErrorConsultorio('El agendamiento no corresponde al paciente.', 400);
        if ($actual['fecha'] !== $hoy) throw new ErrorConsultorio('Solo se registra la llegada el día del agendamiento.', 409);
        if ($actual['llegada_en'] !== null) {
            throw new ErrorConsultorio("La llegada ya fue registrada a las {$actual['llegada']} ({$actual['profesional']}).", 409, ['codigo' => 'YA_REGISTRADA']);
        }
        if (!in_array($actual['estado_codigo'], ['PENDIENTE', 'CONFIRMADO'], true)) {
            throw new ErrorConsultorio("El agendamiento está {$actual['estado']}.", 409);
        }
        exigirSinDuplicado($db, $idPaciente, $idProfesional, $hoy, $idAgendamiento);
        $cambios = ['estado' => 'CONFIRMADO', 'id_profesional' => $idProfesional, 'llegada_en' => date('Y-m-d H:i:s')];
        if ($observaciones !== null) $cambios['observaciones'] = $observaciones;
        modificarAgendamiento($db, $actual, $cambios, 'REGISTRAR_ENTRADA');
        return ['id_agendamiento' => $idAgendamiento, 'creado' => false];
    });
}
