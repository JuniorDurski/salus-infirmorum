<?php

/*
 * PACIENTES del consultorio: lista paginada, datos de un paciente, alta, edición y estado.
 * El alta rápida desde el calendario usa la misma operación "guardar".
 */

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/consultorio_comun.php';
require_once __DIR__ . '/pacientes_service.php';
require_once __DIR__ . '/agendamientos_service.php';
require_once __DIR__ . '/cedulas_service.php';

/** Del más reciente al más antiguo, en la lista, el buscador y la exportación. */
const ORDEN_PACIENTES = 'p.creado_en DESC, p.id_paciente DESC';

responderAccion(static function () use ($conexion): array {
    $q = $_GET['q'] ?? '';
    $esLectura = in_array($q, ['listar', 'ids', 'obtener', 'buscar'], true);
    // Quien agenda puede crear un paciente, pero no editarlo; quien solo consulta no exporta.
    $esAlta = $q === 'guardar' && (int) ($_POST['id_paciente'] ?? 0) === 0;
    $identidad = requerirAlgunPermiso($conexion, match (true) {
        $q === 'ids' => ['pacientes.ver'],
        $esLectura => ['pacientes.ver', 'consultorio.pacientes'],
        $esAlta => ['pacientes.editar', 'pacientes.crear'],
        default => ['pacientes.editar'],
    }, true);
    if (!$esLectura) validarCsrf();

    return match ($q) {
        'listar' => listarPacientesConsultorio($conexion, $identidad),
        // Todos los que cumplen los filtros, para exportar sin depender de la página.
        'ids' => ['status' => 'ok', 'ids' => array_map('intval', array_column(
            consultarFilas($conexion, 'SELECT p.id_paciente FROM pacientes p WHERE ' . filtroPacientes()[0] . ' ORDER BY ' . ORDEN_PACIENTES, filtroPacientes()[1]),
            'id_paciente'
        ))],
        'obtener' => ['status' => 'ok', 'paciente' => obtenerPacienteConsultorio($conexion, (int) ($_GET['id'] ?? 0))],
        'buscar' => ['status' => 'ok', 'pacientes' => buscarPacientesConsultorio($conexion)],
        'guardar' => guardarPacienteConsultorio($conexion, $identidad),
        'cambiar_estado' => cambiarEstadoPacienteConsultorio($conexion, $identidad),
        default => throw new ErrorConsultorio('Operación no válida.', 400),
    };
});

/** Condición SQL y parámetros según los filtros de la pantalla. */
function filtroPacientes(): array
{
    $estado = (string) ($_GET['estado'] ?? 'activos');
    $condiciones = [match ($estado) { 'inactivos' => 'p.activo = 0', 'todos' => '1 = 1', default => 'p.activo = 1' }];
    $parametros = [];

    foreach (palabrasBusqueda((string) ($_GET['texto'] ?? '')) as $palabra) {
        $condiciones[] = "(p.nombre LIKE ? OR REPLACE(p.documento, '.', '') LIKE ? OR p.telefono LIKE ?)";
        array_push($parametros, "%{$palabra}%", '%' . str_replace('.', '', $palabra) . '%', "%{$palabra}%");
    }
    $fecha = (string) ($_GET['fecha'] ?? '');
    if (esFechaIso($fecha)) {
        $condiciones[] = 'p.creado_en >= ? AND p.creado_en < ? + INTERVAL 1 DAY';
        array_push($parametros, $fecha, $fecha);
    }
    $sexo = (string) ($_GET['sexo'] ?? '');
    if ($sexo === '0' || $sexo === '1') {
        $condiciones[] = 'p.es_femenino = ?';
        $parametros[] = (int) $sexo;
    }
    return [implode(' AND ', $condiciones), $parametros];
}

