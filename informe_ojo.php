<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'reportes.ojo.imprimir');
$puedeEditarOjo = tienePermiso($usuarioAutenticado, 'reportes.ojo.editar');
$tituloPagina = 'Informes Ojo';
include 'menu.php';
?>

<style>
.ojo-selection-modal { width: min(560px, calc(100vw - 30px)); }
.ojo-document-options { display: grid; gap: 10px; }
.ojo-document-options button { justify-content: space-between; text-align: left; width: 100%; }
.ojo-editor-modal { width: min(980px, calc(100vw - 30px)); max-height: 94vh; }
.ojo-editor { display: grid; gap: 18px; }
.ojo-editor-section { border: 1px solid var(--border); border-radius: 12px; padding: 15px; }
.ojo-editor-section h3 { margin: 0 0 13px; }
.ojo-editor-grid { display: grid; gap: 13px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.ojo-editor .campo { margin: 0; }
.ojo-editor textarea { min-height: 84px; }
.ojo-editor .ojo-texto-largo { min-height: 130px; }
.ojo-estado { font-size: .78rem; }
@media (max-width: 700px) { .ojo-editor-grid { grid-template-columns: 1fr; } }
</style>

<div class="page-header">
    <div>
        <span class="eyebrow">Postulantes · Documentos</span>
        <h1>Informes Ojo</h1>
        <p>Genere la certificación oftalmológica o el informe de agudeza visual.</p>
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
        <div class="acciones-impresion">
            <span class="eco-print-label">Imprimir todos:</span>
            <button type="button" class="btn-secondary btn-small btn-print" onclick="imprimirTodosOjo('certificacion')">Oftalmo Cert</button>
            <button type="button" class="btn-secondary btn-small btn-print" onclick="imprimirTodosOjo('agudeza')">Agudeza visual</button>
        </div>
    </div>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Postulante</th><th>Documento</th><th>Edad / sexo</th><th>Escuela</th><th>Estudio</th><th></th></tr></thead>
        <tbody id="tabla"><tr><td colspan="6" class="empty-state">No se realizó ninguna búsqueda.</td></tr></tbody>
    </table></div>
</section>

<dialog class="modal ojo-selection-modal" id="modalImpresionOjo">
    <div class="modal-header">
        <div><span class="eyebrow">Imprimir informe Ojo</span><h2 id="impresionPostulanteOjo">Seleccionar documento</h2></div>
        <button class="icon-button" type="button" onclick="modalImpresionOjo.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <p class="help-text" style="margin-top:0">Seleccione el documento que desea imprimir.</p>
        <div class="ojo-document-options">
            <button type="button" class="btn-secondary" onclick="seleccionarDocumentoOjo('certificacion')"><span>OFTALMO CERT</span></button>
            <button type="button" class="btn-secondary" onclick="seleccionarDocumentoOjo('agudeza')"><span>Informe de agudeza visual</span></button>
        </div>
    </div>
    <div class="modal-footer">
        <button class="btn-secondary" type="button" onclick="modalImpresionOjo.close()">Cancelar</button>
    </div>
</dialog>

<dialog class="modal ojo-editor-modal" id="modalOjo">
    <form id="frmOjo" class="modal-form">
        <div class="modal-header">
            <div><span class="eyebrow">Resultados oftalmológicos</span><h2 id="ojoPostulanteTitulo">Editar estudio</h2></div>
            <button class="icon-button" type="button" onclick="modalOjo.close()" aria-label="Cerrar">×</button>
        </div>
        <div class="modal-body">
            <div class="ojo-editor">
                <section class="ojo-editor-section">
                    <h3>OFTALMO CERT</h3>
                    <div class="campo"><label for="ojoCertificacionIntroduccion">Introducción</label><textarea class="ojo-texto-largo" id="ojoCertificacionIntroduccion" maxlength="4000" required></textarea></div>
                    <div class="campo" style="margin-top:13px"><label for="ojoCertificacionConclusion">Conclusión</label><textarea class="ojo-texto-largo" id="ojoCertificacionConclusion" maxlength="4000" required></textarea></div>
                </section>
                <section class="ojo-editor-section">
                    <h3>Informe de agudeza visual</h3>
                    <div class="campo"><label for="ojoAntecedentes">Antecedentes</label><textarea id="ojoAntecedentes" maxlength="4000" required></textarea></div>
                    <div class="ojo-editor-grid" style="margin-top:13px">
                        <div class="campo"><label for="ojoVisionLejanaOd">Visión lejana O.D.</label><input id="ojoVisionLejanaOd" maxlength="100" required></div>
                        <div class="campo"><label for="ojoVisionLejanaOi">Visión lejana O.I.</label><input id="ojoVisionLejanaOi" maxlength="100" required></div>
                        <div class="campo"><label for="ojoVisionCercanaOd">Visión cercana O.D.</label><input id="ojoVisionCercanaOd" maxlength="100" required></div>
                        <div class="campo"><label for="ojoVisionCercanaOi">Visión cercana O.I.</label><input id="ojoVisionCercanaOi" maxlength="100" required></div>
                        <div class="campo"><label for="ojoPresionOd">Presión ocular O.D. (mmHg)</label><input type="number" id="ojoPresionOd" min="1" max="99" required></div>
                        <div class="campo"><label for="ojoPresionOi">Presión ocular O.I. (mmHg)</label><input type="number" id="ojoPresionOi" min="1" max="99" required></div>
                    </div>
                    <div class="campo" style="margin-top:13px"><label for="ojoReferencias">Referencias</label><textarea id="ojoReferencias" maxlength="4000" required></textarea></div>
                    <div class="ojo-editor-grid" style="margin-top:13px">
                        <div class="campo"><label for="ojoTestColores">Test de colores</label><input id="ojoTestColores" maxlength="4000" required></div>
                        <div class="campo"><label for="ojoFondoOjo">Fondo de ojo</label><input id="ojoFondoOjo" maxlength="4000" required></div>
                        <div class="campo"><label for="ojoConvergencia">Punto próximo de convergencia</label><input id="ojoConvergencia" maxlength="4000" required></div>
                    </div>
                    <div class="campo" style="margin-top:13px"><label for="ojoDiagnostico">Diagnóstico</label><textarea id="ojoDiagnostico" maxlength="4000" required></textarea></div>
                    <div class="campo" style="margin-top:13px"><label for="ojoDiagnosticoFinal">Diagnóstico final</label><textarea id="ojoDiagnosticoFinal" maxlength="4000" required></textarea></div>
                </section>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" type="button" onclick="modalOjo.close()">Cancelar</button>
            <button type="submit">Guardar resultados</button>
        </div>
    </form>
</dialog>

<script>
const puedeEditarOjo = <?= $puedeEditarOjo ? 'true' : 'false' ?>;
let pacientesOjo = [];
let postulanteImpresionOjo = null;
let postulanteOjoActual = null;
let resultadosGuardadosOjo = new Set();

async function iniciarOjo() {
    try {
        const escuelas = await Salus.json('backend/designacionesDAO.php?q=listar');
        f_designacion.innerHTML = '<option value="">Todas las escuelas</option>' + escuelas.map(escuela =>
            `<option value="${Number(escuela.id_escuela)}">${Salus.escape(escuela.nombre)}</option>`
        ).join('');
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

async function buscarOjo() {
    const params = new URLSearchParams({q:'buscar', texto:txtBuscar.value, designacion:f_designacion.value, fecha:f_fecha.value, orden:'orden_dia'});
    try {
        pacientesOjo = await Salus.json('backend/postulantesDAO.php?' + params);
        await cargarEstadosOjo();
        renderOjo();
    } catch (error) {
        pacientesOjo = [];
        tabla.innerHTML = '<tr><td colspan="6" class="empty-state">No fue posible cargar los resultados.</td></tr>';
        Salus.toast(error.message, 'error');
    }
}

async function cargarEstadosOjo() {
    resultadosGuardadosOjo = new Set();
    if (!pacientesOjo.length) return;
    const params = new URLSearchParams({q:'estados'});
    pacientesOjo.forEach(paciente => params.append('ids[]', paciente.id_postulante));
    const respuesta = await Salus.json('backend/informesOjoDAO.php?' + params);
    resultadosGuardadosOjo = new Set((respuesta.guardados || []).map(Number));
}

function renderOjo() {
    resumen.textContent = `${pacientesOjo.length} postulante(s) encontrado(s)`;
    if (!pacientesOjo.length) {
        tabla.innerHTML = '<tr><td colspan="6" class="empty-state">No hay coincidencias para esos filtros.</td></tr>';
        return;
    }
    tabla.innerHTML = pacientesOjo.map(paciente => {
        const id = Number(paciente.id_postulante);
        const estado = resultadosGuardadosOjo.has(id)
            ? '<span class="badge badge-success ojo-estado">Guardado</span>'
            : '<span class="help-text ojo-estado">Predeterminado</span>';
        const editar = puedeEditarOjo
            ? `<button class="btn-small btn-secondary" type="button" onclick="editarOjo(${id})">Editar resultados</button>`
            : '';
        return `<tr>
            <td><strong>${Salus.escape(Salus.ordenNombre(paciente))}</strong><br><small>${Salus.escape(paciente.codigo_informe || '')}</small></td>
            <td>${Salus.escape(Salus.cedula(paciente.ci))}</td>
            <td>${Salus.escape(paciente.edad)} años<br><small>${Salus.escape(paciente.sexo)}</small></td>
            <td>${Salus.escape(paciente.escuela || '—')}</td>
            <td>${estado}</td>
            <td><div class="table-actions">${editar}<button class="btn-small btn-secondary btn-print" type="button" onclick="abrirImpresionOjo(${id})">Imprimir individualmente</button></div></td>
        </tr>`;
    }).join('');
}

async function editarOjo(id) {
    if (!puedeEditarOjo) return;
    const paciente = pacientesOjo.find(item => Number(item.id_postulante) === Number(id));
    if (!paciente) return;
    try {
        const detalle = await Salus.json('backend/informesOjoDAO.php?' + new URLSearchParams({q:'detalle', id_postulante:id}));
        postulanteOjoActual = Number(id);
        resultadosGuardadosOjo.add(postulanteOjoActual);
        ojoPostulanteTitulo.textContent = Salus.ordenNombre(paciente);
        const r = detalle.resultados || {};
        ojoCertificacionIntroduccion.value = r.certificacion_introduccion || '';
        ojoCertificacionConclusion.value = r.certificacion_conclusion || '';
        ojoAntecedentes.value = r.antecedentes || '';
        ojoVisionLejanaOd.value = r.vision_lejana_od || '';
        ojoVisionLejanaOi.value = r.vision_lejana_oi || '';
        ojoVisionCercanaOd.value = r.vision_cercana_od || '';
        ojoVisionCercanaOi.value = r.vision_cercana_oi || '';
        ojoPresionOd.value = r.presion_od || '';
        ojoPresionOi.value = r.presion_oi || '';
        ojoReferencias.value = r.referencias || '';
        ojoTestColores.value = r.test_colores || '';
        ojoFondoOjo.value = r.fondo_ojo || '';
        ojoConvergencia.value = r.convergencia || '';
        ojoDiagnostico.value = r.diagnostico || '';
        ojoDiagnosticoFinal.value = r.diagnostico_final || '';
        modalOjo.showModal();
        ojoCertificacionIntroduccion.focus();
        renderOjo();
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

frmOjo.addEventListener('submit', async event => {
    event.preventDefault();
    if (!postulanteOjoActual) return;
    try {
        await Salus.json('backend/informesOjoDAO.php?q=guardar', {
            method:'POST',
            body:Salus.form({
                id_postulante:postulanteOjoActual,
                certificacion_introduccion:ojoCertificacionIntroduccion.value,
                certificacion_conclusion:ojoCertificacionConclusion.value,
                antecedentes:ojoAntecedentes.value,
                vision_lejana_od:ojoVisionLejanaOd.value,
                vision_lejana_oi:ojoVisionLejanaOi.value,
                vision_cercana_od:ojoVisionCercanaOd.value,
                vision_cercana_oi:ojoVisionCercanaOi.value,
                presion_od:ojoPresionOd.value,
                presion_oi:ojoPresionOi.value,
                referencias:ojoReferencias.value,
                test_colores:ojoTestColores.value,
                fondo_ojo:ojoFondoOjo.value,
                convergencia:ojoConvergencia.value,
                diagnostico:ojoDiagnostico.value,
                diagnostico_final:ojoDiagnosticoFinal.value
            })
        });
        resultadosGuardadosOjo.add(postulanteOjoActual);
        modalOjo.close();
        renderOjo();
        Salus.toast('Resultados oftalmológicos guardados.');
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
});

function abrirImpresionOjo(id) {
    const paciente = pacientesOjo.find(item => Number(item.id_postulante) === Number(id));
    if (!paciente) return;
    postulanteImpresionOjo = Number(id);
    impresionPostulanteOjo.textContent = Salus.ordenNombre(paciente);
    modalImpresionOjo.showModal();
}

function seleccionarDocumentoOjo(tipo) {
    if (!postulanteImpresionOjo) return;
    modalImpresionOjo.close();
    enviarInformeOjo(tipo, [postulanteImpresionOjo]);
}

function enviarInformeOjo(tipo, ids) {
    if (!ids.length) {
        Salus.toast('No hay postulantes para imprimir.', 'error');
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'reportes/informe_ojo.php';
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

function imprimirTodosOjo(tipo) {
    enviarInformeOjo(tipo, pacientesOjo.map(paciente => Number(paciente.id_postulante)));
}

Salus.filtrosAutomaticos([txtBuscar, f_designacion, f_fecha], buscarOjo);
iniciarOjo().then(buscarOjo);
</script>
<?php include 'footer.php'; ?>
