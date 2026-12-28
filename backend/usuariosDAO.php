<?php

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/pacientes_service.php';
require_once __DIR__ . '/cedulas_service.php';

$q = $_GET['q'] ?? '';

try {
    switch ($q) {
        case 'login':
            validarCsrf();
            iniciarSesion($conexion);
            break;

        case 'logout':
            requerirAutenticacion($conexion, null, true, true);
            validarCsrf();
            cerrarSesionSegura();
            responderJson(['status' => 'ok']);
            break;

        case 'sesion':
            $identidad = requerirAutenticacion($conexion, null, true, true);
            responderJson(['status' => 'ok', 'usuario' => $identidad, 'csrf_token' => tokenCsrf()]);
            break;

        case 'cambiar_clave':
            $identidad = requerirAutenticacion($conexion, null, true, true);
            validarCsrf();
            cambiarClave($conexion, $identidad);
            break;

        case 'fuente_color':
            $identidad = requerirAutenticacion($conexion, null, true);
            obtenerTema($conexion, $identidad['id_usuario']);
            break;

        case 'cambiar_fuente':
            $identidad = requerirAutenticacion($conexion, null, true);
            validarCsrf();
            cambiarTema($conexion, $identidad['id_usuario']);
            break;

        case 'configuracion':
            $identidad = requerirAutenticacion($conexion, 'perfil.editar', true);
            perfilUsuario($conexion, idPerfilElegido($conexion, $identidad, $_GET['id'] ?? 0));
            break;

        case 'guardar_configuracion':
            $identidad = requerirAutenticacion($conexion, 'perfil.editar', true);
            validarCsrf();
            guardarConfiguracion($conexion, $identidad, idPerfilElegido($conexion, $identidad, $_POST['id_usuario'] ?? 0));
            break;

        case 'listar':
            $identidad = requerirAutenticacion($conexion, 'usuarios.ver', true);
            listarUsuarios($conexion, $identidad);
            break;

        case 'perfil':
            requerirAutenticacion($conexion, 'usuarios.ver', true);
            perfilUsuario($conexion, (int) ($_GET['id'] ?? 0));
            break;

        case 'buscar_cedula':
            $identidad = requerirAlgunPermiso($conexion, ['usuarios.editar', 'perfil.editar'], true);
            // Sin permiso sobre otros usuarios, solo consulta para su propio perfil.
            $administra = tienePermiso($identidad, 'usuarios.editar') || tienePermiso($identidad, 'usuarios.perfil.editar');
            buscarCedulaUsuario($conexion, (string) ($_GET['ci'] ?? ''), $administra ? (int) ($_GET['id_usuario'] ?? 0) : $identidad['id_usuario'], $administra);
            break;

        case 'guardar':
            $identidad = requerirAutenticacion($conexion, 'usuarios.editar', true);
            validarCsrf();
            guardarUsuario($conexion, $identidad);
            break;

        case 'restablecer_clave':
            $identidad = requerirAutenticacion($conexion, 'usuarios.editar', true);
            validarCsrf();
            restablecerClave($conexion, $identidad);
            break;

        case 'eliminar':
            $identidad = requerirAutenticacion($conexion, 'usuarios.editar', true);
            validarCsrf();
            cambiarEstadoUsuario($conexion, $identidad, false);
            break;

        case 'activar':
            $identidad = requerirAutenticacion($conexion, 'usuarios.editar', true);
            validarCsrf();
            cambiarEstadoUsuario($conexion, $identidad, true);
            break;

        default:
            responderJson(['status' => 'error', 'mensaje' => 'Operación no válida.'], 400);
    }
} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
    $mensaje = $e->getCode() === 1062
        ? 'El usuario, CI o correo ya está registrado.'
        : 'No se pudo completar la operación.';
    responderJson(['status' => 'error', 'mensaje' => $mensaje], 422);
} catch (ErrorConsultorio $e) {
    responderJson(['status' => 'error', 'mensaje' => $e->getMessage()], $e->estado);
} catch (Throwable $e) {
    error_log($e->getMessage());
    responderJson(['status' => 'error', 'mensaje' => 'Ocurrió un error inesperado.'], 500);
}

