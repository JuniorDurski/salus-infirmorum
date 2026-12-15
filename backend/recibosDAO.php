<?php

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/recibos_service.php';

$identidadRecibos = requerirAutenticacion($conexion, 'reportes.recibos.imprimir', true);
$q = $_GET['q'] ?? '';

$escrituras = ['guardar_descripcion', 'predeterminar_descripcion', 'quitar_descripcion', 'registrar_pago'];
if (in_array($q, $escrituras, true)) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        errorRecibos('Método no permitido.', 405);
    }
    validarCsrf();
}

try {
    switch ($q) {
        case 'catalogos':
            catalogosRecibos($conexion, $identidadRecibos);
            break;
        case 'buscar':
            buscarRegistrosRecibos($conexion);
            break;
        case 'historial':
            historialRecibos($conexion);
            break;
        case 'guardar_descripcion':
            guardarDescripcionRecibo($conexion);
            break;
        case 'predeterminar_descripcion':
            predeterminarDescripcionRecibo($conexion);
            break;
        case 'quitar_descripcion':
            quitarDescripcionRecibo($conexion);
            break;
        case 'decodificar':
            decodificarCodigoRecibo($conexion);
            break;
        case 'registrar_pago':
            if (!tienePermiso($identidadRecibos, 'pacientes.editar')) {
                errorRecibos('No tiene permiso para registrar pagos.', 403);
            }
            registrarPagoRecibo($conexion);
            break;
        default:
            errorRecibos('Operación no válida.');
    }
} catch (mysqli_sql_exception $e) {
    responderJson(['status' => 'error', 'mensaje' => 'No fue posible completar la operación: ' . $e->getMessage()], 422);
}

/**
 * Traduce el código de control impreso al pie de un recibo y lo compara con el
 * recibo guardado: si el número, la inscripción o la cédula no coinciden, avisa.
 */
function decodificarCodigoRecibo(mysqli $db): void
{
    $codigo = strtoupper((string) preg_replace('/\s+/', '', (string) ($_GET['codigo'] ?? '')));
    $datos = recibosDecodificarControl($codigo);
    if ($datos === null) {
        errorRecibos('La metadata no es válida o fue alterada: el dígito verificador no coincide.');
    }
    $stmt = $db->prepare(
        'SELECT r.numero, r.id_arreador_postulante, r.impresiones, p.nombre AS postulante, p.documento,
                ue.nombre AS emisor
         FROM postulantes_recibo r
         INNER JOIN postulantes_arreador_postulante ap ON ap.id_arreador_postulante = r.id_arreador_postulante
         INNER JOIN pacientes p ON p.id_paciente = ap.id_paciente
         LEFT JOIN usuarios ue ON ue.id_usuario = r.emitido_por
         WHERE r.id_recibo = ?'
    );
    $stmt->bind_param('i', $datos['id_recibo']);
    $stmt->execute();
    $recibo = $stmt->get_result()->fetch_assoc();

    $stmt = $db->prepare('SELECT nombre FROM usuarios WHERE id_usuario = ?');
    $stmt->bind_param('i', $datos['impreso_por']);
    $stmt->execute();
    $impresor = $stmt->get_result()->fetch_assoc()['nombre'] ?? null;

    $coincide = $recibo !== null
        && (int) $recibo['numero'] === $datos['numero']
        && (int) $recibo['id_arreador_postulante'] === $datos['id_asignacion']
        && (int) preg_replace('/\D/', '', (string) $recibo['documento']) === $datos['documento'];
    responderJson([
        'status' => 'ok',
        'datos' => $datos,
        'recibo' => $recibo,
        'impresor' => $impresor,
        'coincide' => $coincide,
    ]);
}

