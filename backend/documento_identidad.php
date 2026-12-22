<?php

/**
 * Cómo se nombra el documento de una persona en los PDF: la etiqueta de cédula si es solo
 * números (con o sin puntos de miles) y "Documento" si tiene letras u otros caracteres.
 */
function etiquetaDocumento($documento, string $cedula, string $otro = 'Documento'): string
{
    return preg_match('/^[\d.\s]*$/', (string) $documento) === 1 ? $cedula : $otro;
}
