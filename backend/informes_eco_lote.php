<?php

/**
 * Carga masiva de imágenes ECO desde un comprimido del ecógrafo.
 * Se acepta zip, rar, 7z, tar, tar.gz, etc.: lo que no es zip se convierte
 * a zip al subirlo (convertirAZipLoteEco) y el resto trabaja siempre con zip.
 *
 * El zip trae una carpeta por postulante nombrada con sus apellidos
 * ("aguilera_gauto20261102-132226-6BDC/ABD.../*.JPG"). Las imágenes se toman
 * en orden de captura (nombre de archivo) y se asignan a los estudios según la
 * escuela y el sexo. Cada escuela puede tener su orden (escuelas_imagenes_eco);
 * las demás usan el general de estudiosGeneralesLoteEco().
 *
 * El zip se conserva en uploads/informes_eco/lotes/; las imágenes se extraen
 * a archivos temporales que se borran al terminar.
 */

const LOTE_ECO_CARPETA = 'uploads/informes_eco/lotes';
const LOTE_ECO_MAX_ENTRADAS = 5000;
const LOTE_ECO_MAX_IMAGEN = 15 * 1024 * 1024;
const LOTE_ECO_SIMILITUD_MINIMA = 0.75;
const LOTE_ECO_POSICIONES = 10; // número de imagen más alto que se puede elegir
const LOTE_ECO_DESCARTAR = 'DESCARTAR'; // imagen que no corresponde a ningún estudio

require_once __DIR__ . '/codigos_pacientes.php';

/**
 * Estudio de cada imagen (la 1.ª, la 2.ª…) en las escuelas sin configuración propia.
 * Las imágenes que no son de ningún estudio, como el ecocardio de los varones, se descartan.
 */
function estudiosGeneralesLoteEco(): array
{
    return [
        'MASCULINO' => ['ABDOMINAL_URGENCIA', 'TESTICULAR'],
        'FEMENINO' => ['ABDOMINAL_URGENCIA', 'GINECOLOGICA', 'MAMARIA'],
    ];
}

/** Configuración guardada: [id_escuela => ['MASCULINO' => [...], 'FEMENINO' => [...]]]. */
function estudiosPorEscuelaLoteEco(mysqli $db): array
{
    $escuelas = [];
    foreach ($db->query('SELECT id_escuela, es_femenino, estudios FROM escuelas_imagenes_eco') as $fila) {
        $id = (int) $fila['id_escuela'];
        $escuelas[$id] ??= estudiosGeneralesLoteEco();
        $escuelas[$id][(int) $fila['es_femenino'] === 1 ? 'FEMENINO' : 'MASCULINO'] =
            json_decode((string) $fila['estudios'], true, 4, JSON_THROW_ON_ERROR);
    }
    return $escuelas;
}

/** Estudios con imágenes propias que admite cada sexo. */
function estudiosElegiblesLoteEco(string $sexo): array
{
    return array_keys(array_filter(
        plantillasInformeEco(),
        static fn(array $p): bool => !isset($p['imagenes_de']) && in_array($p['sexo'], [null, $sexo], true)
    ));
}

function responderConfiguracionLoteEco(mysqli $db): void
{
    responderJson([
        'status' => 'ok',
        'posiciones' => LOTE_ECO_POSICIONES,
        'general' => estudiosGeneralesLoteEco(),
        'escuelas' => (object) estudiosPorEscuelaLoteEco($db),
        'elegibles' => ['MASCULINO' => estudiosElegiblesLoteEco('MASCULINO'), 'FEMENINO' => estudiosElegiblesLoteEco('FEMENINO')],
    ]);
}