function iniciarSesion(mysqli $db): void
{
    $identificador = mb_strtoupper(trim($_POST['identificador'] ?? $_POST['ci'] ?? ''), 'UTF-8');
    $clave = (string) ($_POST['clave'] ?? '');

    if ($identificador === '' || $clave === '') {
        responderJson(['status' => 'error', 'mensaje' => 'Ingrese usuario y contraseña.'], 400);
    }

    $stmt = $db->prepare(
        'SELECT COUNT(*)
         FROM logueos
         WHERE identificador = ? AND exitoso = 0
           AND fecha >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
    );
    $stmt->bind_param('s', $identificador);
    $stmt->execute();
    if ((int) $stmt->get_result()->fetch_row()[0] >= 5) {
        responderJson([
            'status' => 'error',
            'mensaje' => 'Demasiados intentos fallidos. Intente nuevamente en 15 minutos.',
        ], 429);
    }

    $stmt = $db->prepare(
        'SELECT id_usuario, clave_hash, activo
         FROM usuarios
         WHERE usuario = ? OR ci = ? OR correo = ?
         LIMIT 1'
    );
    $stmt->bind_param('sss', $identificador, $identificador, $identificador);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $esActivo = $fila !== null && (int) $fila['activo'] === 1;
    $exitoso = $esActivo && password_verify($clave, $fila['clave_hash']);
    $idUsuario = $fila === null ? null : (int) $fila['id_usuario'];

    registrarLogueo(
        $db,
        $idUsuario,
        $identificador,
        $exitoso,
        $exitoso ? null : ($fila !== null && !$esActivo ? 'Usuario inactivo' : 'Credenciales inválidas')
    );

    if (!$exitoso) {
        responderJson(['status' => 'error', 'mensaje' => 'Credenciales inválidas.'], 401);
    }

    if (password_needs_rehash($fila['clave_hash'], PASSWORD_DEFAULT)) {
        $nuevoHash = password_hash($clave, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE usuarios SET clave_hash = ? WHERE id_usuario = ?');
        $stmt->bind_param('si', $nuevoHash, $idUsuario);
        $stmt->execute();
    }

    $stmt = $db->prepare('UPDATE usuarios SET ultimo_login_en = NOW() WHERE id_usuario = ?');
    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();

    $identidad = cargarIdentidad($db, $idUsuario);
    if ($identidad === null) {
        responderJson(['status' => 'error', 'mensaje' => 'No se pudo cargar la identidad del usuario.'], 401);
    }

    iniciarIdentidadSesion($identidad);
    $db->query('SET @app_usuario_id = ' . $idUsuario);

    responderJson([
        'status' => 'ok',
        'requiere_cambio_clave' => $identidad['clave_predeterminada'] === 1,
        'redirect' => $identidad['clave_predeterminada'] === 1 ? 'cambiar_clave.php' : 'index.php',
    ]);
}

function registrarLogueo(
    mysqli $db,
    ?int $idUsuario,
    string $identificador,
    bool $exitoso,
    ?string $motivo
): void {
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45) ?: null;
    $agente = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500) ?: null;
    $estado = $exitoso ? 1 : 0;
    $stmt = $db->prepare(
        'INSERT INTO logueos
            (id_usuario, identificador, exitoso, ip, agente_usuario, motivo_fallo)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('isisss', $idUsuario, $identificador, $estado, $ip, $agente, $motivo);
    $stmt->execute();
}

