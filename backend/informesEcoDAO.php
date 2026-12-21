<?php

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/informes_eco_service.php';
require_once __DIR__ . '/informes_eco_lote.php';

$identidad = requerirAutenticacion($conexion, 'reportes.eco.imprimir', true);
$q = $_GET['q'] ?? '';

try {
    switch ($q) {
        case 'plantillas':
            listarPlantillasEco();
            break;
        case 'resultados':
            listarResultadosEco($conexion);
            break;
        case 'estado_imagenes':
            estadoImagenesEco($conexion);
            break;
        case 'detalle':
            obtenerDetalleEco($conexion);
            break;
        case 'guardar':
            if (!tienePermiso($identidad, 'reportes.eco.editar')) {
                responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para editar informes ECO.'], 403);
            }
            validarCsrf();
            guardarResultadoEco($conexion, $identidad);
            break;
        case 'imagenes':
            if (!tienePermiso($identidad, 'reportes.eco.editar')) {
                responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para editar informes ECO.'], 403);
            }
            if ($_POST === [] && (int) ($_SERVER["CONTENT_LENGTH"] ?? 0) > 0) {
                responderJson(["status" => "error", "mensaje" => "Las imágenes superan el tamaño máximo permitido por el servidor (" . ini_get("post_max_size") . "). Súbalas en tandas más chicas."], 413);
            }
            validarCsrf();
            guardarImagenesEco($conexion, $identidad);
            break;
        case 'lote_imagen':
            if (!tienePermiso($identidad, 'reportes.eco.editar')) {
                responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para editar informes ECO.'], 403);
            }
            servirImagenLoteEco();
            break;
        case 'lote_configuracion':
        case 'lote_configurar':
            if (!tienePermiso($identidad, 'reportes.eco.editar')) {
                responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para editar informes ECO.'], 403);
            }
            if ($q === 'lote_configuracion') responderConfiguracionLoteEco($conexion);
            validarCsrf();
            guardarConfiguracionLoteEco($conexion, $identidad);
            break;
        case 'lote_analizar':
        case 'lote_aplicar':
            if (!tienePermiso($identidad, 'reportes.eco.editar')) {
                responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para editar informes ECO.'], 403);
            }
            // Si el envío supera post_max_size PHP descarta todo el formulario (incluido el token).
            if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                responderJson(['status' => 'error', 'mensaje' => 'El comprimido supera el tamaño máximo permitido por el servidor (' . ini_get('post_max_size') . ').'], 413);
            }
            validarCsrf();
            $q === 'lote_analizar' ? analizarLoteEco($conexion) : aplicarLoteEco($conexion, $identidad);
            break;
        default:
            responderJson(['status' => 'error', 'mensaje' => 'Operación no válida.'], 400);
    }
} catch (JsonException $e) {
    responderJson(['status' => 'error', 'mensaje' => 'Los resultados recibidos no contienen un JSON válido.'], 400);
} catch (mysqli_sql_exception $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No se pudo guardar el informe ECO.'], 422);
} catch (RuntimeException $e) {
    responderJson(['status' => 'error', 'mensaje' => $e->getMessage()], 400);
} catch (Throwable $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No se pudo procesar el informe ECO.'], 500);
}

function listarPlantillasEco(): void
{
    $respuesta = [];
    foreach (plantillasInformeEco() as $codigo => $plantilla) {
        $respuesta[] = [
            'codigo' => $codigo,
            'nombre' => $plantilla['nombre'],
            'sexo' => $plantilla['sexo'],
            'imagenes_de' => $plantilla['imagenes_de'] ?? null,
        ];
    }
    responderJson(['status' => 'ok', 'plantillas' => $respuesta]);
}

function listarResultadosEco(mysqli $db): void
{
    $plantilla = exigirPlantillaEco($_GET['estudio'] ?? '');
    $ids = idsInformeEco($_GET['ids'] ?? []);
    if ($ids === []) responderJson(['status' => 'ok', 'resultados' => new stdClass()]);

    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT id_postulante, actualizado_en
            FROM postulantes_informes_eco
            WHERE codigo_estudio = ? AND id_postulante IN ({$marcas})";
    $stmt = $db->prepare($sql);
    $tipos = 's' . str_repeat('i', count($ids));
    $codigo = $plantilla['codigo'];
    $parametros = array_merge([$codigo], $ids);
    $stmt->bind_param($tipos, ...$parametros);
    $stmt->execute();
    $resultado = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $resultado[(string) $fila['id_postulante']] = ['actualizado_en' => $fila['actualizado_en']];
    }
    responderJson(['status' => 'ok', 'resultados' => $resultado ?: new stdClass()]);
}