/** Guarda qué número de imagen corresponde a cada estudio en una escuela, para varones y mujeres. */
function guardarConfiguracionLoteEco(mysqli $db, array $identidad): void
{
    $idEscuela = (int) ($_POST['id_escuela'] ?? 0);
    $stmt = $db->prepare('SELECT 1 FROM escuelas WHERE id_escuela = ?');
    $stmt->bind_param('i', $idEscuela);
    $stmt->execute();
    if ($stmt->get_result()->fetch_row() === null) throw new RuntimeException('Seleccione una escuela.');

    $recibido = json_decode((string) ($_POST['estudios'] ?? ''), true, 4, JSON_THROW_ON_ERROR);
    $listas = [];
    foreach (['MASCULINO' => 'varón', 'FEMENINO' => 'mujer'] as $sexo => $nombre) {
        $listas[$sexo] = validarEstudiosLoteEco($recibido[$sexo] ?? null, $sexo, $nombre);
    }

    $actor = (int) $identidad['id_usuario'];
    $stmt = $db->prepare(
        'INSERT INTO escuelas_imagenes_eco (id_escuela, es_femenino, estudios, actualizado_por)
         VALUES (?, 0, ?, ?), (?, 1, ?, ?)
         ON DUPLICATE KEY UPDATE estudios = VALUES(estudios), actualizado_por = VALUES(actualizado_por)'
    );
    $varon = json_encode($listas['MASCULINO'], JSON_THROW_ON_ERROR);
    $mujer = json_encode($listas['FEMENINO'], JSON_THROW_ON_ERROR);
    $stmt->bind_param('isiisi', $idEscuela, $varon, $actor, $idEscuela, $mujer, $actor);
    $stmt->execute();
    responderConfiguracionLoteEco($db);
}

/** Lista de estudios por número de imagen; "DESCARTAR" en las que no son de ninguno. */
function validarEstudiosLoteEco($lista, string $sexo, string $nombre): array
{
    if (!is_array($lista) || count($lista) > LOTE_ECO_POSICIONES) throw new RuntimeException('La configuración no es válida.');
    $lista = array_values($lista);
    while ($lista !== [] && end($lista) === LOTE_ECO_DESCARTAR) array_pop($lista);
    $permitidos = [...estudiosElegiblesLoteEco($sexo), LOTE_ECO_DESCARTAR];
    foreach ($lista as $codigo) {
        if (!in_array($codigo, $permitidos, true)) throw new RuntimeException("Hay un estudio no válido en {$nombre}.");
    }
    $estudios = array_diff($lista, [LOTE_ECO_DESCARTAR]);
    if ($estudios === []) throw new RuntimeException("Elija la imagen de al menos un estudio para {$nombre}.");
    if (count($estudios) !== count(array_unique($estudios))) throw new RuntimeException("Hay un estudio repetido en {$nombre}.");
    return $lista;
}

