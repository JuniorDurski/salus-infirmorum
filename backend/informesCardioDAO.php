<?php

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/codigos_pacientes.php';
require_once __DIR__ . '/informes_cardio_service.php';
require_once __DIR__ . '/informes_cardio_imagenes.php';

$identidad = requerirAutenticacion($conexion, 'reportes.cardio.imprimir', true);
$q = $_GET['q'] ?? '';

try {
    switch ($q) {
        case 'plantillas':
            listarPlantillasCardio();
            break;
        case 'estado':
            estadoInformesCardio($conexion);
            break;
        case 'detalle':
            obtenerDetalleCardio($conexion);
            break;
        case 'generar':
            exigirEdicionCardio($identidad);
            generarValoresCardio($conexion);
            break;
        case 'guardar':
            exigirEdicionCardio($identidad);
            validarCsrf();
            guardarResultadoCardio($conexion, $identidad);
            break;
        case 'restablecer':
            exigirEdicionCardio($identidad);
            validarCsrf();
            restablecerResultadoCardio($conexion);
            break;
        case 'imagenes':
            exigirEdicionCardio($identidad);
            if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                responderJson(['status' => 'error', 'mensaje' => 'Las imágenes superan el tamaño máximo permitido por el servidor (' . ini_get('post_max_size') . '). Súbalas en tandas más chicas.'], 413);
            }
            validarCsrf();
            guardarImagenesCardio($conexion, $identidad);
            break;
        default:
            responderJson(['status' => 'error', 'mensaje' => 'Operación no válida.'], 400);
    }
} catch (JsonException $e) {
    responderJson(['status' => 'error', 'mensaje' => 'Los resultados recibidos no contienen un JSON válido.'], 400);
} catch (mysqli_sql_exception $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No se pudo guardar el informe de cardiología.'], 422);
} catch (RuntimeException $e) {
    responderJson(['status' => 'error', 'mensaje' => $e->getMessage()], 400);
} catch (Throwable $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No se pudo procesar el informe de cardiología.'], 500);
}

function exigirEdicionCardio(array $identidad): void
{
    if (!tienePermiso($identidad, 'reportes.cardio.editar')) {
        responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para editar informes de cardiología.'], 403);
    }
}

function listarPlantillasCardio(): void
{
    $respuesta = [];
    foreach (plantillasInformeCardio() as $codigo => $plantilla) {
        $respuesta[] = [
            'codigo' => $codigo,
            'nombre' => $plantilla['nombre'],
            'sexo' => $plantilla['sexo'],
            'tipo' => $plantilla['tipo'],
            'imagenes' => !empty($plantilla['imagenes']),
        ];
    }
    responderJson(['status' => 'ok', 'plantillas' => $respuesta]);
}

/**
 * Estudios con resultados editados y estudios con imágenes, por postulante:
 *   {"guardados": {"58": ["ELECTROCARDIOGRAMA"]}, "imagenes": {"58": ["ERGOMETRIA"]}}
 */
function estadoInformesCardio(mysqli $db): void
{
    $ids = idsInformeCardio($_GET['ids'] ?? []);
    if ($ids === []) responderJson(['status' => 'ok', 'guardados' => new stdClass(), 'imagenes' => new stdClass()]);
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare(
        "SELECT id_postulante, codigo_estudio,
                JSON_LENGTH(resultados) > 0 AS editado,
                COALESCE(JSON_LENGTH(imagenes), 0) > 0 AS con_imagenes
         FROM postulantes_informes_cardio
         WHERE id_postulante IN ({$marcas})"
    );
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $guardados = [];
    $imagenes = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        if ((int) $fila['editado'] === 1) $guardados[(string) $fila['id_postulante']][] = $fila['codigo_estudio'];
        if ((int) $fila['con_imagenes'] === 1) $imagenes[(string) $fila['id_postulante']][] = $fila['codigo_estudio'];
    }
    responderJson(['status' => 'ok', 'guardados' => $guardados ?: new stdClass(), 'imagenes' => $imagenes ?: new stdClass()]);
}

