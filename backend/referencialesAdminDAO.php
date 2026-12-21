<?php

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/auditoria_service.php';

$entidad = strtolower((string) ($_GET['entidad'] ?? ''));
$q = strtolower((string) ($_GET['q'] ?? 'listar'));
$configuracion = [
    'universidades' => ['ver' => 'universidades.ver', 'editar' => 'universidades.editar'],
    'titulos' => ['ver' => 'titulos.ver', 'editar' => 'titulos.editar'],
    'especialidades' => ['ver' => 'especialidades.ver', 'editar' => 'especialidades.editar'],
    'agendamiento_estados' => ['ver' => 'agendamiento_estados.ver', 'editar' => 'agendamiento_estados.editar'],
];

if (!isset($configuracion[$entidad])) {
    responderJson(['status' => 'error', 'mensaje' => 'Referencial no válida.'], 400);
}

try {
    if ($q === 'listar') {
        requerirAutenticacion($conexion, $configuracion[$entidad]['ver'], true);
        match ($entidad) {
            'universidades' => listarUniversidades($conexion),
            'titulos' => listarTitulos($conexion),
            'especialidades' => listarEspecialidades($conexion),
            'agendamiento_estados' => listarEstadosAgendamiento($conexion),
        };
    }

    requerirAutenticacion($conexion, $configuracion[$entidad]['editar'], true);
    validarCsrf();

    if ($q === 'guardar') {
        match ($entidad) {
            'universidades' => guardarUniversidad($conexion),
            'titulos' => guardarTitulo($conexion),
            'especialidades' => guardarEspecialidad($conexion),
            'agendamiento_estados' => guardarEstadoAgendamiento($conexion),
        };
    }
    if ($q === 'cambiar_estado') {
        cambiarEstadoReferencial($conexion, $entidad);
    }

    responderJson(['status' => 'error', 'mensaje' => 'Operación no válida.'], 400);
} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
    $mensaje = $e->getCode() === 1062
        ? 'Ya existe un registro con esos datos.'
        : 'No se pudo completar la operación.';
    responderJson(['status' => 'error', 'mensaje' => $mensaje], 422);
}

function listarUniversidades(mysqli $db): void
{
    $rs = $db->query(
        'SELECT u.id_universidad, u.id_pais, u.nombre, u.abreviatura, u.activo,
                p.nombre AS pais, p.codigo_iso2
         FROM universidades u
         INNER JOIN paises p ON p.id_pais = u.id_pais
         ORDER BY u.activo DESC, u.nombre'
    );
    responderJson($rs->fetch_all(MYSQLI_ASSOC));
}

function guardarUniversidad(mysqli $db): void
{
    $id = (int) ($_POST['id_universidad'] ?? 0);
    $idPais = (int) ($_POST['id_pais'] ?? 0);
    $nombre = mb_strtoupper(trim((string) ($_POST['nombre'] ?? '')), 'UTF-8');
    $abreviaturaTexto = mb_strtoupper(trim((string) ($_POST['abreviatura'] ?? '')), 'UTF-8');
    $abreviatura = $abreviaturaTexto !== '' ? $abreviaturaTexto : null;

    if ($idPais <= 0 || $nombre === '' || mb_strlen($nombre) > 200
        || ($abreviatura !== null && mb_strlen($abreviatura) > 30)) {
        responderJson(['status' => 'error', 'mensaje' => 'País, nombre o abreviatura no son válidos.'], 400);
    }

    if ($id > 0) {
        $stmt = $db->prepare(
            'UPDATE universidades SET id_pais = ?, nombre = ?, abreviatura = ? WHERE id_universidad = ?'
        );
        $stmt->bind_param('issi', $idPais, $nombre, $abreviatura, $id);
    } else {
        $stmt = $db->prepare(
            'INSERT INTO universidades (id_pais, nombre, abreviatura) VALUES (?, ?, ?)'
        );
        $stmt->bind_param('iss', $idPais, $nombre, $abreviatura);
    }
    $stmt->execute();
    responderJson(['status' => 'ok', 'id_universidad' => $id ?: $db->insert_id]);
}

function listarTitulos(mysqli $db): void
{
    $rs = $db->query(
        'SELECT id_titulo, titulo, abreviatura, es_femenino, activo
         FROM titulos ORDER BY activo DESC, titulo, es_femenino'
    );
    responderJson($rs->fetch_all(MYSQLI_ASSOC));
}

function guardarTitulo(mysqli $db): void
{
    $id = (int) ($_POST['id_titulo'] ?? 0);
    $titulo = trim((string) ($_POST['titulo'] ?? ''));
    $abreviatura = trim((string) ($_POST['abreviatura'] ?? ''));
    $esFemenino = (string) ($_POST['es_femenino'] ?? '') === '1' ? 1 : 0;

    if ($titulo === '' || $abreviatura === '' || mb_strlen($titulo) > 100 || mb_strlen($abreviatura) > 20) {
        responderJson(['status' => 'error', 'mensaje' => 'Título y abreviatura son obligatorios.'], 400);
    }

    if ($id > 0) {
        $stmt = $db->prepare(
            'UPDATE titulos SET titulo = ?, abreviatura = ?, es_femenino = ? WHERE id_titulo = ?'
        );
        $stmt->bind_param('ssii', $titulo, $abreviatura, $esFemenino, $id);
    } else {
        $stmt = $db->prepare(
            'INSERT INTO titulos (titulo, abreviatura, es_femenino) VALUES (?, ?, ?)'
        );
        $stmt->bind_param('ssi', $titulo, $abreviatura, $esFemenino);
    }
    $stmt->execute();
    responderJson(['status' => 'ok', 'id_titulo' => $id ?: $db->insert_id]);
}