/**
 * Estudios ECO que tienen al menos una imagen cargada, por postulante:
 *   {"58": ["ABDOMINAL_URGENCIA", "TESTICULAR"], ...}
 */
function estadoImagenesEco(mysqli $db): void
{
    $ids = idsInformeEco($_GET['ids'] ?? []);
    if ($ids === []) responderJson(['status' => 'ok', 'imagenes' => new stdClass()]);
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare(
        "SELECT id_postulante, codigo_estudio
         FROM postulantes_informes_eco
         WHERE id_postulante IN ({$marcas})
           AND JSON_LENGTH(imagenes) > 0"
    );
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $imagenes = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $imagenes[(string) $fila['id_postulante']][] = $fila['codigo_estudio'];
    }
    responderJson(['status' => 'ok', 'imagenes' => $imagenes ?: new stdClass()]);
}

function obtenerDetalleEco(mysqli $db): void
{
    $plantilla = exigirPlantillaEco($_GET['estudio'] ?? '');
    $id = (int) ($_GET['id_postulante'] ?? 0);
    $paciente = exigirPostulanteActivoEco($db, $id, $plantilla);

    $fila = filaInformeEco($db, $id, $plantilla['codigo']);
    $guardado = $fila !== null;
    $resultado = $guardado ? resultadosFilaEco($fila) : [];
    // Ginecológica toma las medidas de la Transvaginal; Transvaginal, las imágenes de la Ginecológica.
    $codigoMedidas = codigoMedidasInformeEco($plantilla);
    $filaMedidas = $codigoMedidas === $plantilla['codigo'] ? $fila : filaInformeEco($db, $id, $codigoMedidas);
    $medidasGuardadas = medidasFilaEco($filaMedidas);
    $resultado = normalizarResultadoInformeEco($plantilla, $resultado, $paciente, $medidasGuardadas);

    $codigoImagenes = codigoImagenesInformeEco($plantilla);
    $filaImagenes = $codigoImagenes === $plantilla['codigo'] ? $fila : filaInformeEco($db, $id, $codigoImagenes);

    $ayudas = ayudaMedidasInformeEco($plantilla, (int) $paciente['edad']);
    $compartidas = medidasCompartidasInformeEco($plantilla);
    $campos = array_map(static fn(array $campo): array => [
        'clave' => $campo['clave'],
        'etiqueta' => $campo['etiqueta'],
        'tipo' => $campo['tipo'],
        'grupo' => $campo['grupo'] ?? null,
        'medidas' => array_map(static fn(string $clave, string $etiqueta): array => [
            'clave' => $clave,
            'etiqueta' => $etiqueta,
            'ayuda' => $ayudas[$clave] ?? null,
            'compartida_con' => $compartidas[$clave] ?? [],
        ], array_keys($campo['medidas'] ?? []), array_values($campo['medidas'] ?? [])),
    ], $plantilla['campos']);

    responderJson([
        'status' => 'ok',
        'guardado' => $guardado,
        'actualizado_en' => $fila['actualizado_en'] ?? null,
        'imagenes' => imagenesInformeEco($filaImagenes['imagenes'] ?? null),
        'medidas_sin_guardar' => medidasPlantillaInformeEco($plantilla) !== []
            && medidasSinGuardarInformeEco($plantilla, $medidasGuardadas),
        'plantilla' => [
            'codigo' => $plantilla['codigo'],
            'nombre' => $plantilla['nombre'],
            'imagenes_de' => $plantilla['imagenes_de'] ?? null,
            'campos' => $campos,
        ],
        'paciente' => ['edad' => (int) $paciente['edad']],
        'resultado' => $resultado,
    ]);
}

