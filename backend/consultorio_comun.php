<?php

/*
 * Piezas comunes del módulo CONSULTORIO: errores de negocio, transacciones, respuesta
 * de los DAO, fechas y profesionales.
 */

require_once __DIR__ . '/auditoria_service.php';
require_once __DIR__ . '/documento_identidad.php';

/** Error que se le puede mostrar al usuario. $datos viaja en la respuesta (p. ej. un código). */
class ErrorConsultorio extends RuntimeException
{
    public function __construct(string $mensaje, public readonly int $estado = 422, public readonly array $datos = [])
    {
        parent::__construct($mensaje);
    }
}

/**
 * Ejecuta la acción del DAO y responde siempre JSON. Las respuestas llevan datos de
 * pacientes: el navegador no debe guardarlas.
 */
function responderAccion(callable $accion): void
{
    header('Cache-Control: no-store, private');
    try {
        $resultado = $accion();
        responderJson(is_array($resultado) ? $resultado : ['status' => 'ok']);
    } catch (ErrorConsultorio $e) {
        responderJson(['status' => 'error', 'mensaje' => $e->getMessage()] + $e->datos, $e->estado);
    } catch (Throwable $e) {
        error_log('[consultorio] ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
        responderJson(['status' => 'error', 'mensaje' => 'No se pudo completar la operación. Intente nuevamente.'], 500);
    }
}

/**
 * Todo o nada. READ COMMITTED: después de obtener un bloqueo, las consultas ven lo que
 * confirmó la otra sesión. Si dos operaciones se bloquean entre sí, se reintenta.
 */
function enTransaccion(mysqli $db, callable $operacion)
{
    for ($intento = 1; ; $intento++) {
        $db->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $db->begin_transaction();
        try {
            $resultado = $operacion();
            $db->commit();
            return $resultado;
        } catch (Throwable $e) {
            $db->rollback();
            $esBloqueo = $e instanceof mysqli_sql_exception && in_array($e->getCode(), [1205, 1213], true);
            if (!$esBloqueo || $intento >= 3) throw $e;
            usleep(random_int(20000, 90000));
        }
    }
}

function consultarFilas(mysqli $db, string $sql, array $parametros = []): array
{
    return $db->execute_query($sql, $parametros)->fetch_all(MYSQLI_ASSOC);
}

function consultarFila(mysqli $db, string $sql, array $parametros = []): ?array
{
    return $db->execute_query($sql, $parametros)->fetch_assoc() ?: null;
}

function esFechaIso(string $fecha): bool
{
    $valor = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    return $valor !== false && $valor->format('Y-m-d') === $fecha;
}

function esHora(string $hora): bool
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora) === 1;
}

function fechaPantalla(?string $iso): string
{
    if ($iso === null || $iso === '') return '';
    $marca = strtotime($iso);
    return $marca === false ? '' : date('d/m/Y', $marca);
}

/** Cédula con puntos de miles. Un documento con letras queda como está. */
function formatearDocumento(string $documento): string
{
    return preg_match('/^\d+$/', $documento) === 1 ? preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $documento) : $documento;
}

/** Edad en texto: en años; en los menores de dos años, en meses o días. */
function edadEnTexto(string $nacimiento, ?string $alDia = null): string
{
    $diferencia = (new DateTimeImmutable($nacimiento))->diff(new DateTimeImmutable($alDia ?? date('Y-m-d')));
    if ($diferencia->invert) return '';
    if ($diferencia->y >= 2) return $diferencia->y . ' años';
    $meses = $diferencia->y * 12 + $diferencia->m;
    if ($meses >= 1) return $meses . ($meses === 1 ? ' mes' : ' meses');
    return $diferencia->days . ($diferencia->days === 1 ? ' día' : ' días');
}

