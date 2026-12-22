<?php

/** Valor de una clave de la tabla configuraciones, o $predeterminado si no está o está vacía. */
function configuracionSistema(mysqli $db, string $clave, string $predeterminado = ''): string
{
    $fila = $db->execute_query('SELECT valor FROM configuraciones WHERE clave = ?', [$clave])->fetch_assoc();
    $valor = trim((string) ($fila['valor'] ?? ''));
    return $valor === '' ? $predeterminado : $valor;
}
