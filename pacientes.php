<?php
include 'conexion.php';
$usuarioAutenticado = requerirAlgunPermiso($conexion, ['pacientes.ver', 'consultorio.pacientes']);
$puedeExportar = tienePermiso($usuarioAutenticado, 'pacientes.ver');
$puedeEditar = tienePermiso($usuarioAutenticado, 'pacientes.editar');
$tituloPagina = 'Pacientes';
include 'menu.php';
include 'consultorio_scripts.php';
?>

<div class="page-header">
    <div><span class="eyebrow">Consultorio</span><h1>Pacientes</h1><p>Datos, historial médico, ingresos y agendamientos.</p></div>
    <div class="acciones-pagina">
        <input id="filtroPacientes" type="search" data-texto-movil="Nombre, CI o celular" placeholder="Buscar nombre, documento o celular…">
        <?php if ($puedeExportar): ?><div class="menu-exportar" data-menu-impresion="Exportar">
            <button type="button" class="btn-secondary" onclick="exportarLista('xls', this)" title="Descargar en Excel los pacientes que cumplen los filtros">Excel</button>
            <button type="button" class="btn-secondary" onclick="exportarLista('pdf', this)" title="Generar un PDF con los pacientes que cumplen los filtros">PDF</button>
        </div><?php endif; ?>
        <?php if ($puedeEditar): ?><button type="button" class="boton-principal" onclick="Consultorio.abrirPaciente({ alGuardar: () => cargar(1) })">+ Nuevo paciente</button><?php endif; ?>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <div><h2>Pacientes</h2><p class="help-text" id="resumen" role="status">Cargando…</p></div>
        <div class="filtros-linea" id="grupoFiltros">
            <div class="campo"><label for="filtroEstado">Estado</label><select id="filtroEstado"><option value="">Activos</option><option value="inactivos">Desactivados</option><option value="todos">Todos</option></select></div>
            <div class="campo"><label for="filtroSexo">Sexo</label><select id="filtroSexo"><option value="">Todos</option><option value="1">Femenino</option><option value="0">Masculino</option></select></div>
            <div class="campo"><label for="filtroFecha">Fecha de alta</label><input id="filtroFecha" type="date" max="<?= date('Y-m-d') ?>"></div>
        </div>
    </div>
    <div class="table-wrap"><table class="data-table tabla-movil">
        <thead><tr><th data-principal>Paciente</th><th>Documento</th><th>Edad / sexo</th><th>Celular</th><th>Última consulta</th><th>Próximo agendamiento</th><th>Acciones</th></tr></thead>
        <tbody id="tabla"><tr><td colspan="7" class="empty-state">Cargando…</td></tr></tbody>
    </table></div>
    <nav class="paginacion" id="paginacion" aria-label="Páginas" hidden>
        <button type="button" class="btn-secondary" id="btnAnterior">Anterior</button>
        <span id="textoPagina"></span>
        <button type="button" class="btn-secondary" id="btnSiguiente">Siguiente</button>
    </nav>
</section>

<script>
const { escapar, permisos } = Consultorio;
const filtros = { texto: filtroPacientes, estado: filtroEstado, sexo: filtroSexo, fecha: filtroFecha };
let pacientes = [], pagina = 1, pedido = 0, espera = null;

// En celular los filtros pasan a un panel debajo del buscador.
const filtrosPagina = Salus.filtrosPagina({
    buscador: filtroPacientes, grupos: [grupoFiltros], campos: [filtroEstado, filtroSexo, filtroFecha],
    limpiar: () => { Object.values(filtros).forEach(campo => { campo.value = ''; }); cargar(1); }
});
const parametros = () => new URLSearchParams(Object.entries(filtros).map(([nombre, campo]) => [nombre, campo.value.trim()]).filter(([, valor]) => valor));