function catalogosRecibos(mysqli $db, array $identidad): void
{
    $escuelas = $db->query(
        'SELECT id_escuela, nombre FROM escuelas WHERE activo = 1 ORDER BY nombre'
    )->fetch_all(MYSQLI_ASSOC);
    $arreadores = $db->query(
        'SELECT id_arreador, nombre FROM postulantes_arreadores ORDER BY activo DESC, nombre'
    )->fetch_all(MYSQLI_ASSOC);
    $metodos = $db->query(
        "SELECT id_metodo_pago, nombre
         FROM metodos_pago WHERE activo = 1
         ORDER BY FIELD(codigo, 'EFECTIVO', 'TRANSFERENCIA', 'TARJETA', 'CHEQUE') = 0,
                  FIELD(codigo, 'EFECTIVO', 'TRANSFERENCIA', 'TARJETA', 'CHEQUE'),
                  nombre"
    )->fetch_all(MYSQLI_ASSOC);
    responderJson([
        'status' => 'ok',
        'hoy' => (string) $db->query("SELECT DATE_FORMAT(CURDATE(), '%Y-%m-%d') AS hoy")->fetch_assoc()['hoy'],
        'escuelas' => $escuelas,
        'arreadores' => $arreadores,
        'metodos_pago' => $metodos,
        'descripciones' => recibosDescripciones($db),
        'puede_cobrar' => tienePermiso($identidad, 'pacientes.editar'),
    ]);
}

/**
 * Registros activos de postulantes con su situación de cobro y de recibos.
 * La fecha del filtro es la fecha del estudio médico (registro en postulantes).
 */
function buscarRegistrosRecibos(mysqli $db): void
{
    $idEscuela = (int) ($_GET['escuela'] ?? 0);
    $idArreador = (int) ($_GET['arreador'] ?? 0);
    $fecha = trim((string) ($_GET['fecha'] ?? ''));
    $texto = trim((string) ($_GET['texto'] ?? ''));
    $estado = (string) ($_GET['estado'] ?? '');

    if ($fecha !== '' && !fechaValidaRecibos($fecha)) {
        errorRecibos('La fecha del filtro no es válida.');
    }

    $where = ['ap.activo = 1', 'p.activo = 1'];
    $params = [];
    $types = '';
    if ($idEscuela > 0) {
        $where[] = 'ae.id_escuela = ?';
        $params[] = $idEscuela;
        $types .= 'i';
    }
    if ($idArreador > 0) {
        $where[] = 'ae.id_arreador = ?';
        $params[] = $idArreador;
        $types .= 'i';
    }
    if ($fecha !== '') {
        $where[] = 'ap.derivado_en >= ? AND ap.derivado_en < ? + INTERVAL 1 DAY';
        $params[] = $fecha;
        $params[] = $fecha;
        $types .= 'ss';
    }
    if ($texto !== '') {
        $where[] = '(p.nombre LIKE ? OR p.documento LIKE ? OR ap.codigo LIKE ?)';
        $like = "%{$texto}%";
        array_push($params, $like, $like, $like);
        $types .= 'sss';
    }

    $sql = "SELECT ap.id_arreador_postulante, ap.id_paciente, p.nombre, p.documento AS ci,
                   IF(p.es_femenino = 1, 'F', 'M') AS sexo,
                   LPAD(ap.orden, 3, '0') AS orden_dia,
                   NULLIF(TRIM(ap.codigo), '') AS codigo,
                   DATE_FORMAT(ap.derivado_en, '%Y-%m-%d') AS fecha_estudio,
                   e.nombre AS escuela, a.nombre AS arreador,
                   CASE WHEN p.es_femenino = 1
                        THEN ae.monto_total_mujer ELSE ae.monto_total_hombre END AS total,
                   COALESCE(pg.pagado, 0) AS pagado,
                   COALESCE(pg.cobros_sin_recibo, 0) AS cobros_sin_recibo,
                   COALESCE(rc.recibos, 0) AS recibos,
                   COALESCE(rc.sin_imprimir, 0) AS recibos_sin_imprimir,
                   rc.ultimo_numero,
                   DATE_FORMAT(rc.ultima_impresion, '%Y-%m-%d %H:%i') AS ultima_impresion
            FROM postulantes_arreador_postulante ap
            INNER JOIN pacientes p ON p.id_paciente = ap.id_paciente
            INNER JOIN postulantes_arreador_escuela ae ON ae.id_arreador_escuela = ap.id_arreador_escuela
            INNER JOIN postulantes_arreadores a ON a.id_arreador = ae.id_arreador
            INNER JOIN escuelas e ON e.id_escuela = ae.id_escuela
            LEFT JOIN (
                SELECT id_arreador_postulante, SUM(monto) AS pagado,
                       COUNT(DISTINCT CASE WHEN id_recibo IS NULL AND monto > 0 THEN fecha END) AS cobros_sin_recibo
                FROM postulantes_pago
                GROUP BY id_arreador_postulante
            ) pg ON pg.id_arreador_postulante = ap.id_arreador_postulante
            LEFT JOIN (
                SELECT id_arreador_postulante, COUNT(*) AS recibos,
                       SUM(impresiones = 0) AS sin_imprimir,
                       MAX(numero) AS ultimo_numero, MAX(impreso_en) AS ultima_impresion
                FROM postulantes_recibo
                GROUP BY id_arreador_postulante
            ) rc ON rc.id_arreador_postulante = ap.id_arreador_postulante
            WHERE " . implode(' AND ', $where) . "
            ORDER BY ap.derivado_en DESC, ap.id_arreador_postulante DESC";
    $stmt = $db->prepare($sql);
    if ($params !== []) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    foreach ($filas as &$fila) {
        $fila['saldo'] = number_format(max(0, (float) $fila['total'] - (float) $fila['pagado']), 2, '.', '');
        $fila['por_imprimir'] = (int) $fila['cobros_sin_recibo'] + (int) $fila['recibos_sin_imprimir'];
    }
    unset($fila);

    $filtros = [
        'saldo' => static fn(array $f): bool => (float) $f['saldo'] > 0,
        'saldado' => static fn(array $f): bool => (float) $f['saldo'] <= 0,
        'sin_pagos' => static fn(array $f): bool => (float) $f['pagado'] <= 0,
        'por_imprimir' => static fn(array $f): bool => $f['por_imprimir'] > 0,
    ];
    if (isset($filtros[$estado])) {
        $filas = array_values(array_filter($filas, $filtros[$estado]));
    }
    responderJson(['status' => 'ok', 'registros' => $filas]);
}

