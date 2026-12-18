<?php

/*
 * Certificados y evaluaciones por especialidad (modelos de doc/certificados feos pero con formatos.docx
 * y doc/informe ginecologia.docx). El membrete, los datos del postulante y la firma son iguales en
 * todos: acá solo está el texto propio de cada uno.
 */

const LARGO_MAXIMO_TEXTO_CERTIFICADO = 20000;
const LARGO_MAXIMO_HALLAZGO_CERTIFICADO = 300;

/**
 * Catálogo de certificados, en el orden en que se muestran e imprimen.
 *
 * "corto" es el nombre en los botones de impresión masiva.
 * "texto" es HTML con estos comodines, que se resuelven según el postulante:
 * {el} {El} {del} {o} (concordancia con el sexo) y {fecha} (fecha del estudio).
 * "hallazgos" son los datos cortos que se imprimen en un cuadro de dos columnas.
 * "variantes" cambia hallazgos y texto según una opción que elige el profesional.
 * "firma": sin nombre se imprime solo la línea para firmar y sellar.
 */
function plantillasCertificados(): array
{
    static $plantillas = null;
    if ($plantillas !== null) return $plantillas;

    $urologia = static function (?string $ausente = null, ?string $presente = null): string {
        if ($ausente === null) {
            return '<p><strong>Estudios por imágenes:</strong> normal dentro del parámetro.</p>'
                . '<p>Ante la evaluación y exploración física se descarta patología urológica.</p>'
                . '<p>El paciente no cuenta con contraindicaciones para realizar actividades físicas.</p>'
                . '<p>Sin conducta al momento de la evaluación.</p>'
                . '<p><strong>DX: PACIENTE SANO.</strong></p>';
        }
        return '<p><strong>Estudios por imágenes:</strong> normal dentro del parámetro, con ausencia del testículo ' . $ausente . '.</p>'
            . '<p>Ante la evaluación y exploración física se constata la ausencia del testículo ' . $ausente
            . ', sin otra patología urológica.</p>'
            . '<p>El testículo ' . $presente . ' se encuentra sano y cumple su función con normalidad, por lo que esta condición '
            . '<strong>no afecta la virilidad, la función sexual, la función hormonal ni la fertilidad</strong> del paciente.</p>'
            . '<p>El paciente no cuenta con contraindicaciones para realizar actividades físicas.</p>'
            . '<p>Sin conducta al momento de la evaluación.</p>'
            . '<p><strong>DX: PACIENTE SANO, CON AUSENCIA DEL TESTÍCULO ' . mb_strtoupper($ausente, 'UTF-8') . '.</strong></p>';
    };

    return $plantillas = [
        'GINECOLOGICA' => [
            'nombre' => 'Inspección Ginecológica',
            'corto' => 'Ginecológica',
            'sexo' => 'FEMENINO',
            'texto' => '<p><strong>Estudios por imágenes:</strong> ecografía ginecológica normal dentro del parámetro.</p>'
                . '<p>Ante la evaluación y exploración física se descarta patología ginecológica. La paciente, en el momento de la inspección, goza de buena salud; al examen clínico ginecológico no presenta impedimento alguno, salvo existiese patología no detectable por evaluación clínica.</p>'
                . '<p><strong>La paciente no cuenta con contraindicaciones para realizar actividades físicas.</strong></p>'
                . '<p><strong>Sin conducta al momento de la evaluación.</strong></p>',
            'firma' => ['especialidad' => 'Ginecología'],
        ],
        'UROLOGICA' => [
            'nombre' => 'Certificación Urológica',
            'corto' => 'Urológica',
            'sexo' => 'MASCULINO',
            // De a pares: columna izquierda y derecha, como en el modelo.
            'hallazgos' => [
                ['clave' => 'genitales_externos', 'etiqueta' => 'Genitales externos', 'valor' => 'Sin particularidades'],
                ['clave' => 'rinones', 'etiqueta' => 'Riñones', 'valor' => 'Sin particularidades'],
                ['clave' => 'testiculos', 'etiqueta' => 'Testículos', 'valor' => 'Sin particularidades'],
                ['clave' => 'ureteres', 'etiqueta' => 'Uréteres', 'valor' => 'Sin particularidades'],
                ['clave' => 'meato_uretral', 'etiqueta' => 'Meato uretral', 'valor' => 'Sin particularidades'],
                ['clave' => 'vejiga', 'etiqueta' => 'Vejiga', 'valor' => 'Sin particularidades'],
            ],
            'texto' => $urologia(),
            'etiqueta_variantes' => 'Testículos',
            'variantes' => [
                'COMPLETO' => ['nombre' => 'Ambos presentes'],
                'FALTA_IZQUIERDO' => [
                    'nombre' => 'Falta el testículo izquierdo',
                    'hallazgos' => ['testiculos' => 'Ausencia del izquierdo; derecho sin particularidades'],
                    'texto' => $urologia('izquierdo', 'derecho'),
                ],
                'FALTA_DERECHO' => [
                    'nombre' => 'Falta el testículo derecho',
                    'hallazgos' => ['testiculos' => 'Ausencia del derecho; izquierdo sin particularidades'],
                    'texto' => $urologia('derecho', 'izquierdo'),
                ],
            ],
            'firma' => ['especialidad' => 'Urología'],
        ],
        'OFTALMOLOGICA' => [
            'nombre' => 'Certificación Oftalmológica',
            'corto' => 'Oftalmológica',
            'texto' => '<p>Se certifica que {el} paciente ha sido evaluad{o} en consulta oftalmológica completa en esta fecha, con la siguiente conclusión:</p>'
                . '<p>Los hallazgos obtenidos en la evaluación oftalmológica no evidencian alteraciones funcionales ni estructurales en el sistema visual. La agudeza visual, la integridad del segmento anterior, la presión intraocular y el fondo de ojo se encuentran dentro de los parámetros fisiológicos normales. No se identificaron signos de ametropías significativas, patologías retinianas, alteraciones del nervio óptico ni otras condiciones que comprometan la salud visual {del} paciente en la fecha de la evaluación.</p>',
            'firma' => ['especialidad' => 'Oftalmología'],
        ],
        'TRAUMATOLOGIA' => [
            'nombre' => 'Certificación por Traumatología',
            'corto' => 'Traumatología',
            'texto' => '<p>Por la presente, certifico que {el} paciente fue examinad{o} por mí en fecha <strong>{fecha}</strong> y que, al momento de la evaluación clínica traumatológica, goza de buena salud física y mental, pudiendo realizar actividades físicas, formativas o recreativas sin limitaciones por motivos de salud, según edad y nivel de aptitud física.</p>'
                . '<p>Se expide el presente certificado a pedido {del} interesad{o}.</p>',
            'firma' => ['especialidad' => 'Traumatología'],
        ],
        'PEDIATRIA' => [
            'nombre' => 'Evaluación por Pediatría',
            'corto' => 'Pediatría',
            'texto' => '<p>Paciente sin antecedente de patología de base conocido.</p>'
                . '<p>Al examen clínico pediátrico no presenta impedimento alguno, salvo existiese patología no detectable por evaluación clínica, para ejecutar actividad física, formativa y recreativa, según edad y nivel de aptitud física.</p>'
                . '<p>Se expide el certificado a pedido {del} interesad{o}.</p>',
            'firma' => ['especialidad' => 'Pediatría'],
        ],
        'OTORRINOLARINGOLOGIA' => [
            'nombre' => 'Evaluación por Otorrinolaringología',
            'corto' => 'Otorrinolaringología',
            'texto' => '<p>Al momento de la evaluación, {el} paciente no presenta alteraciones otorrinolaringológicas y, al estudio de audiometría, se remite un resultado normal: umbrales auditivos dentro de los parámetros de la normalidad en ambos oídos.</p>'
                . '<p><strong>{El} paciente es apt{o} para realizar actividades habituales.</strong></p>',
            'firma' => ['especialidad' => 'Otorrinolaringología'],
        ],
        'DERMATOLOGIA' => [
            'nombre' => 'Evaluación por Dermatología',
            'corto' => 'Dermatología',
            'texto' => '<p>En el momento de la inspección física completa y detallada, así como de una anamnesis clínica pertinente, no se identificaron alteraciones cutáneas, mucocutáneas o ungueales, ni infectocontagiosas, que sugieran la presencia de enfermedades dermatológicas activas en este momento.</p>'
                . '<p>Se concluye que {el} paciente no presenta evidencia clínica de patología dermatológica en el momento de la evaluación.</p>'
                . '<p>Este certificado se expide a solicitud {del} interesad{o} para los fines que estime convenientes.</p>'
                . '<p><strong>Obs.:</strong> ………………………………………………………………………………</p>',
            'firma' => ['especialidad' => 'Dermatología'],
        ],
        'CARDIOLOGIA' => [
            'nombre' => 'Evaluación por Cardiología',
            'corto' => 'Cardiología',
            'texto' => '<p>Paciente sin antecedente de patología de base; actualmente, en la inspección médica no se constatan signos ni síntomas de enfermedades no transmisibles ni de enfermedades infectocontagiosas.</p>'
                . '<ul><li>Electrocardiograma normal para la edad.</li><li>Ecocardiograma normal.</li><li>Ergometría con buena capacidad física.</li></ul>'
                . '<p><strong>{El} mism{o} no presenta contraindicaciones para la realización de actividades físicas y deportivas.</strong></p>',
            // La misma firma que los informes CARDIO.
            'firma' => ['nombre' => 'Dr. Alfredo Meza', 'especialidad' => 'Cardiología', 'registro' => 'R.P. 12783'],
        ],
    ];
}