/** Sube el zip, lo guarda y devuelve la propuesta de asignación carpeta → postulante. */
function analizarLoteEco(mysqli $db): void
{
    $archivo = $_FILES['comprimido'] ?? null;
    $error = (int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('El comprimido supera el tamaño máximo permitido por el servidor (' . ini_get('upload_max_filesize') . ').');
    }
    if ($archivo === null || $error !== UPLOAD_ERR_OK || !is_uploaded_file((string) $archivo['tmp_name'])) {
        throw new RuntimeException('Seleccione un archivo comprimido (.zip, .rar, .7z, .tar…).');
    }

    // RAR, 7z, tar… se convierten a un .zip equivalente; desde aquí todo trabaja sobre zip.
    $rutaZip = convertirAZipLoteEco((string) $archivo['tmp_name']);
    $convertido = $rutaZip !== $archivo['tmp_name'];
    try {
        $zip = new ZipArchive();
        if ($zip->open($rutaZip, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('El archivo no es un comprimido válido.');
        }
        $carpetas = carpetasLoteEco($zip);
        $zip->close();
        if ($carpetas === []) {
            throw new RuntimeException('El comprimido no contiene carpetas con imágenes JPG, PNG o WEBP.');
        }

        $candidatos = candidatosLoteEco($db, idsInformeEco($_POST['ids'] ?? []));
        if ($candidatos === []) {
            throw new RuntimeException('No hay postulantes en la lista para emparejar. Ajuste los filtros de búsqueda.');
        }

        $carpetaAbsoluta = rutaAbsolutaLoteEco(LOTE_ECO_CARPETA);
        if (!is_dir($carpetaAbsoluta) && !mkdir($carpetaAbsoluta, 0755, true) && !is_dir($carpetaAbsoluta)) {
            throw new RuntimeException('No se pudo crear la carpeta para guardar los comprimidos.');
        }
        $original = preg_replace('/[^A-Za-z0-9_.-]+/', '_', preg_replace('/\.tar$/i', '', pathinfo((string) $archivo['name'], PATHINFO_FILENAME)));
        $lote = date('Ymd-His') . '-' . bin2hex(random_bytes(16)) . '-' . substr(trim((string) $original, '_.-') ?: 'eco', 0, 80) . '.zip';
        $destino = $carpetaAbsoluta . DIRECTORY_SEPARATOR . $lote;
        $guardado = $convertido ? rename($rutaZip, $destino) : move_uploaded_file($rutaZip, $destino);
        if (!$guardado) {
            throw new RuntimeException('No se pudo guardar el comprimido.');
        }
    } finally {
        if ($convertido && is_file($rutaZip)) @unlink($rutaZip);
    }

    $filas = emparejarLoteEco(array_keys($carpetas), $candidatos);
    foreach ($filas as &$fila) {
        $fila['imagenes'] = count($carpetas[$fila['carpeta']]);
        $fila['entradas'] = $carpetas[$fila['carpeta']];
    }
    unset($fila);

    responderJson(['status' => 'ok', 'lote' => $lote, 'carpetas' => $filas]);
}

/**
 * Devuelve la ruta de un .zip con el contenido del comprimido subido.
 * Si ya es zip se devuelve la misma ruta; si es RAR, 7z, tar, tar.gz, etc. se
 * extrae con una herramienta del sistema (tar de Windows/libarchive, 7-Zip o
 * UnRAR) a una carpeta temporal y se vuelve a empaquetar como zip, conservando
 * la estructura de carpetas y solo las imágenes.
 */
function convertirAZipLoteEco(string $ruta): string
{
    $firma = (string) file_get_contents($ruta, false, null, 0, 4);
    if ($firma === "PK\x03\x04" || $firma === "PK\x05\x06") return $ruta;

    $temporal = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ecolote-' . bin2hex(random_bytes(8));
    if (!mkdir($temporal, 0700)) throw new RuntimeException('No se pudo preparar la descompresión.');
    try {
        if (!extraerComprimidoLoteEco($ruta, $temporal)) {
            throw new RuntimeException('No se pudo descomprimir el archivo. Formatos admitidos: ZIP, RAR, 7Z, TAR, TAR.GZ, TAR.BZ2, TAR.XZ (sin contraseña).');
        }
        $rutaZip = tempnam(sys_get_temp_dir(), 'ecozip');
        $zip = new ZipArchive();
        if ($zip->open($rutaZip, ZipArchive::OVERWRITE) !== true) {
            @unlink($rutaZip);
            throw new RuntimeException('No se pudo preparar el comprimido.');
        }
        $entradas = 0;
        $base = strlen($temporal) + 1;
        $iterador = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($temporal, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterador as $archivo) {
            /** @var SplFileInfo $archivo */
            if ($archivo->isLink() || !$archivo->isFile()) continue;
            if (!preg_match('/\.(jpe?g|png|webp)$/i', $archivo->getFilename())) continue;
            if ($archivo->getSize() <= 0 || $archivo->getSize() > LOTE_ECO_MAX_IMAGEN) continue;
            if (++$entradas > LOTE_ECO_MAX_ENTRADAS) {
                $zip->close();
                @unlink($rutaZip);
                throw new RuntimeException('El comprimido tiene demasiados archivos.');
            }
            $relativa = str_replace('\\', '/', substr($archivo->getPathname(), $base));
            $zip->addFile($archivo->getPathname(), $relativa);
            $zip->setCompressionName($relativa, ZipArchive::CM_STORE); // los JPG ya vienen comprimidos
        }
        if (!$zip->close()) {
            @unlink($rutaZip);
            throw new RuntimeException('No se pudo preparar el comprimido.');
        }
        if ($entradas === 0) {
            @unlink($rutaZip);
            throw new RuntimeException('El comprimido no contiene carpetas con imágenes JPG, PNG o WEBP.');
        }
        return $rutaZip;
    } finally {
        eliminarDirectorioLoteEco($temporal);
    }
}

/** Prueba las herramientas de descompresión disponibles hasta que una funcione. */
function extraerComprimidoLoteEco(string $archivo, string $destino): bool
{
    $windows = DIRECTORY_SEPARATOR === '\\';
    $sistema = getenv('SystemRoot') ?: 'C:\\Windows';
    $programas = array_filter([getenv('ProgramFiles'), getenv('ProgramFiles(x86)'), getenv('ProgramW6432')]);

    $herramientas = [];
    // tar de Windows 10/11 es bsdtar (libarchive): lee zip, rar, rar5, 7z, tar.*, cab, iso.
    foreach ($windows ? [$sistema . '\\System32\\tar.exe'] : ['/usr/bin/bsdtar', '/usr/local/bin/bsdtar'] as $tar) {
        $herramientas[] = [$tar, ['-x', '-f', $archivo, '-C', $destino]];
    }
    foreach ($windows ? array_map(static fn($p) => $p . '\\7-Zip\\7z.exe', $programas) : ['/usr/bin/7z', '/usr/bin/7za', '/usr/bin/7zz'] as $sieteZip) {
        $herramientas[] = [$sieteZip, ['x', '-y', '-p-', '-o' . $destino, $archivo]];
    }
    foreach ($windows ? array_map(static fn($p) => $p . '\\WinRAR\\UnRAR.exe', $programas) : ['/usr/bin/unrar'] as $unrar) {
        $herramientas[] = [$unrar, ['x', '-y', '-p-', '-o+', $archivo, $destino . DIRECTORY_SEPARATOR]];
    }
    if (!$windows) {
        // GNU tar: al menos tar, tar.gz, tar.bz2 y tar.xz.
        $herramientas[] = ['/bin/tar', ['-x', '-f', $archivo, '-C', $destino, '--no-same-owner']];
    }

    foreach ($herramientas as [$ejecutable, $argumentos]) {
        if (!is_file($ejecutable)) continue;
        $proceso = proc_open(
            array_merge([$ejecutable], $argumentos),
            [0 => ['pipe', 'r'], 1 => ['file', $windows ? 'NUL' : '/dev/null', 'w'], 2 => ['file', $windows ? 'NUL' : '/dev/null', 'w']],
            $tuberias,
            null,
            null,
            ['bypass_shell' => true]
        );
        if (!is_resource($proceso)) continue;
        fclose($tuberias[0]); // sin entrada: si pide contraseña, falla en vez de quedar esperando
        $codigo = proc_close($proceso);
        if ($codigo === 0 && (new FilesystemIterator($destino))->valid()) return true;
        // Limpia lo que haya quedado a medias antes de probar con la siguiente herramienta.
        eliminarDirectorioLoteEco($destino);
        mkdir($destino, 0700);
    }
    return false;
}

function eliminarDirectorioLoteEco(string $directorio): void
{
    if (!is_dir($directorio)) return;
    $iterador = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directorio, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterador as $item) {
        /** @var SplFileInfo $item */
        $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($directorio);
}

function rutaZipLoteEco(string $lote): string
{
    if (!preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{32}-[A-Za-z0-9_.-]{1,80}\.zip$/', $lote)) {
        throw new RuntimeException('Comprimido no válido. Vuelva a subirlo.');
    }
    $rutaZip = rutaAbsolutaLoteEco(LOTE_ECO_CARPETA . '/' . $lote);
    if (!is_file($rutaZip)) throw new RuntimeException('No se encontró el comprimido. Vuelva a subirlo.');
    return $rutaZip;
}

/** Devuelve una imagen del zip tal cual, para la vista previa antes de cargar. */
function servirImagenLoteEco(): void
{
    $rutaZip = rutaZipLoteEco((string) ($_GET['lote'] ?? ''));
    $entrada = (string) ($_GET['entrada'] ?? '');
    $zip = new ZipArchive();
    if ($zip->open($rutaZip, ZipArchive::RDONLY) !== true) throw new RuntimeException('No se pudo abrir el comprimido.');
    try {
        // Solo se sirven las imágenes que el análisis reconoce, nunca otra entrada del zip.
        $validas = array_merge(...array_values(carpetasLoteEco($zip)));
        $info = $zip->statName($entrada);
        if (!in_array($entrada, $validas, true) || $info === false || (int) $info['size'] > LOTE_ECO_MAX_IMAGEN) {
            throw new RuntimeException('Imagen no encontrada en el comprimido.');
        }
        $contenido = $zip->getFromName($entrada);
    } finally {
        $zip->close();
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer((string) $contenido);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new RuntimeException('El archivo no es una imagen válida.');
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($contenido));
    header('Cache-Control: private, max-age=600');
    header('X-Content-Type-Options: nosniff');
    echo $contenido;
    exit;
}

/** Carga las imágenes del lote con las asignaciones confirmadas por el usuario. */
function aplicarLoteEco(mysqli $db, array $identidad): void
{
    $rutaZip = rutaZipLoteEco((string) ($_POST['lote'] ?? ''));

    $asignaciones = json_decode((string) ($_POST['asignaciones'] ?? '[]'), true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($asignaciones)) throw new RuntimeException('Asignaciones no válidas.');
    $reemplazar = ($_POST['reemplazar'] ?? '1') === '1';

    $zip = new ZipArchive();
    if ($zip->open($rutaZip, ZipArchive::RDONLY) !== true) throw new RuntimeException('No se pudo abrir el comprimido.');
    $carpetas = carpetasLoteEco($zip);

    $porPostulante = [];
    $descartadas = []; // imágenes que el usuario marcó como que no corresponden
    $previstos = []; // estudios que mostró la pantalla para cada postulante
    foreach ($asignaciones as $asignacion) {
        $carpeta = (string) ($asignacion['carpeta'] ?? '');
        $id = (int) ($asignacion['id_postulante'] ?? 0);
        if ($id <= 0) continue;
        if (!isset($carpetas[$carpeta])) throw new RuntimeException("La carpeta {$carpeta} no está en el comprimido.");
        if (isset($porPostulante[$id])) throw new RuntimeException('Un mismo postulante quedó asignado a dos carpetas. Revise la lista.');
        $porPostulante[$id] = $carpeta;
        $previstos[$id] = $asignacion['estudios'] ?? null;
        $descartadas[$id] = array_filter((array) ($asignacion['descartadas'] ?? []), 'is_string');
    }
    if ($porPostulante === []) throw new RuntimeException('No hay carpetas asignadas a postulantes.');

    $stmtPaciente = $db->prepare(
        'SELECT p.nombre, p.es_femenino, ' . sqlIdEscuelaPaciente('p') . ' AS id_escuela
           FROM pacientes p
          WHERE p.id_paciente = ? AND p.activo = 1'
    );
    $general = estudiosGeneralesLoteEco();
    $porEscuela = estudiosPorEscuelaLoteEco($db);
    $actor = (int) $identidad['id_usuario'];
    $resumen = ['cargadas' => 0, 'omitidas' => 0, 'descartadas' => 0, 'postulantes' => 0, 'errores' => []];

    try {
        foreach ($porPostulante as $id => $carpeta) {
            $stmtPaciente->bind_param('i', $id);
            $stmtPaciente->execute();
            $paciente = $stmtPaciente->get_result()->fetch_assoc();
            if ($paciente === null) {
                $resumen['errores'][] = "{$carpeta}: el postulante ya no está activo.";
                continue;
            }
            $sexo = (int) $paciente['es_femenino'] === 1 ? 'FEMENINO' : 'MASCULINO';
            $codigos = ($porEscuela[(int) $paciente['id_escuela']] ?? $general)[$sexo];
            // Otro usuario pudo cambiar la configuración: nunca cargar distinto de lo que se revisó.
            if ($previstos[$id] !== $codigos) {
                $resumen['errores'][] = "{$paciente['nombre']}: cambió la configuración de imágenes de la escuela. Vuelva a abrir la carga y revise.";
                continue;
            }
            // Las que quedan se numeran de nuevo, igual que en la pantalla.
            $imagenes = array_values(array_diff($carpetas[$carpeta], $descartadas[$id]));
            $resumen['descartadas'] += count($carpetas[$carpeta]) - count($imagenes);
            $cargoAlguna = false;
            foreach ($imagenes as $posicion => $entrada) {
                $codigo = $codigos[$posicion] ?? LOTE_ECO_DESCARTAR;
                if ($codigo === LOTE_ECO_DESCARTAR) {
                    $resumen['descartadas']++;
                    continue;
                }
                try {
                    if (guardarImagenLoteEco($db, $zip, $entrada, $id, $codigo, $actor, $reemplazar)) {
                        $resumen['cargadas']++;
                        $cargoAlguna = true;
                    } else {
                        $resumen['omitidas']++;
                    }
                } catch (RuntimeException $e) {
                    $resumen['errores'][] = "{$paciente['nombre']} ({$entrada}): " . $e->getMessage();
                }
            }
            if ($cargoAlguna) $resumen['postulantes']++;
        }
    } finally {
        $zip->close();
    }

    responderJson(['status' => 'ok'] + $resumen);
}

/**
 * Extrae una imagen a un temporal, la normaliza y la deja como imagen 1 del estudio.
 * Devuelve false si el estudio ya tenía imagen y no se pidió reemplazar.
 */
function guardarImagenLoteEco(mysqli $db, ZipArchive $zip, string $entrada, int $id, string $codigo, int $actor, bool $reemplazar): bool
{
    $stmt = $db->prepare('SELECT imagenes FROM postulantes_informes_eco WHERE id_postulante = ? AND codigo_estudio = ?');
    $stmt->bind_param('is', $id, $codigo);
    $stmt->execute();
    $imagenesActuales = imagenesInformeEco($stmt->get_result()->fetch_assoc()['imagenes'] ?? null);
    $anterior = $imagenesActuales[0] ?? null;
    if ($anterior !== null && !$reemplazar) return false;

    $info = $zip->statName($entrada);
    if ($info === false || (int) $info['size'] <= 0 || (int) $info['size'] > LOTE_ECO_MAX_IMAGEN) {
        throw new RuntimeException('imagen vacía o de más de 15 MB.');
    }

    $temporal = tempnam(sys_get_temp_dir(), 'eco');
    $rutaRelativa = null;
    try {
        $origen = $zip->getStream($entrada);
        if ($origen === false) throw new RuntimeException('no se pudo extraer la imagen.');
        $destino = fopen($temporal, 'wb');
        stream_copy_to_stream($origen, $destino, LOTE_ECO_MAX_IMAGEN + 1);
        fclose($origen);
        fclose($destino);

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporal);
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        if ($extension === null || @getimagesize($temporal) === false) {
            throw new RuntimeException('no es una imagen JPG, PNG o WEBP válida.');
        }

        $carpetaRelativa = 'uploads/informes_eco/' . $id . '/' . $codigo;
        $carpetaAbsoluta = rutaAbsolutaLoteEco($carpetaRelativa);
        if (!is_dir($carpetaAbsoluta) && !mkdir($carpetaAbsoluta, 0755, true) && !is_dir($carpetaAbsoluta)) {
            throw new RuntimeException('no se pudo crear la carpeta de imágenes.');
        }
        $nombre = bin2hex(random_bytes(16)) . '.jpg';
        $rutaRelativa = $carpetaRelativa . '/' . $nombre;
        if (!normalizarImagenInformeEco(['temporal' => $temporal, 'extension' => $extension], $carpetaAbsoluta . DIRECTORY_SEPARATOR . $nombre)) {
            throw new RuntimeException('no se pudo procesar la imagen.');
        }

        // Si el informe aún no existe se crea sin texto: se usa el de la plantilla (y las medidas
        // generadas para el postulante) hasta que alguien lo edite y guarde.
        $resultadoJson = '{}';
        // Solo reemplaza la primera imagen: el texto del informe y las demás imágenes se conservan.
        $imagenesActuales[0] = $rutaRelativa;
        $imagenesJson = json_encode(array_values($imagenesActuales), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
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
    } catch (Throwable $e) {
        if ($rutaRelativa !== null) eliminarArchivoInformeEco($rutaRelativa);
        throw $e instanceof RuntimeException ? $e : new RuntimeException('no se pudo guardar la imagen.');
    } finally {
        if (is_file($temporal)) @unlink($temporal);
    }

    if ($anterior !== null && $anterior !== $rutaRelativa) eliminarArchivoInformeEco($anterior);
    return true;
}

/**
 * Agrupa las imágenes del zip por carpeta de postulante:
 *   ["aguilera_gauto20261102-132226-6BDC" => ["…/0031ABD.JPG", "…/0032ABD.JPG"], …]
 * Cada lista sale ordenada por nombre de archivo, que es el orden de captura.
 */
function carpetasLoteEco(ZipArchive $zip): array
{
    if ($zip->numFiles > LOTE_ECO_MAX_ENTRADAS) {
        throw new RuntimeException('El comprimido tiene demasiados archivos.');
    }
    $rutas = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nombre = str_replace('\\', '/', (string) $zip->getNameIndex($i));
        if (str_ends_with($nombre, '/') || str_contains($nombre, '__MACOSX/')) continue;
        if (!preg_match('/\.(jpe?g|png|webp)$/i', $nombre)) continue;
        $partes = array_values(array_filter(explode('/', $nombre), static fn($p) => $p !== '' && $p !== '.' && $p !== '..'));
        if (count($partes) < 2 || str_starts_with(end($partes), '.')) continue;
        $rutas[$nombre] = array_slice($partes, 0, -1);
    }

    // Si todo viene dentro de una misma carpeta raíz (p. ej. "02-11-2026/"), se ignora.
    $directorios = array_values($rutas);
    while ($directorios !== [] && min(array_map('count', $directorios)) > 1
        && count(array_unique(array_column($directorios, 0))) === 1
        && !preg_match('/[a-z]{3,}.*\d{8}-\d{6}/i', $directorios[0][0])) {
        $directorios = array_map(static fn($d) => array_slice($d, 1), $directorios);
    }

    $carpetas = [];
    foreach (array_keys($rutas) as $i => $nombre) {
        $directorio = $directorios[$i];
        // Prefiere el segmento con forma "apellidos20261102-132226…"; si no, el primero.
        $carpeta = $directorio[0];
        foreach ($directorio as $segmento) {
            if (preg_match('/[a-z]{3,}.*\d{8}-\d{6}/i', $segmento)) { $carpeta = $segmento; break; }
        }
        $carpetas[$carpeta][] = $nombre;
    }
    foreach ($carpetas as &$imagenes) {
        usort($imagenes, static fn($a, $b) => strcmp(basename($a), basename($b)) ?: strcmp($a, $b));
    }
    unset($imagenes);
    ksort($carpetas, SORT_NATURAL | SORT_FLAG_CASE);
    return $carpetas;
}

