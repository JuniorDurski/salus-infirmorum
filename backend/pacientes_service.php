<?php

/*
 * Reglas de los pacientes compartidas por PACIENTES (consultorio) y POSTULANTES:
 * validación de los datos personales y auditoría de altas y cambios.
 */

require_once __DIR__ . '/auditoria_service.php';
require_once __DIR__ . '/consultorio_comun.php';

const CAMPOS_AUDITADOS_PACIENTE = [
    'nombre', 'documento', 'fecha_nacimiento', 'es_femenino', 'grupo_sanguineo',
    'id_pais', 'telefono', 'direccion', 'url_foto',
];

/**
 * Valida y normaliza los datos personales recibidos.
 * @throws InvalidArgumentException con el mensaje para mostrar.
 */
function normalizarDatosPaciente(mysqli $db, array $entrada): array
{
    $nombre = mb_strtoupper(trim((string) ($entrada['nombre'] ?? '')), 'UTF-8');
    $documento = mb_strtoupper(trim((string) ($entrada['documento'] ?? $entrada['ci'] ?? '')), 'UTF-8');
    $nacimiento = trim((string) ($entrada['fecha_nacimiento'] ?? ''));
    $sexo = (string) ($entrada['es_femenino'] ?? $entrada['sexo'] ?? '');
    $telefono = textoPacienteNullable($entrada['telefono'] ?? null);
    $urlFoto = textoPacienteNullable($entrada['url_foto'] ?? null);

    $esFemenino = match ($sexo) {
        'FEMENINO', '1' => 1,
        'MASCULINO', '0' => 0,
        default => throw new InvalidArgumentException('Sexo no válido.'),
    };
    if ($nombre === '' || $documento === '' || !fechaPacienteValida($nacimiento)) {
        throw new InvalidArgumentException('Nombre, documento y fecha de nacimiento son obligatorios.');
    }
    if ($nacimiento > date('Y-m-d')) {
        throw new InvalidArgumentException('La fecha de nacimiento no puede estar en el futuro.');
    }
    if ($telefono !== null && !preg_match('/^\+[1-9][0-9]{7,14}$/', $telefono)) {
        throw new InvalidArgumentException('El teléfono debe usar formato internacional, por ejemplo +595981123456.');
    }
    $esRutaLocal = $urlFoto !== null && preg_match('#^uploads/pacientes/[0-9]+/[a-f0-9]{32}\.(jpg|png|webp)$#', $urlFoto);
    if ($urlFoto !== null && !$esRutaLocal && filter_var($urlFoto, FILTER_VALIDATE_URL) === false) {
        throw new InvalidArgumentException('La URL de la foto no es válida.');
    }

    return [
        'nombre' => $nombre,
        'documento' => $documento,
        'grupo_sanguineo' => textoPacienteNullable($entrada['grupo_sanguineo'] ?? null),
        'fecha_nacimiento' => $nacimiento,
        'es_femenino' => $esFemenino,
        // Sin país elegido se asume Paraguay.
        'id_pais' => ($entrada['id_pais'] ?? '') !== '' ? (int) $entrada['id_pais'] : idPaisParaguay($db),
        'telefono' => $telefono,
        'url_foto' => $urlFoto,
    ];
}

/**
 * Datos de la lista de pacientes. El primer parámetro de la consulta es la fecha de hoy.
 * Con $soloProfesional, el próximo agendamiento es el que tenga con ese profesional.
 */
function sqlListaPacientes(?int $soloProfesional = null): string
{
    $propios = $soloProfesional === null ? '' : " AND a.id_profesional = {$soloProfesional}";
    return "SELECT p.id_paciente, p.nombre, p.documento, p.fecha_nacimiento, p.es_femenino, p.telefono,
                   p.grupo_sanguineo, p.activo,
                   (SELECT MAX(co.iniciada_en) FROM consultas co WHERE co.id_paciente = p.id_paciente) AS ultima_consulta,
                   (SELECT MIN(CONCAT(a.fecha, ' ', a.hora))
                      FROM agendamientos a INNER JOIN agendamiento_estados ae ON ae.id_estado = a.id_estado
                     WHERE a.id_paciente = p.id_paciente AND ae.codigo IN ('PENDIENTE', 'CONFIRMADO')
                       AND a.fecha >= ?{$propios}) AS proximo_agendamiento
            FROM pacientes p";
}

