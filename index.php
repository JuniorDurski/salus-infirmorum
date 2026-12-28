<?php
include 'conexion.php';
$tituloPagina = 'Panel principal';

// Indicadores, cobros, ganancias y gráficos: solo con el permiso dashboard.ver.
$puedeVerDatos = tienePermiso($usuarioAutenticado, 'dashboard.ver');
$puedeVerPostulantes = $puedeVerDatos && tienePermiso($usuarioAutenticado, 'pacientes.ver');
$contar = static fn(string $sql): float => (float) ($conexion->query($sql)->fetch_row()[0] ?? 0);

$hoy = new DateTimeImmutable('today');
$mesActual = $hoy->format('Y-m');
$mesSolicitado = $_GET['mes'] ?? $mesActual;
if (!isset($_GET['mes']) && isset($_GET['anio'], $_GET['mes_numero'])
    && is_string($_GET['anio']) && is_string($_GET['mes_numero'])) {
    $mesSolicitado = $_GET['anio'] . '-' . $_GET['mes_numero'];
}
// Solo meses válidos, sin permitir fechas futuras ni valores fuera del rango de MySQL.
$mesSeleccionado = is_string($mesSolicitado)
    && preg_match('/\A[1-9][0-9]{3}-(0[1-9]|1[0-2])\z/', $mesSolicitado)
    && $mesSolicitado <= $mesActual ? $mesSolicitado : $mesActual;
$inicioMes = new DateTimeImmutable($mesSeleccionado . '-01');
$finMes = $inicioMes->modify('+1 month');
$desdeMes = $inicioMes->format('Y-m-d');
$hastaMes = $finMes->format('Y-m-d');
$esMesActual = $mesSeleccionado === $mesActual;
$meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$nombreMes = $meses[(int) $inicioMes->format('n') - 1] . ' de ' . $inicioMes->format('Y');
$descripcionRegistros = $esMesActual ? 'Últimos 7 días' : 'Registros por semana de ' . $nombreMes;

$indicadores = [];
$registrosSemana = [];
$escuelasMes = [];
if ($puedeVerPostulantes) {
    $primerAnio = (int) $contar('SELECT MIN(anio) FROM (SELECT MIN(YEAR(derivado_en)) anio FROM postulantes_arreador_postulante UNION ALL SELECT MIN(YEAR(fecha)) anio FROM postulantes_pago) periodos');
    $primerAnio = min($primerAnio ?: (int) $hoy->format('Y'), (int) $inicioMes->format('Y'));
    $registroActivo = 'FROM postulantes_arreador_postulante ap INNER JOIN pacientes p ON p.id_paciente = ap.id_paciente AND p.activo = 1 AND ap.activo = 1';
    // Pagos de registros desactivados no cuentan.
    $pagosActivos = "FROM postulantes_pago pg INNER JOIN postulantes_arreador_postulante ap ON ap.id_arreador_postulante = pg.id_arreador_postulante AND ap.activo = 1";
    // Ganancia de la clínica: el importe para la clínica de cada convenio, por postulante registrado.
    $conGanancia = "$registroActivo INNER JOIN postulantes_arreador_escuela ae ON ae.id_arreador_escuela = ap.id_arreador_escuela";
    if ($esMesActual) $indicadores[] = ['Registrados hoy', number_format($contar("SELECT COUNT(*) $registroActivo WHERE DATE(ap.derivado_en) = CURDATE()"), 0, ',', '.'), 'postulantes'];
    $indicadores[] = ['Registrados en el mes', number_format($contar("SELECT COUNT(*) $registroActivo WHERE ap.derivado_en >= '$desdeMes' AND ap.derivado_en < '$hastaMes'"), 0, ',', '.'), 'lista'];
    if ($esMesActual) $indicadores[] = ['Cobrado hoy', 'Gs. ' . number_format($contar("SELECT COALESCE(SUM(pg.monto), 0) $pagosActivos WHERE DATE(pg.fecha) = CURDATE()"), 0, ',', '.'), 'dinero'];
    $indicadores[] = ['Cobrado en el mes', 'Gs. ' . number_format($contar("SELECT COALESCE(SUM(pg.monto), 0) $pagosActivos WHERE pg.fecha >= '$desdeMes' AND pg.fecha < '$hastaMes'"), 0, ',', '.'), 'grafico'];
    if ($esMesActual) $indicadores[] = ['Ganancia hoy', 'Gs. ' . number_format($contar("SELECT COALESCE(SUM(ae.monto_clinica), 0) $conGanancia WHERE DATE(ap.derivado_en) = CURDATE()"), 0, ',', '.'), 'dinero', true];
    $indicadores[] = ['Ganancia del mes', 'Gs. ' . number_format($contar("SELECT COALESCE(SUM(ae.monto_clinica), 0) $conGanancia WHERE ap.derivado_en >= '$desdeMes' AND ap.derivado_en < '$hastaMes'"), 0, ',', '.'), 'grafico', true];

    $porDia = [];
    $desdeGrafico = $esMesActual ? $hoy->modify('-6 days')->format('Y-m-d') : $desdeMes;
    $hastaGrafico = $esMesActual ? $hoy->modify('+1 day')->format('Y-m-d') : $hastaMes;
    $resultado = $conexion->query("SELECT DATE(ap.derivado_en) dia, COUNT(*) total $registroActivo WHERE ap.derivado_en >= '$desdeGrafico' AND ap.derivado_en < '$hastaGrafico' GROUP BY dia");
    while ($fila = $resultado->fetch_assoc()) $porDia[$fila['dia']] = (int) $fila['total'];
    $diasSemana = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
    if ($esMesActual) {
        for ($i = 6; $i >= 0; $i--) {
            $fecha = $hoy->modify("-$i days");
            $registrosSemana[] = [
                'etiqueta' => $i === 0 ? 'Hoy' : $diasSemana[(int) $fecha->format('w')] . ' ' . $fecha->format('d'),
                'total' => $porDia[$fecha->format('Y-m-d')] ?? 0,
            ];
        }
    } else {
        // Agrupar todo el mes en bloques de siete días para que también se lea en celular.
        for ($fecha = $inicioMes; $fecha < $finMes; $fecha = $fecha->modify('+7 days')) {
            $finSemana = min($fecha->modify('+7 days'), $finMes);
            $totalSemana = 0;
            for ($dia = $fecha; $dia < $finSemana; $dia = $dia->modify('+1 day')) {
                $totalSemana += $porDia[$dia->format('Y-m-d')] ?? 0;
            }
            $registrosSemana[] = [
                'etiqueta' => $fecha->format('d') . '–' . $finSemana->modify('-1 day')->format('d'),
                'total' => $totalSemana,
            ];
        }
    }

    $escuelasMes = $conexion->query(
        "SELECT e.nombre, COUNT(*) total, COALESCE(SUM(ae.monto_clinica), 0) ganancia
         $registroActivo
         INNER JOIN postulantes_arreador_escuela ae ON ae.id_arreador_escuela = ap.id_arreador_escuela
         INNER JOIN escuelas e ON e.id_escuela = ae.id_escuela
         WHERE ap.derivado_en >= '$desdeMes' AND ap.derivado_en < '$hastaMes'
         GROUP BY e.id_escuela, e.nombre
         ORDER BY total DESC, e.nombre
         LIMIT 6"
    )->fetch_all(MYSQLI_ASSOC);
}
if ($puedeVerDatos && tienePermiso($usuarioAutenticado, 'usuarios.ver')) {
    $indicadores[] = ['Usuarios activos', number_format($contar('SELECT COUNT(*) FROM usuarios WHERE activo = 1'), 0, ',', '.'), 'usuarios'];
}

