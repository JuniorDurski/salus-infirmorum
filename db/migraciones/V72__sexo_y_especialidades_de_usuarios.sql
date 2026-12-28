-- Sexo del usuario (define qué títulos puede elegir) y varias especialidades por usuario.
ALTER TABLE usuarios
    ADD COLUMN es_femenino TINYINT(1) NULL COMMENT '0=hombre, 1=mujer' AFTER nombre,
    ADD CONSTRAINT ck_usuarios_es_femenino CHECK (es_femenino IN (0, 1));

-- Quien ya eligió un título tiene el sexo de ese título.
UPDATE usuarios u
INNER JOIN usuario_configuraciones c ON c.id_usuario = u.id_usuario
INNER JOIN titulos t ON t.id_titulo = c.id_titulo
SET u.es_femenino = t.es_femenino;

CREATE TABLE usuario_especialidades (
    id_usuario INT UNSIGNED NOT NULL,
    id_especialidad SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (id_usuario, id_especialidad),
    CONSTRAINT fk_usuario_especialidades_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario) ON DELETE CASCADE,
    CONSTRAINT fk_usuario_especialidades_especialidad FOREIGN KEY (id_especialidad)
        REFERENCES especialidades (id_especialidad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO usuario_especialidades (id_usuario, id_especialidad)
SELECT id_usuario, id_especialidad FROM usuario_configuraciones WHERE id_especialidad IS NOT NULL;

ALTER TABLE usuario_configuraciones
    DROP FOREIGN KEY fk_usuario_config_especialidad,
    DROP COLUMN id_especialidad;

INSERT INTO titulos (titulo, abreviatura, es_femenino) VALUES
    ('Ingeniero Informático', 'Ing.', 0),
    ('Ingeniera Informática', 'Ing.', 1)
ON DUPLICATE KEY UPDATE activo = 1;

DROP TRIGGER IF EXISTS trg_usuarios_ai_auditoria;
CREATE TRIGGER trg_usuarios_ai_auditoria
AFTER INSERT ON usuarios FOR EACH ROW
INSERT INTO auditorias (datos) VALUES (JSON_OBJECT(
    'modulo', 'SEGURIDAD', 'entidad', 'usuarios', 'accion', 'CREAR',
    'actor_usuario_id', @app_usuario_id, 'registro_id', NEW.id_usuario,
    'nuevo', JSON_OBJECT(
        'usuario', NEW.usuario, 'nombre', NEW.nombre, 'es_femenino', NEW.es_femenino, 'ci', NEW.ci,
        'telefono', NEW.telefono, 'correo', NEW.correo, 'activo', NEW.activo,
        'clave_predeterminada', NEW.clave_predeterminada
    ),
    'usuario_bd', CURRENT_USER()
));

DROP TRIGGER IF EXISTS trg_usuarios_au_auditoria;
CREATE TRIGGER trg_usuarios_au_auditoria
AFTER UPDATE ON usuarios FOR EACH ROW
INSERT INTO auditorias (datos)
SELECT JSON_OBJECT(
    'modulo', 'SEGURIDAD', 'entidad', 'usuarios',
    'accion', IF(
        OLD.activo <> NEW.activo,
        IF(NEW.activo = 1, 'ACTIVAR', 'DESACTIVAR'),
        IF(OLD.clave_hash <> NEW.clave_hash, 'CAMBIAR_CLAVE', 'MODIFICAR')
    ),
    'actor_usuario_id', @app_usuario_id, 'registro_id', NEW.id_usuario,
    'anterior', JSON_OBJECT(
        'usuario', OLD.usuario, 'nombre', OLD.nombre, 'es_femenino', OLD.es_femenino, 'ci', OLD.ci,
        'telefono', OLD.telefono, 'correo', OLD.correo, 'activo', OLD.activo,
        'clave_predeterminada', OLD.clave_predeterminada
    ),
    'nuevo', JSON_OBJECT(
        'usuario', NEW.usuario, 'nombre', NEW.nombre, 'es_femenino', NEW.es_femenino, 'ci', NEW.ci,
        'telefono', NEW.telefono, 'correo', NEW.correo, 'activo', NEW.activo,
        'clave_predeterminada', NEW.clave_predeterminada
    ),
    'usuario_bd', CURRENT_USER()
)
WHERE NOT (OLD.usuario <=> NEW.usuario)
   OR NOT (OLD.nombre <=> NEW.nombre)
   OR NOT (OLD.es_femenino <=> NEW.es_femenino)
   OR NOT (OLD.ci <=> NEW.ci)
   OR NOT (OLD.telefono <=> NEW.telefono)
   OR NOT (OLD.correo <=> NEW.correo)
   OR OLD.activo <> NEW.activo
   OR OLD.clave_predeterminada <> NEW.clave_predeterminada
   OR OLD.clave_hash <> NEW.clave_hash;
