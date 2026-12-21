<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'especialidades.ver');
$puedeEditar = tienePermiso($usuarioAutenticado, 'especialidades.editar');
$tituloPagina = 'Especialidades';
include 'menu.php';
?>

<div class="page-header">
    <div><span class="eyebrow">Referenciales</span><h1>Especialidades</h1><p>Especialidades médicas de los profesionales.</p></div>
    <div class="search-box"><input type="search" id="buscar" placeholder="Buscar especialidad…" aria-label="Buscar especialidad"></div>
</div>

<main class="<?= $puedeEditar ? 'seguridad-grid' : 'grid' ?>">
    <?php if ($puedeEditar): ?>
    <section class="panel-seguridad" id="panel">
        <h2>Datos de la especialidad</h2>
        <form id="formulario">
            <input type="hidden" name="id_especialidad" id="id_especialidad">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="campo"><label for="nombre">Nombre</label><input name="nombre" id="nombre" maxlength="100" placeholder="Pediatría" required></div>
            <div class="campo"><label for="descripcion">Descripción</label><textarea name="descripcion" id="descripcion" maxlength="255" rows="3"></textarea></div>
            <div class="form-actions"><button type="submit">Guardar especialidad</button><button type="button" class="btn-secondary" id="btnCancelar">Cancelar</button></div>
            <div id="mensaje" class="mensaje" role="status"></div>
        </form>
    </section>
    <?php endif; ?>

    <section class="panel-seguridad">
        <div class="card-header"><div><h2>Especialidades registradas</h2><p class="help-text" id="resumen">Cargando…</p></div>
            <select id="filtroEstado" style="width:auto" aria-label="Estado"><option value="activos">Activas</option><option value="todos">Todas</option><option value="inactivos">Inactivas</option></select></div>
        <div class="table-wrap"><table class="data-table tabla-movil tabla-compacta">
            <thead><tr><th>Especialidad</th><th data-ancho>Descripción</th><th>Estado</th><th>Acciones</th></tr></thead>
            <tbody id="tabla"><tr><td colspan="4" class="empty-state">Cargando…</td></tr></tbody>
        </table></div>
    </section>
</main>

<script>
const puedeEditar = <?= $puedeEditar ? 'true' : 'false' ?>, DAO = 'backend/referencialesAdminDAO.php?entidad=especialidades&q=';
let especialidades = [];
// Pantallas chicas: el formulario se abre con el botón o al editar.
const formularioMovil = puedeEditar ? Salus.formularioMovil(panel, '+ Nueva especialidad', () => nombre.focus()) : null;

async function cargar() {
    try { especialidades = await Salus.json(`${DAO}listar`); pintar(); }
    catch (error) { Salus.toast(error.message, 'error'); }
}
function pintar() {
    const termino = buscar.value.trim().toLowerCase(), estado = filtroEstado.value;
    const datos = especialidades.filter(e => (estado === 'todos' || (estado === 'activos') === Boolean(Number(e.activo)))
        && (!termino || `${e.nombre} ${e.descripcion || ''}`.toLowerCase().includes(termino)));
    resumen.textContent = `${datos.length} de ${especialidades.length} especialidad(es)`;
    tabla.innerHTML = datos.length ? datos.map(e => {
        const activa = Number(e.activo);
        return `<tr><td><strong>${Salus.escape(e.nombre)}</strong></td><td>${Salus.escape(e.descripcion || '—')}</td>
            <td><span class="badge ${activa ? 'badge-success' : 'badge-danger'}">${activa ? 'Activa' : 'Inactiva'}</span></td>
            <td><div class="table-actions">${puedeEditar ? `<button type="button" class="btn-small btn-secondary" data-editar="${Number(e.id_especialidad)}">Editar</button>
                <button type="button" class="btn-small ${activa ? 'btn-danger' : 'btn-secondary'}" data-estado="${Number(e.id_especialidad)}" data-activo="${activa ? 0 : 1}">${activa ? 'Desactivar' : 'Activar'}</button>` : ''}</div></td></tr>`;
    }).join('') : '<tr><td colspan="4" class="empty-state">No se encontraron especialidades.</td></tr>';
}
tabla.addEventListener('click', async evento => {
    const boton = evento.target.closest('button');
    if (boton?.dataset.editar) {
        const e = especialidades.find(x => Number(x.id_especialidad) === Number(boton.dataset.editar));
        id_especialidad.value = e.id_especialidad; nombre.value = e.nombre; descripcion.value = e.descripcion || '';
        formularioMovil?.abrir(); panel.scrollIntoView({ behavior: 'smooth' });
    } else if (boton?.dataset.estado) {
        try {
            await Salus.json(`${DAO}cambiar_estado`, { method: 'POST', body: Salus.form({ id_especialidad: boton.dataset.estado, activo: boton.dataset.activo }) });
            Salus.toast(boton.dataset.activo === '1' ? 'Especialidad activada.' : 'Especialidad desactivada.'); cargar();
        } catch (error) { Salus.toast(error.message, 'error'); }
    }
});
function limpiar() { formularioMovil?.cerrar(); formulario.reset(); id_especialidad.value = ''; mensaje.textContent = ''; }
if (puedeEditar) {
    btnCancelar.addEventListener('click', limpiar);
    formulario.addEventListener('submit', async evento => {
        evento.preventDefault();
        try {
            await Salus.json(`${DAO}guardar`, { method: 'POST', body: new FormData(formulario) });
            Salus.toast('Especialidad guardada.'); limpiar(); cargar();
        } catch (error) { mensaje.textContent = error.message; }
    });
}
buscar.addEventListener('input', pintar); filtroEstado.addEventListener('change', pintar); cargar();
</script>
<?php include 'footer.php'; ?>