function candidatosLoteEco(mysqli $db, array $ids): array
{
    if ($ids === []) return [];
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare("SELECT id_paciente, nombre FROM pacientes WHERE activo = 1 AND id_paciente IN ({$marcas})");
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $candidatos = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $candidatos[(int) $fila['id_paciente']] = tokensNombreLoteEco($fila['nombre']);
    }
    return $candidatos;
}

/**
 * Propone un postulante por carpeta. Estados:
 *   ok               una sola coincidencia clara
 *   ambiguo          varios postulantes coinciden igual de bien
 *   conflicto        el mismo postulante es la mejor opción de dos carpetas
 *   sin_coincidencia ningún postulante tiene esos apellidos
 */
function emparejarLoteEco(array $carpetas, array $candidatos): array
{
    $filas = [];
    foreach ($carpetas as $carpeta) {
        $tokens = tokensNombreLoteEco(preg_replace('/\d{8}-\d{6}.*$/', '', $carpeta));
        $puntajes = [];
        foreach ($candidatos as $id => $nombre) {
            $puntaje = puntajeLoteEco($tokens, $nombre);
            if ($puntaje > 0) $puntajes[$id] = $puntaje;
        }
        arsort($puntajes);
        $mejores = array_keys($puntajes);
        $estado = 'sin_coincidencia';
        $id = null;
        if ($mejores !== []) {
            $empatados = array_keys(array_filter($puntajes, static fn($p) => abs($p - $puntajes[$mejores[0]]) < 0.001));
            $estado = count($empatados) > 1 ? 'ambiguo' : 'ok';
            $id = $estado === 'ok' ? $mejores[0] : null;
        }
        $filas[] = [
            'carpeta' => $carpeta,
            'apellidos' => implode(' ', $tokens),
            'id_postulante' => $id,
            'estado' => $estado,
            'candidatos' => array_slice($mejores, 0, 5),
        ];
    }

    $usos = array_count_values(array_filter(array_column($filas, 'id_postulante')));
    foreach ($filas as &$fila) {
        if ($fila['id_postulante'] !== null && $usos[$fila['id_postulante']] > 1) {
            $fila['estado'] = 'conflicto';
            $fila['id_postulante'] = null;
        }
    }
    unset($fila);
    return $filas;
}