function cambiarClave(mysqli $db, array $identidad): void
{
    $actual = (string) ($_POST['clave_actual'] ?? '');
    $nueva = (string) ($_POST['clave_nueva'] ?? '');
    $confirmacion = (string) ($_POST['clave_confirmacion'] ?? '');
    // Puede seguir con la que tiene, por ejemplo la predeterminada que le asignaron.
    if (!empty($_POST['mantener'])) {
        $nueva = $confirmacion = $actual;
    }

    if ($nueva !== $confirmacion) {
        responderJson(['status' => 'error', 'mensaje' => 'La confirmación no coincide.'], 400);
    }
    validarFortalezaClave($nueva);

    $stmt = $db->prepare('SELECT clave_hash FROM usuarios WHERE id_usuario = ? AND activo = 1');
    $stmt->bind_param('i', $identidad['id_usuario']);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();

    if ($fila === null || !password_verify($actual, $fila['clave_hash'])) {
        responderJson(['status' => 'error', 'mensaje' => 'La contraseña actual no es correcta.'], 400);
    }

    $hash = password_hash($nueva, PASSWORD_DEFAULT);
    $stmt = $db->prepare(
        'UPDATE usuarios
         SET clave_hash = ?, clave_predeterminada = 0, version_sesion = version_sesion + 1
         WHERE id_usuario = ?'
    );
    $stmt->bind_param('si', $hash, $identidad['id_usuario']);
    $stmt->execute();

    $identidadNueva = cargarIdentidad($db, $identidad['id_usuario']);
    iniciarIdentidadSesion($identidadNueva);
    responderJson(['status' => 'ok', 'redirect' => 'index.php']);
}

function validarFortalezaClave(string $clave): void
{
    if ($clave === '') {
        responderJson([
            'status' => 'error',
            'mensaje' => 'La contraseña no puede estar vacía.',
        ], 400);
    }
}

function obtenerTema(mysqli $db, int $idUsuario): void
{
    $stmt = $db->prepare(
        'SELECT modo_oscuro, IF(modo_oscuro = 1, 0, 1) AS fuente_claro
         FROM usuario_configuraciones WHERE id_usuario = ?'
    );
    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();
    responderJson($stmt->get_result()->fetch_assoc() ?: ['fuente_claro' => 1, 'modo_oscuro' => 0]);
}

function cambiarTema(mysqli $db, int $idUsuario): void
{
    $stmt = $db->prepare(
        'INSERT INTO usuario_configuraciones (id_usuario, modo_oscuro)
         VALUES (?, 1)
         ON DUPLICATE KEY UPDATE modo_oscuro = IF(modo_oscuro = 1, 0, 1)'
    );
    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();
    responderJson(['status' => 'ok']);
}

/** Todos los datos del perfil, o null si el usuario no existe. */
function datosPerfil(mysqli $db, int $id): ?array
{
    $perfil = consultarFila(
        $db,
        'SELECT u.id_usuario, u.usuario, u.nombre, u.es_femenino, u.ci, u.telefono, u.correo, u.ultimo_login_en,
                c.id_titulo, c.id_universidad, c.numero_registro, c.modo_oscuro,
                c.url_firma, c.url_firma_sello, c.url_sello,
                t.titulo, t.abreviatura AS titulo_abreviatura, un.nombre AS universidad
         FROM usuarios u
         LEFT JOIN usuario_configuraciones c ON c.id_usuario = u.id_usuario
         LEFT JOIN titulos t ON t.id_titulo = c.id_titulo
         LEFT JOIN universidades un ON un.id_universidad = c.id_universidad
         WHERE u.id_usuario = ?',
        [$id]
    );
    if ($perfil !== null) {
        $perfil['especialidades'] = consultarFilas(
            $db,
            'SELECT e.id_especialidad, e.nombre FROM usuario_especialidades ue
             INNER JOIN especialidades e ON e.id_especialidad = ue.id_especialidad
             WHERE ue.id_usuario = ? ORDER BY e.nombre',
            [$id]
        );
    }
    return $perfil;
}

function perfilUsuario(mysqli $db, int $id): void
{
    $perfil = datosPerfil($db, $id);
    if ($perfil === null) {
        responderJson(['status' => 'error', 'mensaje' => 'Usuario no encontrado.'], 404);
    }
    responderJson(['status' => 'ok', 'perfil' => $perfil]);
}