async function cargar(nueva = pagina) {
    const actual = ++pedido, consulta = parametros();
    consulta.set('pagina', nueva);
    filtrosPagina.pintar();
    try {
        const r = await Consultorio.pedir(`backend/pacientesDAO.php?q=listar&${consulta}`);
        if (actual !== pedido) return; // Llegó tarde: ya hay otra búsqueda.
        ({ pacientes, pagina } = r);
        resumen.textContent = `${r.total} paciente(s)`;
        paginacion.hidden = r.paginas < 2;
        textoPagina.textContent = `Página ${r.pagina} de ${r.paginas}`;
        btnAnterior.disabled = r.pagina <= 1; btnSiguiente.disabled = r.pagina >= r.paginas;
        tabla.innerHTML = pacientes.length ? pacientes.map(filaPaciente).join('') : '<tr><td colspan="7" class="empty-state">No se encontraron pacientes.</td></tr>';
    } catch (error) {
        if (actual === pedido) tabla.innerHTML = `<tr><td colspan="7" class="empty-state">${escapar(error.message)}</td></tr>`;
    }
}
function filaPaciente(p) {
    const [dia, hora] = String(p.proximo_agendamiento || '').split(' ');
    return `<tr>
        <td><strong>${escapar(p.nombre)}</strong>${Number(p.activo) ? '' : ' <span class="badge badge-danger">Desactivado</span>'}</td>
        <td class="sin-corte">${escapar(Salus.cedula(p.documento))}</td><td class="sin-corte">${escapar(p.edad)}<br><small>${Consultorio.sexo(p)}</small></td><td>${escapar(p.telefono || '—')}</td>
        <td>${p.ultima_consulta ? Consultorio.fecha(p.ultima_consulta) : '—'}</td>
        <td>${dia ? `${Consultorio.fecha(dia)} ${escapar(hora.slice(0, 5))}` : '—'}</td>
        <td><div class="table-actions"><button type="button" class="btn-small btn-secondary" aria-haspopup="menu" data-id="${Number(p.id_paciente)}">Acciones ▾</button></div></td></tr>`;
}
tabla.addEventListener('click', evento => {
    const boton = evento.target.closest('button[data-id]');
    const p = boton && pacientes.find(x => Number(x.id_paciente) === Number(boton.dataset.id));
    if (!p) return;
    const id = Number(p.id_paciente), activo = Number(p.activo) === 1, recargar = () => cargar();
    const editar = () => Consultorio.abrirPaciente({ id, alGuardar: recargar });
    Consultorio.menu(boton, [
        ['Visualizar datos', () => Consultorio.verPaciente(id, { alEditar: editar }).catch(error => Salus.toast(error.message, 'error'))],
        permisos['pacientes.editar'] && ['Editar', editar],
        permisos['historial_medico.ver'] && ['Ver historial médico', () => Consultorio.abrirHistorial(id, p.nombre)],
        activo && permisos['agendamientos.entrada'] && ['Registrar ingreso', () => Consultorio.abrirEntrada({ paciente: p, alGuardar: recargar })],
        activo && permisos['agendamientos.editar'] && ['Registrar agendamiento', () => Consultorio.abrirAgendamiento({ paciente: p, alGuardar: recargar })],
        permisos['pacientes.editar'] && (activo ? ['Desactivar', () => cambiarEstado(p, 0), 'peligro'] : ['Activar', () => cambiarEstado(p, 1)])
    ]);
});
async function cambiarEstado(p, activo) {
    if (!activo && !confirm(`¿Desactivar a ${p.nombre}? Su historial se conserva y se puede volver a activar.`)) return;
    try {
        await Consultorio.pedir('backend/pacientesDAO.php?q=cambiar_estado', { id: p.id_paciente, activo });
        Salus.toast(activo ? 'Paciente activado.' : 'Paciente desactivado.');
        cargar();
    } catch (error) { Salus.toast(error.message, 'error'); }
}
/** Exporta todos los pacientes que cumplen los filtros, no solo los de esta página. */
async function exportarLista(formato, boton) {
    boton.disabled = true;
    const nombre = `salusExportar${Date.now()}`, pestana = formato === 'pdf' ? window.open('', nombre) : null;
    try {
        const { ids } = await Consultorio.pedir(`backend/pacientesDAO.php?q=ids&${parametros()}`);
        if (!ids.length) { pestana?.close(); Salus.toast('No hay pacientes para exportar.', 'warn'); return; }
        const detalle = [
            filtroPacientes.value.trim() && `búsqueda "${filtroPacientes.value.trim()}"`,
            filtroEstado.value && filtroEstado.selectedOptions[0].textContent.toLowerCase(),
            filtroSexo.value && `sexo ${filtroSexo.selectedOptions[0].textContent.toLowerCase()}`,
            filtroFecha.value && `fecha de alta ${Consultorio.fecha(filtroFecha.value)}`
        ].filter(Boolean).join(', ');
        const form = document.createElement('form');
        form.method = 'POST'; form.action = 'backend/pacientesExportar.php'; form.target = pestana ? nombre : '';
        Object.entries({ formato, entidad: 'pacientes', ids: ids.join(','), filtro: detalle, csrf_token: Salus.csrf }).forEach(([clave, valor]) => {
            const entrada = document.createElement('input');
            entrada.type = 'hidden'; entrada.name = clave; entrada.value = valor; form.appendChild(entrada);
        });
        document.body.appendChild(form); form.submit(); form.remove();
    } catch (error) { pestana?.close(); Salus.toast(error.message, 'error'); }
    finally { boton.disabled = false; }
}
filtroPacientes.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(() => cargar(1), 300); });
[filtroEstado, filtroSexo, filtroFecha].forEach(campo => campo.addEventListener('change', () => cargar(1)));
const irA = destino => cargar(destino).then(() => tabla.closest('.card').scrollIntoView({ block: 'start', behavior: 'smooth' }));
btnAnterior.addEventListener('click', () => irA(pagina - 1));
btnSiguiente.addEventListener('click', () => irA(pagina + 1));
cargar(1);
</script>
<?php include 'footer.php'; ?>
