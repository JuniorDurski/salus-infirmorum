<?php

/** Valores propuestos para una boca sana cuando la ficha todavía no fue editada. */
const FICHA_ODONTO_PREDETERMINADA = [
    'caries' => 'NO PRESENTA CARIES',
    'diente_extraer' => 'NO PRESENTA',
    'protesis_fija' => 'NO PRESENTA',
    'otros' => 'EXAMEN BUCAL DENTRO DE LOS PARÁMETROS NORMALES',
];

/** Quita espacios sobrantes, conserva los saltos de línea y normaliza a mayúsculas. */
function normalizarCampoFichaOdonto(string $valor): string
{
    $valor = str_replace(["\r\n", "\r"], "\n", $valor);
    $lineas = array_map(
        static fn(string $linea): string => trim((string) preg_replace('/[ \t]+/', ' ', $linea)),
        explode("\n", $valor)
    );
    return mb_strtoupper(trim(implode("\n", $lineas)), 'UTF-8');
}

/** Completa cualquier campo faltante con el resultado sano predeterminado. */
function camposFichaOdonto(array $valores = []): array
{
    $resultado = [];
    foreach (FICHA_ODONTO_PREDETERMINADA as $clave => $predeterminado) {
        $valor = normalizarCampoFichaOdonto((string) ($valores[$clave] ?? ''));
        $resultado[$clave] = $valor !== '' ? $valor : $predeterminado;
    }
    return $resultado;
}

/** Resultado libre del informe panorámico, siempre almacenado en mayúsculas. */
function resultadoInformePanoramicoOdonto(array $valores = []): string
{
    return normalizarCampoFichaOdonto((string) ($valores['informe_radiografia'] ?? ''));
}