function textoLimitado($valor, int $maximo, string $nombre): string
{
    if (!is_scalar($valor) && $valor !== null) throw new ErrorConsultorio("{$nombre}: valor no válido.");
    $texto = trim(str_replace(["\r\n", "\r"], "\n", (string) $valor));
    if (!mb_check_encoding($texto, 'UTF-8')) throw new ErrorConsultorio("{$nombre}: el texto no es válido.");
    if (mb_strlen($texto, 'UTF-8') > $maximo) {
        throw new ErrorConsultorio("{$nombre}: admite hasta {$maximo} caracteres.");
    }
    return $texto;
}

function jsonRecibido(string $campo, int $maximoBytes = 400000): array
{
    $texto = (string) ($_POST[$campo] ?? '');
    if (strlen($texto) > $maximoBytes) throw new ErrorConsultorio('El contenido es demasiado largo.', 413);
    $datos = json_decode($texto, true, 32);
    if (!is_array($datos)) throw new ErrorConsultorio('No se recibió un contenido válido.', 400);
    return $datos;
}

function jsonGuardar(array $datos): string
{
    return json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Identificador que genera la pantalla (UUID). */
function uuidRecibido(string $campo): string
{
    $valor = strtolower(trim((string) ($_POST[$campo] ?? '')));
    if (!preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $valor)) {
        throw new ErrorConsultorio('Falta el identificador de la operación. Recargue la página.', 400);
    }
    return $valor;
}

/* ---------- Profesionales ---------- */

/** Subconsulta con las especialidades de un usuario, separadas por comas. */
function sqlEspecialidades(string $campoUsuario): string
{
    return "(SELECT GROUP_CONCAT(esp.nombre ORDER BY esp.nombre SEPARATOR ', ')
              FROM usuario_especialidades ues
              INNER JOIN especialidades esp ON esp.id_especialidad = ues.id_especialidad
              WHERE ues.id_usuario = {$campoUsuario})";
}

/**
 * Es profesional todo usuario activo con un rol que incluya "consultorio.atender". Los roles que
 * administran usuarios lo incluyen sin ser profesionales: solo cuentan si cargaron su registro.
 */
function sqlProfesionales(string $condicion = ''): string
{
    return "SELECT DISTINCT u.id_usuario AS id_profesional, u.nombre,
                   t.titulo, t.abreviatura AS titulo_abreviatura,
                   " . sqlEspecialidades('u.id_usuario') . " AS especialidad,
                   NULLIF(TRIM(c.numero_registro), '') AS registro
            FROM usuarios u
            INNER JOIN usuario_rol ur ON ur.id_usuario = u.id_usuario
            INNER JOIN roles r ON r.id_rol = ur.id_rol AND r.activo = 1
            INNER JOIN rol_permisos rp ON rp.id_rol = r.id_rol
            INNER JOIN permisos p ON p.id_permiso = rp.id_permiso AND p.activo = 1
                   AND p.codigo = 'consultorio.atender'
            LEFT JOIN usuario_configuraciones c ON c.id_usuario = u.id_usuario
            LEFT JOIN titulos t ON t.id_titulo = c.id_titulo
            WHERE u.activo = 1
              AND (NOT EXISTS (
                        SELECT 1 FROM rol_permisos ra
                        INNER JOIN permisos pa ON pa.id_permiso = ra.id_permiso
                        WHERE ra.id_rol = r.id_rol AND pa.codigo = 'usuarios.editar'
                   ) OR TRIM(COALESCE(c.numero_registro, '')) <> '') {$condicion}
            ORDER BY u.nombre";
}

function profesionalesConsultorio(mysqli $db): array
{
    return consultarFilas($db, sqlProfesionales());
}

function profesionalConsultorio(mysqli $db, int $idUsuario): ?array
{
    return consultarFila($db, sqlProfesionales('AND u.id_usuario = ?'), [$idUsuario]);
}

function exigirProfesionalConsultorio(mysqli $db, int $idUsuario): array
{
    return profesionalConsultorio($db, $idUsuario)
        ?? throw new ErrorConsultorio('Seleccione un profesional habilitado para atender.');
}
