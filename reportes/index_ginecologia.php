<?php

require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/seguridad.php';
requerirAutenticacion($conexion, 'reportes.ginecologia.imprimir');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido');
}

$id = $_POST['id'] ?? '';
$ids = $_POST['ids'] ?? [];
$designacion = mb_strtoupper(trim((string) ($_POST['designacion'] ?? '')), 'UTF-8');

// Conserva el mismo catálogo de escuelas utilizado por los enrutadores de Laboratorio y RX.
// Los destinos quedan explícitos para poder incorporar diseños ginecológicos distintos por escuela.
$mapaInformes = [
    'ACADEMIL' => 'informe_ginecologia.php',
    'ISEPOL' => 'informe_ginecologia.php',
    'ACADEPOL' => 'informe_ginecologia.php',
    'COLEPOL' => 'informe_ginecologia.php',
    'DISERGEMIL' => 'informe_ginecologia.php',
    'DISERSANFA' => 'informe_ginecologia.php',
    'LICEMIL' => 'informe_ginecologia.php',
    'LICEMIL | CARDENAS' => 'informe_ginecologia.php',
    'LICEMIL | SANTOS' => 'informe_ginecologia.php',
    'COMISOE' => 'informe_ginecologia.php',
    'DIGETREN' => 'informe_ginecologia.php',
    'DROGAS' => 'informe_ginecologia.php',
    'EMABEL' => 'informe_ginecologia.php',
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
<head><meta charset="utf-8"><title>Generando informe ginecológico…</title></head>
<body>
<form id="frmRedireccionGineco" method="post" action="<?= htmlspecialchars($archivo, ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($id !== ''): ?>
        <input type="hidden" name="id" value="<?= htmlspecialchars((string) $id, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <?php if (is_array($ids)): ?>
        <?php foreach ($ids as $idPaciente): ?>
            <input type="hidden" name="ids[]" value="<?= htmlspecialchars((string) $idPaciente, ENT_QUOTES, 'UTF-8') ?>">
        <?php endforeach; ?>
    <?php endif; ?>
</form>
<script>document.getElementById('frmRedireccionGineco').submit();</script>
</body>
</html>