function certificadoAplicaAlSexo(array $plantilla, string $sexo): bool
{
    return ($plantilla['sexo'] ?? null) === null || $plantilla['sexo'] === $sexo;
}

/** Códigos de variante de la plantilla; la primera es la predeterminada. */
function variantesCertificado(array $plantilla): array
{
    return array_keys($plantilla['variantes'] ?? []);
}

function varianteValidaCertificado(array $plantilla, $variante): ?string
{
    $codigos = variantesCertificado($plantilla);
    if ($codigos === []) return null;
    return in_array($variante, $codigos, true) ? (string) $variante : $codigos[0];
}

/** Texto y hallazgos propuestos para un postulante ($paciente: sexo y fecha d/m/Y). */
function predeterminadoCertificado(array $plantilla, ?string $variante, array $paciente): array
{
    $cambios = $variante !== null ? ($plantilla['variantes'][$variante] ?? []) : [];
    $hallazgos = [];
    foreach ($plantilla['hallazgos'] ?? [] as $hallazgo) {
        $hallazgos[$hallazgo['clave']] = $cambios['hallazgos'][$hallazgo['clave']] ?? $hallazgo['valor'];
    }
    return [
        'variante' => $variante,
        'hallazgos' => $hallazgos,
        'texto' => resolverComodinesCertificado($cambios['texto'] ?? $plantilla['texto'], $paciente),
    ];
}

