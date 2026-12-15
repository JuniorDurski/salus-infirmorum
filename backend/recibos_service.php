<?php

/*
 * Recibos de postulantes.
 *
 * - Un recibo documenta un cobro: los pagos (postulantes_pago) de un mismo
 *   registro con la misma fecha y hora. Así, un cobro con efectivo y
 *   transferencia a la vez es un solo recibo, y un postulante que paga en dos o
 *   tres veces tiene un recibo por cada vez.
 * - El número se asigna al emitir el recibo: al registrar un pago desde RECIBOS o,
 *   para los pagos cargados en POSTULANTES, la primera vez que se imprimen.
 * - Importe, pagos anteriores y saldo no se guardan en el recibo: se calculan
 *   siempre desde postulantes_pago, en orden de fecha.
 * - La descripción sale de una plantilla con {ESCUELA} y {ARREADOR}; el recibo
 *   guarda el texto resuelto de su última impresión.
 */

const RECIBOS_COMODINES = ['{ESCUELA}', '{ARREADOR}'];

/** Plantillas activas, la predeterminada primero. */
function recibosDescripciones(mysqli $db): array
{
    return $db->query(
        'SELECT id_descripcion, plantilla, predeterminada
         FROM postulantes_recibo_descripcion
         WHERE activo = 1
         ORDER BY predeterminada DESC, plantilla'
    )->fetch_all(MYSQLI_ASSOC);
}

/** Plantilla activa por id; con id 0 o inexistente, la predeterminada. */
function recibosDescripcionElegida(mysqli $db, int $idDescripcion): array
{
    if ($idDescripcion > 0) {
        $stmt = $db->prepare(
            'SELECT id_descripcion, plantilla FROM postulantes_recibo_descripcion
             WHERE id_descripcion = ? AND activo = 1'
        );
        $stmt->bind_param('i', $idDescripcion);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        if ($fila !== null) {
            return $fila;
        }
    }
    $fila = $db->query(
        'SELECT id_descripcion, plantilla FROM postulantes_recibo_descripcion
         WHERE activo = 1 ORDER BY predeterminada DESC, id_descripcion LIMIT 1'
    )->fetch_assoc();
    return $fila ?? ['id_descripcion' => null, 'plantilla' => 'ESTUDIOS MEDICOS - {ESCUELA} - {ARREADOR}'];
}

/** Normaliza una plantilla escrita por el usuario. Devuelve null si no es válida. */
function recibosNormalizarPlantilla(string $texto, ?string &$error = null): ?string
{
    $plantilla = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $texto) ?? ''), 'UTF-8');
    if ($plantilla === '') {
        $error = 'Escriba la descripción.';
        return null;
    }
    if (mb_strlen($plantilla, 'UTF-8') > 250) {
        $error = 'La descripción admite hasta 250 caracteres.';
        return null;
    }
    preg_match_all('/\{[^}]*\}/u', $plantilla, $comodines);
    foreach ($comodines[0] as $comodin) {
        if (!in_array($comodin, RECIBOS_COMODINES, true)) {
            $error = "El dato {$comodin} no existe. Use {ESCUELA} o {ARREADOR}.";
            return null;
        }
    }
    if (preg_match('/[{}]/u', preg_replace('/\{(ESCUELA|ARREADOR)\}/u', '', $plantilla) ?? '')) {
        $error = 'Las llaves solo pueden usarse en {ESCUELA} y {ARREADOR}.';
        return null;
    }
    return $plantilla;
}

/** Texto final de la descripción para un postulante. */
function recibosResolverDescripcion(string $plantilla, string $escuela, string $arreador): string
{
    $texto = str_replace(RECIBOS_COMODINES, [trim($escuela), trim($arreador)], $plantilla);
    // Si un dato está vacío no quedan separadores sueltos ("A -  - B").
    $texto = preg_replace('/(\s*-\s*){2,}/u', ' - ', $texto) ?? $texto;
    $texto = trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto, " -\t\n\r\0\x0B");
    return mb_substr($texto, 0, 300, 'UTF-8');
}

