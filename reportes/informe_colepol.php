<?php
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/../mpdf/vendor/autoload.php';
require_once __DIR__ . '/../backend/conexion.php';

include      __DIR__ . '/../backend/calculo_laboratorio.php';
include      'header_footer.php';
include      'css.php';
require_once __DIR__ . '/../backend/examenesDAO.php';

$id  = $_POST['id']  ?? null;
$ids = $_POST['ids'] ?? [];

if ($id === null && empty($ids)) {
    die('No se recibieron pacientes');
}
/* ===========================
   LISTA DE PACIENTES
=========================== */
    include __DIR__ . '/../backend/header_pacientes.php';

/* ===========================
   CONFIGURAR MPDF
=========================== */
$mpdf = new \Mpdf\Mpdf([
    'mode'          => 'utf-8',
    'format'        => 'legal',
    'margin_top'    => 63,
    'margin_bottom' => 68,
    'margin_left'   => 20,
    'margin_right'  => 5
]);

$mpdf->SetHTMLFooter($footer);

// Exámenes que solo se imprimen a pacientes de sexo femenino
$examenesSoloMujer = [
    "BHCG - CUANTITATIVA - SANGRE"
];

foreach ($pacientes as $index => $p) {

    // Salto de página DESPUÉS de estos exámenes:
    // Química + Serología quedan juntas en una página y Citoquímico arranca en otra.
    $esMujer = ($p["sexo"] === "FEMENINO");

    $examenesConSalto = [
        "HEMATOLOGIA",
        "SEROLOGIA"
    ];

    // En mujeres Especiales incluye BHCG (más largo): arranca en página nueva
    if ($esMujer) {
        $examenesConSalto[] = "HECES SIMPLES";
    }

    /* ===========================
       CALCULO DE RESULTADOS
    =========================== */
    include 'asignacion_valor.php';

    $hba1c         = valorHbA1c();
    $colNoHdl      = $col - $hdl;
    $lipidosTot    = round($col * 2.5 + $tri, 1);
    $indiceColHdl  = round($col / $hdl, 1);
    $indiceLdlHdl  = round($ldl / $hdl, 1);

    /* ===========================
       EXÁMENES APLICADOS A CADA PACIENTE
    =========================== */
    include __DIR__ . '/examenes/colepol.php';

    $mpdf->SetHTMLHeader(headerPaciente($p));
    // Nueva página por cada paciente excepto el primero
    if ($index > 0) {
        $mpdf->AddPage();
    }

    $html = $css;
    $html .= '<div>'; // contenedor general

    foreach ($examenes as $nombreExamen => $secciones) {
        $html .= '<table class="tabla" >';
        $html .= '<tr><th colspan="4" class="examen-seccion">'.$nombreExamen.'</th></tr>';

        foreach ($secciones as $nombreSeccion => $items) {
            if ($nombreSeccion !== "") {
                $html .= '
                <tr>
                    <td colspan="4" class="titulo-seccion">
                        &emsp;&emsp;
                        <span style="border-bottom: 2px solid #000;">
                            '.$nombreSeccion.'
                        </span>
                    </td>
                </tr>';
            }

            foreach ($items as $fila) {
                $item = trim($fila[0]);

                if (!$esMujer && in_array($item, $examenesSoloMujer, true)) {
                    continue;
                }

                $resultado = trim($fila[1]);

                $examenConcat = $nombreExamen . " | " . $nombreSeccion . " | " . $item;

                // obtener o guardar resultado
                $resultadoFinal = obtenerOGuardarResultado(
                    $conexion,
                    $p['id_postulante'],
                    $examenConcat,
                    $resultado
                );

                $html .= "
                    <tr>
                        <td class='col-examen'>{$fila[0]}</td>
                        <td class='col-resultado'>{$resultadoFinal}</td>
                        <td class='col-unidad'>{$fila[2]}</td>
                        <td class='col-referencia'>{$fila[3]}</td>
                    </tr>";
            }
        }

        $html .= '</table>';

        // APLICAR SALTO ANTES DE ESCRIBIR
        if (in_array($nombreExamen, $examenesConSalto)
            && $nombreExamen !== array_key_last($examenes)) {
            $html .= '<pagebreak />';
        }

        $mpdf->WriteHTML($html);

        // Reiniciar html para el siguiente examen
        $html = "";
    }

    $html .= '</div>';

    $mpdf->WriteHTML($html);
}

$pdf = $mpdf->Output("Pacientes_Examenes.pdf", $destinoPdf ?? "I");

?>