function guardarConfiguracion(mysqli $db, array $identidad, int $id): void
{
    $anterior = datosPerfil($db, $id);
    if ($anterior === null) {
        responderJson(['status' => 'error', 'mensaje' => 'Usuario no encontrado.'], 404);
    }
    // El nombre de usuario lo asigna quien administra usuarios.
    if (!tienePermiso($identidad, 'usuarios.editar')) {
        $_POST['usuario'] = $anterior['usuario'];
    }
    $datos = datosUsuarioRecibidos($db, $anterior);
    $idTitulo = (int) ($_POST['id_titulo'] ?? 0) ?: null;
    $idUniversidad = (int) ($_POST['id_universidad'] ?? 0) ?: null;
    $registro = textoNullable($_POST['numero_registro'] ?? null);
    $modoOscuro = !empty($_POST['modo_oscuro']) ? 1 : 0;
    $especialidades = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['especialidades'] ?? [])))));

    if ($registro !== null && mb_strlen($registro) > 80) {
        responderJson(['status' => 'error', 'mensaje' => 'El número de registro es demasiado largo.'], 400);
    }
    if ($idTitulo !== null) {
        $titulo = consultarFila($db, 'SELECT es_femenino FROM titulos WHERE id_titulo = ?', [$idTitulo]);
        if ($titulo === null || (int) $titulo['es_femenino'] !== $datos['es_femenino']) {
            responderJson(['status' => 'error', 'mensaje' => 'El título no corresponde al sexo elegido.'], 400);
        }
    }

    $db->begin_transaction();
    try {
        actualizarUsuario($db, $id, $datos);
        $db->execute_query(
            'INSERT INTO usuario_configuraciones (id_usuario, id_titulo, id_universidad, numero_registro, modo_oscuro)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                id_titulo = VALUES(id_titulo),
                id_universidad = VALUES(id_universidad),
                numero_registro = VALUES(numero_registro),
                modo_oscuro = VALUES(modo_oscuro)',
            [$id, $idTitulo, $idUniversidad, $registro, $modoOscuro]
        );
        $db->execute_query('DELETE FROM usuario_especialidades WHERE id_usuario = ?', [$id]);
        foreach ($especialidades as $idEspecialidad) {
            $db->execute_query('INSERT INTO usuario_especialidades (id_usuario, id_especialidad) VALUES (?, ?)', [$id, $idEspecialidad]);
        }
        // Los datos de la tabla usuarios los audita su trigger.
        $resumen = static fn(array $p): array => [
            'titulo' => $p['titulo'], 'universidad' => $p['universidad'], 'numero_registro' => $p['numero_registro'],
            'especialidades' => implode(', ', array_column($p['especialidades'], 'nombre')),
        ];
        [$antes, $despues] = cambiosAuditoria($resumen($anterior), $resumen(datosPerfil($db, $id)));
        if ($despues !== []) registrarAuditoria($db, 'SEGURIDAD', 'usuario_configuraciones', 'MODIFICAR', $id, $antes, $despues);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    perfilUsuario($db, $id);
}

/**
 * Persona de una CI según el padrón de cédulas y, si no figura, según los pacientes:
 * ['nombre' => …, 'es_femenino' => 0, 1 o null], o null si no se encontró.
 */
function personaPorCi(mysqli $db, string $ci): ?array
{
    // "0000001" es un número provisorio de la clínica: sin los ceros sería la cédula de otra persona.
    if (!preg_match('/^[1-9]/', $ci)) {
        return null;
    }
    $cedula = normalizarCedula($ci);
    $falla = null;
    try {
        $persona = personaDelPadron($cedula);
    } catch (PadronNoDisponible $e) {
        $persona = null;
        $falla = $e;
    }
    if (($persona['nombre'] ?? null) !== null) {
        return ['nombre' => $persona['nombre'], 'es_femenino' => $persona['sexo'] === null ? null : (int) ($persona['sexo'] === 'F')];
    }
    $paciente = consultarFila(
        $db,
        "SELECT nombre, es_femenino FROM pacientes
         WHERE REPLACE(REPLACE(UPPER(documento), '.', ''), ' ', '') = ? ORDER BY activo DESC, id_paciente DESC LIMIT 1",
        [$cedula]
    );
    if ($paciente !== null) {
        return ['nombre' => $paciente['nombre'], 'es_femenino' => (int) $paciente['es_femenino']];
    }
    if ($falla !== null) throw $falla;
    return null;
}

