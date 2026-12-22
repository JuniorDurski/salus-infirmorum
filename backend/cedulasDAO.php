<?php

/**
 * Búsqueda por cédula para autocompletar el formulario de pacientes.
 *
 * GET backend/cedulasDAO.php?q=buscar&cedula=1234567
 *
 * Busca primero en nuestros pacientes (fuente "sistema") y, si no está,
 * en el padrón de cédulas (fuente "padron"). Del padrón devuelve solo los
 * datos que parecen válidos; el resto va vacío (null) para que el
 * formulario no pise lo que el usuario ya cargó con datos de relleno.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/consultorio_comun.php';
require_once __DIR__ . '/cedulas_service.php';

requerirAlgunPermiso($conexion, ['pacientes.editar', 'pacientes.crear'], true);

$q = $_GET['q'] ?? '';

if ($q !== 'buscar') {
    responderCedula(['status' => 'error', 'mensaje' => 'Operación no válida.'], 400);
}

$cedula = normalizarCedula((string) ($_GET['cedula'] ?? ''));

if ($cedula === '') {
    responderCedula(['status' => 'error', 'mensaje' => 'Ingrese un número de cédula.'], 422);
}

// En el padrón hay "cédulas" de familiares que son solo texto ("X", "SONIA"):
// sin al menos un número no se busca.
if (!preg_match('/\d/', $cedula)) {
    responderCedula(['status' => 'error', 'mensaje' => 'La cédula debe contener números.'], 422);
}

/* 1) Primero en nuestro sistema (pacientes ya cargados, activos o no) */
$stmt = $conexion->prepare(
    "SELECT id_paciente, nombre, documento, fecha_nacimiento, es_femenino, activo
       FROM pacientes
      WHERE TRIM(LEADING '0' FROM REPLACE(REPLACE(UPPER(documento), '.', ''), ' ', '')) = ?
      ORDER BY activo DESC, id_paciente DESC
      LIMIT 1"
);
$stmt->bind_param('s', $cedula);
$stmt->execute();
$paciente = $stmt->get_result()->fetch_assoc();

if ($paciente) {
    responderCedula([
        'status' => 'ok',
        'encontrado' => true,
        'fuente' => 'sistema',
        'id_paciente' => (int) $paciente['id_paciente'],
        'activo' => (int) $paciente['activo'] === 1,
        'cedula' => $paciente['documento'],
        'nombre' => $paciente['nombre'],
        'fecha_nacimiento' => $paciente['fecha_nacimiento'],
        'sexo' => (int) $paciente['es_femenino'] === 1 ? 'F' : 'M',
    ]);
}

/* 2) Si no está, en el padrón de cédulas */
try {
    $persona = personaDelPadron($cedula);
} catch (PadronNoDisponible $e) {
    responderCedula(['status' => 'error', 'codigo' => 'PADRON_NO_DISPONIBLE', 'mensaje' => $e->getMessage()], 503);
}

responderCedula($persona === null
    ? ['status' => 'ok', 'encontrado' => false, 'cedula' => $cedula]
    : ['status' => 'ok', 'encontrado' => true, 'fuente' => 'padron',
        'edad' => $persona['fecha_nacimiento'] === null ? '' : edadEnTexto($persona['fecha_nacimiento'])] + $persona);

/* ===========================
   FUNCIONES
=========================== */

function responderCedula(array $datos, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}
