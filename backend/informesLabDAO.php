<?php

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/codigos_pacientes.php';
require_once __DIR__ . '/auditoria_service.php';
require_once __DIR__ . '/laboratorio_catalogo.php';
require_once __DIR__ . '/calculos/ServicioResultados.php';

const MAXIMO_RESULTADO_LAB = 200;

$identidad = requerirAutenticacion($conexion, 'reportes.lab.editar', true);

try {
    switch ($_GET['q'] ?? '') {
        case 'detalle':
            obtenerDetalleLab($conexion);
            break;
        case 'guardar':
            validarCsrf();
            guardarResultadosLab($conexion, (int) $identidad['id_usuario']);
            break;
        default:
            responderJson(['status' => 'error', 'mensaje' => 'Operación no válida.'], 400);
    }
} catch (JsonException $e) {
    responderJson(['status' => 'error', 'mensaje' => 'Los resultados no contienen un JSON válido.'], 422);
} catch (Throwable $e) {
    error_log('informesLabDAO: ' . $e->getMessage());
    responderJson(['status' => 'error', 'mensaje' => 'No se pudo procesar el informe de laboratorio.'], 500);
}

function obtenerDetalleLab(mysqli $db): void
{
    $postulante = exigirPostulanteLab($db, (int) ($_GET['id_postulante'] ?? 0));
    $documento = ServicioResultados::leer($db, $postulante['id']);
    $valores = $documento['valores'] ?? [];
    $editados = array_flip(array_column($documento['ediciones'] ?? [], 'clave'));

    $filas = [];
    foreach (catalogoLaboratorio($postulante['escuela'], $postulante['es_mujer']) as $clave => $examen) {
        $id = idExamenLab($clave);
        unset($examen['copias']);
        $clave = ServicioResultados::claveGuardada($valores, $clave);
        $filas[] = $examen + [
            'id' => $id,
            'valor' => array_key_exists($clave, $valores) ? textoLaboratorio((string) $valores[$clave]) : '',
            // vacio: todavía sin valor; generado: lo puso el sistema al imprimir; cargado: lo escribió un usuario.
            'origen' => isset($editados[$clave]) ? 'cargado' : (array_key_exists($clave, $valores) ? 'generado' : 'vacio'),
        ];
    }

    responderJson([
        'status' => 'ok',
        'tiene_informe' => informeLaboratorioDeEscuela($postulante['escuela']) !== null,
        'resultados' => $filas,
    ]);
}

function guardarResultadosLab(mysqli $db, int $actor): void
{
    $postulante = exigirPostulanteLab($db, (int) ($_POST['id_postulante'] ?? 0));
    $recibidos = json_decode((string) ($_POST['resultados'] ?? ''), true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($recibidos) || $recibidos === []) {
        responderJson(['status' => 'error', 'mensaje' => 'No hay resultados modificados.'], 400);
    }

    // Solo se aceptan exámenes del informe del postulante.
    $claves = [];
    $catalogo = catalogoLaboratorio($postulante['escuela'], $postulante['es_mujer']);
    foreach (array_keys($catalogo) as $clave) $claves[idExamenLab($clave)] = $clave;

    $cambios = [];
    foreach ($recibidos as $id => $valor) {
        if (!isset($claves[$id]) || !is_string($valor)) {
            responderJson(['status' => 'error', 'mensaje' => 'Uno de los exámenes no corresponde a este informe.'], 400);
        }
        $nombre = $catalogo[$claves[$id]]['nombre'];
        $valor = trim((string) preg_replace('/\s+/u', ' ', $valor));
        if ($valor === '') {
            responderJson(['status' => 'error', 'mensaje' => "Complete el resultado de {$nombre}."], 400);
        }
        if (mb_strlen($valor, 'UTF-8') > MAXIMO_RESULTADO_LAB) {
            responderJson(['status' => 'error', 'mensaje' => "El resultado de {$nombre} admite hasta " . MAXIMO_RESULTADO_LAB . ' caracteres.'], 400);
        }
        // El PDF inserta el valor como HTML: así "< 0.5" se imprime tal cual.
        foreach ([$claves[$id], ...$catalogo[$claves[$id]]['copias']] as $clave) {
            $cambios[$clave] = htmlspecialchars($valor, ENT_NOQUOTES, 'UTF-8');
        }
    }

    // El valor anterior y el nuevo quedan en el propio resultado; en auditoría solo qué se tocó.
    ServicioResultados::editar($db, $postulante['id'], $cambios, $actor, static function () use ($db, $postulante, $catalogo, $claves, $recibidos): void {
        registrarAuditoria($db, 'POSTULANTES', 'resultados_laboratorio', 'MODIFICAR', $postulante['id'], null, null, [
            'examenes' => array_map(static fn(string $id): string => $catalogo[$claves[$id]]['nombre'], array_keys($recibidos)),
        ]);
    });
    responderJson(['status' => 'ok', 'mensaje' => 'Resultados de laboratorio guardados.']);
}

function idExamenLab(string $clave): string
{
    return 'e' . md5(ServicioResultados::claveNormalizada($clave));
}

function exigirPostulanteLab(mysqli $db, int $id): array
{
    $stmt = $db->prepare(
        "SELECT p.es_femenino, COALESCE(e.nombre, '') AS escuela
         FROM pacientes p
         LEFT JOIN escuelas e ON e.id_escuela = " . sqlIdEscuelaPaciente('p') . "
         WHERE p.id_paciente = ? AND p.activo = 1 AND " . sqlVisibleEnPostulantes('p')
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    if (!$fila) {
        responderJson(['status' => 'error', 'mensaje' => 'No se encontró el postulante activo.'], 404);
    }
    return ['id' => $id, 'es_mujer' => (int) $fila['es_femenino'] === 1, 'escuela' => $fila['escuela']];
}