/** Escuela, arreador y tarifa de cada registro (id_arreador_postulante => fila). */
function recibosDatosRegistros(mysqli $db, array $idsAsignacion): array
{
    $ids = recibosIdsValidos($idsAsignacion);
    if ($ids === []) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare(
        "SELECT ap.id_arreador_postulante, ap.id_paciente, ap.orden, ap.activo,
                NULLIF(TRIM(ap.codigo), '') AS codigo,
                DATE_FORMAT(ap.derivado_en, '%Y-%m-%d') AS fecha_estudio,
                p.nombre, p.documento, p.es_femenino,
                e.nombre AS escuela, a.nombre AS arreador, ae.anio,
                CASE WHEN p.es_femenino = 1
                     THEN ae.monto_total_mujer ELSE ae.monto_total_hombre END AS total
         FROM postulantes_arreador_postulante ap
         INNER JOIN pacientes p ON p.id_paciente = ap.id_paciente
         INNER JOIN postulantes_arreador_escuela ae ON ae.id_arreador_escuela = ap.id_arreador_escuela
         INNER JOIN postulantes_arreadores a ON a.id_arreador = ae.id_arreador
         INNER JOIN escuelas e ON e.id_escuela = ae.id_escuela
         WHERE ap.id_arreador_postulante IN ({$marcas})"
    );
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $registros = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $orden = $fila['orden'] === null ? '' : str_pad((string) $fila['orden'], 3, '0', STR_PAD_LEFT);
        $fila['orden_dia'] = $orden;
        // Misma nomenclatura que los informes: "orden-código" u "orden-id".
        $fila['codigo_informe'] = ($orden !== '' ? $orden : '000') . '-' . ($fila['codigo'] ?? $fila['id_paciente']);
        $registros[(int) $fila['id_arreador_postulante']] = $fila;
    }
    return $registros;
}

/**
 * Emite un recibo por cada cobro todavía sin recibo de los registros indicados.
 * Debe llamarse dentro de una transacción. Los pagos de Gs. 0 no generan recibo.
 * Los números se asignan en orden cronológico de cobro.
 *
 * @return int[] ids de los recibos creados
 */
function recibosEmitirPendientes(mysqli $db, array $idsAsignacion, array $descripcion, ?int $actor): array
{
    $ids = recibosIdsValidos($idsAsignacion);
    if ($ids === []) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare(
        "SELECT id_pago, id_arreador_postulante, fecha
         FROM postulantes_pago
         WHERE id_recibo IS NULL AND monto > 0 AND id_arreador_postulante IN ({$marcas})
         ORDER BY fecha, id_pago
         FOR UPDATE"
    );
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $cobros = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $pago) {
        $clave = $pago['id_arreador_postulante'] . '|' . $pago['fecha'];
        $cobros[$clave] ??= [
            'id_arreador_postulante' => (int) $pago['id_arreador_postulante'],
            'fecha' => $pago['fecha'],
            'pagos' => [],
        ];
        $cobros[$clave]['pagos'][] = (int) $pago['id_pago'];
    }
    if ($cobros === []) {
        return [];
    }

    // Bloquea el último número para que dos impresiones simultáneas no lo repitan.
    $ultimo = $db->query('SELECT numero FROM postulantes_recibo ORDER BY numero DESC LIMIT 1 FOR UPDATE')->fetch_assoc();
    $numero = (int) ($ultimo['numero'] ?? 0);

    $registros = recibosDatosRegistros($db, array_column($cobros, 'id_arreador_postulante'));
    $idDescripcion = $descripcion['id_descripcion'] === null ? null : (int) $descripcion['id_descripcion'];
    $insertar = $db->prepare(
        'INSERT INTO postulantes_recibo
            (numero, id_arreador_postulante, id_descripcion, descripcion, fecha_cobro, emitido_por)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $creados = [];
    foreach ($cobros as $cobro) {
        $registro = $registros[$cobro['id_arreador_postulante']] ?? null;
        if ($registro === null) {
            continue;
        }
        $numero++;
        $texto = recibosResolverDescripcion($descripcion['plantilla'], $registro['escuela'], $registro['arreador']);
        $idAsignacion = $cobro['id_arreador_postulante'];
        $fecha = $cobro['fecha'];
        $insertar->bind_param('iiissi', $numero, $idAsignacion, $idDescripcion, $texto, $fecha, $actor);
        $insertar->execute();
        $idRecibo = (int) $db->insert_id;
        $creados[] = $idRecibo;

        $marcasPagos = implode(',', array_fill(0, count($cobro['pagos']), '?'));
        $vincular = $db->prepare("UPDATE postulantes_pago SET id_recibo = ? WHERE id_pago IN ({$marcasPagos})");
        $vincular->bind_param('i' . str_repeat('i', count($cobro['pagos'])), $idRecibo, ...$cobro['pagos']);
        $vincular->execute();
    }
    return $creados;
}

