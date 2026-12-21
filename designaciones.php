<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'escuelas.ver');
$puedeEditar = tienePermiso($usuarioAutenticado, 'escuelas.editar');
$tituloPagina = 'Escuelas';
include 'menu.php';
?>

<div class="page-header">
    <div><span class="eyebrow">Referenciales</span><h1>Escuelas</h1><p>Organice las instituciones por país.</p></div>
</div>

<div class="grid-2">
    <section class="card" id="panelEscuela">
        <div class="card-header"><div><h2>Datos de la escuela</h2></div></div>
        <form id="frmDesignacion">
            <input type="hidden" name="id_escuela" id="id_escuela">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="campo"><label for="nombre">Nombre</label><input name="nombre" id="nombre" data-uppercase maxlength="150" required></div>
            <div class="campo"><label for="id_pais">País</label><select name="id_pais" id="id_pais"><option value="">Cargando…</option></select></div>
            <?php if ($puedeEditar): ?><div class="form-actions"><button type="submit">Guardar</button><button type="button" class="btn-secondary" onclick="limpiar()">Cancelar</button></div><?php endif; ?>
            <div id="mensaje" class="mensaje" role="status"></div>
        </form>
    </section>

    <section class="card">
        <div class="card-header"><div><h2>Escuelas activas</h2><p class="help-text" id="resumen">Cargando registros…</p></div></div>
        <div class="table-wrap"><table class="data-table tabla-movil">
            <thead><tr><th>Escuela</th><th>País</th><th>Acciones</th></tr></thead>
            <tbody id="tabla"><tr><td colspan="3" class="empty-state">Cargando…</td></tr></tbody>
        </table></div>
    </section>
</div>

<script>
const puedeEditarEscuelas = <?= $puedeEditar ? 'true' : 'false' ?>;
let escuelas = [], paises = [];
// Pantallas chicas: el formulario se abre con el botón o al editar.
const formularioMovil = Salus.formularioMovil(panelEscuela, puedeEditarEscuelas ? '+ Nueva escuela' : '', () => nombre.focus());
async function cargar() {
    try {
        escuelas = await Salus.json('backend/designacionesDAO.php?q=listar');
        resumen.textContent = `${escuelas.length} registro(s) activo(s)`;
        tabla.innerHTML = escuelas.length ? escuelas.map(d => `<tr>
            <td><strong>${Salus.escape(d.nombre)}</strong></td>
            <td>${Salus.escape(paises.find(p => Number(p.id_pais) === Number(d.id_pais))?.nombre || '—')}</td>
            <td><div class="table-actions">${puedeEditarEscuelas ? `<button class="btn-small btn-secondary" onclick="editar(${d.id_escuela})">Editar</button><button class="btn-small btn-danger" onclick="eliminar(${d.id_escuela})">Desactivar</button>` : ''}</div></td>
        </tr>`).join('') : '<tr><td colspan="3" class="empty-state">Todavía no hay escuelas.</td></tr>';
    } catch (error) { Salus.toast(error.message, 'error'); }
}
function editar(id) {
    const d = escuelas.find(item => Number(item.id_escuela) === Number(id)); if (!d) return;
    id_escuela.value=d.id_escuela; nombre.value=d.nombre; id_pais.value=d.id_pais||'';
    formularioMovil.abrir();
    nombre.focus({preventScroll:window.matchMedia('(max-width: 820px)').matches});
}
async function eliminar(id) {
    if (!confirm('¿Desactivar esta escuela?')) return;
    try { await Salus.json('backend/designacionesDAO.php?q=eliminar', {method:'POST', body:Salus.form({id})}); Salus.toast('Escuela desactivada.'); cargar(); }
    catch (error) { Salus.toast(error.message, 'error'); }
}
function aplicarPredeterminados() {
    const paraguay=paises.find(p=>p.codigo_iso2==='PY');
    id_pais.value=paraguay?.id_pais||'';
}
function limpiar() { formularioMovil.cerrar(); frmDesignacion.reset(); id_escuela.value=''; aplicarPredeterminados(); mensaje.textContent=''; }
frmDesignacion.addEventListener('submit', async event => {
    event.preventDefault();
    try { await Salus.json('backend/designacionesDAO.php?q=guardar', {method:'POST', body:new FormData(frmDesignacion)}); Salus.toast('Escuela guardada.'); limpiar(); cargar(); }
    catch(error) { mensaje.textContent=error.message; }
});
(async function iniciar(){
    try { paises=await Salus.json('backend/referencialesDAO.php?q=paises'); id_pais.innerHTML='<option value="">Sin especificar</option>'+paises.map(p=>`<option value="${p.id_pais}">${Salus.escape(p.nombre)}</option>`).join(''); aplicarPredeterminados(); await cargar(); }
    catch(error){ Salus.toast(error.message,'error'); }
})();
</script>
<?php include 'footer.php'; ?>
