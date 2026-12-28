<?php

/* AGENDAMIENTO: datos del calendario y operaciones de la agenda. */

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/agendamientos_service.php';

responderAccion(static function () use ($conexion): array {
    $q = $_GET['q'] ?? '';
    $permiso = match ($q) {
        'catalogos', 'listar', 'obtener', 'historial' => 'agendamientos.ver',
        'crear', 'editar', 'reagendar', 'cambiar_estado' => 'agendamientos.editar',
        'hoy', 'entrada' => 'agendamientos.entrada',
        default => throw new ErrorConsultorio('Operación no válida.', 400),
    };
    // Los catálogos también los usa quien solo registra ingresos o agenda desde Pacientes.
    $identidad = $q === 'catalogos'
        ? requerirAlgunPermiso($conexion, ['agendamientos.ver', 'agendamientos.editar', 'agendamientos.entrada'], true)
        : requerirAutenticacion($conexion, $permiso, true);
    if (in_array($q, ['crear', 'editar', 'reagendar', 'cambiar_estado', 'entrada'], true)) validarCsrf();
    $soloPropios = soloAgendaPropia($identidad);
    $idPropio = (int) $identidad['id_usuario'];
    if ($soloPropios && in_array($q, ['crear', 'editar', 'reagendar', 'cambiar_estado', 'entrada'], true)) {
        // Solo opera sobre lo suyo, y lo que guarda queda siempre a su nombre.
        $idElegido = (int) ($_POST['id_agendamiento'] ?? 0);
        if ($idElegido > 0) exigirAgendamientoPropio(obtenerAgendamiento($conexion, $idElegido), $idPropio);
        $_POST['id_profesional'] = (string) $idPropio;
    }

    switch ($q) {
        case 'catalogos':
            $profesionales = profesionalesConsultorio($conexion);
            if ($soloPropios) {
                $profesionales = array_values(array_filter($profesionales, static fn(array $p): bool => (int) $p['id_profesional'] === $idPropio));
            }
            return [
                'status' => 'ok',
                'hoy' => date('Y-m-d'),
                'duracion' => DURACION_AGENDAMIENTO,
                'solo_propios' => $soloPropios,
                'profesionales' => $profesionales,
                'especialidades' => $profesionales === [] ? [] : consultarFilas(
                    $conexion,
                    'SELECT DISTINCT e.id_especialidad, e.nombre FROM usuario_especialidades ue
                     INNER JOIN especialidades e ON e.id_especialidad = ue.id_especialidad
                     WHERE ue.id_usuario IN (' . implode(',', array_map('intval', array_column($profesionales, 'id_profesional'))) . ')
                     ORDER BY e.nombre'
                ),
                'estados' => array_values(estadosAgendamiento($conexion)),
            ];

        case 'listar':
            return ['status' => 'ok', 'agendamientos' => listarAgendamientos($conexion, $soloPropios ? $idPropio : null)];

        case 'obtener':
        case 'historial':
            $agendamiento = obtenerAgendamiento($conexion, (int) ($_GET['id'] ?? 0));
            if ($soloPropios) exigirAgendamientoPropio($agendamiento, $idPropio);
            return $q === 'obtener'
                ? ['status' => 'ok', 'agendamiento' => $agendamiento + ['estados_posibles' => estadosPosibles($conexion, $agendamiento)]]
                : ['status' => 'ok', 'movimientos' => movimientosAgendamiento($conexion, (int) $agendamiento['id_agendamiento'])];

        case 'hoy':
            $idPaciente = (int) ($_GET['id_paciente'] ?? 0);
            exigirPacienteActivo($conexion, $idPaciente);
            $deHoy = agendamientosDeHoy($conexion, $idPaciente);
            if ($soloPropios) $deHoy = array_values(array_filter($deHoy, static fn(array $a): bool => (int) $a['id_profesional'] === $idPropio));
            return ['status' => 'ok', 'agendamientos' => $deHoy];

        case 'entrada':
            $resultado = registrarEntrada($conexion);
            return ['status' => 'ok', 'creado' => $resultado['creado'], 'agendamiento' => obtenerAgendamiento($conexion, $resultado['id_agendamiento'])];
    }

    $id = (int) ($_POST['id_agendamiento'] ?? 0);
    $id = match ($q) {
        'crear' => crearAgendamiento($conexion),
        'editar' => editarAgendamiento($conexion, $id),
        'reagendar' => reagendarAgendamiento($conexion, $id),
        'cambiar_estado' => cambiarEstadoAgendamiento($conexion, $id),
    };
    return ['status' => 'ok', 'agendamiento' => obtenerAgendamiento($conexion, $id)];
});

