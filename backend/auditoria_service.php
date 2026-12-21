<?php

/*
 * Auditoría de la aplicación. Usa la misma tabla `auditorias` y el mismo formato que los
 * triggers de seguridad: modulo, entidad, accion, actor_usuario_id, registro_id, anterior y nuevo.
 * El actor siempre es el usuario de la sesión; nunca se recibe desde la pantalla.
 *
 * El contenido clínico no se copia acá: queda versionado en consultas_documentos_versiones.
 */

function registrarAuditoria(
    mysqli $db,
    string $modulo,
    string $entidad,
    string $accion,
    int $idRegistro,
    ?array $anterior = null,
    ?array $nuevo = null,
    array $extra = []
): void {
    $datos = [
        'modulo' => $modulo,
        'entidad' => $entidad,
        'accion' => $accion,
        'actor_usuario_id' => usuarioSesionId(),
        'registro_id' => $idRegistro,
    ];
    if ($anterior !== null) $datos['anterior'] = (object) $anterior;
    if ($nuevo !== null) $datos['nuevo'] = (object) $nuevo;
    if ($extra !== []) $datos['detalle'] = (object) $extra;
    $datos['ip'] = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);

    $json = json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt = $db->prepare('INSERT INTO auditorias (datos) VALUES (?)');
    $stmt->bind_param('s', $json);
    $stmt->execute();
}

/** Deja en [anterior, nuevo] solo los campos que cambiaron. */
function cambiosAuditoria(array $anterior, array $nuevo): array
{
    $antes = [];
    $despues = [];
    foreach ($nuevo as $campo => $valor) {
        $previo = $anterior[$campo] ?? null;
        if ((string) ($previo ?? '') === (string) ($valor ?? '')) continue;
        $antes[$campo] = $previo;
        $despues[$campo] = $valor;
    }
    return [$antes, $despues];
}

/** Movimientos de un registro, del más reciente al más antiguo, con el nombre de quien los hizo. */
function historialAuditoria(mysqli $db, string $entidad, int $idRegistro, int $limite = 100): array
{
    $stmt = $db->prepare(
        "SELECT a.datos, DATE_FORMAT(a.fecha, '%d/%m/%Y %H:%i') AS fecha, u.nombre AS usuario
         FROM auditorias a
         LEFT JOIN usuarios u ON u.id_usuario = JSON_VALUE(a.datos, '$.actor_usuario_id')
         WHERE a.entidad = ? AND a.registro_id = ?
         ORDER BY a.id_auditoria DESC LIMIT ?"
    );
    $registro = (string) $idRegistro;
    $stmt->bind_param('ssi', $entidad, $registro, $limite);
    $stmt->execute();

    return array_map(static function (array $fila): array {
        $datos = json_decode($fila['datos'], true) ?: [];
        return [
            'fecha' => $fila['fecha'],
            'usuario' => $fila['usuario'] ?? 'Sistema',
            'accion' => $datos['accion'] ?? '',
            'anterior' => $datos['anterior'] ?? null,
            'nuevo' => $datos['nuevo'] ?? null,
        ];
    }, $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
}