/** Registro guardado del estudio (resultados decodificados e imágenes), o null. */
function registroCardio(mysqli $db, int $id, string $codigo): ?array
{
    $stmt = $db->prepare(
        'SELECT resultados, imagenes, actualizado_en
         FROM postulantes_informes_cardio
         WHERE id_postulante = ? AND codigo_estudio = ?'
    );
    $stmt->bind_param('is', $id, $codigo);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    if ($fila === null) return null;
    $resultados = json_decode((string) $fila['resultados'], true, 512, JSON_THROW_ON_ERROR);
    return [
        'resultados' => is_array($resultados) ? $resultados : [],
        'imagenes' => imagenesInformeCardio($fila['imagenes']),
        'actualizado_en' => $fila['actualizado_en'],
    ];
}

function obtenerDetalleCardio(mysqli $db): void
{
    $plantilla = exigirPlantillaCardio($_GET['estudio'] ?? '');
    $paciente = exigirPostulanteActivoCardio($db, (int) ($_GET['id_postulante'] ?? 0), $plantilla);
    $registro = registroCardio($db, $paciente['id'], $plantilla['codigo']);
    $guardado = $registro !== null && $registro['resultados'] !== [];
    $resultado = normalizarResultadoInformeCardio($plantilla, $registro['resultados'] ?? [], $paciente);

    $datosPlantilla = [
        'codigo' => $plantilla['codigo'],
        'nombre' => $plantilla['nombre'],
        'tipo' => $plantilla['tipo'],
        'imagenes' => !empty($plantilla['imagenes']),
    ];
    if ($plantilla['tipo'] === 'ergometria') {
        $datosPlantilla['estructura'] = estructuraErgometria();
    } elseif ($plantilla['tipo'] === 'ecocardio') {
        $datosPlantilla['estructura'] = estructuraEcocardio();
    } else {
        $datosPlantilla['campos'] = array_map(static fn(array $campo): array => [
            'clave' => $campo['clave'],
            'etiqueta' => $campo['etiqueta'],
            'unidad' => $campo['unidad'] ?? '',
            'rango' => rangoCampoCardio($campo, $paciente['sexo']),
        ], $plantilla['campos']);
    }

    responderJson([
        'status' => 'ok',
        'guardado' => $guardado,
        'actualizado_en' => $registro['actualizado_en'] ?? null,
        'paciente' => ['edad' => $paciente['edad'], 'sexo' => $paciente['sexo']],
        'imagenes' => $registro['imagenes'] ?? [],
        'plantilla' => $datosPlantilla,
        'resultado' => $resultado,
    ]);
}

/** Valores nuevos al azar dentro de los rangos normales (no se guardan). */
function generarValoresCardio(mysqli $db): void
{
    $plantilla = exigirPlantillaCardio($_GET['estudio'] ?? '');
    $paciente = exigirPostulanteActivoCardio($db, (int) ($_GET['id_postulante'] ?? 0), $plantilla);
    if ($plantilla['tipo'] === 'ecocardio') {
        responderJson(['status' => 'ok', 'resultado' => generarResultadoEcocardio($plantilla, $paciente, azarNuevoErgometria())]);
    }
    if ($plantilla['tipo'] !== 'ergometria') {
        responderJson(['status' => 'error', 'mensaje' => 'Este estudio genera sus valores en la pantalla.'], 400);
    }
    responderJson([
        'status' => 'ok',
        'resultado' => generarResultadoErgometria($plantilla, $paciente, azarNuevoErgometria()),
    ]);
}

function guardarResultadoCardio(mysqli $db, array $identidad): void
{
    $plantilla = exigirPlantillaCardio($_POST['estudio'] ?? '');
    $paciente = exigirPostulanteActivoCardio($db, (int) ($_POST['id_postulante'] ?? 0), $plantilla);

    $json = (string) ($_POST['resultado'] ?? '');
    if ($json === '' || strlen($json) > 200000) {
        responderJson(['status' => 'error', 'mensaje' => 'Los resultados están vacíos o exceden el tamaño permitido.'], 400);
    }
    $recibido = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($recibido)) {
        responderJson(['status' => 'error', 'mensaje' => 'El formato de resultados no es válido.'], 400);
    }
    $resultadoJson = json_encode(
        normalizarResultadoInformeCardio($plantilla, $recibido, $paciente),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    );
    $actor = (int) $identidad['id_usuario'];
    $codigo = $plantilla['codigo'];
    $id = $paciente['id'];
    $stmt = $db->prepare(
        'INSERT INTO postulantes_informes_cardio
            (id_postulante, codigo_estudio, resultados, actualizado_por)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            resultados = VALUES(resultados),
            actualizado_por = VALUES(actualizado_por),
            actualizado_en = CURRENT_TIMESTAMP'
    );
    $stmt->bind_param('issi', $id, $codigo, $resultadoJson, $actor);
    $stmt->execute();
    responderJson(['status' => 'ok', 'mensaje' => 'Resultado guardado.']);
}