/** Cada palabra se busca por separado: "ortiz hanna" encuentra "HANNA ORTIZ". */
function palabrasBusqueda(string $texto): array
{
    $texto = str_replace(['%', '_'], ['\%', '\_'], mb_substr(trim($texto), 0, 100));
    return array_slice(preg_split('/\s+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6);
}

function listarPacientesConsultorio(mysqli $db, array $identidad): array
{
    [$condicion, $parametros] = filtroPacientes();
    $porPagina = min(100, max(10, (int) ($_GET['por_pagina'] ?? 25)));
    $total = (int) consultarFila($db, "SELECT COUNT(*) AS n FROM pacientes p WHERE {$condicion}", $parametros)['n'];
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($paginas, max(1, (int) ($_GET['pagina'] ?? 1)));
    $desde = ($pagina - 1) * $porPagina;

    $filas = consultarFilas(
        $db,
        sqlListaPacientes(soloAgendaPropia($identidad) ? (int) $identidad['id_usuario'] : null) . " WHERE {$condicion} ORDER BY " . ORDEN_PACIENTES . " LIMIT {$porPagina} OFFSET {$desde}",
        [date('Y-m-d'), ...$parametros]
    );
    foreach ($filas as &$fila) $fila['edad'] = edadEnTexto($fila['fecha_nacimiento']);
    unset($fila);

    return ['status' => 'ok', 'pacientes' => $filas, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
}

function obtenerPacienteConsultorio(mysqli $db, int $id): array
{
    $paciente = consultarFila(
        $db,
        "SELECT p.id_paciente, p.nombre, p.documento, p.fecha_nacimiento, p.es_femenino, p.grupo_sanguineo,
                p.id_pais, p.telefono, p.direccion, p.url_foto, p.activo, pa.nombre AS pais,
                DATE_FORMAT(p.creado_en, '%d/%m/%Y %H:%i') AS creado_en, cr.nombre AS creado_por,
                DATE_FORMAT(p.actualizado_en, '%d/%m/%Y %H:%i') AS actualizado_en, ac.nombre AS actualizado_por
         FROM pacientes p
         LEFT JOIN paises pa ON pa.id_pais = p.id_pais
         LEFT JOIN usuarios cr ON cr.id_usuario = p.creado_por
         LEFT JOIN usuarios ac ON ac.id_usuario = p.actualizado_por
         WHERE p.id_paciente = ?",
        [$id]
    ) ?? throw new ErrorConsultorio('El paciente no existe.', 404);
    $paciente['edad'] = edadEnTexto($paciente['fecha_nacimiento']);
    $paciente['foto'] = direccionFotoPaciente($id, $paciente['url_foto']);
    unset($paciente['url_foto']);
    return $paciente;
}

/** Resultados cortos para elegir un paciente al agendar. */
function buscarPacientesConsultorio(mysqli $db): array
{
    $_GET['estado'] = 'activos';
    if (palabrasBusqueda((string) ($_GET['texto'] ?? '')) === []) return [];
    [$condicion, $parametros] = filtroPacientes();
    $filas = consultarFilas(
        $db,
        "SELECT p.id_paciente, p.nombre, p.documento, p.fecha_nacimiento, p.es_femenino, p.telefono
         FROM pacientes p WHERE {$condicion} ORDER BY " . ORDEN_PACIENTES . ' LIMIT 15',
        $parametros
    );
    foreach ($filas as &$fila) $fila['edad'] = edadEnTexto($fila['fecha_nacimiento']);
    return $filas;
}

/**
 * Los datos básicos de quien ya figura en el sistema o en el padrón no se cambian: se usan los
 * que están guardados, sin importar lo que llegue. Solo los corrige un administrador.
 */
function fijarDatosBasicos(mysqli $db, int $id): void
{
    if ($id > 0) {
        $actual = datosAuditoriaPaciente($db, $id) ?? throw new ErrorConsultorio('El paciente no existe.', 404);
        foreach (['nombre', 'documento', 'fecha_nacimiento', 'es_femenino', 'id_pais'] as $campo) $_POST[$campo] = (string) $actual[$campo];
        return;
    }
    try {
        $persona = personaDelPadron((string) ($_POST['documento'] ?? ''));
    } catch (PadronNoDisponible) {
        return; // Sin padrón se carga a mano.
    }
    if ($persona === null) return;
    $delPadron = [
        'nombre' => $persona['nombre'], 'fecha_nacimiento' => $persona['fecha_nacimiento'],
        'es_femenino' => $persona['sexo'] === 'F' ? '1' : '0', 'id_pais' => '', // Vacío es Paraguay.
    ];
    foreach ($persona['bloqueados'] as $campo) $_POST[$campo] = $delPadron[$campo];
    $_POST['documento'] = $persona['cedula'];
}

function guardarPacienteConsultorio(mysqli $db, array $identidad): array
{
    $id = (int) ($_POST['id_paciente'] ?? 0);
    if (!tienePermiso($identidad, 'pacientes.datos_basicos')) fijarDatosBasicos($db, $id);
    // Un teléfono cargado antes con otro formato no impide corregir los demás datos.
    $telefono = trim((string) ($_POST['telefono'] ?? ''));
    if ($telefono !== '' && $telefono !== (datosAuditoriaPaciente($db, $id)['telefono'] ?? '')) $_POST['telefono'] = exigirCelular($db, $telefono);
    try {
        $datos = normalizarDatosPaciente($db, $_POST);
    } catch (InvalidArgumentException $e) {
        throw new ErrorConsultorio($e->getMessage());
    }
    unset($datos['url_foto']); // La foto se sube aparte (uploadDAO.php); acá solo se quita.
    if ($id > 0 && ($_POST['quitar_foto'] ?? '') === '1') $datos['url_foto'] = null;
    foreach (['nombre' => 250, 'documento' => 30, 'grupo_sanguineo' => 30] as $campo => $maximo) {
        textoLimitado($datos[$campo] ?? '', $maximo, ucfirst(str_replace('_', ' ', $campo)));
    }
    $datos['direccion'] = textoLimitado($_POST['direccion'] ?? '', 250, 'Dirección') ?: null;
    $datos['actualizado_por'] = (int) $identidad['id_usuario'];

    $id = enTransaccion($db, static function () use ($db, $datos, $id): int {
        $duplicado = consultarFila(
            $db,
            'SELECT id_paciente, nombre, activo FROM pacientes WHERE id_pais <=> ? AND documento = ? AND id_paciente <> ? LIMIT 1',
            [$datos['id_pais'], $datos['documento'], $id]
        );
        if ($duplicado !== null) {
            throw new ErrorConsultorio(
                "Ese documento ya pertenece a {$duplicado['nombre']}" . ($duplicado['activo'] ? '.' : ', que está desactivado.'),
                409,
                ['codigo' => 'DOCUMENTO_DUPLICADO', 'id_paciente' => (int) $duplicado['id_paciente'], 'activo' => (bool) $duplicado['activo']]
            );
        }

        if ($id > 0) {
            $anterior = datosAuditoriaPaciente($db, $id) ?? throw new ErrorConsultorio('El paciente no existe.', 404);
            $columnas = implode(', ', array_map(static fn(string $c): string => "{$c} = ?", array_keys($datos)));
            $db->execute_query("UPDATE pacientes SET {$columnas} WHERE id_paciente = ?", [...array_values($datos), $id]);
            auditarPaciente($db, $id, $anterior);
            return $id;
        }
        $datos += ['creado_por' => $datos['actualizado_por'], 'origen' => 'CONSULTORIO'];
        $marcas = implode(', ', array_fill(0, count($datos), '?'));
        $db->execute_query('INSERT INTO pacientes (' . implode(', ', array_keys($datos)) . ") VALUES ({$marcas})", array_values($datos));
        $nuevo = (int) $db->insert_id;
        auditarPaciente($db, $nuevo, null);
        return $nuevo;
    });

    return ['status' => 'ok', 'paciente' => obtenerPacienteConsultorio($db, $id)];
}

/** Desactivar no borra: conserva el historial y se puede revertir. La audita un trigger. */
function cambiarEstadoPacienteConsultorio(mysqli $db, array $identidad): array
{
    $id = (int) ($_POST['id'] ?? 0);
    $activar = ($_POST['activo'] ?? '') === '1';
    return enTransaccion($db, static function () use ($db, $id, $activar, $identidad): array {
        $paciente = consultarFila($db, 'SELECT activo FROM pacientes WHERE id_paciente = ? FOR UPDATE', [$id]);
        if ($paciente === null) throw new ErrorConsultorio('El paciente no existe.', 404);
        if (!$activar) {
            $vigentes = consultarFila(
                $db,
                "SELECT COUNT(*) AS n FROM agendamientos a
                 INNER JOIN agendamiento_estados e ON e.id_estado = a.id_estado
                 WHERE a.id_paciente = ? AND (e.codigo = 'ATENDIENDO' OR (e.codigo IN ('PENDIENTE', 'CONFIRMADO') AND a.fecha >= ?))",
                [$id, date('Y-m-d')]
            );
            if ((int) $vigentes['n'] > 0) {
                throw new ErrorConsultorio('El paciente tiene agendamientos vigentes. Cancélelos antes de desactivarlo.', 409);
            }
        }
        $actor = (int) $identidad['id_usuario'];
        $db->execute_query(
            'UPDATE pacientes SET activo = ?, eliminado_en = IF(? = 1, NULL, NOW()), eliminado_por = ?, actualizado_por = ? WHERE id_paciente = ?',
            [(int) $activar, (int) $activar, $activar ? null : $actor, $actor, $id]
        );
        return ['status' => 'ok', 'activo' => $activar];
    });
}
