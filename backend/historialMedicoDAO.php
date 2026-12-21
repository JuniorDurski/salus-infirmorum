<?php

/* Historial médico de un paciente. Cada acceso queda en la auditoría. */

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/consultorio_service.php';

responderAccion(static function () use ($conexion): array {
    $identidad = requerirAutenticacion($conexion, 'historial_medico.ver', true);
    $idPaciente = (int) ($_GET['id_paciente'] ?? 0);
    $historial = historialMedico($conexion, $identidad, $idPaciente);
    registrarAuditoria($conexion, 'CONSULTORIO', 'historial_medico', 'VER', $idPaciente, null, null, ['consultas' => count($historial['consultas'])]);
    return ['status' => 'ok'] + $historial;
});
