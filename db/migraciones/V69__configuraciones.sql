-- Configuraciones generales del sistema, en pares clave y valor.
CREATE TABLE configuraciones (
    clave VARCHAR(60) NOT NULL,
    valor VARCHAR(500) NOT NULL,
    descripcion VARCHAR(250) NULL,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO configuraciones (clave, valor, descripcion) VALUES
    ('NOMBRE_EMPRESA', 'Clínica Florentín', 'Nombre con el que se presenta la clínica en los mensajes de WhatsApp');
