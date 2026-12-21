<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'reportes.odonto.imprimir');
$puedeEditarOdonto = tienePermiso($usuarioAutenticado, 'reportes.odonto.editar');
$tituloPagina = 'Informes Odonto';
include 'menu.php';
?>

<style>
.od-modal { width: min(820px, calc(100vw - 30px)); }
.od-selection-modal { width: min(540px, calc(100vw - 30px)); }
.od-document-options { display: grid; gap: 10px; }
.od-document-options button { justify-content: space-between; text-align: left; width: 100%; }
.od-campos { display: grid; gap: 14px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.od-campos textarea { min-height: 82px; text-transform: uppercase; }
.od-campo-informe { grid-column: 1 / -1; }
.od-campo-informe textarea { min-height: 150px; }
.od-estado { font-size: .78rem; }
@media (max-width: 700px) { .od-campos { grid-template-columns: 1fr; } }
</style>

<div class="page-header">
    <div>
        <span class="eyebrow">Postulantes · Documentos</span>
        <h1>Informes Odonto</h1>
        <p>Edite el resultado panorámico y la ficha odontológica, y genere ambos documentos en PDF.</p>
    </div>
</div>

<section class="card">
    <div class="field-grid filtros-informe">
        <div class="campo">
            <label for="txtBuscar">Nombre o documento</label>
            <input type="search" id="txtBuscar" placeholder="Escriba para buscar…">
        </div>
        <div class="campo">
            <label for="f_designacion">Escuela</label>
            <select id="f_designacion"><option value="">Cargando…</option></select>
        </div>
        <div class="campo">
            <label for="f_fecha">Fecha de registro</label>
            <input type="date" id="f_fecha" value="<?= htmlspecialchars((string) $conexion->query('SELECT CURDATE() AS hoy')->fetch_assoc()['hoy'], ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo campo-boton"><button type="button" class="btn-secondary" data-ver-todos>Ver todos</button></div>
    </div>
</section>

<section class="card" style="margin-top:12px">
    <div class="card-header">
        <div><h2>Resultados</h2><p class="help-text" id="resumen">Use los filtros para buscar postulantes.</p></div>
        <div class="acciones-impresion" data-menu-impresion="Imprimir todos">
            <span class="eco-print-label">Imprimir todos:</span>
            <button type="button" class="btn-secondary btn-small btn-print" onclick="imprimirTodosOdonto('informe')">Odonto informe</button>
            <button type="button" class="btn-secondary btn-small btn-print" onclick="imprimirTodosOdonto('ficha')">Ficha</button>
        </div>
    </div>
    <div class="table-wrap"><table class="data-table tabla-movil">
        <thead><tr><th>Postulante</th><th>Documento</th><th>Edad / sexo</th><th>Escuela</th><th>Datos</th><th></th></tr></thead>
        <tbody id="tabla"><tr><td colspan="6" class="empty-state">No se realizó ninguna búsqueda.</td></tr></tbody>
    </table></div>
</section>

<dialog class="modal od-selection-modal" id="modalImpresionOdonto">
    <div class="modal-header">
        <div><span class="eyebrow">Imprimir informe Odonto</span><h2 id="impresionPostulanteOdonto">Seleccionar documento</h2></div>
        <button class="icon-button" type="button" onclick="modalImpresionOdonto.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <p class="help-text" style="margin-top:0">Seleccione el documento que desea imprimir.</p>
        <div class="od-document-options">
            <button type="button" class="btn-secondary" onclick="seleccionarDocumentoOdonto('informe')"><span>Odonto Informe</span></button>
            <button type="button" class="btn-secondary" onclick="seleccionarDocumentoOdonto('ficha')"><span>Ficha odontológica</span></button>
        </div>
    </div>
    <div class="modal-footer">
        <button class="btn-secondary" type="button" onclick="modalImpresionOdonto.close()">Cancelar</button>
    </div>
</dialog>

<dialog class="modal od-modal" id="modalOdonto">
    <form id="frmOdonto" class="modal-form">
        <div class="modal-header">
            <div><span class="eyebrow">Informe y ficha odontológica</span><h2 id="odPostulanteTitulo">Editar datos</h2></div>
            <button class="icon-button" type="button" onclick="modalOdonto.close()" aria-label="Cerrar">×</button>
        </div>
        <div class="modal-body">
            <p class="help-text" style="margin-top:0">El resultado panorámico se guarda en mayúsculas. Los valores de la ficha corresponden inicialmente a una boca sana y siempre se imprime APTO.</p>
            <div class="od-campos">
                <div class="campo od-campo-informe"><label for="odInformeRadiografia">Resultado del informe de radiografía panorámica</label><textarea id="odInformeRadiografia" maxlength="5000" spellcheck="true" placeholder="ESCRIBA EL RESULTADO INDICADO POR LA DOCTORA"></textarea></div>
                <div class="campo"><label for="odCaries">Caries</label><textarea id="odCaries" maxlength="1000" required></textarea></div>
                <div class="campo"><label for="odDienteExtraer">Diente a extraer</label><textarea id="odDienteExtraer" maxlength="1000" required></textarea></div>
                <div class="campo"><label for="odProtesisFija">Espacio de diente con prótesis fija</label><textarea id="odProtesisFija" maxlength="1000" required></textarea></div>
                <div class="campo"><label for="odOtros">Otros</label><textarea id="odOtros" maxlength="1000" required></textarea></div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" type="button" onclick="modalOdonto.close()">Cancelar</button>
            <button type="submit">Guardar datos</button>
        </div>
    </form>
</dialog>

<script>
const puedeEditarOdonto = <?= $puedeEditarOdonto ? 'true' : 'false' ?>;
let pacientesOdonto = [];
let fichasGuardadasOdonto = new Set();
let postulanteOdontoActual = null;
let postulanteImpresionOdonto = null;

async function iniciarOdonto() {
    try {
        const escuelas = await Salus.json('backend/designacionesDAO.php?q=listar');
        f_designacion.innerHTML = '<option value="">Todas las escuelas</option>' + escuelas.map(escuela =>
            `<option value="${Number(escuela.id_escuela)}">${Salus.escape(escuela.nombre)}</option>`
        ).join('');
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

async function buscarOdonto() {
    const params = new URLSearchParams({q:'buscar', texto:txtBuscar.value, designacion:f_designacion.value, fecha:f_fecha.value, orden:'orden_dia'});
    try {
        pacientesOdonto = await Salus.json('backend/postulantesDAO.php?' + params);
        await cargarEstadosOdonto();
        renderOdonto();
    } catch (error) {
        pacientesOdonto = [];
        tabla.innerHTML = '<tr><td colspan="6" class="empty-state">No fue posible cargar los resultados.</td></tr>';
        Salus.toast(error.message, 'error');
    }
}

async function cargarEstadosOdonto() {
    fichasGuardadasOdonto = new Set();
    if (!pacientesOdonto.length) return;
    const params = new URLSearchParams({q:'estados'});
    pacientesOdonto.forEach(paciente => params.append('ids[]', paciente.id_postulante));
    const respuesta = await Salus.json('backend/informesOdontoDAO.php?' + params);
    fichasGuardadasOdonto = new Set((respuesta.guardados || []).map(Number));
}

function renderOdonto() {
    resumen.textContent = `${pacientesOdonto.length} postulante(s) encontrado(s)`;
    if (!pacientesOdonto.length) {
        tabla.innerHTML = '<tr><td colspan="6" class="empty-state">No hay coincidencias para esos filtros.</td></tr>';
        return;
    }
    tabla.innerHTML = pacientesOdonto.map(paciente => {
        const id = Number(paciente.id_postulante);
        const estado = fichasGuardadasOdonto.has(id)
            ? '<span class="badge badge-success od-estado">Personalizada</span>'
            : '<span class="help-text od-estado">Boca sana · predeterminada</span>';
        const editar = puedeEditarOdonto
            ? `<button class="btn-small btn-secondary" type="button" onclick="editarFichaOdonto(${id})">Editar datos</button>`
            : '';
        return `<tr>
            <td><strong>${Salus.escape(Salus.ordenNombre(paciente))}</strong><br><small>${Salus.escape(paciente.codigo_informe || '')}</small></td>
            <td>${Salus.escape(Salus.cedula(paciente.ci))}</td>
            <td>${Salus.escape(paciente.edad)} años<br><small>${Salus.escape(paciente.sexo)}</small></td>
            <td>${Salus.escape(paciente.escuela || '—')}</td>
            <td>${estado}</td>
            <td><div class="table-actions">${editar}<button class="btn-small btn-secondary btn-print" type="button" onclick="abrirImpresionOdonto(${id})"><span>Imprimir<span class="solo-pc"> individualmente</span></span></button></div></td>
        </tr>`;
    }).join('');
}

async function editarFichaOdonto(id) {
    if (!puedeEditarOdonto) return;
    const paciente = pacientesOdonto.find(item => Number(item.id_postulante) === Number(id));
    if (!paciente) return;
    try {
        const detalle = await Salus.json('backend/informesOdontoDAO.php?' + new URLSearchParams({q:'detalle', id_postulante:id}));
        postulanteOdontoActual = Number(id);
        odPostulanteTitulo.textContent = Salus.ordenNombre(paciente);
        odInformeRadiografia.value = detalle.campos.informe_radiografia || '';
        odCaries.value = detalle.campos.caries || '';
        odDienteExtraer.value = detalle.campos.diente_extraer || '';
        odProtesisFija.value = detalle.campos.protesis_fija || '';
        odOtros.value = detalle.campos.otros || '';
        modalOdonto.showModal();
        odInformeRadiografia.focus();
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

frmOdonto.addEventListener('submit', async event => {
    event.preventDefault();
    if (!postulanteOdontoActual) return;
    try {
        await Salus.json('backend/informesOdontoDAO.php?q=guardar', {
            method:'POST',
            body:Salus.form({
                id_postulante:postulanteOdontoActual,
                informe_radiografia:odInformeRadiografia.value,
                caries:odCaries.value,
                diente_extraer:odDienteExtraer.value,
                protesis_fija:odProtesisFija.value,
                otros:odOtros.value
            })
        });
        fichasGuardadasOdonto.add(postulanteOdontoActual);
        modalOdonto.close();
        renderOdonto();
        Salus.toast('Datos odontológicos guardados.');
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
});

odInformeRadiografia.addEventListener('input', event => {
    event.target.value = event.target.value.toLocaleUpperCase('es-PY');
});

function abrirImpresionOdonto(id) {
    const paciente = pacientesOdonto.find(item => Number(item.id_postulante) === Number(id));
    if (!paciente) return;
    postulanteImpresionOdonto = Number(id);
    impresionPostulanteOdonto.textContent = Salus.ordenNombre(paciente);
    modalImpresionOdonto.showModal();
}

function seleccionarDocumentoOdonto(tipo) {
    if (!postulanteImpresionOdonto) return;
    modalImpresionOdonto.close();
    enviarInformeOdonto(tipo, [postulanteImpresionOdonto]);
}

function enviarInformeOdonto(tipo, ids) {
    if (!ids.length) {
        Salus.toast('No hay postulantes para imprimir.', 'error');
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'reportes/informe_odonto.php';
    form.target = '_blank';
    const tipoInput = document.createElement('input');
    tipoInput.type = 'hidden';
    tipoInput.name = 'tipo';
    tipoInput.value = tipo;
    form.appendChild(tipoInput);
    ids.forEach(id => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = ids.length === 1 ? 'id' : 'ids[]';
        input.value = id;
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
    form.remove();
}

function imprimirTodosOdonto(tipo) {
    enviarInformeOdonto(tipo, pacientesOdonto.map(paciente => Number(paciente.id_postulante)));
}

Salus.filtrosAutomaticos([txtBuscar, f_designacion, f_fecha], buscarOdonto);
iniciarOdonto().then(buscarOdonto);
</script>
<?php include 'footer.php'; ?>