function resolverComodinesCertificado(string $html, array $paciente): string
{
    $femenino = ($paciente['sexo'] ?? '') === 'FEMENINO';
    return strtr($html, [
        '{el}' => $femenino ? 'la' : 'el',
        '{El}' => $femenino ? 'La' : 'El',
        '{del}' => $femenino ? 'de la' : 'del',
        '{o}' => $femenino ? 'a' : 'o',
        '{fecha}' => htmlspecialchars((string) ($paciente['fecha'] ?? ''), ENT_QUOTES, 'UTF-8'),
    ]);
}

/** Lo guardado sobre lo predeterminado: es lo que se edita y lo que se imprime. */
function resultadoCertificado(array $plantilla, array $guardado, array $paciente): array
{
    $variante = varianteValidaCertificado($plantilla, $guardado['variante'] ?? null);
    $resultado = predeterminadoCertificado($plantilla, $variante, $paciente);
    foreach ($resultado['hallazgos'] as $clave => $valor) {
        $propio = normalizarHallazgoCertificado($guardado['hallazgos'][$clave] ?? '');
        if ($propio !== '') $resultado['hallazgos'][$clave] = $propio;
    }
    $texto = sanearHtmlCertificado((string) ($guardado['texto'] ?? ''));
    if ($texto !== '') $resultado['texto'] = resolverComodinesCertificado($texto, $paciente);
    return $resultado;
}

/**
 * Prepara lo recibido del editor para guardarlo: solo lo que difiere de lo predeterminado.
 * La fecha del estudio vuelve a ser {fecha}, así el certificado la sigue si después se corrige.
 */
function diferenciasCertificado(array $plantilla, array $recibido, array $paciente): array
{
    $variante = varianteValidaCertificado($plantilla, $recibido['variante'] ?? null);
    $base = predeterminadoCertificado($plantilla, $variante, $paciente);
    $diferencias = [];
    if ($variante !== null && $variante !== variantesCertificado($plantilla)[0]) $diferencias['variante'] = $variante;

    foreach ($base['hallazgos'] as $clave => $valor) {
        $propio = normalizarHallazgoCertificado($recibido['hallazgos'][$clave] ?? '');
        if ($propio !== '' && $propio !== $valor) $diferencias['hallazgos'][$clave] = $propio;
    }

    $texto = sanearHtmlCertificado((string) ($recibido['texto'] ?? ''));
    if ($texto !== sanearHtmlCertificado($base['texto'])) {
        $fecha = trim((string) ($paciente['fecha'] ?? ''));
        $diferencias['texto'] = $fecha !== '' ? str_replace($fecha, '{fecha}', $texto) : $texto;
    }
    return $diferencias;
}

function normalizarHallazgoCertificado($valor): string
{
    if (!is_scalar($valor)) return '';
    return trim((string) preg_replace('/\s+/u', ' ', (string) $valor));
}

function textoPlanoCertificado(string $html): string
{
    $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $texto));
}

/**
 * Deja solo el formato que ofrece el editor: párrafos, listas, negrita, cursiva, subrayado
 * y alineación. Todo lo demás (estilos pegados, enlaces, scripts…) se descarta.
 * Devuelve '' si no queda texto.
 */