function cambiarEstadoReferencial(mysqli $db, string $entidad): void
{
    $activo = !empty($_POST['activo']) ? 1 : 0;
    [$campoId, $sql] = match ($entidad) {
        'universidades' => ['id_universidad', 'UPDATE universidades SET activo = ? WHERE id_universidad = ?'],
        'titulos' => ['id_titulo', 'UPDATE titulos SET activo = ? WHERE id_titulo = ?'],
        'especialidades' => ['id_especialidad', 'UPDATE especialidades SET activo = ? WHERE id_especialidad = ?'],
        'agendamiento_estados' => ['id_estado', 'UPDATE agendamiento_estados SET activo = ? WHERE id_estado = ?'],
    };
    $id = (int) ($_POST[$campoId] ?? 0);
    if ($entidad === 'agendamiento_estados') {
        $estado = $db->execute_query('SELECT es_sistema FROM agendamiento_estados WHERE id_estado = ?', [$id])->fetch_assoc();
        if ($estado !== null && (int) $estado['es_sistema'] === 1) {
            responderJson(['status' => 'error', 'mensaje' => 'Los estados esenciales no se pueden desactivar.'], 409);
        }
    }
    if ($id <= 0) {
        responderJson(['status' => 'error', 'mensaje' => 'Registro no válido.'], 400);
    }
    $stmt = $db->prepare($sql);
    $stmt->bind_param('ii', $activo, $id);
    $stmt->execute();
    responderJson(['status' => 'ok', 'activo' => $activo]);
}

function listarEspecialidades(mysqli $db): void
{
    $rs = $db->query('SELECT id_especialidad, nombre, descripcion, activo FROM especialidades ORDER BY activo DESC, nombre');
    responderJson($rs->fetch_all(MYSQLI_ASSOC));
}

function guardarEspecialidad(mysqli $db): void
{
    $id = (int) ($_POST['id_especialidad'] ?? 0);
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $descripcion = trim((string) ($_POST['descripcion'] ?? '')) ?: null;
    if ($nombre === '' || mb_strlen($nombre) > 100 || mb_strlen((string) $descripcion) > 255) {
        responderJson(['status' => 'error', 'mensaje' => 'El nombre es obligatorio (hasta 100 caracteres).'], 400);
    }
    if ($id > 0) {
        $db->execute_query('UPDATE especialidades SET nombre = ?, descripcion = ? WHERE id_especialidad = ?', [$nombre, $descripcion, $id]);
    } else {
        $db->execute_query('INSERT INTO especialidades (nombre, descripcion) VALUES (?, ?)', [$nombre, $descripcion]);
    }
    responderJson(['status' => 'ok', 'id_especialidad' => $id ?: $db->insert_id]);
}

function listarEstadosAgendamiento(mysqli $db): void
{
    $rs = $db->query(
        'SELECT id_estado, codigo, nombre, descripcion, color, es_sistema, activo, orden
         FROM agendamiento_estados ORDER BY orden, nombre'
    );
    responderJson($rs->fetch_all(MYSQLI_ASSOC));
}

/** El código solo se define al crear: las reglas del sistema dependen de él. */
function guardarEstadoAgendamiento(mysqli $db): void
{
    $id = (int) ($_POST['id_estado'] ?? 0);
    $codigo = strtoupper(trim((string) ($_POST['codigo'] ?? '')));
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $descripcion = trim((string) ($_POST['descripcion'] ?? '')) ?: null;
    $color = strtolower(trim((string) ($_POST['color'] ?? '')));
    $orden = min(65000, max(0, (int) ($_POST['orden'] ?? 0)));

    if ($nombre === '' || mb_strlen($nombre) > 60 || mb_strlen((string) $descripcion) > 255) {
        responderJson(['status' => 'error', 'mensaje' => 'El nombre es obligatorio (hasta 60 caracteres).'], 400);
    }
    if (!preg_match('/^#[0-9a-f]{6}$/', $color)) {
        responderJson(['status' => 'error', 'mensaje' => 'El color no es válido.'], 400);
    }
    $nuevo = ['nombre' => $nombre, 'descripcion' => $descripcion, 'color' => $color, 'orden' => $orden];
    if ($id > 0) {
        $anterior = $db->execute_query('SELECT nombre, descripcion, color, orden FROM agendamiento_estados WHERE id_estado = ?', [$id])->fetch_assoc();
        if ($anterior === null) responderJson(['status' => 'error', 'mensaje' => 'El estado no existe.'], 404);
        $db->execute_query('UPDATE agendamiento_estados SET nombre = ?, descripcion = ?, color = ?, orden = ? WHERE id_estado = ?', [$nombre, $descripcion, $color, $orden, $id]);
        [$antes, $despues] = cambiosAuditoria($anterior, $nuevo);
        if ($despues !== []) registrarAuditoria($db, 'CONSULTORIO', 'agendamiento_estados', 'MODIFICAR', $id, $antes, $despues);
    } else {
        if (!preg_match('/^[A-Z][A-Z0-9_]{2,29}$/', $codigo)) {
            responderJson(['status' => 'error', 'mensaje' => 'El código debe tener entre 3 y 30 caracteres: mayúsculas, números y guion bajo.'], 400);
        }
        $db->execute_query('INSERT INTO agendamiento_estados (codigo, nombre, descripcion, color, orden) VALUES (?, ?, ?, ?, ?)', [$codigo, $nombre, $descripcion, $color, $orden]);
        $id = (int) $db->insert_id;
        registrarAuditoria($db, 'CONSULTORIO', 'agendamiento_estados', 'CREAR', $id, null, ['codigo' => $codigo] + $nuevo);
    }
    responderJson(['status' => 'ok', 'id_estado' => $id]);
}
