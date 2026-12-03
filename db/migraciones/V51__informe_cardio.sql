-- Informes de cardiología: resultados editables por postulante y estudio (electrocardiograma, …).
CREATE TABLE IF NOT EXISTS postulantes_informes_cardio (
    id_informe_cardio BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_postulante INT UNSIGNED NOT NULL,
    codigo_estudio VARCHAR(50) NOT NULL,
    resultados JSON NOT NULL,
    actualizado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_informe_cardio),
    UNIQUE KEY uk_postulante_informe_cardio (id_postulante, codigo_estudio),
    KEY ix_informe_cardio_estudio (codigo_estudio),
    CONSTRAINT fk_informe_cardio_postulante
        FOREIGN KEY (id_postulante) REFERENCES pacientes (id_paciente),
    CONSTRAINT fk_informe_cardio_actualizado_por
        FOREIGN KEY (actualizado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL,
    CONSTRAINT ck_informe_cardio_resultados CHECK (JSON_VALID(resultados))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permisos (codigo, nombre, descripcion, activo) VALUES
    ('reportes.cardio.imprimir', 'Imprimir informes de cardiología',
     'Busca postulantes y genera informes de cardiología por tipo de estudio', 1),
    ('reportes.cardio.editar', 'Editar resultados de cardiología',
     'Edita y guarda los resultados individuales de los informes de cardiología', 1),
    ('menu.postulantes.cardio', 'Ver menú INFORME CARDIO',
     'Permite visualizar el módulo INFORME CARDIO dentro de POSTULANTES', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT INTO menus
    (id_menu_padre, id_permiso, codigo, etiqueta, url, icono, orden, visible_todos, activo)
SELECT padre.id_menu, permiso.id_permiso, 'postulantes.cardio', 'INFORME CARDIO',
       'informe_cardio.php', 'corazon', 75, 0, 1
FROM menus padre
INNER JOIN permisos permiso ON permiso.codigo = 'menu.postulantes.cardio'
WHERE padre.codigo = 'postulantes'
ON DUPLICATE KEY UPDATE
    id_menu_padre = VALUES(id_menu_padre), id_permiso = VALUES(id_permiso),
    etiqueta = VALUES(etiqueta), url = VALUES(url), icono = VALUES(icono),
    orden = VALUES(orden), visible_todos = 0, activo = 1;

-- Acceso inicial para administradores y profesionales.
INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
CROSS JOIN permisos permiso
WHERE rol.codigo IN ('ADMIN', 'PROFESIONAL')
  AND permiso.codigo IN (
      'reportes.cardio.imprimir',
      'reportes.cardio.editar',
      'menu.postulantes.cardio'
  );

-- Rol específico para la persona encargada de los informes de cardiología.
INSERT INTO roles (codigo, nombre, descripcion, activo)
VALUES ('INFO_CARDIO_POSTULANTES', 'Informe Cardio - Postulantes',
        'Ve, edita e imprime informes de cardiología de postulantes', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
INNER JOIN permisos permiso ON permiso.codigo IN (
    'menu.postulantes',
    'menu.postulantes.cardio',
    'reportes.cardio.imprimir',
    'reportes.cardio.editar',
    'pacientes.ver',
    'escuelas.ver'
)
WHERE rol.codigo = 'INFO_CARDIO_POSTULANTES';