/**
 * Recibos a imprimir de los registros indicados.
 * - "ultimo": los que nunca se imprimieron; si un registro no tiene ninguno, su último recibo.
 * - "todos": el historial completo.
 *
 * @return int[]
 */
function recibosParaImprimir(mysqli $db, array $idsAsignacion, string $modo): array
{
    $ids = recibosIdsValidos($idsAsignacion);
    if ($ids === []) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare(
        "SELECT id_recibo, id_arreador_postulante, impresiones
         FROM postulantes_recibo
         WHERE id_arreador_postulante IN ({$marcas})
         ORDER BY id_arreador_postulante, fecha_cobro, numero"
    );
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $porRegistro = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $porRegistro[(int) $fila['id_arreador_postulante']][] = $fila;
    }
    $elegidos = [];
    foreach ($porRegistro as $recibos) {
        if ($modo === 'todos') {
            array_push($elegidos, ...array_map(static fn($r) => (int) $r['id_recibo'], $recibos));
            continue;
        }
        $nuevos = array_values(array_filter($recibos, static fn($r) => (int) $r['impresiones'] === 0));
        $lista = $nuevos !== [] ? $nuevos : [end($recibos)];
        array_push($elegidos, ...array_map(static fn($r) => (int) $r['id_recibo'], $lista));
    }
    return $elegidos;
}

/**
 * Datos completos de los recibos, ordenados por número: postulante, importes
 * calculados desde los pagos, formas de pago e historial de su registro.
 */
function recibosCargar(mysqli $db, array $idsRecibo): array
{
    $ids = recibosIdsValidos($idsRecibo);
    if ($ids === []) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare(
        "SELECT r.id_recibo, r.numero, r.id_arreador_postulante, r.id_descripcion, r.descripcion,
                r.fecha_cobro, r.emitido_en, r.emitido_por, r.impreso_en, r.impresiones,
                u.nombre AS emisor
         FROM postulantes_recibo r
         LEFT JOIN usuarios u ON u.id_usuario = r.emitido_por
         WHERE r.id_recibo IN ({$marcas})
         ORDER BY r.numero"
    );
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $recibos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    if ($recibos === []) {
        return [];
    }

    $idsAsignacion = array_values(array_unique(array_map('intval', array_column($recibos, 'id_arreador_postulante'))));
    $registros = recibosDatosRegistros($db, $idsAsignacion);
    $estados = recibosEstadoRegistros($db, $idsAsignacion, $registros);

    foreach ($recibos as &$recibo) {
        $idAsignacion = (int) $recibo['id_arreador_postulante'];
        $recibo['registro'] = $registros[$idAsignacion] ?? [];
        $recibo += $estados[$idAsignacion]['recibos'][(int) $recibo['id_recibo']] ?? [
            'monto' => 0, 'anterior' => 0, 'saldo' => (float) ($registros[$idAsignacion]['total'] ?? 0),
            'metodos' => [], 'fecha_pago' => $recibo['fecha_cobro'],
        ];
        $recibo['historial'] = $estados[$idAsignacion]['historial'] ?? [];
    }
    unset($recibo);
    return $recibos;
}

/**
 * Recorre los pagos de cada registro en orden y calcula, por recibo, importe,
 * pagos anteriores, saldo y formas de pago. También arma el historial de
 * recibos del registro y los cobros aún sin recibo.
 */
