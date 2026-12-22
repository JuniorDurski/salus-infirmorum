<?php

/* CONSULTORIO: pacientes del día, ficha médica, certificados, recetas y cierre de la consulta. */

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/consultorio_service.php';
require_once __DIR__ . '/../reportes/consultorio_html.php';

responderAccion(static function () use ($conexion): array {
    $q = $_GET['q'] ?? '';
    $lecturas = ['listar', 'ficha', 'plantillas', 'plantilla', 'documento'];
    // Ver la ficha o un documento ya emitido también se permite desde el historial.
    $identidad = in_array($q, ['ficha', 'documento'], true)
        ? requerirAlgunPermiso($conexion, ['consultorio.atender', 'historial_medico.ver'], true)
        : requerirAlgunPermiso($conexion, $q === 'cambiar_fecha_receta' ? ['consultorio.recetas.fecha'] : ($q === 'listar' ? ['consultorio.atender', 'consultorio.ver_todos'] : ['consultorio.atender']), true);
    if (!in_array($q, $lecturas, true)) validarCsrf();
    $idConsulta = (int) ($_POST['id_consulta'] ?? $_GET['id_consulta'] ?? 0);
    $idDocumento = (int) ($_POST['id_documento'] ?? $_GET['id_documento'] ?? 0);

    switch ($q) {
        case 'listar':
            $propio = (int) $identidad['id_usuario'];
            $idProfesional = (int) ($_GET['profesional'] ?? 0) ?: $propio;
            if ($idProfesional !== $propio && !tienePermiso($identidad, 'consultorio.ver_todos')) {
                throw new ErrorConsultorio('Solo puede ver sus propios pacientes.', 403);
            }
            return ['status' => 'ok', 'fecha' => date('d/m/Y'), 'solo_lectura' => $idProfesional !== $propio, 'pacientes' => pacientesDelDia($conexion, $idProfesional)];

        case 'iniciar':
            return ['status' => 'ok', 'id_consulta' => iniciarAtencion($conexion, $identidad, (int) ($_POST['id_agendamiento'] ?? 0))];

        case 'ficha':
            return abrirFicha($conexion, $identidad, $idConsulta);

        case 'borrador':
            return guardarBorrador($conexion, $identidad, $idConsulta);

        case 'guardar_ficha':
            return guardarFicha($conexion, $identidad, $idConsulta);

        case 'plantillas':
            return ['status' => 'ok', 'plantillas' => consultarFilas($conexion, 'SELECT id_plantilla, nombre, categoria, finalidad FROM certificado_plantillas WHERE activo = 1 ORDER BY categoria, orden, nombre')];

        case 'plantilla':
            $consulta = consultaPropia($conexion, $identidad, $idConsulta);
            $variables = variablesDeConsulta($conexion, $consulta);
            return ['status' => 'ok', 'plantilla' => plantillaParaConsulta(plantillaCertificado($conexion, (int) ($_GET['id_plantilla'] ?? 0), true), $variables), 'variables' => $variables];

        case 'documento':
            return verDocumento($conexion, $identidad, $idDocumento);

        case 'vista_previa':
            return ['status' => 'ok', 'html' => paginaDocumentoHtml(vistaPreviaDocumento($conexion, $identidad, $idConsulta))];

        case 'guardar_certificado':
            return guardarCertificadoConsulta($conexion, $identidad, $idConsulta);

        case 'guardar_receta':
            return guardarRecetaConsulta($conexion, $identidad, $idConsulta);

        case 'anular':
            anularDocumento($conexion, $identidad, $idDocumento);
            return ['status' => 'ok'];

        case 'cambiar_fecha_receta':
            cambiarFechaReceta($conexion, $identidad, $idDocumento);
            return ['status' => 'ok'];

        case 'finalizar':
            finalizarConsulta($conexion, $identidad, $idConsulta);
            return ['status' => 'ok'];
    }
    throw new ErrorConsultorio('Operación no válida.', 400);
});

/** Un documento emitido: su vista, sus versiones y, si es propio, lo necesario para editarlo. */
function verDocumento(mysqli $db, array $identidad, int $idDocumento): array
{
    $documento = documentoVisible($db, $identidad, $idDocumento);
    $consulta = consultaVisible($db, $identidad, (int) $documento['id_consulta']);
    $version = (int) ($_GET['version'] ?? 0);
    $vista = $version > 0 && $version !== (int) $documento['version'] ? documentoEnVersion($db, $documento, $version) : $documento;
    $esPropia = (int) $consulta['id_profesional'] === (int) $identidad['id_usuario'];
    $finalizada = $consulta['finalizada_en'] !== null;
    registrarAuditoria($db, 'CONSULTORIO', 'consultas_documentos', 'VER', $idDocumento, null, null, ['version' => (int) $vista['version']]);

    return [
        'status' => 'ok',
        'documento' => [
            'id_documento' => $idDocumento, 'id_consulta' => (int) $documento['id_consulta'], 'tipo' => $documento['tipo'],
            'titulo' => $documento['titulo'], 'version' => (int) $documento['version'], 'fecha_emision' => $documento['fecha_emision'],
            'anulado' => $documento['anulado_en'] !== null, 'finalizada' => $finalizada, 'contenido' => $documento['contenido'],
            'editable' => $esPropia && $documento['anulado_en'] === null && (!$finalizada || tienePermiso($identidad, 'consultorio.rectificar')),
            'puede_cambiar_fecha' => $documento['tipo'] === 'RECETA' && $documento['anulado_en'] === null && puedeCambiarFechaReceta($identidad, (int) $consulta['id_profesional']),
        ],
        'variables' => $esPropia && $documento['tipo'] === 'CERTIFICADO' ? variablesDeConsulta($db, $consulta, $documento) : null,
        'versiones' => versionesDocumento($db, $idDocumento),
        'html' => paginaDocumentoHtml($vista),
    ];
}
