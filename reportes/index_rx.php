<?php

require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/seguridad.php';
requerirAutenticacion($conexion, 'reportes.rx.imprimir');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}

$id = $_POST['id'] ?? '';
$ids = $_POST['ids'] ?? [];
$designacion = mb_strtoupper(trim((string) ($_POST['designacion'] ?? '')), 'UTF-8');

// Conserva el mismo catálogo de escuelas utilizado por el enrutador de Laboratorio.
// Los destinos quedan explícitos para poder incorporar diseños RX distintos por escuela.
$mapaInformes = [
    'ACADEMIL' => 'informe_rx_academil.php',
    'ISEPOL' => 'informe_rx.php',
    'ACADEPOL' => 'informe_rx.php',
    'COLEPOL' => 'informe_rx.php',
    'DISERGEMIL' => 'informe_rx.php',
    'DISERSANFA' => 'informe_rx_disersanfa.php',
    'LICEMIL' => 'informe_rx.php',
    'LICEMIL | CARDENAS' => 'informe_rx.php',
    'LICEMIL | SANTOS' => 'informe_rx.php',
    'COMISOE' => 'informe_rx.php',
    'DIGETREN' => 'informe_rx.php',
    'DROGAS' => 'informe_rx.php',
    'EMABEL' => 'informe_rx_emabel.php',
];

if ($designacion === '') {
    exit('Designación no recibida');
}

if (!isset($mapaInformes[$designacion])) {
    exit('Designación no válida');
}

$archivo = $mapaInformes[$designacion];
?>
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><title>Generando informe RX…</title></head>
<body>
<form id="frmRedireccionRx" method="post" action="<?= htmlspecialchars($archivo, ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($id !== ''): ?>
        <input type="hidden" name="id" value="<?= htmlspecialchars((string) $id, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <?php if (is_array($ids)): ?>
        <?php foreach ($ids as $idPaciente): ?>
            <input type="hidden" name="ids[]" value="<?= htmlspecialchars((string) $idPaciente, ENT_QUOTES, 'UTF-8') ?>">
        <?php endforeach; ?>
    <?php endif; ?>
</form>
<script>document.getElementById('frmRedireccionRx').submit();</script>
</body>
</html>