function recibosEstadoRegistros(mysqli $db, array $idsAsignacion, array $registros): array
{
    $ids = recibosIdsValidos($idsAsignacion);
    if ($ids === []) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare(
        "SELECT pg.id_pago, pg.id_arreador_postulante, pg.id_recibo, pg.fecha, pg.monto,
                pg.observacion, mp.nombre AS metodo, r.numero
         FROM postulantes_pago pg
         INNER JOIN metodos_pago mp ON mp.id_metodo_pago = pg.id_metodo_pago
         LEFT JOIN postulantes_recibo r ON r.id_recibo = pg.id_recibo
         WHERE pg.id_arreador_postulante IN ({$marcas})
         ORDER BY pg.fecha, pg.id_pago"
    );
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();

    $estado = [];
    foreach ($ids as $id) {
        $estado[$id] = ['pagado' => 0, 'recibos' => [], 'historial' => [], 'sin_recibo' => []];
    }
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $pago) {
        $id = (int) $pago['id_arreador_postulante'];
        $total = (float) ($registros[$id]['total'] ?? 0);
        $monto = (float) $pago['monto'];
        $anterior = $estado[$id]['pagado'];
        $estado[$id]['pagado'] += $monto;
        $saldo = max(0, $total - $estado[$id]['pagado']);

        if ($pago['id_recibo'] === null) {
            if ($monto > 0) {
                $clave = $pago['fecha'];
                $estado[$id]['sin_recibo'][$clave] ??= ['fecha' => $pago['fecha'], 'monto' => 0, 'saldo' => 0, 'metodos' => []];
                $estado[$id]['sin_recibo'][$clave]['monto'] += $monto;
                $estado[$id]['sin_recibo'][$clave]['saldo'] = $saldo;
                $estado[$id]['sin_recibo'][$clave]['metodos'][] = ['metodo' => $pago['metodo'], 'monto' => $monto];
            }
            continue;
        }
        $idRecibo = (int) $pago['id_recibo'];
        if (!isset($estado[$id]['recibos'][$idRecibo])) {
            $estado[$id]['recibos'][$idRecibo] = [
                'monto' => 0, 'anterior' => $anterior, 'saldo' => $saldo,
                'metodos' => [], 'fecha_pago' => $pago['fecha'], 'observaciones' => [],
            ];
            $estado[$id]['historial'][$idRecibo] = [
                'id_recibo' => $idRecibo, 'numero' => (int) $pago['numero'],
                'fecha' => $pago['fecha'], 'monto' => 0, 'saldo' => $saldo,
            ];
        }
        $estado[$id]['recibos'][$idRecibo]['monto'] += $monto;
        $estado[$id]['recibos'][$idRecibo]['saldo'] = $saldo;
        $estado[$id]['recibos'][$idRecibo]['metodos'][] = ['metodo' => $pago['metodo'], 'monto' => $monto];
        if (trim((string) $pago['observacion']) !== '') {
            $estado[$id]['recibos'][$idRecibo]['observaciones'][] = trim((string) $pago['observacion']);
        }
        $estado[$id]['historial'][$idRecibo]['monto'] += $monto;
        $estado[$id]['historial'][$idRecibo]['saldo'] = $saldo;
    }
    foreach ($estado as &$fila) {
        $fila['historial'] = array_values($fila['historial']);
        $fila['sin_recibo'] = array_values($fila['sin_recibo']);
    }
    unset($fila);
    return $estado;
}

/** Importe en letras, en mayúsculas: 1250000 -> "UN MILLÓN DOSCIENTOS CINCUENTA MIL". */
function recibosNumeroEnLetras(int $numero): string
{
    if ($numero === 0) {
        return 'CERO';
    }
    if ($numero < 0) {
        return 'MENOS ' . recibosNumeroEnLetras(-$numero);
    }
    $millones = intdiv($numero, 1000000);
    $resto = $numero % 1000000;
    $partes = [];
    if ($millones === 1) {
        $partes[] = 'UN MILLÓN';
    } elseif ($millones > 1) {
        $partes[] = recibosApocope(recibosMilesEnLetras($millones)) . ' MILLONES';
    }
    if ($resto > 0) {
        $partes[] = recibosMilesEnLetras($resto);
    }
    return implode(' ', $partes);
}

function recibosMilesEnLetras(int $numero): string
{
    $miles = intdiv($numero, 1000);
    $centenas = $numero % 1000;
    $partes = [];
    if ($miles === 1) {
        $partes[] = 'MIL';
    } elseif ($miles > 1) {
        $partes[] = recibosApocope(recibosCentenasEnLetras($miles)) . ' MIL';
    }
    if ($centenas > 0) {
        $partes[] = recibosCentenasEnLetras($centenas);
    }
    return implode(' ', $partes);
}

