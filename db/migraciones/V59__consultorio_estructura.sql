-- CONSULTORIO: agendamientos, consultas y documentos clínicos.
--
-- pacientes -> agendamientos -> consultas -> consultas_documentos -> consultas_documentos_versiones
--
-- Las relaciones (paciente, profesional, agendamiento, consulta) son columnas con clave
-- foránea; el contenido clínico va en JSON. Los documentos emitidos no se borran: se anulan
-- o se rectifican, y cada versión queda guardada.

-- ---------- Pacientes ----------
-- origen: los pacientes cargados en CONSULTORIO no aparecen en POSTULANTES hasta que
-- alguien los registre ahí (ver sqlVisibleEnPostulantes en backend/codigos_pacientes.php).
ALTER TABLE pacientes
    ADD COLUMN origen VARCHAR(20) NOT NULL DEFAULT 'POSTULANTES' AFTER url_foto,
    ADD COLUMN direccion VARCHAR(250) NULL AFTER telefono,
    ADD COLUMN creado_por INT UNSIGNED NULL AFTER creado_en,
    ADD COLUMN actualizado_por INT UNSIGNED NULL AFTER actualizado_en,
    ADD CONSTRAINT fk_pacientes_creado_por
        FOREIGN KEY (creado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    ADD CONSTRAINT fk_pacientes_actualizado_por
        FOREIGN KEY (actualizado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    ADD CONSTRAINT ck_pacientes_origen CHECK (origen IN ('POSTULANTES', 'CONSULTORIO'));

-- ---------- Especialidades ----------
CREATE TABLE especialidades (
    id_especialidad SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    descripcion VARCHAR(255) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id_especialidad),
    UNIQUE KEY uk_especialidades_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO especialidades (nombre) VALUES
    ('Medicina familiar'), ('Clínica médica'), ('Pediatría'), ('Cardiología'),
    ('Ginecología y obstetricia'), ('Odontología'), ('Traumatología'), ('Urología'),
    ('Oftalmología'), ('Nutrición'), ('Podología'), ('Psicología clínica'),
    ('Diagnóstico por imágenes');

ALTER TABLE usuario_configuraciones
    ADD COLUMN id_especialidad SMALLINT UNSIGNED NULL AFTER id_titulo,
    ADD CONSTRAINT fk_usuario_config_especialidad
        FOREIGN KEY (id_especialidad) REFERENCES especialidades (id_especialidad);

-- ---------- Estados de agendamiento ----------
-- El sistema reconoce los estados esenciales por su código; el nombre, el color, la
-- descripción y el orden se pueden cambiar sin afectar las reglas.
CREATE TABLE agendamiento_estados (
    id_estado SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigo VARCHAR(30) NOT NULL,
    nombre VARCHAR(60) NOT NULL,
    descripcion VARCHAR(255) NULL,
    color CHAR(7) NOT NULL,
    es_sistema TINYINT(1) NOT NULL DEFAULT 0,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id_estado),
    UNIQUE KEY uk_agendamiento_estados_codigo (codigo),
    UNIQUE KEY uk_agendamiento_estados_nombre (nombre),
    CONSTRAINT ck_agendamiento_estados_color CHECK (color REGEXP '^#[0-9a-fA-F]{6}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO agendamiento_estados (codigo, nombre, descripcion, color, es_sistema, orden) VALUES
    ('PENDIENTE', 'Pendiente', 'Consulta agendada que todavía no ha sido confirmada.', '#d6a84b', 1, 10),
    ('CONFIRMADO', 'Confirmado', 'Paciente confirmado y habilitado para su atención en la fecha correspondiente.', '#2563eb', 1, 20),
    ('ATENDIENDO', 'Atendiendo', 'Consulta iniciada por el profesional.', '#8b5cf6', 1, 30),
    ('FINALIZADO', 'Finalizado', 'Consulta finalizada por el profesional.', '#0f9d6e', 1, 40),
    ('CANCELADO', 'Cancelado', 'Consulta cancelada.', '#c2413a', 1, 50);

CREATE TRIGGER trg_agendamiento_estados_bu_protegidos
BEFORE UPDATE ON agendamiento_estados FOR EACH ROW
IF OLD.es_sistema = 1 AND (NEW.codigo <> OLD.codigo OR NEW.es_sistema <> 1 OR NEW.activo <> 1) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los estados esenciales no pueden cambiar de codigo ni desactivarse';
END IF;

CREATE TRIGGER trg_agendamiento_estados_bd_protegidos
BEFORE DELETE ON agendamiento_estados FOR EACH ROW
IF OLD.es_sistema = 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los estados esenciales no se pueden eliminar';
END IF;

-- ---------- Agendamientos ----------
CREATE TABLE agendamientos (
    id_agendamiento BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_paciente INT UNSIGNED NOT NULL,
    id_profesional INT UNSIGNED NOT NULL,
    id_estado SMALLINT UNSIGNED NOT NULL,
    fecha DATE NOT NULL,
    hora TIME NOT NULL,
    duracion_min SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    observaciones VARCHAR(500) NULL,
    -- 1: el paciente llegó sin agendamiento previo y se registró su entrada.
    entrada_directa TINYINT(1) NOT NULL DEFAULT 0,
    llegada_en DATETIME NULL,
    llegada_por INT UNSIGNED NULL,
    -- Agendamiento cancelado al que reemplaza este (reagendar).
    id_agendamiento_origen BIGINT UNSIGNED NULL,
    motivo_cancelacion VARCHAR(250) NULL,
    -- Control de concurrencia: cada modificación la incrementa.
    version INT UNSIGNED NOT NULL DEFAULT 1,
    creado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_por INT UNSIGNED NULL,
    actualizado_en DATETIME NULL,
    PRIMARY KEY (id_agendamiento),
    KEY ix_agendamientos_fecha (fecha, hora),
    KEY ix_agendamientos_profesional_fecha (id_profesional, fecha, hora),
    KEY ix_agendamientos_paciente_fecha (id_paciente, fecha),
    UNIQUE KEY uk_agendamientos_origen (id_agendamiento_origen),
    CONSTRAINT fk_agendamientos_paciente FOREIGN KEY (id_paciente) REFERENCES pacientes (id_paciente),
    CONSTRAINT fk_agendamientos_profesional FOREIGN KEY (id_profesional) REFERENCES usuarios (id_usuario),
    CONSTRAINT fk_agendamientos_estado FOREIGN KEY (id_estado) REFERENCES agendamiento_estados (id_estado),
    CONSTRAINT fk_agendamientos_origen FOREIGN KEY (id_agendamiento_origen) REFERENCES agendamientos (id_agendamiento),
    CONSTRAINT fk_agendamientos_llegada_por FOREIGN KEY (llegada_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT fk_agendamientos_creado_por FOREIGN KEY (creado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT fk_agendamientos_actualizado_por FOREIGN KEY (actualizado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT ck_agendamientos_duracion CHECK (duracion_min BETWEEN 5 AND 480)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER trg_agendamientos_bd_sin_borrado
BEFORE DELETE ON agendamientos FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los agendamientos no se eliminan: se cancelan';

-- ---------- Consultas ----------
CREATE TABLE consultas (
    id_consulta BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_agendamiento BIGINT UNSIGNED NOT NULL,
    id_paciente INT UNSIGNED NOT NULL,
    id_profesional INT UNSIGNED NOT NULL,
    iniciada_en DATETIME NOT NULL,
    finalizada_en DATETIME NULL,
    finalizada_por INT UNSIGNED NULL,
    -- Garantiza en la base que un profesional tenga una sola consulta en curso.
    profesional_en_curso INT UNSIGNED AS (IF(finalizada_en IS NULL, id_profesional, NULL)) STORED,
    PRIMARY KEY (id_consulta),
    UNIQUE KEY uk_consultas_agendamiento (id_agendamiento),
    UNIQUE KEY uk_consultas_profesional_en_curso (profesional_en_curso),
    KEY ix_consultas_paciente (id_paciente, iniciada_en),
    KEY ix_consultas_profesional (id_profesional, iniciada_en),
    CONSTRAINT fk_consultas_agendamiento FOREIGN KEY (id_agendamiento) REFERENCES agendamientos (id_agendamiento),
    CONSTRAINT fk_consultas_paciente FOREIGN KEY (id_paciente) REFERENCES pacientes (id_paciente),
    CONSTRAINT fk_consultas_profesional FOREIGN KEY (id_profesional) REFERENCES usuarios (id_usuario),
    CONSTRAINT fk_consultas_finalizada_por FOREIGN KEY (finalizada_por) REFERENCES usuarios (id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER trg_consultas_bd_sin_borrado
BEFORE DELETE ON consultas FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las consultas medicas no se eliminan';

-- ---------- Plantillas de certificados y constancias ----------
-- estructura: { schema_version, campos: [...], secciones: [...] }. Ver
-- backend/consultorio_plantillas_service.php.
CREATE TABLE certificado_plantillas (
    id_plantilla INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(150) NOT NULL,
    categoria VARCHAR(60) NOT NULL,
    finalidad VARCHAR(255) NULL,
    titulo VARCHAR(150) NOT NULL,
    estructura JSON NOT NULL,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    actualizado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_plantilla),
    UNIQUE KEY uk_certificado_plantillas_nombre (nombre),
    CONSTRAINT fk_certificado_plantillas_usuario
        FOREIGN KEY (actualizado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT ck_certificado_plantillas_estructura CHECK (JSON_VALID(estructura))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Documentos clínicos ----------
-- Una fila por ficha médica, certificado/constancia o receta. paciente_datos y
-- profesional_datos son la copia de lo que se imprimió: un cambio posterior en el
-- paciente, el perfil o la plantilla no altera un documento ya emitido.
CREATE TABLE consultas_documentos (
    id_documento BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_consulta BIGINT UNSIGNED NOT NULL,
    tipo ENUM('FICHA', 'CERTIFICADO', 'RECETA') NOT NULL,
    id_plantilla INT UNSIGNED NULL,
    titulo VARCHAR(150) NOT NULL,
    contenido JSON NOT NULL,
    paciente_datos JSON NOT NULL,
    profesional_datos JSON NOT NULL,
    fecha_emision DATE NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    -- Identificador que genera la pantalla: guardar dos veces lo mismo no duplica.
    token CHAR(36) NOT NULL,
    creado_por INT UNSIGNED NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_por INT UNSIGNED NOT NULL,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    rectificado_en DATETIME NULL,
    anulado_en DATETIME NULL,
    anulado_por INT UNSIGNED NULL,
    motivo_anulacion VARCHAR(250) NULL,
    ficha_unica BIGINT UNSIGNED AS (IF(tipo = 'FICHA', id_consulta, NULL)) STORED,
    PRIMARY KEY (id_documento),
    UNIQUE KEY uk_consultas_documentos_token (id_consulta, token),
    UNIQUE KEY uk_consultas_documentos_ficha (ficha_unica),
    KEY ix_consultas_documentos_consulta (id_consulta, tipo, id_documento),
    CONSTRAINT fk_consultas_documentos_consulta FOREIGN KEY (id_consulta) REFERENCES consultas (id_consulta),
    CONSTRAINT fk_consultas_documentos_plantilla FOREIGN KEY (id_plantilla) REFERENCES certificado_plantillas (id_plantilla),
    CONSTRAINT fk_consultas_documentos_creado_por FOREIGN KEY (creado_por) REFERENCES usuarios (id_usuario),
    CONSTRAINT fk_consultas_documentos_actualizado_por FOREIGN KEY (actualizado_por) REFERENCES usuarios (id_usuario),
    CONSTRAINT fk_consultas_documentos_anulado_por FOREIGN KEY (anulado_por) REFERENCES usuarios (id_usuario),
    CONSTRAINT ck_consultas_documentos_contenido CHECK (JSON_VALID(contenido)),
    CONSTRAINT ck_consultas_documentos_paciente CHECK (JSON_VALID(paciente_datos)),
    CONSTRAINT ck_consultas_documentos_profesional CHECK (JSON_VALID(profesional_datos))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER trg_consultas_documentos_bd_sin_borrado
BEFORE DELETE ON consultas_documentos FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los documentos clinicos no se eliminan: se anulan';

-- Copia de cada versión guardada, incluida la vigente. No se modifica ni se borra.
CREATE TABLE consultas_documentos_versiones (
    id_version BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_documento BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    contenido JSON NOT NULL,
    paciente_datos JSON NOT NULL,
    profesional_datos JSON NOT NULL,
    fecha_emision DATE NOT NULL,
    es_rectificacion TINYINT(1) NOT NULL DEFAULT 0,
    motivo VARCHAR(500) NULL,
    guardado_por INT UNSIGNED NOT NULL,
    guardado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_version),
    UNIQUE KEY uk_documentos_versiones (id_documento, version),
    CONSTRAINT fk_documentos_versiones_documento FOREIGN KEY (id_documento) REFERENCES consultas_documentos (id_documento),
    CONSTRAINT fk_documentos_versiones_usuario FOREIGN KEY (guardado_por) REFERENCES usuarios (id_usuario),
    CONSTRAINT ck_documentos_versiones_contenido CHECK (JSON_VALID(contenido)),
    CONSTRAINT ck_documentos_versiones_motivo CHECK (es_rectificacion = 0 OR CHAR_LENGTH(TRIM(motivo)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER trg_documentos_versiones_bu_inmutable
BEFORE UPDATE ON consultas_documentos_versiones FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las versiones de documentos clinicos no se modifican';

CREATE TRIGGER trg_documentos_versiones_bd_inmutable
BEFORE DELETE ON consultas_documentos_versiones FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las versiones de documentos clinicos no se eliminan';

-- Borrador de la ficha médica: se guarda solo mientras el profesional escribe y se
-- borra cuando la ficha queda guardada.
CREATE TABLE consultas_borradores (
    id_consulta BIGINT UNSIGNED NOT NULL,
    id_profesional INT UNSIGNED NOT NULL,
    contenido JSON NOT NULL,
    -- Versión de la ficha sobre la que se está escribiendo (0: todavía no hay ficha).
    version_base INT UNSIGNED NOT NULL DEFAULT 0,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    -- Ventana del navegador que lo escribió: evita que dos ventanas se pisen.
    ventana CHAR(36) NOT NULL,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_consulta),
    CONSTRAINT fk_consultas_borradores_consulta FOREIGN KEY (id_consulta) REFERENCES consultas (id_consulta),
    CONSTRAINT fk_consultas_borradores_profesional FOREIGN KEY (id_profesional) REFERENCES usuarios (id_usuario),
    CONSTRAINT ck_consultas_borradores_contenido CHECK (JSON_VALID(contenido))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Auditoría ----------
-- Columnas calculadas para encontrar rápido el historial de un registro.
ALTER TABLE auditorias
    ADD COLUMN entidad VARCHAR(60) AS (LEFT(JSON_VALUE(datos, '$.entidad'), 60)) STORED,
    ADD COLUMN registro_id VARCHAR(30) AS (LEFT(JSON_VALUE(datos, '$.registro_id'), 30)) STORED,
    ADD KEY ix_auditorias_entidad_registro (entidad, registro_id, id_auditoria);
