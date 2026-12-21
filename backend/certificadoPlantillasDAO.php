<?php

/* Administración de las plantillas de certificados y constancias del consultorio. */

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/consultorio_plantillas_service.php';

responderAccion(static function () use ($conexion): array {
    $q = $_GET['q'] ?? '';
    $esLectura = in_array($q, ['listar', 'obtener'], true);
    $identidad = requerirAutenticacion($conexion, $esLectura ? 'certificado_plantillas.ver' : 'certificado_plantillas.editar', true);
    if (!$esLectura) validarCsrf();

    switch ($q) {
        case 'listar':
            return [
                'status' => 'ok',
                'variables' => catalogoVariables(),
                'plantillas' => consultarFilas($conexion, 'SELECT id_plantilla, nombre, categoria, finalidad, titulo, orden, activo, version FROM certificado_plantillas ORDER BY categoria, orden, nombre'),
            ];
        case 'obtener':
            return ['status' => 'ok', 'plantilla' => plantillaCertificado($conexion, (int) ($_GET['id'] ?? 0))];
        case 'guardar':
            return guardarPlantilla($conexion, $identidad);
        case 'cambiar_estado':
            return enTransaccion($conexion, static function () use ($conexion, $identidad): array {
                $id = (int) ($_POST['id_plantilla'] ?? 0);
                $activo = ($_POST['activo'] ?? '') === '1' ? 1 : 0;
                $anterior = plantillaCertificado($conexion, $id);
                $conexion->execute_query('UPDATE certificado_plantillas SET activo = ?, actualizado_por = ? WHERE id_plantilla = ?', [$activo, (int) $identidad['id_usuario'], $id]);
                registrarAuditoria($conexion, 'CONSULTORIO', 'certificado_plantillas', $activo ? 'ACTIVAR' : 'DESACTIVAR', $id, ['activo' => (int) $anterior['activo']], ['activo' => $activo]);
                return ['status' => 'ok'];
            });
    }
    throw new ErrorConsultorio('Operación no válida.', 400);
});

function guardarPlantilla(mysqli $db, array $identidad): array
{
    $id = (int) ($_POST['id_plantilla'] ?? 0);
    $datos = [
        'nombre' => textoLimitado($_POST['nombre'] ?? '', 150, 'Nombre'),
        'categoria' => mb_strtoupper(textoLimitado($_POST['categoria'] ?? '', 60, 'Categoría'), 'UTF-8'),
        'finalidad' => textoLimitado($_POST['finalidad'] ?? '', 255, 'Finalidad') ?: null,
        'titulo' => mb_strtoupper(textoLimitado($_POST['titulo'] ?? '', 150, 'Título del documento'), 'UTF-8'),
        'orden' => min(65000, max(0, (int) ($_POST['orden'] ?? 0))),
    ];
    if ($datos['nombre'] === '' || $datos['categoria'] === '' || $datos['titulo'] === '') {
        throw new ErrorConsultorio('Nombre, categoría y título del documento son obligatorios.');
    }
    $datos['estructura'] = jsonGuardar(normalizarEstructuraPlantilla(jsonRecibido('estructura')));

    return enTransaccion($db, static function () use ($db, $identidad, $id, $datos): array {
        if (consultarFila($db, 'SELECT 1 FROM certificado_plantillas WHERE nombre = ? AND id_plantilla <> ?', [$datos['nombre'], $id]) !== null) {
            throw new ErrorConsultorio('Ya existe una plantilla con ese nombre.');
        }
        $actor = (int) $identidad['id_usuario'];
        if ($id === 0) {
            $db->execute_query(
                'INSERT INTO certificado_plantillas (nombre, categoria, finalidad, titulo, orden, estructura, actualizado_por) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [...array_values($datos), $actor]
            );
            $nueva = (int) $db->insert_id;
            registrarAuditoria($db, 'CONSULTORIO', 'certificado_plantillas', 'CREAR', $nueva, null, $datos);
            return ['status' => 'ok', 'id_plantilla' => $nueva];
        }
        $db->execute_query('SELECT 1 FROM certificado_plantillas WHERE id_plantilla = ? FOR UPDATE', [$id]);
        $anterior = plantillaCertificado($db, $id);
        if ((int) ($_POST['version'] ?? 0) !== (int) $anterior['version']) {
            throw new ErrorConsultorio('Otra persona modificó esta plantilla. Vuelva a abrirla.', 409);
        }
        $anterior['estructura'] = jsonGuardar($anterior['estructura']);
        [$antes, $despues] = cambiosAuditoria($anterior, $datos);
        if ($despues !== []) {
            $db->execute_query(
                'UPDATE certificado_plantillas SET nombre = ?, categoria = ?, finalidad = ?, titulo = ?, orden = ?, estructura = ?,
                        actualizado_por = ?, version = version + 1 WHERE id_plantilla = ?',
                [...array_values($datos), $actor, $id]
            );
            registrarAuditoria($db, 'CONSULTORIO', 'certificado_plantillas', 'MODIFICAR', $id, $antes, $despues);
        }
        return ['status' => 'ok', 'id_plantilla' => $id];
    });
}