function sanearHtmlCertificado(string $html): string
{
    if (trim($html) === '') return '';
    $documento = new DOMDocument();
    $previo = libxml_use_internal_errors(true);
    $cargado = $documento->loadHTML(
        '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>',
        LIBXML_NONET
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previo);
    $cuerpo = $cargado ? $documento->getElementsByTagName('body')->item(0) : null;
    if ($cuerpo === null) return '';

    $limpio = bloquesCertificado($cuerpo);
    return textoPlanoCertificado($limpio) === '' ? '' : $limpio;
}

/** Convierte los hijos de un contenedor en párrafos y listas; el texto suelto va en un <p>. */
function bloquesCertificado(DOMNode $contenedor): string
{
    $html = '';
    $suelto = '';
    $alineacion = $contenedor instanceof DOMElement ? alineacionCertificado($contenedor) : '';
    $cerrar = static function () use (&$html, &$suelto, $alineacion): void {
        if (textoPlanoCertificado($suelto) !== '') $html .= "<p{$alineacion}>" . trim($suelto) . '</p>';
        $suelto = '';
    };

    foreach ($contenedor->childNodes as $nodo) {
        $etiqueta = strtolower($nodo->nodeName);
        if (in_array($etiqueta, ['ul', 'ol'], true)) {
            $cerrar();
            $html .= listaCertificado($nodo, $etiqueta);
        } elseif (in_array($etiqueta, ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'section', 'article',
            'table', 'tbody', 'thead', 'tr', 'td', 'th', 'li'], true)) {
            $cerrar();
            $html .= bloquesCertificado($nodo);
        } else {
            $suelto .= enLineaCertificado($nodo);
        }
    }
    $cerrar();
    return $html;
}

function listaCertificado(DOMNode $lista, string $etiqueta): string
{
    $elementos = '';
    foreach ($lista->childNodes as $nodo) {
        if (strtolower($nodo->nodeName) !== 'li') continue;
        $contenido = '';
        foreach ($nodo->childNodes as $hijo) $contenido .= enLineaCertificado($hijo);
        if (textoPlanoCertificado($contenido) !== '') $elementos .= '<li>' . trim($contenido) . '</li>';
    }
    return $elementos === '' ? '' : "<{$etiqueta}>{$elementos}</{$etiqueta}>";
}

function enLineaCertificado(DOMNode $nodo): string
{
    if ($nodo instanceof DOMText) {
        return htmlspecialchars((string) preg_replace('/\s+/', ' ', $nodo->data), ENT_NOQUOTES, 'UTF-8');
    }
    if (!$nodo instanceof DOMElement) return '';
    $etiqueta = strtolower($nodo->nodeName);
    if (in_array($etiqueta, ['script', 'style', 'head', 'title', 'iframe', 'object', 'embed', 'template', 'noscript'], true)) return '';
    if ($etiqueta === 'br') return '<br>';

    $contenido = '';
    foreach ($nodo->childNodes as $hijo) $contenido .= enLineaCertificado($hijo);
    if ($contenido === '') return '';

    // El editor usa <b>/<i>/<u>, pero algún navegador puede escribir el formato como estilo.
    $estilo = strtolower($nodo->getAttribute('style'));
    $formatos = [
        'strong' => in_array($etiqueta, ['b', 'strong'], true) || preg_match('/font-weight\s*:\s*(bold|[6-9]00)/', $estilo),
        'em' => in_array($etiqueta, ['i', 'em'], true) || preg_match('/font-style\s*:\s*italic/', $estilo),
        'u' => $etiqueta === 'u' || preg_match('/text-decoration[a-z-]*\s*:[^;]*underline/', $estilo),
    ];
    foreach ($formatos as $formato => $activo) {
        if ($activo) $contenido = "<{$formato}>{$contenido}</{$formato}>";
    }
    return $contenido;
}

function alineacionCertificado(DOMElement $elemento): string
{
    $valor = strtolower($elemento->getAttribute('align'));
    if (preg_match('/text-align\s*:\s*([a-z]+)/', strtolower($elemento->getAttribute('style')), $partes)) $valor = $partes[1];
    return in_array($valor, ['left', 'center', 'right', 'justify'], true) ? " style=\"text-align:{$valor}\"" : '';
}

function decodificarCertificado(?string $json): array
{
    if ($json === null || trim($json) === '') return [];
    $valores = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    return is_array($valores) ? $valores : [];
}

/** Lo guardado de varios postulantes: [id_postulante => [certificado => resultados]]. */
function certificadosGuardados(mysqli $db, array $ids): array
{
    if ($ids === []) return [];
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare(
        "SELECT id_postulante, certificado, resultados
         FROM postulantes_informes_certificados WHERE id_postulante IN ({$marcas})"
    );
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $guardados = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $guardados[(int) $fila['id_postulante']][$fila['certificado']] = decodificarCertificado($fila['resultados']);
    }
    return $guardados;
}
