<?php

/*
 * Reglas de los pacientes compartidas por PACIENTES (consultorio) y POSTULANTES:
 * validación de los datos personales y auditoría de altas y cambios.
 */

require_once __DIR__ . '/auditoria_service.php';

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