/** "5.461.004" se guarda como 5461004; los ceros a la izquierda se conservan. */
function limpiarCi(string $ci): string
{
    $ci = trim($ci);
    return preg_match('/^[\d.\s]+$/', $ci) ? preg_replace('/\D/', '', $ci) : $ci;
}

/** Datos de una CI para completar el formulario. Avisa si ya la tiene otro usuario. */
function buscarCedulaUsuario(mysqli $db, string $ci, int $idUsuario, bool $decirUsuario): void
{
    $ci = limpiarCi($ci);
    if (!preg_match('/\d/', $ci)) {
        responderJson(['status' => 'error', 'mensaje' => 'Ingrese un número de cédula.'], 422);
    }
    $existente = consultarFila($db, 'SELECT usuario FROM usuarios WHERE id_usuario <> ? AND ci = ?', [$idUsuario, $ci]);
    if ($existente !== null) {
        responderJson(['status' => 'error', 'mensaje' => 'Esa CI ya pertenece a ' . ($decirUsuario ? "{$existente['usuario']}." : 'otro usuario.')], 422);
    }
    try {
        $persona = personaPorCi($db, $ci);
    } catch (PadronNoDisponible $e) {
        responderJson(['status' => 'error', 'mensaje' => $e->getMessage() . ' Cargue el nombre a mano.'], 503);
    }
    responderJson(['status' => 'ok', 'encontrado' => $persona !== null] + ($persona ?? []));
}

/**
 * Valida los datos personales recibidos. $actual es el usuario que se edita, o null en un alta.
 * El nombre sale de la CI: solo se acepta uno escrito a mano si la CI no se encontró.
 */
function datosUsuarioRecibidos(mysqli $db, ?array $actual): array
{
    $error = static fn(string $mensaje) => responderJson(['status' => 'error', 'mensaje' => $mensaje], 400);
    $usuario = strtoupper(trim((string) ($_POST['usuario'] ?? '')));
    $ci = limpiarCi((string) ($_POST['ci'] ?? ''));
    $nombre = mb_strtoupper(trim((string) ($_POST['nombre'] ?? '')), 'UTF-8');
    $sexo = (string) ($_POST['es_femenino'] ?? '');
    $correo = textoNullable($_POST['correo'] ?? null);
    $telefono = trim((string) ($_POST['telefono'] ?? ''));

    if (!preg_match('/\d/', $ci) || mb_strlen($ci) > 30) $error('Ingrese una CI válida.');
    if (!preg_match('/^[A-Z0-9._-]{3,60}$/D', $usuario)) {
        $error('El usuario debe tener entre 3 y 60 caracteres: letras, números, punto, guion o guion bajo.');
    }
    if (!in_array($sexo, ['0', '1'], true)) $error('Elija el sexo.');
    if ($correo !== null && (mb_strlen($correo) > 150 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false)) $error('El correo no es válido.');

    // Se ingresa con cualquiera de los tres: ninguno puede coincidir con uno de otra persona.
    $propios = [$usuario, $ci, $correo ?? $usuario];
    $repetido = consultarFila(
        $db,
        'SELECT 1 FROM usuarios WHERE id_usuario <> ? AND (usuario IN (?, ?, ?) OR ci IN (?, ?, ?) OR correo IN (?, ?, ?)) LIMIT 1',
        [$actual['id_usuario'] ?? 0, ...$propios, ...$propios, ...$propios]
    );
    if ($repetido !== null) $error('El usuario, CI o correo ya está registrado.');

    if ($actual === null || $ci !== $actual['ci'] || $nombre !== $actual['nombre']) {
        try {
            $nombre = personaPorCi($db, $ci)['nombre'] ?? $nombre;
        } catch (PadronNoDisponible $e) {
            // Sin padrón vale el nombre escrito a mano.
        }
    }
    if ($nombre === '' || mb_strlen($nombre) > 250) $error('Ingrese el nombre.');

    // Un celular anterior con otro formato no impide cambiar el resto.
    if ($telefono === '') $telefono = null;
    elseif ($telefono !== ($actual['telefono'] ?? null)) $telefono = exigirCelular($db, $telefono);

    return ['usuario' => $usuario, 'nombre' => $nombre, 'es_femenino' => (int) $sexo, 'ci' => $ci, 'telefono' => $telefono, 'correo' => $correo];
}