/** Celular completo (+595981123456), con el formato que tiene su país en la tabla paises. */
function exigirCelular(mysqli $db, $valor): string
{
    $celular = preg_replace('/[\s().-]/', '', is_scalar($valor) ? (string) $valor : '');
    if ($celular === '') throw new ErrorConsultorio('Indique el celular del paciente.', 422, ['campo' => 'telefono']);
    $ejemplo = '+595 981 123 456';
    $paises = consultarFilas(
        $db,
        "SELECT nombre, prefijo_telefonico, formato_celular, ejemplo_celular FROM paises
         WHERE activo = 1 AND formato_celular IS NOT NULL AND LEFT(?, CHAR_LENGTH(prefijo_telefonico)) = prefijo_telefonico
         ORDER BY CHAR_LENGTH(prefijo_telefonico)",
        [$celular]
    );
    foreach ($paises as $pais) {
        if (preg_match("/^(?:{$pais['formato_celular']})$/D", substr($celular, strlen($pais['prefijo_telefonico'])))) return $celular;
        $ejemplo = "{$pais['prefijo_telefonico']} {$pais['ejemplo_celular']}";
    }
    throw new ErrorConsultorio("El celular no es válido. Ejemplo: {$ejemplo}.", 422, ['campo' => 'telefono']);
}

/** Archivo de la foto dentro de uploads/pacientes, o null si no tiene o ya no existe. */
function archivoFotoPaciente(?string $url): ?string
{
    if (!preg_match('#uploads/pacientes/[0-9]+/[a-f0-9]{32}\.(jpg|png|webp)$#', (string) $url, $ruta)) return null;
    $archivo = dirname(__DIR__) . '/' . $ruta[0];
    return is_file($archivo) ? $archivo : null;
}

/** Dirección para mostrar la foto: la entrega un archivo PHP que exige sesión. */
function direccionFotoPaciente(int $id, ?string $url): ?string
{
    $archivo = archivoFotoPaciente($url);
    return $archivo === null ? null : "backend/pacienteFoto.php?id={$id}&v=" . substr(basename($archivo), 0, 8);
}

/** Copia de los datos auditados de un paciente, o null si no existe. */
function datosAuditoriaPaciente(mysqli $db, int $id): ?array
{
    $columnas = implode(', ', CAMPOS_AUDITADOS_PACIENTE);
    return $db->execute_query("SELECT {$columnas} FROM pacientes WHERE id_paciente = ?", [$id])->fetch_assoc() ?: null;
}

/** Registra el alta (sin datos anteriores) o los campos que cambiaron. */
function auditarPaciente(mysqli $db, int $id, ?array $anterior): void
{
    $actual = datosAuditoriaPaciente($db, $id) ?? [];
    if ($anterior === null) {
        registrarAuditoria($db, 'PACIENTES', 'pacientes', 'CREAR', $id, null, $actual);
        return;
    }
    [$antes, $despues] = cambiosAuditoria($anterior, $actual);
    if ($despues !== []) registrarAuditoria($db, 'PACIENTES', 'pacientes', 'MODIFICAR', $id, $antes, $despues);
}

function idPaisParaguay(mysqli $db): ?int
{
    $fila = $db->query("SELECT id_pais FROM paises WHERE codigo_iso2 = 'PY' LIMIT 1")->fetch_assoc();
    return $fila !== null ? (int) $fila['id_pais'] : null;
}

function fechaPacienteValida(string $fecha): bool
{
    $valor = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    return $valor !== false && $valor->format('Y-m-d') === $fecha;
}

function textoPacienteNullable($valor): ?string
{
    $texto = trim((string) ($valor ?? ''));
    return $texto === '' ? null : $texto;
}
