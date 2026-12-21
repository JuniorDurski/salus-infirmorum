<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'reportes.cardio.imprimir');
$puedeEditarCardio = tienePermiso($usuarioAutenticado, 'reportes.cardio.editar');
$tituloPagina = 'Informe CARDIO';
include 'menu.php';
?>

<style>
.cardio-editor { display: grid; gap: 15px; }
.cardio-editor .campo { margin: 0; }
.cardio-editor textarea { min-height: 95px; }
.cardio-parametros { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); }
.cardio-parametros small { color: var(--muted, #64748b); }
.cardio-modal { width: min(760px, calc(100vw - 30px)); max-height: 92vh; }
.cardio-modal.ergometria { width: min(1180px, calc(100vw - 30px)); }
.cardio-selection-modal { width: min(540px, calc(100vw - 30px)); }
.cardio-study-options { display: grid; gap: 10px; }
.cardio-study-options button { text-align: left; width: 100%; justify-content: space-between; }
.cardio-estado { font-size: .72rem; }
.cardio-editor-acciones { align-items: center; display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; }
.cardio-editor-acciones > span { display: flex; flex-wrap: wrap; gap: 8px; }
.cardio-footer { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; }
.cardio-footer > span { display: flex; flex-wrap: wrap; gap: 8px; }
.ergo-seccion { border: 1px solid var(--border); border-radius: 12px; display: grid; gap: 10px; padding: 12px 14px; }
.ergo-seccion h3 { font-size: .95rem; margin: 0; }
.ergo-seccion small { color: var(--muted, #64748b); }
.ergo-grilla { display: grid; gap: 10px; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); }
.ergo-tabla { border-collapse: collapse; width: 100%; }
.ergo-tabla th { font-size: .72rem; padding: 2px 3px; text-align: left; white-space: nowrap; }
.ergo-tabla td { padding: 2px; }
.ergo-tabla input { font-size: .8rem; min-width: 0; padding: 4px 5px; width: 100%; }
.ergo-tabla .ergo-col-etapa { min-width: 95px; }
.ergo-tabla .ergo-col-comentario { min-width: 140px; }
.ergo-tabla .ergo-col-fija { color: var(--muted, #64748b); font-size: .78rem; white-space: nowrap; }
.eco-calculado { background: var(--surface-2); border: 1px solid var(--border); border-radius: 8px; font-weight: 600; min-height: 34px; padding: 7px 10px; }
.cardio-image-agregar { align-items: center; border: 1px dashed var(--border); border-radius: 12px; display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; margin-bottom: 14px; padding: 12px 14px; }
.cardio-image-editor { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); }
.cardio-image-vacio { color: var(--muted, #64748b); grid-column: 1 / -1; margin: 0; padding: 18px; text-align: center; }
.cardio-image-slot { border: 1px solid var(--border); border-radius: 12px; display: grid; gap: 8px; padding: 10px; }
.cardio-image-slot-cabecera { align-items: center; display: flex; gap: 6px; justify-content: space-between; }
.cardio-image-preview { background: #f8fafc; border: 1px solid var(--border); border-radius: 8px; cursor: zoom-in; display: block; height: 160px; object-fit: contain; width: 100%; }
.cardio-image-acciones { display: flex; flex-wrap: wrap; gap: 6px; }
.cardio-image-acciones button { flex: 1 1 auto; }
.cardio-viewer { background: #0b0f14; border: 0; max-height: 96vh; max-width: 96vw; padding: 0; width: auto; }
.cardio-viewer::backdrop { background: rgba(0, 0, 0, .8); }
.cardio-viewer img { display: block; max-height: 90vh; max-width: 94vw; object-fit: contain; }
.cardio-viewer-close { position: absolute; right: 10px; top: 10px; }
/* En celulares las grillas de ergometría se deslizan de costado con las celdas legibles. */
@media (max-width: 820px) {
    .ergo-tabla { min-width: 980px; }
    .ergo-seccion { min-width: 0; grid-template-columns: minmax(0, 1fr); }
    .cardio-editor { grid-template-columns: minmax(0, 1fr); }
}
</style>

<div class="page-header">
    <div>
        <span class="eyebrow">Postulantes · Documentos</span>
        <h1>Informe CARDIO</h1>
        <p>Busque los postulantes, elija el estudio al imprimir o editar y genere sus informes.</p>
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
            <span id="botonesImpresionCardio"></span>
        </div>
    </div>
    <div class="table-wrap"><table class="data-table tabla-movil">
        <thead><tr><th>Postulante</th><th>Documento</th><th>Edad / sexo</th><th>Escuela</th><th data-etiqueta="Estudios editados" title="Estudios con resultados editados y guardados">Editados</th><th></th></tr></thead>
        <tbody id="tabla"><tr><td colspan="6" class="empty-state">No se realizó ninguna búsqueda.</td></tr></tbody>
    </table></div>
</section>

<dialog class="modal cardio-selection-modal" id="modalSeleccionCardio">
    <div class="modal-header">
        <div><span class="eyebrow" id="seleccionAccionCardio">Informe CARDIO</span><h2 id="seleccionPostulanteCardio">Seleccionar estudio</h2></div>
        <button class="icon-button" type="button" onclick="modalSeleccionCardio.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <p class="help-text" style="margin-top:0">Seleccione el estudio que desea utilizar.</p>
        <div class="cardio-study-options" id="seleccionEstudiosCardio"></div>
    </div>
    <div class="modal-footer">
        <button class="btn-secondary" type="button" onclick="modalSeleccionCardio.close()">Cancelar</button>
    </div>
</dialog>

<dialog class="modal cardio-modal" id="modalCardio">
    <form id="frmCardio" class="modal-form">
        <div class="modal-header">
            <div><span class="eyebrow" id="cardioEstudioTitulo">Informe CARDIO</span><h2 id="cardioPostulanteTitulo">Editar resultado</h2></div>
            <button class="icon-button" type="button" onclick="modalCardio.close()" aria-label="Cerrar">×</button>
        </div>
        <div class="modal-body"><div class="cardio-editor">
            <div class="cardio-editor-acciones">
                <span id="cardioEstadoGuardado"></span>
                <span>
                    <button type="button" class="btn-small btn-secondary" id="cardioRecalcular" onclick="recalcularResumenErgo()" title="Vuelve a calcular el cuadro Resultados a partir de la tabla de etapas">Recalcular resultados</button>
                    <button type="button" class="btn-small btn-secondary" id="cardioGenerar" onclick="generarValoresCardio()" title="Reemplaza los valores por otros al azar dentro del rango normal">Generar otros valores</button>
                </span>
            </div>
            <div class="cardio-editor" id="cardioContenido"></div>
            <div class="campo"><label for="cardioConclusion">Conclusiones</label><textarea id="cardioConclusion" maxlength="5000"></textarea></div>
        </div></div>
        <div class="modal-footer cardio-footer">
            <button class="btn-small btn-danger" type="button" id="cardioRestablecer" onclick="restablecerCardio()" title="Borra lo editado y vuelve a los valores automáticos">Restablecer automáticos</button>
            <span>
                <button class="btn-secondary" type="button" onclick="modalCardio.close()">Cancelar</button>
                <button type="submit">Guardar resultado</button>
            </span>
        </div>
    </form>
</dialog>

<dialog class="cardio-viewer" id="visorImagenCardio" onclick="if (event.target === this) this.close()">
    <button class="icon-button cardio-viewer-close" type="button" onclick="visorImagenCardio.close()" aria-label="Cerrar">×</button>
    <img id="visorImagenCardioImg" alt="Imagen ampliada">
</dialog>

<dialog class="modal cardio-modal" id="modalImagenesCardio">
    <form id="frmImagenesCardio" class="modal-form">
        <div class="modal-header">
            <div><span class="eyebrow" id="imagenesEstudioCardio">Imágenes</span><h2 id="imagenesPostulanteCardio">Imágenes</h2></div>
            <button class="icon-button" type="button" onclick="modalImagenesCardio.close()" aria-label="Cerrar">×</button>
        </div>
        <div class="modal-body">
            <p class="help-text" style="margin-top:0">JPG, PNG o WEBP, máximo 15 MB cada una. Cada imagen (por ejemplo, las hojas de trazados del equipo)
                se imprime en una hoja propia al final del informe, en el orden de la lista.</p>
            <div class="cardio-image-agregar">
                <span><strong>Agregar imágenes</strong><br><small>Puede elegir varias a la vez. Se suben al guardar.</small></span>
                <input type="file" id="cardioImagenesNuevas" accept="image/jpeg,image/png,image/webp" multiple>
            </div>
            <div class="cardio-image-editor" id="cardioImagenesSlots"></div>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" type="button" onclick="modalImagenesCardio.close()">Cancelar</button>
            <button type="submit">Guardar imágenes</button>
        </div>
    </form>
</dialog>

<script>
const puedeEditarCardio = <?= $puedeEditarCardio ? 'true' : 'false' ?>;
let pacientesCardio = [];
let guardadosCardio = {}; // id_postulante -> Set de estudios con resultados guardados
let imagenesCardio = {};  // id_postulante -> Set de estudios con imágenes
let plantillasCardio = [];
let detalleCardioActual = null;
let postulanteCardioActual = null;
let estudioCardioActual = '';
let accionCardioActual = '';

async function iniciarCardio() {
    try {
        const [escuelas, respuestaPlantillas] = await Promise.all([
            Salus.json('backend/designacionesDAO.php?q=listar'),
            Salus.json('backend/informesCardioDAO.php?q=plantillas')
        ]);
        f_designacion.innerHTML = '<option value="">Todas las escuelas</option>' + escuelas.map(escuela =>
            `<option value="${Number(escuela.id_escuela)}">${Salus.escape(escuela.nombre)}</option>`
        ).join('');
        plantillasCardio = respuestaPlantillas.plantillas || [];
        botonesImpresionCardio.innerHTML = plantillasCardio.map(plantilla =>
            `<button type="button" class="btn-secondary btn-small btn-print" data-cardio-masivo="${Salus.escape(plantilla.codigo)}">${Salus.escape(plantilla.nombre)}</button>`
        ).join(' ');
        botonesImpresionCardio.querySelectorAll('[data-cardio-masivo]').forEach(boton => {
            boton.addEventListener('click', () => imprimirTodosCardio(boton.dataset.cardioMasivo));
        });
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

async function buscar() {
    const params = new URLSearchParams({q:'buscar', texto:txtBuscar.value, designacion:f_designacion.value, fecha:f_fecha.value, orden:'orden_dia'});
    try {
        pacientesCardio = await Salus.json('backend/postulantesDAO.php?' + params);
        await cargarEstadoCardio();
        renderCardio();
    } catch (error) {
        pacientesCardio = [];
        tabla.innerHTML = '<tr><td colspan="6" class="empty-state">No fue posible cargar los resultados.</td></tr>';
        Salus.toast(error.message, 'error');
    }
}

async function cargarEstadoCardio() {
    guardadosCardio = {};
    imagenesCardio = {};
    if (!pacientesCardio.length) return;
    const params = new URLSearchParams({q:'estado'});
    pacientesCardio.forEach(paciente => params.append('ids[]', paciente.id_postulante));
    try {
        const respuesta = await Salus.json('backend/informesCardioDAO.php?' + params);
        Object.entries(respuesta.guardados || {}).forEach(([id, codigos]) => { guardadosCardio[id] = new Set(codigos); });
        Object.entries(respuesta.imagenes || {}).forEach(([id, codigos]) => { imagenesCardio[id] = new Set(codigos); });
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

function estaGuardadoCardio(id, codigo) {
    return Boolean(guardadosCardio[String(Number(id))]?.has(codigo));
}

function tieneImagenesCardio(id, codigo) {
    return Boolean(imagenesCardio[String(Number(id))]?.has(codigo));
}

function estudiosCompatiblesCardio(paciente) {
    const sexo = String(paciente.sexo || '').toUpperCase();
    return plantillasCardio.filter(plantilla => !plantilla.sexo || plantilla.sexo === sexo);
}

function cantidadGuardadosCardio(paciente) {
    const estudios = estudiosCompatiblesCardio(paciente);
    const editados = estudios.filter(plantilla => estaGuardadoCardio(paciente.id_postulante, plantilla.codigo)).length;
    const clase = editados === estudios.length ? 'badge-success' : editados > 0 ? 'badge-warn' : 'badge-muted';
    return `<span class="badge ${clase}" title="Sin editar se imprimen los valores automáticos">${editados}/${estudios.length}</span>`;
}

function renderCardio() {
    resumen.textContent = `${pacientesCardio.length} postulante(s) encontrado(s)`;
    if (!pacientesCardio.length) {
        tabla.innerHTML = '<tr><td colspan="6" class="empty-state">No hay coincidencias para esos filtros.</td></tr>';
        return;
    }
    const conImagenes = plantillasCardio.some(plantilla => plantilla.imagenes);
    tabla.innerHTML = pacientesCardio.map(paciente => {
        const id = Number(paciente.id_postulante);
        const editar = puedeEditarCardio
            ? `<button class="btn-small btn-secondary" type="button" onclick="abrirSeleccionCardio(${id}, 'editar')">Editar resultado</button>`
              + (conImagenes ? `<button class="btn-small btn-secondary" type="button" onclick="abrirSeleccionCardio(${id}, 'imagenes')">Imágenes</button>` : '')
            : '';
        return `<tr>
            <td><strong>${Salus.escape(Salus.ordenNombre(paciente))}</strong><br><small>${Salus.escape(paciente.codigo_informe || '')}</small></td>
            <td>${Salus.escape(Salus.cedula(paciente.ci))}</td>
            <td>${Salus.escape(paciente.edad)} años<br><small>${Salus.escape(paciente.sexo)}</small></td>
            <td>${Salus.escape(paciente.escuela || '—')}</td>
            <td>${cantidadGuardadosCardio(paciente)}</td>
            <td><div class="table-actions">${editar}<button class="btn-small btn-secondary btn-print" type="button" onclick="abrirSeleccionCardio(${id}, 'imprimir')"><span>Imprimir<span class="solo-pc"> individualmente</span></span></button></div></td>
        </tr>`;
    }).join('');
}

function abrirSeleccionCardio(id, accion) {
    if ((accion === 'editar' || accion === 'imagenes') && !puedeEditarCardio) return;
    const paciente = pacientesCardio.find(item => Number(item.id_postulante) === Number(id));
    if (!paciente) return;
    let estudios = estudiosCompatiblesCardio(paciente);
    if (accion === 'imagenes') estudios = estudios.filter(plantilla => plantilla.imagenes);
    postulanteCardioActual = Number(id);
    accionCardioActual = accion;
    // Con un único estudio no hace falta preguntar.
    if (estudios.length === 1) {
        seleccionarEstudioCardio(estudios[0].codigo);
        return;
    }
    seleccionAccionCardio.textContent = {editar: 'Editar resultado CARDIO', imagenes: 'Imágenes del informe CARDIO'}[accion] || 'Imprimir informe CARDIO';
    seleccionPostulanteCardio.textContent = Salus.ordenNombre(paciente);
    seleccionEstudiosCardio.innerHTML = estudios.map(plantilla => {
        const estado = accion === 'imagenes'
            ? (tieneImagenesCardio(id, plantilla.codigo) ? '<span class="badge badge-success cardio-estado">Con imágenes</span>' : '<span class="badge badge-muted cardio-estado">Sin imágenes</span>')
            : (estaGuardadoCardio(id, plantilla.codigo) ? '<span class="badge badge-success cardio-estado">Editado</span>' : '<span class="badge badge-muted cardio-estado">Automático</span>');
        return `<button type="button" class="btn-secondary" data-cardio-estudio="${Salus.escape(plantilla.codigo)}"><span>${Salus.escape(plantilla.nombre)}</span>${estado}</button>`;
    }).join('');
    seleccionEstudiosCardio.querySelectorAll('[data-cardio-estudio]').forEach(boton => {
        boton.addEventListener('click', () => seleccionarEstudioCardio(boton.dataset.cardioEstudio));
    });
    modalSeleccionCardio.showModal();
}

function seleccionarEstudioCardio(codigo) {
    const id = postulanteCardioActual;
    const accion = accionCardioActual;
    if (modalSeleccionCardio.open) modalSeleccionCardio.close();
    if (accion === 'editar') editarCardio(id, codigo);
    else if (accion === 'imagenes') abrirImagenesCardio(id, codigo);
    else enviarInformeCardio([id], codigo);
}

async function editarCardio(id, codigo) {
    if (!puedeEditarCardio) return;
    const paciente = pacientesCardio.find(item => Number(item.id_postulante) === Number(id));
    if (!paciente) return;
    const params = new URLSearchParams({q:'detalle', estudio:codigo, id_postulante:id});
    try {
        const detalle = await Salus.json('backend/informesCardioDAO.php?' + params);
        detalleCardioActual = detalle;
        postulanteCardioActual = Number(id);
        estudioCardioActual = codigo;
        const ergometria = detalle.plantilla.tipo === 'ergometria';
        modalCardio.classList.toggle('ergometria', ergometria);
        cardioEstudioTitulo.textContent = detalle.plantilla.nombre;
        cardioPostulanteTitulo.textContent = Salus.ordenNombre(paciente);
        cardioEstadoGuardado.innerHTML = detalle.guardado
            ? '<span class="badge badge-success">Editado</span>'
            : '<span class="badge badge-muted">Valores automáticos (sin guardar)</span>';
        cardioRestablecer.hidden = !detalle.guardado;
        cardioRecalcular.hidden = !ergometria;
        const ecocardio = detalle.plantilla.tipo === 'ecocardio';
        cardioGenerar.hidden = !ergometria && !ecocardio && !(detalle.plantilla.campos || []).some(campo => campo.rango);
        if (ergometria) renderEditorErgo(detalle.resultado);
        else if (ecocardio) renderEditorEco(detalle.resultado);
        else renderEditorParametros(detalle.resultado);
        cardioConclusion.value = detalle.resultado.conclusion || '';
        modalCardio.showModal();
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

// ---- Estudios con lista de parámetros (electrocardiograma) ----
function renderEditorParametros(resultado) {
    cardioContenido.innerHTML = '<div class="cardio-parametros">' + detalleCardioActual.plantilla.campos.map(campo => {
        const rango = campo.rango ? `<small>Normal: ${campo.rango[0]} – ${campo.rango[1]} ${Salus.escape(campo.unidad)}</small>` : '';
        return `<div class="campo">
            <label>${Salus.escape(campo.etiqueta)}</label>
            <input data-cardio-campo="${Salus.escape(campo.clave)}" maxlength="500" value="${Salus.escape(resultado.campos[campo.clave] || '')}">
            ${rango}
        </div>`;
    }).join('') + '</div>';
}

function generarValoresParametros() {
    detalleCardioActual.plantilla.campos.forEach(campo => {
        if (!campo.rango) return;
        const [minimo, maximo] = campo.rango;
        const valor = minimo + Math.floor(Math.random() * (maximo - minimo + 1));
        const control = cardioContenido.querySelector(`[data-cardio-campo="${CSS.escape(campo.clave)}"]`);
        if (control) control.value = `${valor} ${campo.unidad}`.trim();
    });
}

function leerParametros() {
    const campos = {};
    cardioContenido.querySelectorAll('[data-cardio-campo]').forEach(control => { campos[control.dataset.cardioCampo] = control.value; });
    return {campos};
}

// ---- Ecocardiograma Doppler: campos medidos editables y derivados calculados ----
function renderEditorEco(resultado) {
    const estructura = detalleCardioActual.plantilla.estructura;
    const seccion = (codigo, titulo, ayuda) => `<div class="ergo-seccion"><h3>${titulo}</h3>${ayuda ? `<small>${ayuda}</small>` : ''}
        <div class="ergo-grilla">${estructura.campos.filter(campo => campo.seccion === codigo).map(campo => `<div class="campo">
            <label>${Salus.escape(campo.etiqueta)}${campo.unidad ? ` (${Salus.escape(campo.unidad)})` : ''}</label>
            <input data-eco-campo="${Salus.escape(campo.clave)}" maxlength="300" value="${Salus.escape(resultado.campos[campo.clave] ?? '')}">
            ${campo.ayuda ? `<small>${Salus.escape(campo.ayuda)}</small>` : ''}
        </div>`).join('')}</div></div>`;
    const calculados = estructura.calculados.map(campo => `<div class="campo"><label>${Salus.escape(campo.etiqueta)}</label>
        <div class="eco-calculado" data-eco-calculado="${Salus.escape(campo.clave)}"></div>
        ${campo.ayuda ? `<small>${Salus.escape(campo.ayuda)}</small>` : ''}</div>`).join('');
    cardioContenido.innerHTML = seccion('datos', 'Datos del estudio', 'Nombre, fecha, edad y documento salen del registro del postulante.')
        + seccion('dimensiones', 'Dimensiones', '')
        + seccion('doppler', 'Examen Doppler', '')
        + `<div class="ergo-seccion"><h3>Valores calculados</h3><small>Se calculan solos con las fórmulas del Excel a partir de los valores medidos.</small>
            <div class="ergo-grilla">${calculados}</div></div>`;
    actualizarCalculadosEco();
}

function leerEco() {
    const campos = {};
    cardioContenido.querySelectorAll('[data-eco-campo]').forEach(control => { campos[control.dataset.ecoCampo] = control.value; });
    return {campos};
}

// Igual que calcularEcocardio() en el servidor (fórmulas de doc/Modelo Ecocardio Dr. Meza.xls).
function calcularEco(campos) {
    const n = clave => { const m = String(campos[clave] || '').match(/-?\d+(?:[.,]\d+)?/); return m ? Number(m[0].replace(',', '.')) : null; };
    const coma = (valor, decimales) => valor.toFixed(decimales).replace('.', ',');
    const teichholz = mm => { const cm = mm / 10; return cm > 0 ? 7 / (cm + 2.4) * cm ** 3 : 0; };
    const altura = n('altura'), peso = n('peso'), d = n('vi_diastole'), s = n('vi_sistole');
    const tiv = n('tabique'), pp = n('pared_posterior'), e = n('onda_e'), a = n('onda_a');
    const sc = altura && peso ? peso ** 0.425 * altura ** 0.725 * 71.84 / 10000 : 0;
    const r = {};
    if (sc) r.superficie = coma(sc, 2);
    if (d) r.volumen_diastole = Math.round(teichholz(d)) + (sc ? ` · ${Math.round(teichholz(d) / sc)}` : '');
    if (s) r.volumen_sistole = Math.round(teichholz(s)) + (sc ? ` · ${Math.round(teichholz(s) / sc)}` : '');
    if (d && s !== null) {
        r.fraccion_acortamiento = Math.round((d - s) / d * 100) + '%';
        r.fraccion_eyeccion = Math.round((teichholz(d) - teichholz(s)) / teichholz(d) * 100) + '%';
    }
    if (d && pp !== null) r.espesor_relativo = coma(2 * pp / d, 2);
    if (d && tiv !== null && pp !== null) {
        const masa = 0.8 * 1.04 * (((d + tiv + pp) / 10) ** 3 - (d / 10) ** 3) + 0.6;
        r.masa = String(Math.round(masa));
        if (sc) r.indice_masa = String(Math.round(masa / sc));
    }
    if (e !== null && a) r.e_a = coma(e / a, 2);
    return r;
}

function actualizarCalculadosEco() {
    const valores = calcularEco(leerEco().campos);
    cardioContenido.querySelectorAll('[data-eco-calculado]').forEach(celda => { celda.textContent = valores[celda.dataset.ecoCalculado] || '—'; });
}

cardioContenido.addEventListener('input', event => {
    if (event.target.closest('[data-eco-campo]')) actualizarCalculadosEco();
});

// ---- Ergometría ----
function inputErgo(atributos, valor, clase = '') {
    return `<input ${atributos} class="${clase}" maxlength="300" value="${Salus.escape(valor ?? '')}">`;
}

function renderEditorErgo(resultado) {
    const estructura = detalleCardioActual.plantilla.estructura;
    const datos = estructura.datos.map(campo => `<div class="campo"><label>${Salus.escape(campo.etiqueta)}</label>
        ${inputErgo(`data-ergo-dato="${Salus.escape(campo.clave)}"`, resultado.datos[campo.clave])}</div>`).join('');
    const resumen = estructura.resumen.map(campo => `<div class="campo"><label>${Salus.escape(campo.etiqueta)}</label>
        ${inputErgo(`data-ergo-resumen="${Salus.escape(campo.clave)}"`, resultado.resumen[campo.clave])}</div>`).join('');
    const etapas = `<table class="ergo-tabla"><thead><tr>${estructura.columnas.map(c => `<th>${Salus.escape(c.etiqueta)}</th>`).join('')}</tr></thead>
        <tbody>${resultado.etapas.map((fila, i) => `<tr>${estructura.columnas.map(c =>
            `<td>${inputErgo(`data-ergo-etapa="${i}" data-columna="${Salus.escape(c.clave)}"`, fila[c.clave], 'ergo-col-' + c.clave)}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
    const tablaSt = (nombre, filas) => `<table class="ergo-tabla"><thead><tr><th>Etapa</th>${estructura.derivaciones.map(d => `<th>${Salus.escape(d)}</th>`).join('')}</tr></thead>
        <tbody>${filas.map((fila, i) => `<tr><td class="ergo-col-fija" data-ergo-st-etapa="${i}">${Salus.escape(resultado.etapas[i]?.etapa || '')}</td>${estructura.derivaciones.map((d, j) =>
            `<td>${inputErgo(`data-ergo-st="${nombre}" data-fila="${i}" data-col="${j}"`, fila[j])}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
    cardioContenido.innerHTML = `
        <div class="ergo-seccion"><h3>Datos del estudio</h3>
            <small>Paciente, fecha, sexo, edad y documento salen del registro del postulante. Si la fecha/hora de inicio queda vacía se imprime la fecha de registro.</small>
            <div class="ergo-grilla">${datos}</div></div>
        <div class="ergo-seccion"><h3>Resultados</h3>
            <small>Use “Recalcular resultados” después de cambiar la tabla de etapas.</small>
            <div class="ergo-grilla">${resumen}</div></div>
        <div class="ergo-seccion"><h3>Etapas</h3>
            <small>Una fila con todas las celdas vacías no se imprime. El FC de las tablas ST sale de esta tabla.</small>
            <div class="table-wrap">${etapas}</div></div>
        <div class="ergo-seccion"><h3>Nivel ST promedio (mm.)</h3><div class="table-wrap">${tablaSt('st_nivel', resultado.st_nivel)}</div></div>
        <div class="ergo-seccion"><h3>Pendiente ST promedio (mm/seg.)</h3><div class="table-wrap">${tablaSt('st_pendiente', resultado.st_pendiente)}</div></div>`;
}

// Mantiene el nombre de la etapa de las tablas ST al día con la tabla de etapas.
cardioContenido.addEventListener('input', event => {
    const control = event.target.closest('[data-ergo-etapa][data-columna="etapa"]');
    if (!control) return;
    cardioContenido.querySelectorAll(`[data-ergo-st-etapa="${control.dataset.ergoEtapa}"]`).forEach(celda => { celda.textContent = control.value; });
});

function leerErgo() {
    const resultado = {datos: {}, resumen: {}, etapas: [], st_nivel: [], st_pendiente: []};
    cardioContenido.querySelectorAll('[data-ergo-dato]').forEach(c => { resultado.datos[c.dataset.ergoDato] = c.value; });
    cardioContenido.querySelectorAll('[data-ergo-resumen]').forEach(c => { resultado.resumen[c.dataset.ergoResumen] = c.value; });
    cardioContenido.querySelectorAll('[data-ergo-etapa]').forEach(c => {
        const i = Number(c.dataset.ergoEtapa);
        (resultado.etapas[i] ||= {})[c.dataset.columna] = c.value;
    });
    cardioContenido.querySelectorAll('[data-ergo-st]').forEach(c => {
        const tabla = resultado[c.dataset.ergoSt];
        (tabla[Number(c.dataset.fila)] ||= [])[Number(c.dataset.col)] = c.value;
    });
    return resultado;
}

// Igual que calcularResumenErgometria() en el servidor.
function recalcularResumenErgo() {
    const numero = texto => { const m = String(texto || '').match(/-?\d+(?:[.,]\d+)?/); return m ? Number(m[0].replace(',', '.')) : 0; };
    const decimal = valor => (Math.round(valor * 10) / 10).toFixed(1).replace('.', ',');
    const {etapas} = leerErgo();
    const edad = Number(detalleCardioActual.paciente.edad) || 0;
    const fcMaxima = 220 - edad;
    const fcSubmaxima = Math.round(fcMaxima * 0.85);
    let fc = 0, pas = 0, pad = 0, mets = 0, doble = 0;
    etapas.forEach(etapa => {
        fc = Math.max(fc, numero(etapa.fc));
        mets = Math.max(mets, numero(etapa.mets));
        doble = Math.max(doble, numero(etapa.doble_producto));
        const [sistolica, diastolica] = String(etapa.presion || '').split('/');
        pas = Math.max(pas, numero(sistolica));
        pad = Math.max(pad, numero(diastolica));
    });
    const valores = {
        fc_prevista: `${fcMaxima} / ${fcSubmaxima} lpm`,
        fc_alcanzada: `${Math.round(fc)} lpm (${Math.round(fc * 100 / fcMaxima)}% / ${Math.round(fc * 100 / fcSubmaxima)}%)`,
        doble_producto: String(Math.round(doble)),
        pas_max: String(Math.round(pas)),
        pad_max: String(Math.round(pad)),
        mets_max: decimal(mets),
        vo2_max: decimal(mets * 3.5),
    };
    Object.entries(valores).forEach(([clave, valor]) => {
        const control = cardioContenido.querySelector(`[data-ergo-resumen="${clave}"]`);
        if (control) control.value = valor;
    });
    Salus.toast('Resultados recalculados desde las etapas.');
}

async function generarValoresCardio() {
    if (detalleCardioActual.plantilla.tipo === 'ecocardio') {
        try {
            const params = new URLSearchParams({q:'generar', estudio:estudioCardioActual, id_postulante:postulanteCardioActual});
            const {resultado} = await Salus.json('backend/informesCardioDAO.php?' + params);
            // Se conserva el motivo escrito; el resto se reemplaza por valores nuevos.
            const actual = leerEco().campos;
            renderEditorEco({...resultado, campos: {...resultado.campos, motivo: actual.motivo ?? resultado.campos.motivo}});
        } catch (error) {
            Salus.toast(error.message, 'error');
        }
        return;
    }
    if (detalleCardioActual.plantilla.tipo !== 'ergometria') {
        generarValoresParametros();
        return;
    }
    if (!confirm('¿Reemplazar etapas, resultados y tablas ST por otros valores al azar? Los datos del estudio y la conclusión se mantienen.')) return;
    try {
        const params = new URLSearchParams({q:'generar', estudio:estudioCardioActual, id_postulante:postulanteCardioActual});
        const {resultado} = await Salus.json('backend/informesCardioDAO.php?' + params);
        const actual = leerErgo();
        renderEditorErgo({...resultado, datos: actual.datos});
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

frmCardio.addEventListener('submit', async event => {
    event.preventDefault();
    if (!postulanteCardioActual || !estudioCardioActual) return;
    const tipo = detalleCardioActual.plantilla.tipo;
    const resultado = tipo === 'ergometria' ? leerErgo() : tipo === 'ecocardio' ? leerEco() : leerParametros();
    resultado.conclusion = cardioConclusion.value;
    try {
        await Salus.json('backend/informesCardioDAO.php?q=guardar', {
            method:'POST',
            body:Salus.form({id_postulante:postulanteCardioActual, estudio:estudioCardioActual, resultado:JSON.stringify(resultado)})
        });
        modalCardio.close();
        Salus.toast('Resultado guardado.');
        await cargarEstadoCardio();
        renderCardio();
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
});

async function restablecerCardio() {
    if (!postulanteCardioActual || !estudioCardioActual) return;
    if (!confirm('¿Borrar lo editado y volver a los valores automáticos?')) return;
    try {
        await Salus.json('backend/informesCardioDAO.php?q=restablecer', {
            method:'POST',
            body:Salus.form({id_postulante:postulanteCardioActual, estudio:estudioCardioActual})
        });
        modalCardio.close();
        Salus.toast('Se restablecieron los valores automáticos.');
        await cargarEstadoCardio();
        renderCardio();
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

// ---- Imágenes adjuntas (trazados): lista ordenada de guardadas ({ruta}) y nuevas ({archivo, url}) ----
const MAX_IMAGENES_CARDIO = 20;
let galeriaCardio = [];
let urlsTemporalesCardio = [];

async function abrirImagenesCardio(id, codigo) {
    const paciente = pacientesCardio.find(item => Number(item.id_postulante) === Number(id));
    if (!paciente) return;
    try {
        const detalle = await Salus.json('backend/informesCardioDAO.php?' + new URLSearchParams({q:'detalle', estudio:codigo, id_postulante:id}));
        liberarVistasCardio();
        postulanteCardioActual = Number(id);
        estudioCardioActual = codigo;
        imagenesEstudioCardio.textContent = 'Imágenes · ' + detalle.plantilla.nombre;
        imagenesPostulanteCardio.textContent = Salus.ordenNombre(paciente);
        galeriaCardio = (detalle.imagenes || []).map(ruta => ({ruta, url: ruta}));
        cardioImagenesNuevas.value = '';
        renderGaleriaCardio();
        modalImagenesCardio.showModal();
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

function renderGaleriaCardio() {
    if (!galeriaCardio.length) {
        cardioImagenesSlots.innerHTML = '<p class="cardio-image-vacio">Este estudio no tiene imágenes. Use “Agregar imágenes”.</p>';
        return;
    }
    cardioImagenesSlots.innerHTML = galeriaCardio.map((item, i) => `<div class="cardio-image-slot">
        <div class="cardio-image-slot-cabecera"><strong>Imagen ${i + 1}</strong>${item.archivo ? '<span class="badge">Nueva</span>' : ''}</div>
        <img class="cardio-image-preview" src="${Salus.escape(item.url)}" alt="Imagen ${i + 1}" title="Clic para ver en grande" data-cardio-ver="${i}">
        <div class="cardio-image-acciones">
            <button class="btn-small btn-secondary" type="button" data-cardio-mover="${i}" data-paso="-1" ${i === 0 ? 'disabled' : ''} aria-label="Mover antes">←</button>
            <button class="btn-small btn-secondary" type="button" data-cardio-mover="${i}" data-paso="1" ${i === galeriaCardio.length - 1 ? 'disabled' : ''} aria-label="Mover después">→</button>
            <button class="btn-small btn-danger" type="button" data-cardio-quitar="${i}">Quitar</button>
        </div>
    </div>`).join('');
}

cardioImagenesSlots.addEventListener('click', event => {
    const ver = event.target.closest('[data-cardio-ver]');
    if (ver) {
        visorImagenCardioImg.src = galeriaCardio[Number(ver.dataset.cardioVer)].url;
        visorImagenCardio.showModal();
        return;
    }
    const mover = event.target.closest('[data-cardio-mover]');
    if (mover) {
        const i = Number(mover.dataset.cardioMover);
        const j = i + Number(mover.dataset.paso);
        if (j < 0 || j >= galeriaCardio.length) return;
        [galeriaCardio[i], galeriaCardio[j]] = [galeriaCardio[j], galeriaCardio[i]];
        renderGaleriaCardio();
        return;
    }
    const quitar = event.target.closest('[data-cardio-quitar]');
    if (quitar) {
        galeriaCardio.splice(Number(quitar.dataset.cardioQuitar), 1);
        renderGaleriaCardio();
    }
});

cardioImagenesNuevas.addEventListener('change', () => {
    const archivos = Array.from(cardioImagenesNuevas.files || []);
    cardioImagenesNuevas.value = '';
    const pesados = archivos.filter(archivo => archivo.size > 15 * 1024 * 1024);
    if (pesados.length) Salus.toast(`Se omitieron ${pesados.length} imagen(es) de más de 15 MB.`, 'error');
    let validos = archivos.filter(archivo => archivo.size <= 15 * 1024 * 1024);
    const lugar = MAX_IMAGENES_CARDIO - galeriaCardio.length;
    if (validos.length > lugar) {
        Salus.toast(`Cada estudio admite como máximo ${MAX_IMAGENES_CARDIO} imágenes.`, 'error');
        validos = validos.slice(0, Math.max(0, lugar));
    }
    validos.forEach(archivo => {
        const url = URL.createObjectURL(archivo);
        urlsTemporalesCardio.push(url);
        galeriaCardio.push({archivo, url});
    });
    renderGaleriaCardio();
});

function liberarVistasCardio() {
    urlsTemporalesCardio.forEach(url => URL.revokeObjectURL(url));
    urlsTemporalesCardio = [];
}

frmImagenesCardio.addEventListener('submit', async event => {
    event.preventDefault();
    if (!postulanteCardioActual || !estudioCardioActual) return;
    const boton = frmImagenesCardio.querySelector('button[type="submit"]');
    const cuerpo = Salus.form({id_postulante:postulanteCardioActual, estudio:estudioCardioActual});
    let indiceNuevo = 0;
    const orden = galeriaCardio.map(item => {
        if (!item.archivo) return 'g:' + item.ruta;
        cuerpo.append('imagenes[]', item.archivo);
        return 'n:' + (indiceNuevo++);
    });
    cuerpo.append('orden', JSON.stringify(orden));
    boton.disabled = true;
    try {
        await Salus.json('backend/informesCardioDAO.php?q=imagenes', {method:'POST', body:cuerpo});
        modalImagenesCardio.close();
        Salus.toast('Imágenes guardadas.');
        await cargarEstadoCardio();
        renderCardio();
    } catch (error) {
        Salus.toast(error.message, 'error');
    } finally {
        boton.disabled = false;
    }
});
modalImagenesCardio.addEventListener('close', liberarVistasCardio);

// ---- Impresión ----
function enviarInformeCardio(ids, codigo) {
    if (!plantillasCardio.some(plantilla => plantilla.codigo === codigo)) {
        Salus.toast('Seleccione un estudio válido.', 'error');
        return;
    }
    if (!ids.length) {
        Salus.toast('No hay postulantes compatibles para imprimir.', 'error');
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'reportes/informe_cardio.php';
    form.target = '_blank';
    const estudio = document.createElement('input');
    estudio.type = 'hidden';
    estudio.name = 'estudio';
    estudio.value = codigo;
    form.appendChild(estudio);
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

function imprimirTodosCardio(codigo) {
    const compatibles = pacientesCardio.filter(paciente => estudiosCompatiblesCardio(paciente).some(item => item.codigo === codigo));
    enviarInformeCardio(compatibles.map(paciente => Number(paciente.id_postulante)), codigo);
}

Salus.filtrosAutomaticos([txtBuscar, f_designacion, f_fecha], buscar);
iniciarCardio().then(buscar);
</script>
<?php include 'footer.php'; ?>
