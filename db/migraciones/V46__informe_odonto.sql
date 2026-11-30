-- Informes odontológicos: ficha editable por postulante y acceso a ambos PDF.
CREATE TABLE IF NOT EXISTS postulantes_informes_odonto (
    id_informe_odonto BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_postulante INT UNSIGNED NOT NULL,
    caries VARCHAR(1000) NOT NULL,
    diente_extraer VARCHAR(1000) NOT NULL,
    protesis_fija VARCHAR(1000) NOT NULL,
    otros VARCHAR(1000) NOT NULL,
    actualizado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_informe_odonto),
    UNIQUE KEY uk_postulante_informe_odonto (id_postulante),
    CONSTRAINT fk_informe_odonto_postulante
        FOREIGN KEY (id_postulante) REFERENCES pacientes (id_paciente),
    CONSTRAINT fk_informe_odonto_actualizado_por
        FOREIGN KEY (actualizado_por) REFERENCES usuarios (id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permisos (codigo, nombre, descripcion, activo) VALUES
    ('reportes.odonto.imprimir', 'Imprimir informes odontológicos',
     'Busca postulantes y genera el informe panorámico o la ficha odontológica', 1),
    ('reportes.odonto.editar', 'Editar fichas odontológicas',
     'Edita y guarda los resultados de la ficha odontológica', 1),
    ('menu.postulantes.odonto', 'Ver menú INFORMES ODONTO',
     'Permite visualizar el módulo INFORMES ODONTO dentro de POSTULANTES', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT INTO menus
    (id_menu_padre, id_permiso, codigo, etiqueta, url, icono, orden, visible_todos, activo)
SELECT padre.id_menu, permiso.id_permiso, 'postulantes.odonto', 'INFORMES ODONTO',
       'informe_odonto.php', 'diente', 85, 0, 1
FROM menus padre
INNER JOIN permisos permiso ON permiso.codigo = 'menu.postulantes.odonto'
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
      'reportes.odonto.imprimir',
      'reportes.odonto.editar',
      'menu.postulantes.odonto'
  );

-- Rol específico para la persona encargada de las fichas odontológicas.
INSERT INTO roles (codigo, nombre, descripcion, activo)
VALUES ('INFO_ODONTO_POSTULANTES', 'Informe Odonto - Postulantes',
        'Ve, edita e imprime informes odontológicos de postulantes', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = 1;

INSERT IGNORE INTO rol_permisos (id_rol, id_permiso)
SELECT rol.id_rol, permiso.id_permiso
FROM roles rol
INNER JOIN permisos permiso ON permiso.codigo IN (
    'menu.postulantes',
    'menu.postulantes.odonto',
    'reportes.odonto.imprimir',
    'reportes.odonto.editar',
    'pacientes.ver',
    'escuelas.ver'
)
WHERE rol.codigo = 'INFO_ODONTO_POSTULANTES';
