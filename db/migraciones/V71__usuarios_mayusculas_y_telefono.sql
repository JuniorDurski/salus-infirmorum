-- Usuarios: celular con formato internacional (+595981123456, listo para WhatsApp) y
-- nombre de usuario siempre en mayúsculas, igual que el nombre de la persona.
ALTER TABLE usuarios
    ADD COLUMN telefono VARCHAR(20) NULL AFTER ci;

DROP TRIGGER IF EXISTS trg_usuarios_bi_mayusculas;
CREATE TRIGGER trg_usuarios_bi_mayusculas
BEFORE INSERT ON usuarios FOR EACH ROW
SET NEW.nombre = UPPER(TRIM(NEW.nombre)), NEW.usuario = UPPER(TRIM(NEW.usuario));

DROP TRIGGER IF EXISTS trg_usuarios_bu_mayusculas;
CREATE TRIGGER trg_usuarios_bu_mayusculas
BEFORE UPDATE ON usuarios FOR EACH ROW
SET NEW.nombre = UPPER(TRIM(NEW.nombre)), NEW.usuario = UPPER(TRIM(NEW.usuario));

DROP TRIGGER IF EXISTS trg_usuarios_ai_auditoria;
CREATE TRIGGER trg_usuarios_ai_auditoria
AFTER INSERT ON usuarios FOR EACH ROW
INSERT INTO auditorias (datos) VALUES (JSON_OBJECT(
    'modulo', 'SEGURIDAD', 'entidad', 'usuarios', 'accion', 'CREAR',
    'actor_usuario_id', @app_usuario_id, 'registro_id', NEW.id_usuario,
    'nuevo', JSON_OBJECT(
        'usuario', NEW.usuario, 'nombre', NEW.nombre, 'ci', NEW.ci,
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
        'usuario', OLD.usuario, 'nombre', OLD.nombre, 'ci', OLD.ci,
        'telefono', OLD.telefono, 'correo', OLD.correo, 'activo', OLD.activo,
        'clave_predeterminada', OLD.clave_predeterminada
    ),
    'nuevo', JSON_OBJECT(
        'usuario', NEW.usuario, 'nombre', NEW.nombre, 'ci', NEW.ci,
        'telefono', NEW.telefono, 'correo', NEW.correo, 'activo', NEW.activo,
        'clave_predeterminada', NEW.clave_predeterminada
    ),
    'usuario_bd', CURRENT_USER()
)
WHERE NOT (OLD.usuario <=> NEW.usuario)
   OR NOT (OLD.nombre <=> NEW.nombre)
   OR NOT (OLD.ci <=> NEW.ci)
   OR NOT (OLD.telefono <=> NEW.telefono)
   OR NOT (OLD.correo <=> NEW.correo)
   OR OLD.activo <> NEW.activo
   OR OLD.clave_predeterminada <> NEW.clave_predeterminada
   OR OLD.clave_hash <> NEW.clave_hash;

UPDATE usuarios SET usuario = UPPER(TRIM(usuario));