function actualizarUsuario(mysqli $db, int $id, array $d): void
{
    $db->execute_query(
        'UPDATE usuarios SET usuario = ?, nombre = ?, es_femenino = ?, ci = ?, telefono = ?, correo = ? WHERE id_usuario = ?',
        [$d['usuario'], $d['nombre'], $d['es_femenino'], $d['ci'], $d['telefono'], $d['correo'], $id]
    );
}

function listarUsuarios(mysqli $db, array $identidad): void
{
    $rs = $db->query(
        "SELECT u.id_usuario, u.usuario, u.nombre, u.es_femenino, u.ci, u.telefono, u.correo,
                u.clave_predeterminada, u.activo, u.ultimo_login_en,
                COALESCE(GROUP_CONCAT(DISTINCT r.id_rol ORDER BY r.nombre), '') AS rol_ids,
                COALESCE(GROUP_CONCAT(DISTINCT r.nombre ORDER BY r.nombre SEPARATOR ', '), '') AS roles
         FROM usuarios u
         LEFT JOIN usuario_rol ur ON ur.id_usuario = u.id_usuario
         LEFT JOIN roles r ON r.id_rol = ur.id_rol
         GROUP BY u.id_usuario, u.usuario, u.nombre, u.es_femenino, u.ci, u.telefono, u.correo,
                  u.clave_predeterminada, u.activo, u.ultimo_login_en
         ORDER BY u.nombre"
    );
    $datos = $rs->fetch_all(MYSQLI_ASSOC);
    $fuera = rolesFueraDeAlcance($db, $identidad);
    foreach ($datos as &$fila) {
        $fila['rol_ids'] = $fila['rol_ids'] === '' ? [] : array_map('intval', explode(',', $fila['rol_ids']));
        $fila['gestionable'] = (int) $fila['id_usuario'] === $identidad['id_usuario'] || array_intersect($fila['rol_ids'], $fuera) === [];
    }
    unset($fila);
    responderJson($datos);
}