function recibosCentenasEnLetras(int $numero): string
{
    if ($numero === 100) {
        return 'CIEN';
    }
    $nombresCentenas = ['', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS',
        'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];
    $hasta29 = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ',
        'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
        'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS',
        'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];
    $decenas = ['', '', '', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];

    $centena = intdiv($numero, 100);
    $resto = $numero % 100;
    $partes = [];
    if ($centena > 0) {
        $partes[] = $nombresCentenas[$centena];
    }
    if ($resto > 0 && $resto < 30) {
        $partes[] = $hasta29[$resto];
    } elseif ($resto >= 30) {
        $unidad = $resto % 10;
        $partes[] = $decenas[intdiv($resto, 10)] . ($unidad > 0 ? ' Y ' . $hasta29[$unidad] : '');
    }
    return implode(' ', $partes);
}

/** "UNO" delante de MIL o MILLONES se escribe "UN" (VEINTIÚN MIL, TREINTA Y UN MIL). */
function recibosApocope(string $texto): string
{
    if (str_ends_with($texto, 'VEINTIUNO')) {
        return substr($texto, 0, -strlen('VEINTIUNO')) . 'VEINTIÚN';
    }
    return str_ends_with($texto, 'UNO') ? substr($texto, 0, -3) . 'UN' : $texto;
}

/** Guaraníes con separador de miles: 1250000 -> "1.250.000". */
function recibosGuaranies($monto): string
{
    return number_format((float) $monto, 0, ',', '.');
}

/** @return int[] */
function recibosIdsValidos(array $ids): array
{
    return array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
}

/*
 * Código de control impreso al pie de cada recibo. Codifica en base 36 el
 * número, los ids del recibo, de la inscripción, de quien lo emitió y de quien
 * lo imprime, las fechas de emisión e impresión (minutos desde 2020), la
 * cantidad de impresiones, el importe, el saldo y la cédula, más un dígito verificador. No es legible a simple
 * vista; recibosDecodificarControl() lo traduce y detecta alteraciones.
 */
const RECIBOS_CONTROL_CAMPOS = ['numero', 'id_recibo', 'id_asignacion', 'emitido_por', 'impreso_por', 'emitido_en', 'impreso_en', 'impresiones', 'monto', 'saldo', 'documento'];
const RECIBOS_CONTROL_EPOCA = 1577836800; // 2020-01-01 00:00 UTC

function recibosCodigoControl(array $datos): string
{
    $partes = [];
    foreach (RECIBOS_CONTROL_CAMPOS as $campo) {
        $valor = $datos[$campo] ?? 0;
        if ($campo === 'emitido_en' || $campo === 'impreso_en') {
            $tiempo = is_numeric($valor) ? (int) $valor : (int) strtotime((string) $valor . ' UTC');
            $valor = max(0, intdiv($tiempo - RECIBOS_CONTROL_EPOCA, 60));
        }
        $partes[] = strtoupper(base_convert((string) max(0, (int) $valor), 10, 36));
    }
    $cuerpo = implode('.', $partes);
    return 'SI' . $cuerpo . '-' . recibosVerificadorControl($cuerpo);
}

/** Traduce un código de control; devuelve null si está mal formado o alterado. */
function recibosDecodificarControl(string $codigo): ?array
{
    if (preg_match('/^SI([0-9A-Z.]+)-([0-9A-Z]{2})$/', strtoupper(trim($codigo)), $m) !== 1
        || recibosVerificadorControl($m[1]) !== $m[2]) {
        return null;
    }
    $partes = explode('.', $m[1]);
    if (count($partes) !== count(RECIBOS_CONTROL_CAMPOS)) {
        return null;
    }
    $datos = [];
    foreach (RECIBOS_CONTROL_CAMPOS as $i => $campo) {
        $valor = (int) base_convert($partes[$i], 36, 10);
        $datos[$campo] = ($campo === 'emitido_en' || $campo === 'impreso_en')
            ? gmdate('Y-m-d H:i', RECIBOS_CONTROL_EPOCA + $valor * 60)
            : $valor;
    }
    return $datos;
}

function recibosVerificadorControl(string $cuerpo): string
{
    return str_pad(strtoupper(base_convert((string) (crc32('salus-recibo|' . $cuerpo) % 1296), 10, 36)), 2, '0', STR_PAD_LEFT);
}