/** Resumen, recibos emitidos y cobros todavía sin recibo de un registro. */
function historialRecibos(mysqli $db): void
{
    $id = (int) ($_GET['id'] ?? 0);
    $registros = recibosDatosRegistros($db, [$id]);
    $registro = $registros[$id] ?? null;
    if ($registro === null || (int) $registro['activo'] !== 1) {
        errorRecibos('No se encontró el registro del postulante.');
    }
    $estado = recibosEstadoRegistros($db, [$id], $registros)[$id];

    $stmt = $db->prepare(
        "SELECT r.id_recibo, r.numero, r.descripcion, r.fecha_cobro, r.emitido_en, r.impreso_en,
                r.impresiones, ue.nombre AS emitido_por, ui.nombre AS impreso_por
         FROM postulantes_recibo r
         LEFT JOIN usuarios ue ON ue.id_usuario = r.emitido_por
         LEFT JOIN usuarios ui ON ui.id_usuario = r.impreso_por
         WHERE r.id_arreador_postulante = ?
         ORDER BY r.fecha_cobro, r.numero"
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $recibos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($recibos as &$recibo) {
        $calculo = $estado['recibos'][(int) $recibo['id_recibo']] ?? [];
        $recibo['monto'] = $calculo['monto'] ?? 0;
        $recibo['anterior'] = $calculo['anterior'] ?? 0;
        $recibo['saldo'] = $calculo['saldo'] ?? null;
        $recibo['metodos'] = $calculo['metodos'] ?? [];
    }
    unset($recibo);

    $registro['pagado'] = $estado['pagado'];
    $registro['saldo'] = max(0, (float) $registro['total'] - $estado['pagado']);
    responderJson([
        'status' => 'ok',
        'registro' => $registro,
        'recibos' => $recibos,
        'sin_recibo' => $estado['sin_recibo'],
    ]);
}

function guardarDescripcionRecibo(mysqli $db): void
{
    $plantilla = recibosNormalizarPlantilla((string) ($_POST['plantilla'] ?? ''), $error);
    if ($plantilla === null) {
        errorRecibos($error ?? 'La descripción no es válida.');
    }
    $predeterminada = !empty($_POST['predeterminada']);
    $actor = usuarioSesionId();

    $db->begin_transaction();
    try {
        // Una plantilla quitada antes se reactiva en lugar de duplicarse.
        $stmt = $db->prepare('SELECT id_descripcion, activo FROM postulantes_recibo_descripcion WHERE plantilla = ? FOR UPDATE');
        $stmt->bind_param('s', $plantilla);
        $stmt->execute();
        $existente = $stmt->get_result()->fetch_assoc();
        if ($existente !== null && (int) $existente['activo'] === 1) {
            errorRecibos('Esa descripción ya existe.');
        }
        if ($existente !== null) {
            $id = (int) $existente['id_descripcion'];
            $stmt = $db->prepare('UPDATE postulantes_recibo_descripcion SET activo = 1 WHERE id_descripcion = ?');
            $stmt->bind_param('i', $id);
        } else {
            $stmt = $db->prepare('INSERT INTO postulantes_recibo_descripcion (plantilla, creado_por) VALUES (?, ?)');
            $stmt->bind_param('si', $plantilla, $actor);
        }
        $stmt->execute();
        $id = $existente !== null ? (int) $existente['id_descripcion'] : (int) $db->insert_id;
        if ($predeterminada) {
            marcarPredeterminada($db, $id);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    responderJson([
        'status' => 'ok',
        'mensaje' => 'Descripción guardada.',
        'id_descripcion' => $id,
        'descripciones' => recibosDescripciones($db),
    ]);
}

function predeterminarDescripcionRecibo(mysqli $db): void
{
    $id = (int) ($_POST['id_descripcion'] ?? 0);
    $db->begin_transaction();
    try {
        $stmt = $db->prepare('SELECT id_descripcion FROM postulantes_recibo_descripcion WHERE id_descripcion = ? AND activo = 1 FOR UPDATE');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc() === null) {
            errorRecibos('La descripción no existe.');
        }
        marcarPredeterminada($db, $id);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    responderJson(['status' => 'ok', 'mensaje' => 'Descripción predeterminada actualizada.', 'descripciones' => recibosDescripciones($db)]);
}

function quitarDescripcionRecibo(mysqli $db): void
{
    $id = (int) ($_POST['id_descripcion'] ?? 0);
    $stmt = $db->prepare(
        'UPDATE postulantes_recibo_descripcion SET activo = 0
         WHERE id_descripcion = ? AND activo = 1 AND predeterminada = 0'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    if ($stmt->affected_rows !== 1) {
        errorRecibos('No se puede quitar la descripción predeterminada. Elija otra como predeterminada primero.');
    }
    responderJson(['status' => 'ok', 'mensaje' => 'Descripción quitada.', 'descripciones' => recibosDescripciones($db)]);
}

function marcarPredeterminada(mysqli $db, int $id): void
{
    $db->query('UPDATE postulantes_recibo_descripcion SET predeterminada = 0 WHERE predeterminada = 1');
    $stmt = $db->prepare('UPDATE postulantes_recibo_descripcion SET predeterminada = 1 WHERE id_descripcion = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
}

/**
 * Registra un cobro (uno o más métodos, con la misma fecha y hora) y emite su
 * recibo en la misma transacción. No puede superar el saldo pendiente.
 */
function registrarPagoRecibo(mysqli $db): void
{
    $idAsignacion = (int) ($_POST['id_arreador_postulante'] ?? 0);
    $pagosRecibidos = json_decode((string) ($_POST['pagos'] ?? '[]'), true);
    $observacion = trim(mb_substr((string) ($_POST['observacion'] ?? ''), 0, 500, 'UTF-8'));
    $observacion = $observacion === '' ? null : $observacion;
    $descripcion = recibosDescripcionElegida($db, (int) ($_POST['id_descripcion'] ?? 0));
    $actor = usuarioSesionId();

    if (!is_array($pagosRecibidos) || $pagosRecibidos === [] || count($pagosRecibidos) > 10) {
        errorRecibos('Cargue entre uno y diez métodos de pago.');
    }
    $pagos = [];
    $metodosUsados = [];
    foreach (array_values($pagosRecibidos) as $posicion => $pago) {
        $idMetodo = (int) (is_array($pago) ? ($pago['id_metodo_pago'] ?? 0) : 0);
        $montoTexto = preg_replace('/\D/', '', (string) (is_array($pago) ? ($pago['monto'] ?? '') : '')) ?? '';
        if ($idMetodo <= 0) {
            errorRecibos('Seleccione el método de cada pago.');
        }
        if (isset($metodosUsados[$idMetodo])) {
            errorRecibos('Cada método de pago debe aparecer una sola vez.');
        }
        if ($montoTexto === '' || strlen($montoTexto) > 10 || (int) $montoTexto <= 0) {
            errorRecibos('El importe del pago ' . ($posicion + 1) . ' debe ser mayor que cero.');
        }
        $metodosUsados[$idMetodo] = true;
        $pagos[] = ['id_metodo_pago' => $idMetodo, 'monto' => (int) $montoTexto];
    }

    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            'SELECT CASE WHEN p.es_femenino = 1
                         THEN ae.monto_total_mujer ELSE ae.monto_total_hombre END AS total
             FROM postulantes_arreador_postulante ap
             INNER JOIN postulantes_arreador_escuela ae ON ae.id_arreador_escuela = ap.id_arreador_escuela
             INNER JOIN pacientes p ON p.id_paciente = ap.id_paciente
             WHERE ap.id_arreador_postulante = ? AND ap.activo = 1 AND p.activo = 1
             FOR UPDATE'
        );
        $stmt->bind_param('i', $idAsignacion);
        $stmt->execute();
        $registro = $stmt->get_result()->fetch_assoc();
        if ($registro === null) {
            errorRecibos('No se encontró el registro del postulante.');
        }

        $stmt = $db->prepare('SELECT COALESCE(SUM(monto), 0) AS pagado FROM postulantes_pago WHERE id_arreador_postulante = ?');
        $stmt->bind_param('i', $idAsignacion);
        $stmt->execute();
        $saldoCentavos = centavosRecibo($registro['total'])
            - centavosRecibo($stmt->get_result()->fetch_assoc()['pagado']);

        $stmtMetodo = $db->prepare('SELECT id_metodo_pago FROM metodos_pago WHERE id_metodo_pago = ? AND activo = 1');
        $stmtPago = $db->prepare(
            'INSERT INTO postulantes_pago
                (id_arreador_postulante, id_metodo_pago, fecha, monto, saldo, observacion, registrado_por)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        // Todos los métodos comparten fecha y hora: forman un solo cobro y un solo recibo.
        $fecha = (string) $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s') AS ahora")->fetch_assoc()['ahora'];
        foreach ($pagos as $pago) {
            $idMetodo = $pago['id_metodo_pago'];
            $stmtMetodo->bind_param('i', $idMetodo);
            $stmtMetodo->execute();
            if ($stmtMetodo->get_result()->fetch_assoc() === null) {
                errorRecibos('Uno de los métodos de pago no está disponible.');
            }
            $saldoCentavos -= $pago['monto'] * 100;
            if ($saldoCentavos < 0) {
                errorRecibos('La suma de los pagos supera el saldo pendiente.');
            }
            $monto = number_format($pago['monto'], 2, '.', '');
            $saldo = number_format($saldoCentavos / 100, 2, '.', '');
            $stmtPago->bind_param('iissssi', $idAsignacion, $idMetodo, $fecha, $monto, $saldo, $observacion, $actor);
            $stmtPago->execute();
        }

        $creados = recibosEmitirPendientes($db, [$idAsignacion], $descripcion, $actor);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }

    // El recibo del cobro recién cargado es el último emitido para el registro.
    $idRecibo = $creados === [] ? null : max($creados);
    $numero = null;
    if ($idRecibo !== null) {
        $stmt = $db->prepare('SELECT numero FROM postulantes_recibo WHERE id_recibo = ?');
        $stmt->bind_param('i', $idRecibo);
        $stmt->execute();
        $numero = (int) $stmt->get_result()->fetch_assoc()['numero'];
    }
    responderJson([
        'status' => 'ok',
        'mensaje' => $numero === null ? 'Pago registrado.' : 'Pago registrado. Recibo Nº ' . str_pad((string) $numero, 6, '0', STR_PAD_LEFT) . '.',
        'id_recibo' => $idRecibo,
        'numero' => $numero,
        'saldo' => number_format(max(0, $saldoCentavos) / 100, 2, '.', ''),
    ]);
}

function centavosRecibo($valor): int
{
    return (int) round(((float) $valor) * 100);
}

function fechaValidaRecibos(string $fecha): bool
{
    $valor = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    return $valor !== false && $valor->format('Y-m-d') === $fecha;
}

function errorRecibos(string $mensaje, int $estado = 400): void
{
    responderJson(['status' => 'error', 'mensaje' => $mensaje], $estado);
}