function guardarResultadoEco(mysqli $db, array $identidad): void
{
    $plantilla = exigirPlantillaEco($_POST['estudio'] ?? '');
    $id = (int) ($_POST['id_postulante'] ?? 0);
    $paciente = exigirPostulanteActivoEco($db, $id, $plantilla);

    $json = (string) ($_POST['resultado'] ?? '');
    if ($json === '' || strlen($json) > 100000) {
        responderJson(['status' => 'error', 'mensaje' => 'Los resultados están vacíos o exceden el tamaño permitido.'], 400);
    }
    $recibido = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($recibido)) {
        responderJson(['status' => 'error', 'mensaje' => 'El formato de resultados no es válido.'], 400);
    }
    $resultado = normalizarResultadoInformeEco($plantilla, $recibido, $paciente);
    $actor = (int) $identidad['id_usuario'];
    $codigo = $plantilla['codigo'];
    $codigoMedidas = codigoMedidasInformeEco($plantilla);

    $db->begin_transaction();
    try {
        if ($codigoMedidas !== $codigo) {
            // Medidas compartidas (Ginecológica): se guardan en el estudio dueño, así los dos
            // informes muestran siempre los mismos valores. Se conservan las demás medidas suyas.
            $duena = filaInformeEco($db, $id, $codigoMedidas, true);
            $resultadoDuena = $duena !== null ? resultadosFilaEco($duena) : [];
            $resultadoDuena['medidas'] = array_merge(medidasFilaEco($duena) ?? [], $resultado['medidas']);
            guardarResultadosFilaEco($db, $id, $codigoMedidas, $resultadoDuena, $actor);
            unset($resultado['medidas']);
        }
        guardarResultadosFilaEco($db, $id, $codigo, $resultado, $actor);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    responderJson(['status' => 'ok', 'mensaje' => 'Resultado ECO guardado.']);
}