include 'menu.php';

/** Hojas del menú visibles para el usuario, para armar los accesos rápidos. */
function accesosDesdeMenus(array $menus, string $grupo = ''): array
{
    $accesos = [];
    foreach ($menus as $menu) {
        $ruta = basename((string) parse_url((string) $menu['url'], PHP_URL_PATH));
        if (!empty($menu['hijos'])) {
            $accesos = array_merge($accesos, accesosDesdeMenus($menu['hijos'], $grupo ?: $menu['etiqueta']));
        } elseif ($menu['url'] && !in_array($ruta, ['index.php', 'perfil.php'], true)) {
            $accesos[] = ['etiqueta' => $menu['etiqueta'], 'url' => $menu['url'], 'icono' => $menu['icono'], 'grupo' => $grupo];
        }
    }
    return $accesos;
}
$accesos = accesosDesdeMenus($menusNavegacion);

$hora = (int) date('G');
$saludo = $hora < 12 ? 'Buenos días' : ($hora < 19 ? 'Buenas tardes' : 'Buenas noches');
$dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
$fechaHoy = ucfirst($dias[(int) date('w')]) . ', ' . date('j') . ' de ' . $meses[(int) date('n') - 1] . ' de ' . date('Y');
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$maxSemana = max(1, ...array_column($registrosSemana ?: [['total' => 0]], 'total'));
$maxEscuela = max(1, ...array_map('intval', array_column($escuelasMes ?: [['total' => 0]], 'total')));
?>

<section class="dash-welcome">
    <div>
        <span class="eyebrow"><?= $e($fechaHoy) ?></span>
        <h1><?= $e($saludo) ?>, <?= $e($usuarioAutenticado['nombre']) ?></h1>
        <p><?= $e(implode(' · ', $usuarioAutenticado['roles'])) ?></p>
    </div>
</section>

