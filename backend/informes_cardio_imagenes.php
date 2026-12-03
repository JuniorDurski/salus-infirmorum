<?php

/*
 * Imágenes adjuntas a los informes de cardiología (por ejemplo, los trazados de la
 * ergometría). Se guardan como JPG en uploads/informes_cardio/<id>/<ESTUDIO>/ y la
 * columna postulantes_informes_cardio.imagenes lleva la lista ordenada de rutas.
 */

const PATRON_RUTA_IMAGEN_CARDIO = '#^uploads/informes_cardio/[0-9]+/[A-Z0-9_]+/[a-f0-9]{32}\.jpg$#';
const MAX_IMAGENES_INFORME_CARDIO = 20;

/** Convierte la columna JSON `imagenes` en una lista ordenada de rutas válidas. */
function imagenesInformeCardio($json): array
{
    $lista = is_string($json) && $json !== '' ? json_decode($json, true) : [];
    if (!is_array($lista)) return [];
    return array_values(array_filter(
        array_map('strval', $lista),
        static fn(string $ruta): bool => preg_match(PATRON_RUTA_IMAGEN_CARDIO, $ruta) === 1
    ));
}

/** Ruta absoluta de una imagen guardada, o null si no es válida o no existe. */
function rutaLocalImagenCardio(string $rutaRelativa): ?string
{
    if (!preg_match(PATRON_RUTA_IMAGEN_CARDIO, $rutaRelativa)) return null;
    $raiz = realpath(dirname(__DIR__) . '/uploads/informes_cardio');
    $absoluta = realpath(dirname(__DIR__) . '/' . $rutaRelativa);
    if ($raiz === false || $absoluta === false || !is_file($absoluta)) return null;
    $prefijo = rtrim($raiz, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strncasecmp($absoluta, $prefijo, strlen($prefijo)) !== 0) return null;
    return str_replace('\\', '/', $absoluta);
}

/** Reordena $_FILES['campo'] (subida múltiple) en una lista de archivos; ignora los vacíos. */
function archivosSubidosCardio($campo): array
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

/** Valida una imagen subida (JPG, PNG o WEBP, hasta 15 MB) y devuelve su ruta temporal y tipo. */
function validarImagenCardio(array $archivo): array
{
    if ((int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('No se recibió una imagen válida.');
    }
    if ((int) ($archivo['size'] ?? 0) <= 0 || (int) $archivo['size'] > 15 * 1024 * 1024) {
        throw new RuntimeException('Cada imagen debe pesar como máximo 15 MB.');
    }
    $temporal = (string) ($archivo['tmp_name'] ?? '');
    if (!is_uploaded_file($temporal)) throw new RuntimeException('No se recibió una imagen válida.');
    $extensiones = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporal);
    if (!isset($extensiones[$mime]) || @getimagesize($temporal) === false) {
        throw new RuntimeException('Las imágenes deben ser JPG, PNG o WEBP.');
    }
    return ['temporal' => $temporal, 'extension' => $extensiones[$mime]];
}

/** Guarda la imagen como JPG (fondo blanco, lado mayor hasta 2400 px para que el trazado se lea). */
function guardarImagenCardio(array $archivo, string $destino): bool
{
    $imagen = match ($archivo['extension']) {
        'jpg' => @imagecreatefromjpeg($archivo['temporal']),
        'png' => @imagecreatefrompng($archivo['temporal']),
        'webp' => @imagecreatefromwebp($archivo['temporal']),
        default => false,
    };
    if ($imagen === false) return false;
    $ancho = imagesx($imagen);
    $alto = imagesy($imagen);
    $escala = min(1, 2400 / max($ancho, $alto));
    $nuevoAncho = max(1, (int) round($ancho * $escala));
    $nuevoAlto = max(1, (int) round($alto * $escala));
    $lienzo = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
    imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
    imagecopyresampled($lienzo, $imagen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
    imagedestroy($imagen);
    $ok = imagejpeg($lienzo, $destino, 90);
    imagedestroy($lienzo);
    return $ok;
}

function eliminarImagenCardio(string $rutaRelativa): void
{
    $absoluta = rutaLocalImagenCardio($rutaRelativa);
    if ($absoluta !== null) @unlink($absoluta);
}