/** Responde lo mismo si es de otro profesional o si no tiene ninguno. */
function exigirAgendamientoPropio(array $agendamiento, int $idPropio): void
{
    if ((int) $agendamiento['id_profesional'] !== $idPropio) {
        throw new ErrorConsultorio('El agendamiento no está en su agenda.', 403);
    }
}

function listarAgendamientos(mysqli $db, ?int $soloProfesional): array
{
    $desde = (string) ($_GET['desde'] ?? '');
    $hasta = (string) ($_GET['hasta'] ?? '');
    if (!esFechaIso($desde) || !esFechaIso($hasta) || $hasta < $desde || strtotime($hasta) - strtotime($desde) > 62 * 86400) {
        throw new ErrorConsultorio('El período no es válido.', 400);
    }
    $condiciones = ['a.fecha BETWEEN ? AND ?'];
    $parametros = [$desde, $hasta];
    $idProfesional = $soloProfesional ?? (int) ($_GET['profesional'] ?? 0);
    if ($soloProfesional === null && ($_GET['profesional'] ?? '') === 'ninguno') {
        $condiciones[] = 'a.id_profesional IS NULL';
    } elseif ($idProfesional > 0) {
        $condiciones[] = 'a.id_profesional = ?';
        $parametros[] = $idProfesional;
    }
    if ((int) ($_GET['especialidad'] ?? 0) > 0) {
        $condiciones[] = 'EXISTS (SELECT 1 FROM usuario_especialidades ue WHERE ue.id_usuario = a.id_profesional AND ue.id_especialidad = ?)';
        $parametros[] = (int) $_GET['especialidad'];
    }
    if (($_GET['estado'] ?? '') !== '') {
        $condiciones[] = 'es.codigo = ?';
        $parametros[] = (string) $_GET['estado'];
    }
    return consultarFilas($db, sqlAgendamientos() . ' WHERE ' . implode(' AND ', $condiciones) . ' ORDER BY a.fecha, a.hora, a.id_agendamiento', $parametros);
}

function estadosPosibles(mysqli $db, array $agendamiento): array
{
    $estados = estadosAgendamiento($db);
    return array_values(array_filter(
        $estados,
        static fn(array $nuevo): bool => transicionAgendaPermitida($estados[$agendamiento['estado_codigo']], $nuevo)
    ));
}

/** Auditoría del agendamiento con nombres en lugar de identificadores. */
function movimientosAgendamiento(mysqli $db, int $id): array
{
    $estados = array_column(estadosAgendamiento($db), 'nombre', 'codigo');
    $usuarios = array_column(consultarFilas($db, 'SELECT id_usuario, nombre FROM usuarios'), 'nombre', 'id_usuario');
    $legible = static function (?array $datos) use ($estados, $usuarios): ?array {
        if ($datos === null) return null;
        if (isset($datos['estado'])) $datos['estado'] = $estados[$datos['estado']] ?? $datos['estado'];
        if (isset($datos['id_profesional'])) $datos['id_profesional'] = $usuarios[$datos['id_profesional']] ?? $datos['id_profesional'];
        unset($datos['id_paciente'], $datos['llegada_por'], $datos['entrada_directa'], $datos['id_agendamiento_origen']);
        return $datos;
    };
    return array_map(
        static fn(array $m): array => ['anterior' => $legible($m['anterior']), 'nuevo' => $legible($m['nuevo'])] + $m,
        historialAuditoria($db, 'agendamientos', $id)
    );
}
