-- Recibos de postulantes: POSTULANTES > RECIBOS (debajo de POSTULANTES).
--
-- Un recibo documenta un cobro: los pagos de postulantes_pago registrados juntos
-- (misma fecha y hora) para un mismo registro. Si el postulante paga en dos o
-- tres veces hasta saldar la deuda, cada cobro tiene su recibo y el historial
-- queda en el registro. El importe, el saldo y los pagos anteriores no se copian:
-- salen siempre de postulantes_pago, así una corrección de un pago se refleja en
-- la siguiente impresión del recibo.

-- Plantillas de la descripción. {ESCUELA} y {ARREADOR} se reemplazan por los
-- datos del convenio del postulante. Solo una puede ser la predeterminada.
CREATE TABLE postulantes_recibo_descripcion (
    id_descripcion INT UNSIGNED NOT NULL AUTO_INCREMENT,
    plantilla VARCHAR(250) NOT NULL,
    predeterminada TINYINT(1) NOT NULL DEFAULT 0,
    predeterminada_unica TINYINT(1) AS (IF(predeterminada = 1, 1, NULL)) STORED,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_descripcion),
    UNIQUE KEY uk_postulantes_recibo_descripcion_plantilla (plantilla),
    UNIQUE KEY uk_postulantes_recibo_descripcion_predeterminada (predeterminada_unica),
    CONSTRAINT fk_postulantes_recibo_descripcion_usuario
        FOREIGN KEY (creado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT ck_postulantes_recibo_descripcion_plantilla
        CHECK (CHAR_LENGTH(TRIM(plantilla)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO postulantes_recibo_descripcion (plantilla, predeterminada) VALUES
    ('ESTUDIOS MEDICOS - {ESCUELA} - {ARREADOR}', 1),
    ('ESTUDIOS MEDICOS - {ESCUELA}', 0),
    ('ESTUDIOS MEDICOS', 0);

CREATE TABLE postulantes_recibo (
    id_recibo BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    numero INT UNSIGNED NOT NULL,
    id_arreador_postulante BIGINT UNSIGNED NOT NULL,
    id_descripcion INT UNSIGNED NULL,
    -- Texto ya resuelto que se imprimió por última vez.
    descripcion VARCHAR(300) NOT NULL,
    -- Fecha y hora del cobro que documenta (postulantes_pago.fecha).
    fecha_cobro DATETIME NOT NULL,
    -- Alta del recibo (asignación del número) y última impresión.
    emitido_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    emitido_por INT UNSIGNED NULL,
    impreso_en DATETIME NULL,
    impreso_por INT UNSIGNED NULL,
    impresiones INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id_recibo),
    UNIQUE KEY uk_postulantes_recibo_numero (numero),
    KEY ix_postulantes_recibo_asignacion (id_arreador_postulante, fecha_cobro),
    KEY ix_postulantes_recibo_impreso (impreso_en),
    CONSTRAINT fk_postulantes_recibo_asignacion
        FOREIGN KEY (id_arreador_postulante)
        REFERENCES postulantes_arreador_postulante (id_arreador_postulante),
    CONSTRAINT fk_postulantes_recibo_descripcion
        FOREIGN KEY (id_descripcion)
        REFERENCES postulantes_recibo_descripcion (id_descripcion) ON DELETE SET NULL,
    CONSTRAINT fk_postulantes_recibo_emitido_por
        FOREIGN KEY (emitido_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT fk_postulantes_recibo_impreso_por
        FOREIGN KEY (impreso_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT ck_postulantes_recibo_numero CHECK (numero > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada pago pertenece como máximo a un recibo.
ALTER TABLE postulantes_pago
    ADD COLUMN id_recibo BIGINT UNSIGNED NULL AFTER id_arreador_postulante,
    ADD KEY ix_postulantes_pago_recibo (id_recibo),
    ADD CONSTRAINT fk_postulantes_pago_recibo
        FOREIGN KEY (id_recibo) REFERENCES postulantes_recibo (id_recibo) ON DELETE SET NULL;

-- Permisos: ver e imprimir recibos, y el menú.
INSERT INTO permisos (codigo, nombre, descripcion, activo) VALUES
    ('reportes.recibos.imprimir', 'Imprimir recibos de postulantes',
     'Busca postulantes, administra las descripciones e imprime recibos individuales o masivos', 1),
    ('menu.postulantes.recibos', 'Ver menú RECIBOS',
     'Permite visualizar el módulo RECIBOS dentro de POSTULANTES', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT INTO menus
    (id_menu_padre, id_permiso, codigo, etiqueta, url, icono, orden, visible_todos, activo)
SELECT padre.id_menu, permiso.id_permiso, 'postulantes.recibos', 'RECIBOS',
       'recibos.php', 'recibo', 45, 0, 1
FROM menus padre
INNER JOIN permisos permiso ON permiso.codigo = 'menu.postulantes.recibos'
WHERE padre.codigo = 'postulantes'
ON DUPLICATE KEY UPDATE
    id_menu_padre = VALUES(id_menu_padre), id_permiso = VALUES(id_permiso),
    etiqueta = VALUES(etiqueta), url = VALUES(url), icono = VALUES(icono),
    orden = VALUES(orden), visible_todos = 0, activo = 1;

-- Los mismos perfiles que ya pueden abrir POSTULANTES. Registrar pagos desde
-- RECIBOS sigue exigiendo pacientes.editar.
INSERT IGNORE INTO rol_permisos (id_rol, id_permiso, asignado_por)
SELECT acceso.id_rol, nuevo.id_permiso, acceso.asignado_por
FROM rol_permisos acceso
INNER JOIN permisos anterior
    ON anterior.id_permiso = acceso.id_permiso
   AND anterior.codigo = 'menu.postulantes.postulantes'
CROSS JOIN permisos nuevo
WHERE nuevo.codigo IN ('reportes.recibos.imprimir', 'menu.postulantes.recibos');

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE rol.codigo = 'ADMIN'
  AND permiso.codigo IN ('menu.postulantes', 'reportes.recibos.imprimir', 'menu.postulantes.recibos');
