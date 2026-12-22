<?php
require_once __DIR__ . '/../backend/conexion.php';
require_once __DIR__ . '/../backend/seguridad.php';
require_once __DIR__ . '/../backend/laboratorio_catalogo.php';
requerirAutenticacion($conexion, 'reportes.imprimir');

// ==========================
// RECIBIR DATOS
// ==========================
$id          = $_POST['id']  ?? '';     // impresión individual
$ids         = $_POST['ids'] ?? [];     // impresión masiva
$designacion = strtoupper(trim($_POST['designacion'] ?? ''));

// ==========================
// VALIDACIONES BÁSICAS
// ==========================
if ($designacion === '') {
    die('Designación no recibida');
}

// ==========================
// VERIFICAR DESIGNACIÓN
// (el mapa designación → informe está en laboratorio_catalogo.php)
// ==========================
$informe = informeLaboratorioDeEscuela($designacion);
if ($informe === null) {
    die('Designación no válida');
}

$archivo = "informe_{$informe}.php";
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Redirigiendo...</title>
</head>
<body>

<form id="frmRedireccion" method="post" action="<?= htmlspecialchars($archivo) ?>">

    <?php if ($id !== ''): ?>
        <input type="hidden" name="id" value="<?= htmlspecialchars($id) ?>">
    <?php endif; ?>

    <?php if (!empty($ids) && is_array($ids)): ?>
        <?php foreach ($ids as $i): ?>
            <input type="hidden" name="ids[]" value="<?= htmlspecialchars($i) ?>">
        <?php endforeach; ?>
    <?php endif; ?>

</form>

<script>
    document.getElementById('frmRedireccion').submit();
</script>

</body>
</html>
