<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'reportes.rotulos.imprimir');
$tituloPagina = 'Imprimir rótulos';
include 'menu.php';
?>

<style>
.rotulos-filtros { grid-template-columns: minmax(200px, 2fr) minmax(160px, 1.4fr) minmax(150px, 1fr) auto; }
.rotulos-card-header { align-items: flex-end; flex-wrap: wrap; gap: 14px 24px; }
.rotulos-resumen-bloque { flex: 1 1 280px; min-width: 0; }
.rotulos-resumen-meta { align-items: center; display: flex; flex-wrap: wrap; gap: 6px 14px; }
.rotulos-resumen-meta .help-text { margin: 0; }
.rotulos-card-header > .rotulos-print-actions.acciones-impresion { flex: 0 1 auto; max-width: none; }
.rotulos-print-actions { align-items: center; display: flex; flex-wrap: wrap; gap: 9px; }
.rotulos-formato-etiqueta { color: var(--muted); font-size: .9rem; font-weight: 700; }
.rotulos-formatos { display: flex; flex-wrap: wrap; gap: 7px; justify-content: flex-end; }
.rotulos-seleccion { color: var(--muted); font-size: .9rem; font-weight: 700; }
.rotulos-check { text-align: center !important; width: 58px; }
.rotulos-check input { cursor: pointer; }
@media (max-width: 1100px) {
    .rotulos-card-header { align-items: stretch; }
    .rotulos-card-header > .rotulos-print-actions.acciones-impresion {
        align-items: flex-start;
        flex: 1 1 100%;
        flex-direction: column;
        margin-left: 0;
    }
    .rotulos-formatos {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        width: 100%;
    }
    .rotulos-formatos .btn-print { justify-content: center; width: 100%; }
}
@media (max-width: 820px) {
    .rotulos-filtros { grid-template-columns: 1fr; }
    .rotulos-resumen-meta { align-items: flex-start; flex-direction: column; }
}
@media (max-width: 560px) {
    .rotulos-formatos { grid-template-columns: 1fr; }
}
</style>

<div class="page-header">
    <div>
        <span class="eyebrow">Postulantes · Documentos</span>
        <h1>Imprimir rótulos</h1>
        <p>Filtre los postulantes y genere un rótulo individual, varios seleccionados o todos los resultados.</p>
    </div>
</div>

<section class="card">
    <div class="field-grid filtros-informe rotulos-filtros">
        <div class="campo">
            <label for="rotuloTexto">Nombre o documento</label>
            <input type="search" id="rotuloTexto" placeholder="Escriba para buscar…">
        </div>
        <div class="campo">
            <label for="rotuloEscuela">Escuela</label>
            <select id="rotuloEscuela"><option value="">Cargando…</option></select>
        </div>
        <div class="campo">
            <label for="rotuloFecha">Fecha de registro</label>
            <input type="date" id="rotuloFecha" value="<?= htmlspecialchars((string) $conexion->query('SELECT CURDATE() AS hoy')->fetch_assoc()['hoy'], ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo campo-boton"><button type="button" class="btn-secondary" data-ver-todos>Ver todos</button></div>
    </div>
</section>

<section class="card" style="margin-top:12px">
    <div class="card-header rotulos-card-header">
        <div class="rotulos-resumen-bloque">
            <h2>Postulantes</h2>
            <div class="rotulos-resumen-meta">
                <p class="help-text" id="rotuloResumen">Use los filtros para buscar postulantes.</p>
                <span class="rotulos-seleccion" id="rotuloCantidadSeleccionada">0 seleccionados</span>
            </div>
        </div>
        <div class="rotulos-print-actions acciones-impresion" data-menu-impresion="Imprimir rótulos">
            <span class="rotulos-formato-etiqueta">Imprimir formato:</span>
            <span class="rotulos-formatos" id="rotuloBotonesFormatos">Cargando formatos…</span>
        </div>
    </div>
    <div class="table-wrap">
        <table class="data-table tabla-movil con-seleccion">
            <thead>
                <tr>
                    <th class="rotulos-check"><label class="check-todos"><input type="checkbox" id="rotuloSeleccionarTodos" aria-label="Seleccionar todos los postulantes" disabled><span class="solo-movil">Seleccionar todos</span></label></th>
                    <th>Postulante</th>
                    <th>Cédula</th>
                    <th>Escuela</th>
                    <th>Fecha de registro</th>
                </tr>
            </thead>
            <tbody id="rotuloTabla"><tr><td colspan="5" class="empty-state">No se realizó ninguna búsqueda.</td></tr></tbody>
        </table>
    </div>
</section>

<script>
let postulantesRotulos = [];
let formatosRotulos = [];
const idsRotulosSeleccionados = new Set();

async function iniciarRotulos() {
    try {
        const [escuelas, formatos] = await Promise.all([
            Salus.json('backend/rotulosDAO.php?q=escuelas'),
            Salus.json('backend/rotulosDAO.php?q=formatos')
        ]);
        rotuloEscuela.innerHTML = '<option value="">Todas las escuelas</option>' + escuelas.map(escuela =>
            `<option value="${Number(escuela.id_escuela)}">${Salus.escape(escuela.nombre)}</option>`
        ).join('');
        formatosRotulos = formatos;
        renderBotonesFormatos();
    } catch (error) {
        rotuloEscuela.innerHTML = '<option value="">No fue posible cargar las escuelas</option>';
        rotuloBotonesFormatos.textContent = 'No fue posible cargar los formatos';
        Salus.toast(error.message, 'error');
    }
}