/** Mayúsculas sin tildes, Ñ → N, solo letras: "Cabañas_Silva" → ["CABANAS", "SILVA"]. */
function tokensNombreLoteEco(string $texto): array
{
    $texto = mb_strtoupper($texto, 'UTF-8');
    $texto = strtr($texto, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
    $texto = preg_replace('/[^A-Z]+/', ' ', $texto);
    return array_values(array_filter(explode(' ', $texto), static fn($t) => strlen($t) >= 2));
}

/**
 * Promedio de similitud si TODOS los apellidos de la carpeta aparecen, en el mismo
 * orden, dentro del nombre del postulante; 0 si falta alguno. Tolera errores de
 * tipeo leves ("LEDESMA" ≈ "LEDEZMA", "BORJA" ≈ "BORJAS").
 */
function puntajeLoteEco(array $carpeta, array $nombre): float
{
    if ($carpeta === []) return 0.0;
    // mejor[i][j]: mejor suma usando los primeros i apellidos dentro de los primeros j tokens.
    $k = count($carpeta);
    $n = count($nombre);
    $mejor = array_fill(0, $k + 1, array_fill(0, $n + 1, -INF));
    for ($j = 0; $j <= $n; $j++) $mejor[0][$j] = 0.0;
    for ($i = 1; $i <= $k; $i++) {
        for ($j = 1; $j <= $n; $j++) {
            $mejor[$i][$j] = $mejor[$i][$j - 1];
            $similitud = similitudLoteEco($carpeta[$i - 1], $nombre[$j - 1]);
            if ($similitud >= LOTE_ECO_SIMILITUD_MINIMA && $mejor[$i - 1][$j - 1] > -INF) {
                $mejor[$i][$j] = max($mejor[$i][$j], $mejor[$i - 1][$j - 1] + $similitud);
            }
        }
    }
    return $mejor[$k][$n] > -INF ? $mejor[$k][$n] / $k : 0.0;
}

function similitudLoteEco(string $a, string $b): float
{
    if ($a === $b) return 1.0;
    if (min(strlen($a), strlen($b)) < 4) return 0.0;
    return 1 - levenshtein($a, $b) / max(strlen($a), strlen($b));
}

function rutaAbsolutaLoteEco(string $rutaRelativa): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rutaRelativa);
}