/**
 * Borra lo editado: el informe vuelve a los valores generados automáticamente.
 * Si tiene imágenes se conservan (solo se vacían los resultados).
 */
function restablecerResultadoCardio(mysqli $db): void
{
    $plantilla = exigirPlantillaCardio($_POST['estudio'] ?? '');
    $paciente = exigirPostulanteActivoCardio($db, (int) ($_POST['id_postulante'] ?? 0), $plantilla);
    $id = $paciente['id'];
    $codigo = $plantilla['codigo'];
    $stmt = $db->prepare(
        "UPDATE postulantes_informes_cardio SET resultados = JSON_OBJECT()
         WHERE id_postulante = ? AND codigo_estudio = ? AND COALESCE(JSON_LENGTH(imagenes), 0) > 0"
    );
    $stmt->bind_param('is', $id, $codigo);
    $stmt->execute();
    $stmt = $db->prepare(
        'DELETE FROM postulantes_informes_cardio
         WHERE id_postulante = ? AND codigo_estudio = ? AND COALESCE(JSON_LENGTH(imagenes), 0) = 0'
    );
    $stmt->bind_param('is', $id, $codigo);
    $stmt->execute();
    responderJson(['status' => 'ok', 'mensaje' => 'Se restablecieron los valores automáticos.']);
}

/**
 * Guarda la lista final de imágenes. "orden" es la lista elegida en pantalla: cada
 * elemento es "g:<ruta guardada>" o "n:<índice del archivo nuevo>". Las guardadas que
 * no aparecen se eliminan.
 */