<?php if ($puedeVerPostulantes): ?>
<section class="card dash-panel dash-period" aria-label="Período del dashboard">
    <div><h2>Resumen de <?= $e($nombreMes) ?></h2><p class="help-text"><?= $esMesActual ? 'Datos del mes en curso.' : 'Datos del mes seleccionado.' ?></p></div>
    <form method="get" action="index.php" class="dash-period-form dash-period-desktop">
        <div class="campo"><label for="dash-mes-pc">Mes</label><select id="dash-mes-pc" name="mes_numero">
            <?php foreach ($meses as $numeroMes => $etiquetaMes): $valorMes = sprintf('%02d', $numeroMes + 1); ?>
                <option value="<?= $valorMes ?>"<?= $valorMes === $inicioMes->format('m') ? ' selected' : '' ?>><?= $e(ucfirst($etiquetaMes)) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="campo"><label for="dash-anio-pc">Año</label><select id="dash-anio-pc" name="anio">
            <?php for ($anio = (int) $hoy->format('Y'); $anio >= $primerAnio; $anio--): ?>
                <option value="<?= $anio ?>"<?= $anio === (int) $inicioMes->format('Y') ? ' selected' : '' ?>><?= $anio ?></option>
            <?php endfor; ?>
        </select></div>
        <button type="submit">Ver mes</button>
        <?php if (!$esMesActual): ?><a href="index.php" class="btn btn-secondary">Mes actual</a><?php endif; ?>
    </form>
    <form method="get" action="index.php" class="dash-period-form dash-period-mobile">
        <div class="campo"><label for="dash-mes">Mes a consultar</label><input type="month" id="dash-mes" name="mes" min="1000-01" max="<?= $e($mesActual) ?>" value="<?= $e($mesSeleccionado) ?>" required></div>
        <button type="submit">Ver mes</button>
        <?php if (!$esMesActual): ?><a href="index.php" class="btn btn-secondary">Mes actual</a><?php endif; ?>
    </form>
</section>
<?php endif; ?>

<?php if ($indicadores): ?>
<section class="dash-kpis">
    <?php foreach ($indicadores as $indicador): [$titulo, $valor, $icono] = $indicador; ?>
        <article class="dash-kpi<?= !empty($indicador[3]) ? ' dash-kpi-destacado' : '' ?>">
            <span class="dash-kpi-icon"><?= iconoSvg($icono) ?></span>
            <div><span><?= $e($titulo) ?></span><strong><?= $e($valor) ?></strong></div>
        </article>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($puedeVerPostulantes): ?>
<section class="dash-grid">
    <article class="card dash-panel">
        <div class="card-header"><div><h2>Registros de postulantes</h2><p class="help-text"><?= $e($descripcionRegistros) ?></p></div></div>
        <div class="dash-columns" style="--dash-columnas: <?= count($registrosSemana) ?>" role="img" aria-label="<?= $e('Registros de postulantes. ' . $descripcionRegistros) ?>">
            <?php foreach ($registrosSemana as $dia): ?>
                <div class="dash-column">
                    <span class="dash-column-value"><?= (int) $dia['total'] ?></span>
                    <span class="dash-column-bar" style="height: <?= max(2, round($dia['total'] / $maxSemana * 100)) ?>%"></span>
                    <span class="dash-column-label"><?= $e($dia['etiqueta']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </article>
    <article class="card dash-panel">
        <div class="card-header"><div><h2>Escuelas del mes</h2><p class="help-text">Postulantes registrados y ganancia por escuela</p></div></div>
        <?php if ($escuelasMes): ?>
            <div class="dash-bars">
                <?php foreach ($escuelasMes as $escuela): ?>
                    <div class="dash-bar">
                        <div class="dash-bar-text"><span><?= $e($escuela['nombre']) ?></span><strong><?= (int) $escuela['total'] ?> <small>· Gs. <?= number_format((float) $escuela['ganancia'], 0, ',', '.') ?></small></strong></div>
                        <span class="dash-bar-track"><span style="width: <?= round($escuela['total'] / $maxEscuela * 100) ?>%"></span></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="empty-state">No hay registros en <?= $e($nombreMes) ?>.</p>
        <?php endif; ?>
    </article>
</section>
<?php endif; ?>

<?php if ($accesos): ?>
<section class="card dash-panel">
    <div class="card-header"><div><h2>Accesos rápidos</h2><p class="help-text">Según sus permisos.</p></div></div>
    <div class="dash-shortcuts">
        <?php foreach ($accesos as $acceso): ?>
            <a class="dash-shortcut" href="<?= $e($acceso['url']) ?>">
                <span class="dash-shortcut-icon"><?= iconoMenuHtml($acceso['icono']) ?></span>
                <span><strong><?= $e(mb_convert_case(mb_strtolower($acceso['etiqueta'], 'UTF-8'), MB_CASE_TITLE, 'UTF-8')) ?></strong><?php if ($acceso['grupo']): ?><small><?= $e(mb_convert_case(mb_strtolower($acceso['grupo'], 'UTF-8'), MB_CASE_TITLE, 'UTF-8')) ?></small><?php endif; ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php include 'footer.php'; ?>