function guardarUsuario(mysqli $db, array $identidad): void
{
    $id = (int) ($_POST['id_usuario'] ?? 0);
    $clave = (string) ($_POST['clave'] ?? '');
    $roles = array_values(array_unique(array_filter(array_map('intval', $_POST['roles'] ?? []))));
    $actual = $id > 0 ? datosPerfil($db, $id) : null;
    if ($id > 0 && $actual === null) {
        responderJson(['status' => 'error', 'mensaje' => 'Usuario no encontrado.'], 404);
    }
    if ($id > 0) exigirUsuarioGestionable($db, $identidad, $id);
    if (array_intersect($roles, rolesFueraDeAlcance($db, $identidad)) !== []) {
        responderJson(['status' => 'error', 'mensaje' => 'No puede asignar un rol con más permisos que los suyos.'], 403);
    }
    $datos = datosUsuarioRecibidos($db, $actual);
    $aviso = null;
    if ($id === 0) {
        validarFortalezaClave($clave);
    }
    if ($id === $identidad['id_usuario'] && !rolAdminSeleccionado($db, $roles) && esSuperadmin($identidad)) {
        responderJson(['status' => 'error', 'mensaje' => 'No puede quitarse a sí mismo el rol ADMIN.'], 400);
    }

    $db->begin_transaction();
    try {
        if ($id > 0) {
            actualizarUsuario($db, $id, $datos);
            // El título depende del sexo: si dejó de corresponder, hay que elegirlo de nuevo.
            $db->execute_query(
                'UPDATE usuario_configuraciones c INNER JOIN titulos t ON t.id_titulo = c.id_titulo
                 SET c.id_titulo = NULL WHERE c.id_usuario = ? AND t.es_femenino <> ?',
                [$id, $datos['es_femenino']]
            );
            if ($db->affected_rows > 0) $aviso = 'Usuario guardado. Cambió el sexo: elija de nuevo el título en su perfil.';
        } else {
            $db->execute_query(
                'INSERT INTO usuarios (usuario, nombre, es_femenino, ci, telefono, correo, clave_hash, clave_predeterminada)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1)',
                [...array_values($datos), password_hash($clave, PASSWORD_DEFAULT)]
            );
            $id = $db->insert_id;
            $db->execute_query('INSERT INTO usuario_configuraciones (id_usuario) VALUES (?)', [$id]);
        }

        $stmt = $db->prepare('DELETE FROM usuario_rol WHERE id_usuario = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();

        $actorId = (int) $identidad['id_usuario'];
        $stmtRol = $db->prepare(
            'INSERT INTO usuario_rol (id_usuario, id_rol, asignado_por) VALUES (?, ?, ?)'
        );
        foreach ($roles as $idRol) {
            $stmtRol->bind_param('iii', $id, $idRol, $actorId);
            $stmtRol->execute();
        }

        $db->commit();
        responderJson(['status' => 'ok', 'id_usuario' => $id, 'mensaje' => $aviso]);
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

function rolAdminSeleccionado(mysqli $db, array $roles): bool
{
    if ($roles === []) {
        return false;
    }
    $marcadores = implode(',', array_fill(0, count($roles), '?'));
    $stmt = $db->prepare("SELECT COUNT(*) FROM roles WHERE codigo = 'ADMIN' AND id_rol IN ({$marcadores})");
    $tipos = str_repeat('i', count($roles));
    $stmt->bind_param($tipos, ...$roles);
    $stmt->execute();

    return (int) $stmt->get_result()->fetch_row()[0] > 0;
}

function restablecerClave(mysqli $db, array $identidad): void
{
    $id = (int) ($_POST['id_usuario'] ?? 0);
    $clave = (string) ($_POST['clave'] ?? '');
    if ($id <= 0 || $id === $identidad['id_usuario']) {
        responderJson(['status' => 'error', 'mensaje' => 'Use Mi perfil para cambiar su propia contraseña.'], 400);
    }
    exigirUsuarioGestionable($db, $identidad, $id);
    validarFortalezaClave($clave);
    $hash = password_hash($clave, PASSWORD_DEFAULT);
    $stmt = $db->prepare(
        'UPDATE usuarios
         SET clave_hash = ?, clave_predeterminada = 1, version_sesion = version_sesion + 1
         WHERE id_usuario = ?'
    );
    $stmt->bind_param('si', $hash, $id);
    $stmt->execute();
    responderJson(['status' => 'ok']);
}

function cambiarEstadoUsuario(mysqli $db, array $identidad, bool $activar): void
{
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        responderJson(['status' => 'error', 'mensaje' => 'ID no recibido.'], 400);
    }
    if ($id === $identidad['id_usuario']) {
        responderJson(['status' => 'error', 'mensaje' => 'No puede desactivar su propio usuario.'], 400);
    }
    exigirUsuarioGestionable($db, $identidad, $id);

    if ($activar) {
        $stmt = $db->prepare(
            'UPDATE usuarios SET activo = 1, eliminado_en = NULL, eliminado_por = NULL WHERE id_usuario = ?'
        );
        $stmt->bind_param('i', $id);
    } else {
        $stmt = $db->prepare(
            'UPDATE usuarios
             SET activo = 0, eliminado_en = NOW(), eliminado_por = ?, version_sesion = version_sesion + 1
             WHERE id_usuario = ?'
        );
        $actorId = (int) $identidad['id_usuario'];
        $stmt->bind_param('ii', $actorId, $id);
    }
    $stmt->execute();
    responderJson(['status' => 'ok', 'activo' => $activar ? 1 : 0]);
}

function textoNullable($valor): ?string
{
    $texto = trim((string) ($valor ?? ''));
    return $texto === '' ? null : $texto;
}
