<?php

function usuarioSesionId(): ?int
{
    return isset($_SESSION['usuario']['id_usuario'])
        ? (int) $_SESSION['usuario']['id_usuario']
        : null;
}

function tokenCsrf(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function validarCsrf(): void
{
    $recibido = (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($recibido === '' || !hash_equals(tokenCsrf(), $recibido)) {
        responderJson(['status' => 'error', 'mensaje' => 'La sesión del formulario expiró. Recargue la página.'], 419);
    }
}

function cargarIdentidad(mysqli $db, int $idUsuario): ?array
{
    $stmt = $db->prepare(
        "SELECT u.id_usuario, u.usuario, u.nombre, u.ci, u.correo,
                u.clave_predeterminada, u.version_sesion, u.activo,
                COALESCE(GROUP_CONCAT(DISTINCT r.codigo ORDER BY r.codigo SEPARATOR ','), '') AS roles,
                COALESCE(GROUP_CONCAT(DISTINCT p.codigo ORDER BY p.codigo SEPARATOR ','), '') AS permisos
         FROM usuarios u
         LEFT JOIN usuario_rol ur ON ur.id_usuario = u.id_usuario
         LEFT JOIN roles r ON r.id_rol = ur.id_rol AND r.activo = 1
         LEFT JOIN rol_permisos rp ON rp.id_rol = r.id_rol
         LEFT JOIN permisos p ON p.id_permiso = rp.id_permiso AND p.activo = 1
         WHERE u.id_usuario = ?
         GROUP BY u.id_usuario, u.usuario, u.nombre, u.ci, u.correo,
                  u.clave_predeterminada, u.version_sesion, u.activo
         LIMIT 1"
    );
    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();

    if ($fila === null || (int) $fila['activo'] !== 1) {
        return null;
    }

    $fila['id_usuario'] = (int) $fila['id_usuario'];
    $fila['clave_predeterminada'] = (int) $fila['clave_predeterminada'];
    $fila['version_sesion'] = (int) $fila['version_sesion'];
    $fila['roles'] = $fila['roles'] === '' ? [] : explode(',', $fila['roles']);
    $fila['permisos'] = $fila['permisos'] === '' ? [] : explode(',', $fila['permisos']);
    unset($fila['activo']);

    return $fila;
}

function identidadActual(mysqli $db): ?array
{
    $idUsuario = usuarioSesionId();
    if ($idUsuario === null) {
        return null;
    }

    $identidad = cargarIdentidad($db, $idUsuario);
    $versionGuardada = (int) ($_SESSION['usuario']['version_sesion'] ?? 0);

    if ($identidad === null || $identidad['version_sesion'] !== $versionGuardada) {
        cerrarSesionSegura();
        return null;
    }

    $huellaActual = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? 'cli');
    if (!empty($_SESSION['huella_agente']) && !hash_equals($_SESSION['huella_agente'], $huellaActual)) {
        cerrarSesionSegura();
        return null;
    }

    $_SESSION['usuario'] = $identidad;

    return $identidad;
}

/** El rol ADMIN (Super Administrador) tiene siempre todos los permisos. */
function esSuperadmin(array $identidad): bool
{
    return in_array('ADMIN', $identidad['roles'], true);
}

function tienePermiso(array $identidad, string $permiso): bool
{
    return esSuperadmin($identidad)
        || in_array($permiso, $identidad['permisos'], true);
}

function requerirAutenticacion(
    mysqli $db,
    ?string $permiso = null,
    bool $api = false,
    bool $permitirClavePredeterminada = false
): array {
    $identidad = identidadActual($db);

    if ($identidad === null) {
        if ($api) {
            responderJson(['status' => 'error', 'mensaje' => 'Debe iniciar sesión.'], 401);
        }

        $retorno = rawurlencode($_SERVER['REQUEST_URI'] ?? 'index.php');
        header('Location: ' . rutaBaseAplicacion() . 'login.php?retorno=' . $retorno);
        exit;
    }

    if (!$permitirClavePredeterminada && $identidad['clave_predeterminada'] === 1) {
        if ($api) {
            responderJson([
                'status' => 'error',
                'codigo' => 'CAMBIO_CLAVE_REQUERIDO',
                'mensaje' => 'Debe cambiar la contraseña temporal.',
            ], 403);
        }

        header('Location: ' . rutaBaseAplicacion() . 'cambiar_clave.php');
        exit;
    }

    if ($permiso !== null && !tienePermiso($identidad, $permiso)) {
        if ($api) {
            responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para esta operación.'], 403);
        }

        http_response_code(403);
        exit('Acceso denegado');
    }

    return $identidad;
}

/*
 * Nadie administra más de lo que tiene: sin esto, quien edita usuarios o roles podría darse a sí
 * mismo los permisos que le faltan, o entrar con la cuenta de quien los tiene.
 */

/** Ids de los permisos que la persona tiene asignados, aunque estén inactivos globalmente. */
function permisosAsignables(mysqli $db, array $identidad): array
{
    $sql = esSuperadmin($identidad)
        ? 'SELECT id_permiso FROM permisos'
        : 'SELECT DISTINCT rp.id_permiso FROM usuario_rol ur
           INNER JOIN roles r ON r.id_rol = ur.id_rol AND r.activo = 1
           INNER JOIN rol_permisos rp ON rp.id_rol = r.id_rol
           WHERE ur.id_usuario = ' . (int) $identidad['id_usuario'];
    return array_map('intval', array_column($db->query($sql)->fetch_all(MYSQLI_ASSOC), 'id_permiso'));
}

/** Ids de los roles que dan algún permiso que la persona no tiene: no puede editarlos ni asignarlos. */
function rolesFueraDeAlcance(mysqli $db, array $identidad): array
{
    if (esSuperadmin($identidad)) {
        return [];
    }
    $propios = implode(',', permisosAsignables($db, $identidad)) ?: '0';
    $filas = $db->query(
        "SELECT r.id_rol FROM roles r
         WHERE r.codigo = 'ADMIN' OR EXISTS (
            SELECT 1 FROM rol_permisos rp WHERE rp.id_rol = r.id_rol AND rp.id_permiso NOT IN ({$propios})
         )"
    )->fetch_all(MYSQLI_ASSOC);
    return array_map('intval', array_column($filas, 'id_rol'));
}

/** Indica si la persona puede modificar esa cuenta: la propia o una sin roles fuera de su alcance. */
function puedeGestionarUsuario(mysqli $db, array $identidad, int $idUsuario): bool
{
    $fuera = rolesFueraDeAlcance($db, $identidad);
    if ($fuera === [] || $idUsuario === (int) $identidad['id_usuario']) {
        return true;
    }
    $lista = implode(',', $fuera);
    return $db->query("SELECT 1 FROM usuario_rol WHERE id_usuario = {$idUsuario} AND id_rol IN ({$lista}) LIMIT 1")->num_rows === 0;
}

function exigirUsuarioGestionable(mysqli $db, array $identidad, int $idUsuario): void
{
    if (!puedeGestionarUsuario($db, $identidad, $idUsuario)) {
        responderJson(['status' => 'error', 'mensaje' => 'No puede modificar a un usuario con más permisos que los suyos.'], 403);
    }
}

/** Perfil sobre el que se trabaja: el propio o, con "usuarios.perfil.editar", el de otra persona. */
function idPerfilElegido(mysqli $db, array $identidad, $elegido): int
{
    $id = (int) $elegido ?: (int) $identidad['id_usuario'];
    if ($id !== (int) $identidad['id_usuario'] && !tienePermiso($identidad, 'usuarios.perfil.editar')) {
        responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para editar el perfil de otro usuario.'], 403);
    }
    exigirUsuarioGestionable($db, $identidad, $id);
    return $id;
}

function rutaBaseAplicacion(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
    foreach (['/backend/', '/reportes/'] as $segmento) {
        $posicion = strpos($script, $segmento);
        if ($posicion !== false) {
            return rtrim(substr($script, 0, $posicion), '/') . '/';
        }
    }

    $directorio = str_replace('\\', '/', dirname($script));
    return rtrim($directorio === '.' ? '/' : $directorio, '/') . '/';
}

function requerirAlgunPermiso(mysqli $db, array $permisos, bool $api = false): array
{
    $identidad = requerirAutenticacion($db, null, $api);
    foreach ($permisos as $permiso) {
        if (tienePermiso($identidad, $permiso)) {
            return $identidad;
        }
    }

    if ($api) {
        responderJson(['status' => 'error', 'mensaje' => 'No tiene permiso para esta operación.'], 403);
    }
    http_response_code(403);
    exit('Acceso denegado');
}

/**
 * Borra los datos de la sesión y la reemplaza por una vacía. No se destruye: la pantalla de
 * ingreso puede mostrarse en este mismo pedido y su token CSRF tiene que quedar guardado.
 */
function cerrarSesionSegura(): void
{
    $_SESSION = [];

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

function iniciarIdentidadSesion(array $identidad): void
{
    session_regenerate_id(true);
    $_SESSION = [
        'usuario' => $identidad,
        'huella_agente' => hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? 'cli'),
        'ultima_actividad' => time(),
        'csrf_token' => bin2hex(random_bytes(32)),
    ];
}

function responderJson(array $datos, int $estado = 200): void
{
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