/** Fila guardada de un estudio del postulante, o null. Con $bloquear la reserva hasta el commit. */
function filaInformeEco(mysqli $db, int $id, string $codigo, bool $bloquear = false): ?array
{
    $stmt = $db->prepare(
        'SELECT resultados, imagenes, actualizado_en
         FROM postulantes_informes_eco
         WHERE id_postulante = ? AND codigo_estudio = ?' . ($bloquear ? ' FOR UPDATE' : '')
    );
    $stmt->bind_param('is', $id, $codigo);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function resultadosFilaEco(array $fila): array
{
    $resultado = json_decode((string) $fila['resultados'], true, 512, JSON_THROW_ON_ERROR);
    return is_array($resultado) ? $resultado : [];
}

/** Medidas guardadas en la fila; null si no hay fila o no tiene medidas. */
function medidasFilaEco(?array $fila): ?array
{
    if ($fila === null) return null;
    $medidas = resultadosFilaEco($fila)['medidas'] ?? null;
    return is_array($medidas) ? $medidas : null;
}

/** Guarda solo el texto/medidas; las imágenes se gestionan en guardarImagenesEco(). */
function guardarResultadosFilaEco(mysqli $db, int $id, string $codigo, array $resultado, int $actor): void
{
    $json = json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $stmt = $db->prepare(
        'INSERT INTO postulantes_informes_eco
            (id_postulante, codigo_estudio, resultados, actualizado_por)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            resultados = VALUES(resultados),
            actualizado_por = VALUES(actualizado_por),
            actualizado_en = CURRENT_TIMESTAMP'
    );
    $stmt->bind_param('issi', $id, $codigo, $json, $actor);
    $stmt->execute();
}

function guardarImagenesEco(mysqli $db, array $identidad): void
{
    $plantilla = exigirPlantillaEco($_POST['estudio'] ?? '');
    // Un estudio sin imágenes propias (Transvaginal) guarda en el que las comparte (Ginecológica).
    $plantilla = exigirPlantillaEco(codigoImagenesInformeEco($plantilla));
    $id = (int) ($_POST['id_postulante'] ?? 0);
    exigirPostulanteActivoEco($db, $id, $plantilla);
    // Si el informe aún no existe se crea sin texto: se usa el de la plantilla (y las medidas
    // generadas para el postulante) hasta que alguien lo edite y guarde.
    $resultadoJson = '{}';

    $stmtAnterior = $db->prepare(
        'SELECT imagenes
         FROM postulantes_informes_eco
         WHERE id_postulante = ? AND codigo_estudio = ?'
    );
    $stmtAnterior->bind_param('is', $id, $plantilla['codigo']);
    $stmtAnterior->execute();
    $anteriores = imagenesInformeEco($stmtAnterior->get_result()->fetch_assoc()['imagenes'] ?? null);

    $archivos = [];
    foreach (archivosSubidosEco($_FILES['imagenes'] ?? null) as $archivo) {
        $archivos[] = validarImagenInformeEco($archivo);
    }

    // "orden": lista final elegida en pantalla. Cada elemento es "g:<ruta guardada>" o
    // "n:<índice del archivo nuevo>". Las guardadas que no aparecen se eliminan; los
    // archivos nuevos que no aparezcan se agregan al final.
    $orden = json_decode((string) ($_POST['orden'] ?? '[]'), true);
    if (!is_array($orden)) {
        responderJson(['status' => 'error', 'mensaje' => 'La lista de imágenes no es válida.'], 400);
    }
    $plan = [];
    $usados = [];
    foreach ($orden as $elemento) {
        $elemento = (string) $elemento;
        if (str_starts_with($elemento, 'g:')) {
            $ruta = substr($elemento, 2);
            if (in_array($ruta, $anteriores, true) && !isset($usados[$elemento])) $plan[] = ['g', $ruta];
        } elseif (str_starts_with($elemento, 'n:') && ctype_digit(substr($elemento, 2))) {
            $indice = (int) substr($elemento, 2);
            if (isset($archivos[$indice]) && !isset($usados[$elemento])) $plan[] = ['n', $indice];
        } else {
            continue;
        }
        $usados[$elemento] = true;
    }
    foreach (array_keys($archivos) as $indice) {
        if (!isset($usados['n:' . $indice])) $plan[] = ['n', $indice];
    }
    if (count($plan) > MAX_IMAGENES_INFORME_ECO) {
        responderJson([
            'status' => 'error',
            'mensaje' => 'Cada estudio admite como máximo ' . MAX_IMAGENES_INFORME_ECO . ' imágenes.',
        ], 422);
    }

    $nuevosArchivos = [];
    $rutasNuevas = [];
    $transaccionIniciada = false;
    try {
        if ($archivos !== []) {
            $carpetaRelativa = 'uploads/informes_eco/' . $id . '/' . $plantilla['codigo'];
            $carpetaAbsoluta = dirname(__DIR__) . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $carpetaRelativa);
            if (!is_dir($carpetaAbsoluta)
                && !mkdir($carpetaAbsoluta, 0755, true)
                && !is_dir($carpetaAbsoluta)) {
                throw new RuntimeException('No se pudo crear la carpeta para las imágenes ECO.');
            }

            foreach ($archivos as $indice => $archivo) {
                $nombre = bin2hex(random_bytes(16)) . '.jpg';
                $rutaRelativa = $carpetaRelativa . '/' . $nombre;
                $rutaAbsoluta = $carpetaAbsoluta . DIRECTORY_SEPARATOR . $nombre;
                if (!normalizarImagenInformeEco($archivo, $rutaAbsoluta)) {
                    throw new RuntimeException('No se pudo guardar una de las imágenes ECO.');
                }
                $nuevosArchivos[] = $rutaRelativa;
                $rutasNuevas[$indice] = $rutaRelativa;
            }
        }

        $imagenesFinales = array_map(
            static fn(array $paso): string => $paso[0] === 'g' ? $paso[1] : $rutasNuevas[$paso[1]],
            $plan
        );

        $db->begin_transaction();
        $transaccionIniciada = true;
        $actor = (int) $identidad['id_usuario'];
        $codigo = $plantilla['codigo'];
        $imagenesJson = json_encode($imagenesFinales, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $stmt = $db->prepare(
            'INSERT INTO postulantes_informes_eco
                (id_postulante, codigo_estudio, resultados, imagenes, actualizado_por)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                imagenes = VALUES(imagenes),
                actualizado_por = VALUES(actualizado_por),
                actualizado_en = CURRENT_TIMESTAMP'
        );
        $stmt->bind_param('isssi', $id, $codigo, $resultadoJson, $imagenesJson, $actor);
        $stmt->execute();
        $db->commit();
        $transaccionIniciada = false;
    } catch (Throwable $e) {
        if ($transaccionIniciada) $db->rollback();
        foreach ($nuevosArchivos as $ruta) eliminarArchivoInformeEco($ruta);
        throw $e;
    }

    foreach (array_diff($anteriores, $imagenesFinales) as $ruta) {
        eliminarArchivoInformeEco($ruta);
    }

    responderJson([
        'status' => 'ok',
        'mensaje' => 'Imágenes ECO guardadas.',
        'imagenes' => $imagenesFinales,
    ]);
}

/** Reordena $_FILES['campo'] (subida múltiple) en una lista de archivos; ignora los vacíos. */
function archivosSubidosEco($campo): array
{
    if (!is_array($campo) || !isset($campo['name'])) return [];
    if (!is_array($campo['name'])) $campo = array_map(static fn($valor) => [$valor], $campo);
    $archivos = [];
    foreach (array_keys($campo['name']) as $i) {
        $archivo = [];
        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $clave) $archivo[$clave] = $campo[$clave][$i] ?? null;
        if ((int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $archivos[] = $archivo;
    }
    return $archivos;
}

/**
 * Guarda la imagen como JPG enderezada según su EXIF (fotos de celular),
 * con el lado mayor limitado a 1600 px para que el PDF no pese de más.
 */
function normalizarImagenInformeEco(array $archivo, string $destino): bool
{
    $origen = $archivo['temporal'];
    $imagen = match ($archivo['extension']) {
        'jpg' => @imagecreatefromjpeg($origen),
        'png' => @imagecreatefrompng($origen),
        'webp' => @imagecreatefromwebp($origen),
        default => false,
    };
    if ($imagen === false) return false;

    if ($archivo['extension'] === 'jpg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($origen);
        $giro = ['3' => 180, '6' => -90, '8' => 90][(string) ($exif['Orientation'] ?? '')] ?? 0;
        if ($giro !== 0) {
            $girada = imagerotate($imagen, $giro, 0);
            if ($girada !== false) {
                imagedestroy($imagen);
                $imagen = $girada;
            }
        }
    }

    $ancho = imagesx($imagen);
    $alto = imagesy($imagen);
    $escala = min(1, 1600 / max($ancho, $alto));
    $nuevoAncho = max(1, (int) round($ancho * $escala));
    $nuevoAlto = max(1, (int) round($alto * $escala));
    $lienzo = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
    // Fondo blanco para PNG/WEBP con transparencia.
    imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
    imagecopyresampled($lienzo, $imagen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
    imagedestroy($imagen);
    $ok = imagejpeg($lienzo, $destino, 88);
    imagedestroy($lienzo);
    return $ok;
}

function validarImagenInformeEco(array $archivo): array
{
    if ((int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('No se recibió una imagen ECO válida.');
    }
    if ((int) ($archivo['size'] ?? 0) <= 0 || (int) $archivo['size'] > 15 * 1024 * 1024) {
        throw new RuntimeException('Cada imagen ECO debe pesar como máximo 15 MB.');
    }

    $temporal = (string) ($archivo['tmp_name'] ?? '');
    if (!is_uploaded_file($temporal)) {
        throw new RuntimeException('No se recibió una imagen ECO válida.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($temporal);
    $extensiones = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extensiones[$mime]) || @getimagesize($temporal) === false) {
        throw new RuntimeException('Las imágenes ECO deben ser JPG, PNG o WEBP.');
    }

    return ['temporal' => $temporal, 'extension' => $extensiones[$mime]];
}

function eliminarArchivoInformeEco(?string $rutaRelativa): void
{
    if ($rutaRelativa === null
        || !preg_match('#^uploads/informes_eco/[0-9]+/[A-Z0-9_]+/[a-f0-9]{32}\.(jpg|png|webp)$#', $rutaRelativa)) {
        return;
    }
    $rutaAbsoluta = dirname(__DIR__) . DIRECTORY_SEPARATOR
        . str_replace('/', DIRECTORY_SEPARATOR, $rutaRelativa);
    if (is_file($rutaAbsoluta)) @unlink($rutaAbsoluta);
}

function exigirPlantillaEco($codigo): array
{
    $plantilla = plantillaInformeEco((string) $codigo);
    if ($plantilla === null) responderJson(['status' => 'error', 'mensaje' => 'Seleccione un estudio ECO válido.'], 400);
    return $plantilla;
}

/** Devuelve ['id', 'sexo', 'edad'] (edad al registrarse, como en los informes). */
function exigirPostulanteActivoEco(mysqli $db, int $id, array $plantilla): array
{
    if ($id <= 0) responderJson(['status' => 'error', 'mensaje' => 'Postulante no válido.'], 400);
    $stmt = $db->prepare(
        'SELECT p.es_femenino, ' . sqlEdadRegistroPaciente('p') . ' AS edad
         FROM pacientes p WHERE p.id_paciente = ? AND p.activo = 1'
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
    return ['id' => $id, 'sexo' => $sexo, 'edad' => (int) $fila['edad']];
}

function idsInformeEco($valores): array
{
    if (!is_array($valores)) $valores = [$valores];
    $ids = array_values(array_unique(array_filter(array_map('intval', $valores), static fn(int $id): bool => $id > 0)));
    return array_slice($ids, 0, 1000);
}
