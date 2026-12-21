<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'agendamiento_estados.ver');
$puedeEditar = tienePermiso($usuarioAutenticado, 'agendamiento_estados.editar');
$tituloPagina = 'Estados de agendamiento';
include 'menu.php';
?>

<div class="page-header">
    <div><span class="eyebrow">Referenciales</span><h1>Estados de agendamiento</h1><p>Nombre, color y orden de los estados del calendario.</p></div>
</div>

<main class="<?= $puedeEditar ? 'seguridad-grid' : 'grid' ?>">
    <?php if ($puedeEditar): ?>
    <section class="panel-seguridad" id="panel">
        <h2>Datos del estado</h2>
        <form id="formulario">
            <input type="hidden" name="id_estado" id="id_estado">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="campo"><label for="nombre">Nombre</label><input name="nombre" id="nombre" maxlength="60" placeholder="No se presentó" required></div>
            <div class="campo"><label for="codigo">Código interno</label><input name="codigo" id="codigo" maxlength="30" placeholder="NO_SE_PRESENTO" pattern="[A-Za-z][A-Za-z0-9_]{2,29}" title="Entre 3 y 30 caracteres: letras sin acento, números y guion bajo" required><small>Es único y no se puede cambiar después de crearlo.</small></div>
            <div class="campo"><label for="descripcion">Descripción</label><textarea name="descripcion" id="descripcion" maxlength="255" rows="2"></textarea></div>
            <div class="field-grid">
                <div class="campo"><label for="color">Color</label><input type="color" name="color" id="color" value="#64748b"></div>
                <div class="campo"><label for="orden">Orden</label><input type="number" name="orden" id="orden" min="0" max="65000" value="60" required></div>
            </div>
            <div class="form-actions"><button type="submit">Guardar estado</button><button type="button" class="btn-secondary" id="btnCancelar">Cancelar</button></div>
            <div id="mensaje" class="mensaje" role="status"></div>
        </form>
    </section>
    <?php endif; ?>

    <section class="panel-seguridad">
        <div class="card-header"><div><h2>Estados registrados</h2><p class="help-text">Los esenciales no se pueden desactivar: el sistema los usa para seguir cada consulta.</p></div></div>
        <div class="table-wrap"><table class="data-table tabla-movil tabla-compacta">
            <thead><tr><th data-principal>Estado</th><th data-ancho>Descripción</th><th>Orden</th><th>Situación</th><th>Acciones</th></tr></thead>
            <tbody id="tabla"><tr><td colspan="5" class="empty-state">Cargando…</td></tr></tbody>
        </table></div>
    </section>
</main>

<script>
const puedeEditar = <?= $puedeEditar ? 'true' : 'false' ?>, DAO = 'backend/referencialesAdminDAO.php?entidad=agendamiento_estados&q=';
let estados = [];
// Pantallas chicas: el formulario se abre con el botón o al editar.
const formularioMovil = puedeEditar ? Salus.formularioMovil(panel, '+ Nuevo estado', () => nombre.focus()) : null;

async function cargar() {
    try { estados = await Salus.json(`${DAO}listar`); pintar(); }
    catch (error) { Salus.toast(error.message, 'error'); }
}
function pintar() {
    tabla.innerHTML = estados.map(e => {
        const activo = Number(e.activo), esencial = Number(e.es_sistema), id = Number(e.id_estado);
        const color = /^#[0-9a-f]{6}$/i.test(e.color) ? e.color : 'var(--muted)';
        return `<tr><td><strong class="estado-cita" style="--color-estado:${color}">${Salus.escape(e.nombre)}</strong><br><span class="code">${Salus.escape(e.codigo)}</span></td>
            <td>${Salus.escape(e.descripcion || '—')}</td><td>${Number(e.orden)}</td>
            <td><span class="badge ${esencial ? 'badge-muted' : activo ? 'badge-success' : 'badge-danger'}">${esencial ? 'Esencial' : activo ? 'Activo' : 'Inactivo'}</span></td>
            <td><div class="table-actions">${puedeEditar ? `<button type="button" class="btn-small btn-secondary" data-editar="${id}">Editar</button>
                ${esencial ? '' : `<button type="button" class="btn-small ${activo ? 'btn-danger' : 'btn-secondary'}" data-estado="${id}" data-activo="${activo ? 0 : 1}">${activo ? 'Desactivar' : 'Activar'}</button>`}` : ''}</div></td></tr>`;
    }).join('');
}
tabla.addEventListener('click', async evento => {
    const boton = evento.target.closest('button');
    if (boton?.dataset.editar) {
        const e = estados.find(x => Number(x.id_estado) === Number(boton.dataset.editar));
        ['id_estado', 'nombre', 'codigo', 'descripcion', 'color', 'orden'].forEach(clave => { formulario.elements[clave].value = e[clave] ?? ''; });
        codigo.disabled = true;
        formularioMovil?.abrir(); panel.scrollIntoView({ behavior: 'smooth' });
    } else if (boton?.dataset.estado) {
        try {
            await Salus.json(`${DAO}cambiar_estado`, { method: 'POST', body: Salus.form({ id_estado: boton.dataset.estado, activo: boton.dataset.activo }) });
            Salus.toast(boton.dataset.activo === '1' ? 'Estado activado.' : 'Estado desactivado.'); cargar();
        } catch (error) { Salus.toast(error.message, 'error'); }
    }
});
function limpiar() { formularioMovil?.cerrar(); formulario.reset(); id_estado.value = ''; codigo.disabled = false; mensaje.textContent = ''; }
if (puedeEditar) {
    btnCancelar.addEventListener('click', limpiar);
    codigo.addEventListener('input', () => { codigo.value = codigo.value.toUpperCase(); });
    formulario.addEventListener('submit', async evento => {
        evento.preventDefault();
        try {
            await Salus.json(`${DAO}guardar`, { method: 'POST', body: new FormData(formulario) });
            Salus.toast('Estado guardado.'); limpiar(); cargar();
        } catch (error) { mensaje.textContent = error.message; }
    });
}
cargar();
</script>
<?php include 'footer.php'; ?>