function guardarImagenesCardio(mysqli $db, array $identidad): void
{
    $plantilla = exigirPlantillaCardio($_POST['estudio'] ?? '');
    if (empty($plantilla['imagenes'])) {
        responderJson(['status' => 'error', 'mensaje' => 'Este estudio no admite imágenes.'], 400);
    }
    $paciente = exigirPostulanteActivoCardio($db, (int) ($_POST['id_postulante'] ?? 0), $plantilla);
    $id = $paciente['id'];
    $codigo = $plantilla['codigo'];
    $anteriores = registroCardio($db, $id, $codigo)['imagenes'] ?? [];

    $archivos = array_map('validarImagenCardio', archivosSubidosCardio($_FILES['imagenes'] ?? null));
    $orden = json_decode((string) ($_POST['orden'] ?? '[]'), true);
    if (!is_array($orden)) responderJson(['status' => 'error', 'mensaje' => 'La lista de imágenes no es válida.'], 400);
    $plan = [];
    $usados = [];
    foreach ($orden as $elemento) {
        $elemento = (string) $elemento;
        if (isset($usados[$elemento])) continue;
        if (str_starts_with($elemento, 'g:') && in_array(substr($elemento, 2), $anteriores, true)) {
            $plan[] = ['g', substr($elemento, 2)];
        } elseif (str_starts_with($elemento, 'n:') && ctype_digit(substr($elemento, 2)) && isset($archivos[(int) substr($elemento, 2)])) {
            $plan[] = ['n', (int) substr($elemento, 2)];
        } else {
            continue;
        }
        $usados[$elemento] = true;
    }
    foreach (array_keys($archivos) as $indice) {
        if (!isset($usados['n:' . $indice])) $plan[] = ['n', $indice];
    }
    if (count($plan) > MAX_IMAGENES_INFORME_CARDIO) {
        responderJson(['status' => 'error', 'mensaje' => 'Cada estudio admite como máximo ' . MAX_IMAGENES_INFORME_CARDIO . ' imágenes.'], 422);
    }

    $nuevas = [];
    try {
        if ($archivos !== []) {
            $carpetaRelativa = 'uploads/informes_cardio/' . $id . '/' . $codigo;
            $carpeta = dirname(__DIR__) . '/' . $carpetaRelativa;
            if (!is_dir($carpeta) && !mkdir($carpeta, 0755, true) && !is_dir($carpeta)) {
                throw new RuntimeException('No se pudo crear la carpeta para las imágenes.');
            }
            foreach ($archivos as $indice => $archivo) {
                $nombre = bin2hex(random_bytes(16)) . '.jpg';
                if (!guardarImagenCardio($archivo, $carpeta . '/' . $nombre)) {
                    throw new RuntimeException('No se pudo guardar una de las imágenes.');
                }
                $nuevas[$indice] = $carpetaRelativa . '/' . $nombre;
            }
        }
        $finales = array_map(static fn(array $paso): string => $paso[0] === 'g' ? $paso[1] : $nuevas[$paso[1]], $plan);
        $imagenesJson = json_encode($finales, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $actor = (int) $identidad['id_usuario'];
        // Sin resultados editados se guarda un objeto vacío: el informe sigue con los valores automáticos.
        $stmt = $db->prepare(
            "INSERT INTO postulantes_informes_cardio
                (id_postulante, codigo_estudio, resultados, imagenes, actualizado_por)
             VALUES (?, ?, JSON_OBJECT(), ?, ?)
             ON DUPLICATE KEY UPDATE
                imagenes = VALUES(imagenes),
                actualizado_por = VALUES(actualizado_por),
                actualizado_en = CURRENT_TIMESTAMP"
        );
        $stmt->bind_param('issi', $id, $codigo, $imagenesJson, $actor);
        $stmt->execute();
    } catch (Throwable $e) {
        foreach ($nuevas as $ruta) eliminarImagenCardio($ruta);
        throw $e;
    }
    foreach (array_diff($anteriores, $finales) as $ruta) eliminarImagenCardio($ruta);

    responderJson(['status' => 'ok', 'mensaje' => 'Imágenes guardadas.', 'imagenes' => $finales]);
}

function exigirPlantillaCardio($codigo): array
{
    $plantilla = plantillaInformeCardio((string) $codigo);
    if ($plantilla === null) responderJson(['status' => 'error', 'mensaje' => 'Seleccione un estudio válido.'], 400);
    return $plantilla;
}

/**
 * Valida que el postulante exista y corresponda al estudio.
 * Devuelve ['id', 'sexo', 'edad', 'escuela'] (edad al registrarse, como en los informes).
 */
function exigirPostulanteActivoCardio(mysqli $db, int $id, array $plantilla): array
{
    if ($id <= 0) responderJson(['status' => 'error', 'mensaje' => 'Postulante no válido.'], 400);
    $stmt = $db->prepare(
        'SELECT p.es_femenino, ' . sqlEdadRegistroPaciente('p') . ' AS edad, e.nombre AS escuela
         FROM pacientes p
         LEFT JOIN escuelas e ON e.id_escuela = ' . sqlIdEscuelaPaciente('p') . '
         WHERE p.id_paciente = ? AND p.activo = 1'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    if ($fila === null) {
        responderJson(['status' => 'error', 'mensaje' => 'No se encontró el postulante activo.'], 404);
    }
    $sexo = (int) $fila['es_femenino'] === 1 ? 'FEMENINO' : 'MASCULINO';
    if ($plantilla['sexo'] !== null && $plantilla['sexo'] !== $sexo) {
        responderJson([
            'status' => 'error',
            'mensaje' => 'El estudio ' . $plantilla['nombre'] . ' no corresponde al sexo del postulante.',
        ], 422);
    }
    return ['id' => $id, 'sexo' => $sexo, 'edad' => (int) $fila['edad'], 'escuela' => (string) ($fila['escuela'] ?? '')];
}

function idsInformeCardio($valores): array
{
    if (!is_array($valores)) $valores = [$valores];
    $ids = array_values(array_unique(array_filter(array_map('intval', $valores), static fn(int $id): bool => $id > 0)));
    return array_slice($ids, 0, 1000);
}