async function buscarRotulos() {
    const params = new URLSearchParams({
        q: 'buscar',
        escuela: rotuloEscuela.value,
        fecha: rotuloFecha.value,
        texto: rotuloTexto.value.trim()
    });
    try {
        postulantesRotulos = await Salus.json('backend/rotulosDAO.php?' + params);
        idsRotulosSeleccionados.clear();
        renderRotulos();
    } catch (error) {
        postulantesRotulos = [];
        idsRotulosSeleccionados.clear();
        renderRotulos();
        Salus.toast(error.message, 'error');
    }
}

function renderRotulos() {
    rotuloResumen.textContent = `${postulantesRotulos.length} postulante(s) encontrado(s)`;
    rotuloTabla.innerHTML = postulantesRotulos.length ? postulantesRotulos.map(postulante => {
        const id = Number(postulante.id_postulante);
        return `<tr>
            <td class="rotulos-check"><input type="checkbox" data-rotulo-id="${id}" aria-label="Seleccionar a ${Salus.escape(postulante.nombre)}"></td>
            <td><strong>${Salus.escape(Salus.ordenNombre(postulante))}</strong></td>
            <td>${Salus.escape(formatearCedulaRotulo(postulante.cedula))}</td>
            <td>${Salus.escape(postulante.escuela || '—')}</td>
            <td>${Salus.escape(formatearFechaRotulo(postulante.fecha_alta))}</td>
        </tr>`;
    }).join('') : '<tr><td colspan="5" class="empty-state">No hay postulantes para esos filtros.</td></tr>';
    actualizarSeleccionRotulos();
}

function botonesFormatosRotulo() {
    if (!formatosRotulos.length) return '<small>No hay formatos disponibles.</small>';
    return formatosRotulos.map(formato =>
        `<button type="button" class="btn-secondary btn-small btn-print" data-formato-rotulo="${Salus.escape(formato.codigo)}">${Salus.escape(formato.nombre)}</button>`
    ).join('');
}

function renderBotonesFormatos() {
    rotuloBotonesFormatos.innerHTML = botonesFormatosRotulo();
    actualizarSeleccionRotulos();
}

function formatearCedulaRotulo(valor) {
    const original = String(valor || '').trim();
    return /^\d+$/.test(original) ? original.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : original;
}

function formatearFechaRotulo(valor) {
    const partes = String(valor || '').split('-');
    return partes.length === 3 ? `${partes[2]}/${partes[1]}/${partes[0]}` : String(valor || '');
}

function actualizarSeleccionRotulos() {
    const total = postulantesRotulos.length;
    const seleccionados = idsRotulosSeleccionados.size;
    rotuloCantidadSeleccionada.textContent = `${seleccionados} seleccionado(s)`;
    rotuloBotonesFormatos.querySelectorAll('[data-formato-rotulo]').forEach(boton => { boton.disabled = total === 0; });
    rotuloSeleccionarTodos.disabled = total === 0;
    rotuloSeleccionarTodos.checked = total > 0 && seleccionados === total;
    rotuloSeleccionarTodos.indeterminate = seleccionados > 0 && seleccionados < total;
}

function imprimirRotulos(ids, codigoFormato) {
    const normalizados = [...new Set(ids.map(Number).filter(id => id > 0))];
    if (!normalizados.length) {
        Salus.toast('Seleccione al menos un postulante.', 'warn');
        return;
    }
    const formato = formatosRotulos.find(item => item.codigo === codigoFormato);
    if (!formato) {
        Salus.toast('Seleccione un formato de rótulo válido.', 'warn');
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'reportes/rotulos.php';
    form.target = '_blank';
    const campos = {ids: normalizados.join(','), formato: formato.codigo, csrf_token: Salus.csrf};
    Object.entries(campos).forEach(([name, value]) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
    form.remove();
}

rotuloTabla.addEventListener('change', event => {
    const control = event.target.closest('[data-rotulo-id]');
    if (!control) return;
    const id = Number(control.dataset.rotuloId);
    if (control.checked) idsRotulosSeleccionados.add(id);
    else idsRotulosSeleccionados.delete(id);
    actualizarSeleccionRotulos();
});

rotuloSeleccionarTodos.addEventListener('change', () => {
    idsRotulosSeleccionados.clear();
    if (rotuloSeleccionarTodos.checked) postulantesRotulos.forEach(postulante => idsRotulosSeleccionados.add(Number(postulante.id_postulante)));
    rotuloTabla.querySelectorAll('[data-rotulo-id]').forEach(control => { control.checked = rotuloSeleccionarTodos.checked; });
    actualizarSeleccionRotulos();
});

rotuloBotonesFormatos.addEventListener('click', event => {
    const boton = event.target.closest('[data-formato-rotulo]');
    if (!boton) return;
    const ids = idsRotulosSeleccionados.size
        ? postulantesRotulos
            .filter(postulante => idsRotulosSeleccionados.has(Number(postulante.id_postulante)))
            .map(postulante => postulante.id_postulante)
        : postulantesRotulos.map(postulante => postulante.id_postulante);
    imprimirRotulos(ids, boton.dataset.formatoRotulo);
});
Salus.filtrosAutomaticos([rotuloTexto, rotuloEscuela, rotuloFecha], buscarRotulos);

iniciarRotulos().then(buscarRotulos);
</script>
<?php include 'footer.php'; ?>
