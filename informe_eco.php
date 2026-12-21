<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'reportes.eco.imprimir');
$puedeEditarEco = tienePermiso($usuarioAutenticado, 'reportes.eco.editar');
$tituloPagina = 'Informe ECO';
include 'menu.php';
?>

<style>
.eco-editor { display: grid; gap: 15px; }
.eco-editor .campo { margin: 0; }
.eco-editor textarea { min-height: 105px; }
.eco-editor .eco-introduccion textarea, .eco-editor .eco-conclusion textarea { min-height: 125px; }
.eco-medidas { border: 1px solid var(--border); border-radius: 12px; display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); margin: 0; padding: 10px 14px 14px; }
.eco-medidas legend { font-weight: 600; padding: 0 6px; }
.eco-medidas-campo { display: grid; gap: 10px; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); margin-top: 8px; }
.eco-ayuda { color: var(--muted, #64748b); display: block; font-size: .78rem; margin-top: 4px; }
.eco-aviso { background: var(--surface-2); border-radius: 10px; margin: 0; padding: 10px 12px; }
.eco-modal { width: min(880px, calc(100vw - 30px)); max-height: 92vh; }
.eco-selection-modal { width: min(540px, calc(100vw - 30px)); }
.eco-study-options { display: grid; gap: 10px; }
.eco-study-options button { text-align: left; width: 100%; justify-content: space-between; }
.eco-estado-imagen { font-size: .72rem; }
.eco-resultados-titulo { align-items: center; display: flex; flex-wrap: wrap; gap: 14px; }
.eco-image-agregar { align-items: center; border: 1px dashed var(--border); border-radius: 12px; display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; margin-bottom: 14px; padding: 12px 14px; }
.eco-image-agregar small { color: var(--muted, #64748b); }
.eco-image-editor { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); }
.eco-image-vacio { color: var(--muted, #64748b); grid-column: 1 / -1; margin: 0; padding: 18px; text-align: center; }
.eco-image-slot { border: 1px solid var(--border); border-radius: 12px; display: grid; gap: 8px; padding: 10px; }
.eco-image-slot-cabecera { align-items: center; display: flex; gap: 6px; justify-content: space-between; }
.eco-image-slot-cabecera .badge { font-size: .72rem; }
.eco-image-preview { background: #f8fafc; border: 1px solid var(--border); border-radius: 8px; cursor: zoom-in; display: block; height: 140px; object-fit: contain; width: 100%; }
.eco-image-acciones { display: flex; flex-wrap: wrap; gap: 6px; }
.eco-image-acciones button { flex: 1 1 auto; }
.eco-viewer { background: #0b0f14; border: 0; max-height: 96vh; max-width: 96vw; padding: 0; width: auto; }
.eco-viewer::backdrop { background: rgba(0, 0, 0, .8); }
.eco-viewer img { display: block; max-height: 90vh; max-width: 94vw; object-fit: contain; }
.eco-viewer-close { position: absolute; right: 10px; top: 10px; }
.eco-print-option { align-items: flex-start; border: 1px solid var(--border); border-radius: 12px; display: flex; gap: 10px; padding: 14px; }
.eco-print-option input { margin-top: 3px; }
.eco-lote-modal { width: min(1100px, calc(100vw - 30px)); max-height: 94vh; }
.eco-lote-tabla select { min-width: 260px; width: 100%; }
.eco-lote-tabla td { vertical-align: middle; }
.eco-lote-estudios { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 8px; }
.eco-lote-miniatura { display: grid; justify-items: center; gap: 4px; width: 104px; min-height: 0; padding: 4px; background: var(--surface); border: 1px solid var(--border); border-radius: 8px; color: var(--text); cursor: zoom-in; }
.eco-lote-imagen { display: grid; gap: 4px; justify-items: stretch; }
.eco-lote-imagen.descartada img { opacity: .3; }
.eco-lote-miniatura:hover { background: var(--surface-2); color: var(--text); border-color: var(--btn-bg); }
.eco-lote-miniatura img { display: block; width: 94px; height: 70px; object-fit: cover; border-radius: 5px; background: #000; }
.eco-lote-miniatura .badge { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .72rem; }
.eco-lote-resumen { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 12px; }
.eco-lote-fila-error { background: var(--danger-soft); }
.eco-lote-config { border: 1px solid var(--border); border-radius: 12px; margin-bottom: 14px; padding: 12px 14px; }
.eco-lote-config summary { cursor: pointer; font-weight: 700; }
.eco-lote-config[open] summary { margin-bottom: 12px; }
.eco-lote-config fieldset { border: 1px solid var(--border); border-radius: 10px; align-content: start; display: grid; gap: 8px; margin: 0; min-width: 0; padding: 8px 12px 12px; }
.eco-lote-config legend { font-weight: 600; padding: 0 6px; }
.eco-lote-config fieldset label { align-items: center; display: grid; gap: 8px; grid-template-columns: 104px minmax(0, 1fr); margin: 0; }
.eco-lote-config-pie { align-items: center; display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; margin-top: 12px; }
.eco-lote-config-pie .help-text { flex: 1 1 260px; margin: 0; }
.eco-lote-origenes { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); }
.eco-lote-origen { border: 1px solid var(--border); border-radius: 12px; display: grid; align-content: start; gap: 8px; padding: 14px; }
.eco-lote-origen small { color: var(--muted, #64748b); }
.eco-lote-soltar { border-style: dashed; transition: background .15s, border-color .15s; }
.eco-lote-soltar.arrastrando { background: var(--surface-2); border-color: var(--btn-bg); }
.eco-lote-carpetas-acciones { align-items: center; display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; }
.eco-lote-carpetas { display: grid; gap: 6px; list-style: none; margin: 0; max-height: 260px; overflow: auto; padding: 0; }
.eco-lote-carpetas li { align-items: center; background: var(--surface-2); border-radius: 8px; display: flex; gap: 8px; justify-content: space-between; padding: 5px 6px 5px 10px; }
.eco-lote-carpetas li label { align-items: center; cursor: pointer; display: flex; gap: 8px; min-width: 0; width: 100%; }
.eco-lote-carpetas li span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
@media (max-width: 820px) {
    .eco-lote-tabla select { min-width: 0; }
    .eco-lote-miniatura { width: 118px !important; }
    .eco-lote-miniatura .badge { max-width: 100%; font-size: .62rem; padding-inline: 4px; }
    table.eco-lote-tabla.tabla-movil tbody td.eco-lote-estudios { display: flex; }
    .eco-lote-estudios::before { flex: 1 1 100%; }
    .eco-lote-origenes { grid-template-columns: minmax(0, 1fr); }
}
</style>

<div class="page-header">
    <div>
        <span class="eyebrow">Postulantes · Documentos</span>
        <h1>Informe ECO</h1>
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
        <div class="eco-resultados-titulo">
            <div><h2>Resultados</h2><p class="help-text" id="resumen">Use los filtros para buscar postulantes.</p></div>
            <?php if ($puedeEditarEco): ?>
            <button type="button" class="btn-small btn-secondary btn-upload" onclick="abrirLoteEco()" title="Subir el comprimido (.zip, .rar, .7z…) del ecógrafo con una carpeta por postulante">Cargar comprimido</button>
            <?php endif; ?>
        </div>
        <div class="eco-print-actions acciones-impresion" data-menu-impresion="Imprimir todos">
            <span class="eco-print-label">Imprimir todos:</span>
            <span id="botonesImpresionEco"></span>
        </div>
    </div>
    <div class="table-wrap"><table class="data-table tabla-movil">
        <thead><tr><th>Postulante</th><th>Documento</th><th>Edad / sexo</th><th>Escuela</th><th data-etiqueta="Estudios con imagen" title="Estudios con al menos una imagen cargada">Cant.</th><th></th></tr></thead>
        <tbody id="tabla"><tr><td colspan="6" class="empty-state">No se realizó ninguna búsqueda.</td></tr></tbody>
    </table></div>
</section>

<dialog class="modal eco-selection-modal" id="modalSeleccionEco">
    <div class="modal-header">
        <div><span class="eyebrow" id="seleccionAccionEco">Informe ECO</span><h2 id="seleccionPostulanteEco">Seleccionar estudio</h2></div>
        <button class="icon-button" type="button" onclick="modalSeleccionEco.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <p class="help-text" style="margin-top:0">Seleccione el estudio que desea utilizar.</p>
        <div class="eco-study-options" id="seleccionEstudiosEco"></div>
    </div>
    <div class="modal-footer">
        <button class="btn-secondary" type="button" onclick="modalSeleccionEco.close()">Cancelar</button>
    </div>
</dialog>

<dialog class="modal eco-selection-modal" id="modalImpresionEco">
    <div class="modal-header">
        <div><span class="eyebrow">Opciones de impresión</span><h2 id="impresionEstudioEco">Informe ECO</h2></div>
        <button class="icon-button" type="button" onclick="modalImpresionEco.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <label class="eco-print-option">
            <input type="checkbox" id="ecoIncluirImagenes" checked>
            <span><strong>Incluir imágenes</strong><br><small>Agrega al PDF las imágenes guardadas en cada informe. Puede desmarcarlo para imprimir solamente el texto.</small></span>
        </label>
    </div>
    <div class="modal-footer">
        <button class="btn-secondary" type="button" onclick="modalImpresionEco.close()">Cancelar</button>
        <button type="button" class="btn-print" onclick="confirmarImpresionEco()">Imprimir</button>
    </div>
</dialog>

<dialog class="modal eco-modal" id="modalEco">
    <form id="frmEco" class="modal-form">
        <div class="modal-header">
            <div><span class="eyebrow" id="ecoEstudioTitulo">Informe ECO</span><h2 id="ecoPostulanteTitulo">Editar resultado</h2></div>
            <button class="icon-button" type="button" onclick="modalEco.close()" aria-label="Cerrar">×</button>
        </div>
        <div class="modal-body"><div class="eco-editor" id="ecoCampos"></div></div>
        <div class="modal-footer">
            <button class="btn-secondary" type="button" onclick="modalEco.close()">Cancelar</button>
            <button type="submit">Guardar resultado</button>
        </div>
    </form>
</dialog>

<dialog class="eco-viewer" id="visorImagenEco" onclick="if (event.target === this) this.close()">
    <button class="icon-button eco-viewer-close" type="button" onclick="visorImagenEco.close()" aria-label="Cerrar">×</button>
    <img id="visorImagenEcoImg" alt="Imagen ampliada">
</dialog>

<dialog class="modal eco-modal" id="modalImagenesEco">
    <form id="frmImagenesEco" class="modal-form">
        <div class="modal-header">
            <div><span class="eyebrow" id="imagenesEstudioTitulo">Imágenes ECO</span><h2 id="imagenesPostulanteTitulo">Imágenes</h2></div>
            <button class="icon-button" type="button" onclick="modalImagenesEco.close()" aria-label="Cerrar">×</button>
        </div>
        <div class="modal-body">
            <p class="help-text" style="margin-top:0">JPG, PNG o WEBP, máximo 15 MB cada una. Las dos primeras van en la hoja del informe, debajo del sello;
                las demás se imprimen en hojas de continuación con el encabezado del paciente. Use las flechas para cambiar el orden.</p>
            <div class="eco-image-agregar">
                <span><strong>Agregar imágenes</strong><br><small>Puede elegir varias a la vez. Se suben al guardar.</small></span>
                <input type="file" id="ecoImagenesNuevas" accept="image/jpeg,image/png,image/webp" multiple>
            </div>
            <div class="eco-image-editor" id="ecoImagenesSlots"></div>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" type="button" onclick="modalImagenesEco.close()">Cancelar</button>
            <button type="submit">Guardar imágenes</button>
        </div>
    </form>
</dialog>

<?php if ($puedeEditarEco): ?>
<dialog class="modal eco-lote-modal" id="modalLoteEco">
    <div class="modal-header">
        <div><span class="eyebrow">Imágenes ECO</span><h2>Cargar comprimido</h2></div>
        <button class="icon-button" type="button" onclick="modalLoteEco.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <details class="eco-lote-config" id="loteEcoConfig">
            <summary>Imagen de cada estudio, por escuela</summary>
            <p class="help-text" style="margin-top:0">Elija qué número de imagen de la carpeta corresponde a cada estudio. Las demás se descartan.</p>
            <div class="campo"><label for="loteEcoEscuela">Escuela</label><select id="loteEcoEscuela"></select></div>
            <div class="field-grid" id="loteEcoPosiciones"></div>
            <div class="eco-lote-config-pie">
                <p class="help-text" id="loteEcoConfigEstado"></p>
                <button type="button" class="btn-small" id="loteEcoGuardarConfig" onclick="guardarConfigLoteEco()" disabled>Guardar para esta escuela</button>
            </div>
        </details>
        <div id="loteEcoPaso1">
            <p class="help-text" style="margin-top:0">
                Suba el comprimido del ecógrafo o seleccione sus carpetas (una carpeta por postulante, nombrada con sus apellidos).
                Las carpetas se comparan con los <strong id="loteEcoCantidad">0</strong> postulantes de la lista actual,
                así que primero filtre por fecha o escuela. Las imágenes se numeran en orden de captura.
                <em>Transvaginal</em> imprime las mismas imágenes de la Ginecológica.
            </p>
            <div class="eco-lote-origenes">
                <div class="eco-lote-origen">
                    <strong>Opción 1 · Comprimido</strong>
                    <small>.zip, .rar, .7z, .tar, .tar.gz…</small>
                    <input type="file" id="loteEcoArchivo" accept=".zip,.rar,.7z,.tar,.gz,.tgz,.bz2,.tbz,.tbz2,.xz,.txz,application/zip,application/x-zip-compressed,application/vnd.rar,application/x-rar-compressed,application/x-7z-compressed,application/x-tar,application/gzip">
                </div>
                <div class="eco-lote-origen eco-lote-soltar" id="loteEcoSoltar">
                    <strong>Opción 2 · Carpetas</strong>
                    <small>Elija la carpeta que contiene las carpetas de los postulantes (p. ej. la del día) y marque cuáles analizar.
                        También puede agregar más carpetas o arrastrar varias juntas aquí desde el Explorador.</small>
                    <div><button type="button" class="btn-small btn-secondary" onclick="loteEcoCarpetaInput.click()">Elegir carpeta…</button></div>
                    <input type="file" id="loteEcoCarpetaInput" webkitdirectory directory multiple hidden>
                    <div class="eco-lote-carpetas-acciones" id="loteEcoCarpetasAcciones" hidden>
                        <small id="loteEcoCarpetasResumen"></small>
                        <span>
                            <button type="button" class="btn-small btn-secondary" onclick="marcarCarpetasLoteEco(true)">Todas</button>
                            <button type="button" class="btn-small btn-secondary" onclick="marcarCarpetasLoteEco(false)">Ninguna</button>
                            <button type="button" class="btn-small btn-secondary" onclick="quitarCarpetasLoteEco()">Quitar</button>
                        </span>
                    </div>
                    <ul class="eco-lote-carpetas" id="loteEcoCarpetasLista"></ul>
                </div>
            </div>
        </div>
        <div id="loteEcoPaso2" hidden>
            <div class="eco-lote-resumen" id="loteEcoResumen"></div>
            <p class="help-text" style="margin-top:0">Revise a quién corresponde cada carpeta. Puede corregir el postulante, elegir «No cargar» o descartar una imagen que no corresponda: las siguientes se corren un lugar.</p>
            <div class="table-wrap"><table class="data-table tabla-movil eco-lote-tabla">
                <thead><tr><th>Carpeta</th><th data-ancho>Postulante</th><th data-ancho>Se cargará como</th></tr></thead>
                <tbody id="loteEcoFilas"></tbody>
            </table></div>
            <label class="eco-print-option" style="margin-top:12px">
                <input type="checkbox" id="loteEcoReemplazar" checked>
                <span><strong>Reemplazar imágenes ya cargadas</strong><br><small>Si lo desmarca, los estudios que ya tienen imagen se dejan como están.</small></span>
            </label>
            <p class="help-text" id="loteEcoSinCarpeta"></p>
        </div>
    </div>
    <div class="modal-footer">
        <button class="btn-secondary" type="button" onclick="modalLoteEco.close()">Cancelar</button>
        <button type="button" id="loteEcoAnalizar" onclick="analizarLoteEco()">Analizar imágenes</button>
        <button type="button" id="loteEcoAplicar" onclick="aplicarLoteEco()" hidden>Cargar imágenes</button>
    </div>
</dialog>
<?php endif; ?>

<script>
const puedeEditarEco = <?= $puedeEditarEco ? 'true' : 'false' ?>;
let pacientesEco = [];
let imagenesEco = {}; // id_postulante -> Set de estudios con al menos una imagen
let plantillasEco = [];
let postulanteEcoActual = null;
let estudioEcoActual = '';
let accionEcoActual = '';
let idsImpresionEco = [];
let codigoImpresionEco = '';
let urlsTemporalesEco = [];

async function iniciarEco() {
    try {
        const [escuelas, respuestaPlantillas] = await Promise.all([
            Salus.json('backend/designacionesDAO.php?q=listar'),
            Salus.json('backend/informesEcoDAO.php?q=plantillas')
        ]);
        f_designacion.innerHTML = '<option value="">Todas las escuelas</option>' + escuelas.map(escuela =>
            `<option value="${Number(escuela.id_escuela)}">${Salus.escape(escuela.nombre)}</option>`
        ).join('');
        plantillasEco = respuestaPlantillas.plantillas || [];
        botonesImpresionEco.innerHTML = plantillasEco.map(plantilla =>
            `<button type="button" class="btn-secondary btn-small btn-print" data-eco-masivo="${Salus.escape(plantilla.codigo)}">${Salus.escape(plantilla.nombre)}</button>`
        ).join(' ');
        botonesImpresionEco.querySelectorAll('[data-eco-masivo]').forEach(boton => {
            boton.addEventListener('click', () => imprimirTodos(boton.dataset.ecoMasivo));
        });
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

async function buscar() {
    const params = new URLSearchParams({q:'buscar', texto:txtBuscar.value, designacion:f_designacion.value, fecha:f_fecha.value, orden:'orden_dia'});
    try {
        pacientesEco = await Salus.json('backend/postulantesDAO.php?' + params);
        await cargarImagenesEco();
        renderEco();
    } catch (error) {
        pacientesEco = [];
        tabla.innerHTML = '<tr><td colspan="6" class="empty-state">No fue posible cargar los resultados.</td></tr>';
        Salus.toast(error.message, 'error');
    }
}

// Qué estudios de cada postulante ya tienen imagen (con una sola alcanza).
async function cargarImagenesEco() {
    imagenesEco = {};
    if (!pacientesEco.length) return;
    const params = new URLSearchParams({q:'estado_imagenes'});
    pacientesEco.forEach(paciente => params.append('ids[]', paciente.id_postulante));
    try {
        const respuesta = await Salus.json('backend/informesEcoDAO.php?' + params);
        Object.entries(respuesta.imagenes || {}).forEach(([id, codigos]) => { imagenesEco[id] = new Set(codigos); });
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

// Estudio cuyas imágenes usa el código dado (Transvaginal usa las de Ginecológica).
function codigoImagenesEco(codigo) {
    return plantillasEco.find(plantilla => plantilla.codigo === codigo)?.imagenes_de || codigo;
}

function tieneImagenEco(id, codigo) {
    return Boolean(imagenesEco[String(Number(id))]?.has(codigoImagenesEco(codigo)));
}

// "Cant.": estudios con imagen sobre estudios con imágenes propias (mujeres 3, hombres 2).
function cantidadImagenesEco(paciente) {
    const estudios = estudiosCompatiblesEco(paciente).filter(plantilla => !plantilla.imagenes_de);
    const cargados = estudios.filter(plantilla => tieneImagenEco(paciente.id_postulante, plantilla.codigo)).length;
    const clase = cargados === estudios.length ? 'badge-success' : cargados > 0 ? 'badge-warn' : 'badge-muted';
    return `<span class="badge ${clase}">${cargados}/${estudios.length}</span>`;
}

function renderEco() {
    resumen.textContent = `${pacientesEco.length} postulante(s) encontrado(s)`;
    if (!pacientesEco.length) {
        tabla.innerHTML = '<tr><td colspan="6" class="empty-state">No hay coincidencias para esos filtros.</td></tr>';
        return;
    }
    tabla.innerHTML = pacientesEco.map(paciente => {
        const id = Number(paciente.id_postulante);
        const editar = puedeEditarEco
            ? `<button class="btn-small btn-secondary" type="button" onclick="abrirSeleccionEco(${id}, 'editar')">Editar resultado</button>
               <button class="btn-small btn-secondary" type="button" onclick="abrirSeleccionEco(${id}, 'imagenes')">Imágenes</button>`
            : '';
        return `<tr>
            <td><strong>${Salus.escape(Salus.ordenNombre(paciente))}</strong><br><small>${Salus.escape(paciente.codigo_informe || '')}</small></td>
            <td>${Salus.escape(Salus.cedula(paciente.ci))}</td>
            <td>${Salus.escape(paciente.edad)} años<br><small>${Salus.escape(paciente.sexo)}</small></td>
            <td>${Salus.escape(paciente.escuela || '—')}</td>
            <td>${cantidadImagenesEco(paciente)}</td>
            <td><div class="table-actions">${editar}<button class="btn-small btn-secondary btn-print" type="button" onclick="abrirSeleccionEco(${id}, 'imprimir')"><span>Imprimir<span class="solo-pc"> individualmente</span></span></button></div></td>
        </tr>`;
    }).join('');
}

function estudiosCompatiblesEco(paciente) {
    const sexo = String(paciente.sexo || '').toUpperCase();
    return plantillasEco.filter(plantilla => !plantilla.sexo || plantilla.sexo === sexo);
}

function abrirSeleccionEco(id, accion) {
    if ((accion === 'editar' || accion === 'imagenes') && !puedeEditarEco) return;
    const paciente = pacientesEco.find(item => Number(item.id_postulante) === Number(id));
    if (!paciente) return;
    const estudios = estudiosCompatiblesEco(paciente);
    postulanteEcoActual = Number(id);
    accionEcoActual = accion;
    seleccionAccionEco.textContent = {
        editar: 'Editar resultado ECO',
        imagenes: 'Imágenes del informe ECO',
    }[accion] || 'Imprimir informe ECO';
    seleccionPostulanteEco.textContent = Salus.ordenNombre(paciente);
    seleccionEstudiosEco.innerHTML = estudios.map(plantilla => {
        const compartidas = plantilla.imagenes_de
            ? ` <span class="badge badge-muted eco-estado-imagen">Usa las de ${Salus.escape(plantillasEco.find(item => item.codigo === plantilla.imagenes_de)?.nombre || plantilla.imagenes_de)}</span>`
            : '';
        const estado = accion !== 'imagenes' ? ''
            : (tieneImagenEco(id, plantilla.codigo)
                ? '<span class="badge badge-success eco-estado-imagen">Imagen cargada</span>'
                : '<span class="badge badge-muted eco-estado-imagen">Sin imagen</span>') + compartidas;
        return `<button type="button" class="btn-secondary" data-eco-estudio="${Salus.escape(plantilla.codigo)}"><span>${Salus.escape(plantilla.nombre)}</span><span>${estado}</span></button>`;
    }).join('');
    seleccionEstudiosEco.querySelectorAll('[data-eco-estudio]').forEach(boton => {
        boton.addEventListener('click', () => seleccionarEstudioEco(boton.dataset.ecoEstudio));
    });
    modalSeleccionEco.showModal();
}

function seleccionarEstudioEco(codigo) {
    const id = postulanteEcoActual;
    const accion = accionEcoActual;
    modalSeleccionEco.close();
    if (accion === 'editar') editarEco(id, codigo);
    else if (accion === 'imagenes') abrirImagenesEco(id, codigoImagenesEco(codigo));
    else prepararImpresionEco([id], codigo);
}

async function editarEco(id, codigo) {
    if (!puedeEditarEco) return;
    const paciente = pacientesEco.find(item => Number(item.id_postulante) === Number(id));
    if (!paciente) return;
    const params = new URLSearchParams({q:'detalle', estudio:codigo, id_postulante:id});
    try {
        const detalle = await Salus.json('backend/informesEcoDAO.php?' + params);
        postulanteEcoActual = Number(id);
        estudioEcoActual = codigo;
        ecoEstudioTitulo.textContent = detalle.plantilla.nombre;
        ecoPostulanteTitulo.textContent = Salus.ordenNombre(paciente);
        const resultado = detalle.resultado;
        const medidas = resultado.medidas || {};
        // Casillero de una medida: el texto la muestra donde está {clave}. Las compartidas
        // (útero y endometrio entre Ginecológica y Transvaginal) cambian en los dos informes.
        const casilleroMedida = medida => {
            const compartida = medida.compartida_con?.length
                ? ` <span class="badge badge-muted eco-estado-imagen" title="Es el mismo dato del informe ${Salus.escape(medida.compartida_con.join(', '))}">Compartida</span>`
                : '';
            return `<div class="campo">
                <label>${Salus.escape(medida.etiqueta)}${compartida}</label>
                <input data-eco-medida="${Salus.escape(medida.clave)}" maxlength="30" required value="${Salus.escape(medidas[medida.clave] || '')}">
                ${medida.ayuda ? `<small class="eco-ayuda">${Salus.escape(medida.ayuda)}</small>` : ''}
            </div>`;
        };
        // Las medidas consecutivas de un mismo grupo (diámetros uterinos) van juntas en una fila.
        const bloques = [];
        detalle.plantilla.campos.forEach(campo => {
            const ultimo = bloques[bloques.length - 1];
            if (campo.tipo === 'medida' && ultimo?.grupo === campo.grupo) ultimo.campos.push(campo);
            else bloques.push({grupo: campo.tipo === 'medida' ? campo.grupo : null, campos: [campo]});
        });
        const campos = bloques.map(bloque => bloque.grupo
            ? `<fieldset class="eco-medidas"><legend>${Salus.escape(bloque.grupo)}</legend>${bloque.campos.flatMap(campo => campo.medidas).map(casilleroMedida).join('')}</fieldset>`
            : bloque.campos.map(campo => `<div class="campo">
                <label>${Salus.escape(campo.etiqueta)}</label>
                <textarea data-eco-campo="${Salus.escape(campo.clave)}" maxlength="8000">${Salus.escape(resultado.campos[campo.clave] || '')}</textarea>
                ${campo.medidas.length ? `<div class="eco-medidas-campo">${campo.medidas.map(casilleroMedida).join('')}</div>` : ''}
            </div>`).join('')
        ).join('');
        const conMedidas = detalle.plantilla.campos.some(campo => campo.medidas.length);
        const compartidaCon = [...new Set(detalle.plantilla.campos.flatMap(campo => campo.medidas.flatMap(medida => medida.compartida_con || [])))];
        const aviso = (detalle.medidas_sin_guardar
            ? `<p class="eco-aviso">Medidas generadas automáticamente dentro de lo normal para ${Number(detalle.paciente?.edad) || 0} años. Puede corregirlas antes de guardar.</p>`
            : '')
            + (conMedidas
                ? `<p class="help-text" style="margin:0">Las medidas se escriben en los casilleros; en el texto, <code>{nombre}</code> marca dónde se imprime cada una.${compartidaCon.length
                    ? ` Las marcadas «Compartida» son las mismas del informe ${Salus.escape(compartidaCon.join(', '))}: al guardarlas aquí cambian también allá.` : ''}</p>`
                : '');
        const avisoImagenes = detalle.plantilla.imagenes_de
            ? `<p class="help-text" style="margin:0">Este informe imprime las imágenes cargadas en ${Salus.escape(plantillasEco.find(item => item.codigo === detalle.plantilla.imagenes_de)?.nombre || detalle.plantilla.imagenes_de)}.</p>`
            : '';
        ecoCampos.innerHTML = `${aviso}${avisoImagenes}<div class="campo"><label>Motivo del estudio</label><input id="ecoMotivo" maxlength="500" value="${Salus.escape(resultado.motivo || '')}"></div>
            <div class="campo eco-introduccion"><label>Introducción</label><textarea id="ecoIntroduccion" maxlength="5000">${Salus.escape(resultado.introduccion || '')}</textarea></div>
            ${campos}
            <div class="campo eco-conclusion"><label>Conclusión</label><textarea id="ecoConclusion" maxlength="8000" placeholder="Este estudio puede no requerir conclusión.">${Salus.escape(resultado.conclusion || '')}</textarea></div>`;
        modalEco.showModal();
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

// Galería del modal de imágenes: lista ordenada de guardadas ({ruta}) y nuevas ({archivo, url}).
const MAX_IMAGENES_ECO = 30;
const MAX_ARCHIVOS_POR_GUARDADO_ECO = 20;          // max_file_uploads de PHP
const MAX_BYTES_POR_GUARDADO_ECO = 38 * 1024 * 1024; // por debajo de post_max_size (40M)
let galeriaEco = [];

async function abrirImagenesEco(id, codigo) {
    if (!puedeEditarEco) return;
    const paciente = pacientesEco.find(item => Number(item.id_postulante) === Number(id));
    if (!paciente) return;
    const params = new URLSearchParams({q:'detalle', estudio:codigo, id_postulante:id});
    try {
        const detalle = await Salus.json('backend/informesEcoDAO.php?' + params);
        liberarVistasImagenEco();
        postulanteEcoActual = Number(id);
        estudioEcoActual = codigo;
        // Estudios que imprimen estas mismas imágenes (Ginecológica → también Transvaginal).
        const usanLasMismas = plantillasEco.filter(plantilla => plantilla.imagenes_de === codigo).map(plantilla => plantilla.nombre);
        imagenesEstudioTitulo.textContent = 'Imágenes · ' + [detalle.plantilla.nombre, ...usanLasMismas].join(' y ');
        imagenesPostulanteTitulo.textContent = Salus.ordenNombre(paciente);
        galeriaEco = (Array.isArray(detalle.imagenes) ? detalle.imagenes : [])
            .filter(Boolean)
            .map(ruta => ({ruta, url: ruta}));
        ecoImagenesNuevas.value = '';
        renderGaleriaEco();
        modalImagenesEco.showModal();
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

function renderGaleriaEco() {
    if (!galeriaEco.length) {
        ecoImagenesSlots.innerHTML = '<p class="eco-image-vacio">Este estudio no tiene imágenes. Use “Agregar imágenes”.</p>';
        return;
    }
    const total = galeriaEco.length;
    ecoImagenesSlots.innerHTML = galeriaEco.map((item, i) => {
        const ubicacion = i < 2 ? 'Hoja del informe' : 'Continuación';
        const estado = item.archivo ? '<span class="badge">Nueva</span>' : '';
        return `<div class="eco-image-slot">
            <div class="eco-image-slot-cabecera"><strong>Imagen ${i + 1}</strong><span>${estado} <span class="badge badge-muted">${ubicacion}</span></span></div>
            <img class="eco-image-preview" src="${Salus.escape(item.url)}" alt="Imagen ${i + 1}" title="Clic para ver en grande" data-eco-ver="${i}">
            <div class="eco-image-acciones">
                <button class="btn-small btn-secondary" type="button" data-eco-mover="${i}" data-paso="-1" ${i === 0 ? 'disabled' : ''} aria-label="Mover antes">←</button>
                <button class="btn-small btn-secondary" type="button" data-eco-mover="${i}" data-paso="1" ${i === total - 1 ? 'disabled' : ''} aria-label="Mover después">→</button>
                <button class="btn-small btn-danger" type="button" data-eco-quitar="${i}">Quitar</button>
            </div>
        </div>`;
    }).join('');
}

ecoImagenesSlots.addEventListener('click', event => {
    const ver = event.target.closest('[data-eco-ver]');
    if (ver) { verImagenEco(galeriaEco[Number(ver.dataset.ecoVer)].url); return; }
    const mover = event.target.closest('[data-eco-mover]');
    if (mover) {
        const i = Number(mover.dataset.ecoMover);
        const j = i + Number(mover.dataset.paso);
        if (j < 0 || j >= galeriaEco.length) return;
        [galeriaEco[i], galeriaEco[j]] = [galeriaEco[j], galeriaEco[i]];
        renderGaleriaEco();
        return;
    }
    const quitar = event.target.closest('[data-eco-quitar]');
    if (quitar) {
        const [item] = galeriaEco.splice(Number(quitar.dataset.ecoQuitar), 1);
        if (item?.archivo) URL.revokeObjectURL(item.url);
        renderGaleriaEco();
    }
});

ecoImagenesNuevas.addEventListener('change', () => {
    const archivos = Array.from(ecoImagenesNuevas.files || []);
    ecoImagenesNuevas.value = '';
    const pesados = archivos.filter(archivo => archivo.size > 15 * 1024 * 1024);
    if (pesados.length) Salus.toast(`Se omitieron ${pesados.length} imagen(es) de más de 15 MB.`, 'error');
    let validos = archivos.filter(archivo => archivo.size <= 15 * 1024 * 1024);
    const lugar = MAX_IMAGENES_ECO - galeriaEco.length;
    if (validos.length > lugar) {
        Salus.toast(`Cada estudio admite como máximo ${MAX_IMAGENES_ECO} imágenes.`, 'error');
        validos = validos.slice(0, Math.max(0, lugar));
    }
    validos.forEach(archivo => {
        const url = URL.createObjectURL(archivo);
        urlsTemporalesEco.push(url);
        galeriaEco.push({archivo, url});
    });
    renderGaleriaEco();
});

function verImagenEco(src) {
    visorImagenEcoImg.src = src;
    visorImagenEco.showModal();
}

function liberarVistasImagenEco() {
    urlsTemporalesEco.forEach(url => URL.revokeObjectURL(url));
    urlsTemporalesEco = [];
}

frmEco.addEventListener('submit', async event => {
    event.preventDefault();
    if (!postulanteEcoActual || !estudioEcoActual) return;
    const campos = {};
    ecoCampos.querySelectorAll('[data-eco-campo]').forEach(control => { campos[control.dataset.ecoCampo] = control.value; });
    const medidas = {};
    ecoCampos.querySelectorAll('[data-eco-medida]').forEach(control => { medidas[control.dataset.ecoMedida] = control.value.trim(); });
    const resultado = {motivo:ecoMotivo.value, introduccion:ecoIntroduccion.value, campos, medidas, conclusion:ecoConclusion.value};
    try {
        await Salus.json('backend/informesEcoDAO.php?q=guardar', {
            method:'POST',
            body:Salus.form({id_postulante:postulanteEcoActual, estudio:estudioEcoActual, resultado:JSON.stringify(resultado)})
        });
        modalEco.close();
        Salus.toast('Resultado ECO guardado.');
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
});

frmImagenesEco.addEventListener('submit', async event => {
    event.preventDefault();
    if (!postulanteEcoActual || !estudioEcoActual) return;
    const nuevas = galeriaEco.filter(item => item.archivo);
    if (nuevas.length > MAX_ARCHIVOS_POR_GUARDADO_ECO) {
        Salus.toast(`Puede subir hasta ${MAX_ARCHIVOS_POR_GUARDADO_ECO} imágenes nuevas por vez. Guarde y luego agregue las demás.`, 'error');
        return;
    }
    const bytes = nuevas.reduce((suma, item) => suma + item.archivo.size, 0);
    if (bytes > MAX_BYTES_POR_GUARDADO_ECO) {
        Salus.toast('Las imágenes nuevas pesan demasiado para un solo guardado. Guarde una parte y luego agregue las demás.', 'error');
        return;
    }
    const boton = frmImagenesEco.querySelector('button[type="submit"]');
    const cuerpo = Salus.form({id_postulante:postulanteEcoActual, estudio:estudioEcoActual});
    let indiceNuevo = 0;
    const orden = galeriaEco.map(item => {
        if (!item.archivo) return 'g:' + item.ruta;
        cuerpo.append('imagenes[]', item.archivo);
        return 'n:' + (indiceNuevo++);
    });
    cuerpo.append('orden', JSON.stringify(orden));
    boton.disabled = true;
    try {
        await Salus.json('backend/informesEcoDAO.php?q=imagenes', {method:'POST', body:cuerpo});
        modalImagenesEco.close();
        Salus.toast('Imágenes guardadas.');
        await cargarImagenesEco();
        renderEco();
    } catch (error) {
        Salus.toast(error.message, 'error');
    } finally {
        boton.disabled = false;
    }
});

function prepararImpresionEco(ids, codigo) {
    if (!ids.length) {
        Salus.toast('No hay postulantes compatibles para imprimir.', 'error');
        return;
    }
    const plantilla = plantillasEco.find(item => item.codigo === codigo);
    if (!plantilla) return;
    idsImpresionEco = ids;
    codigoImpresionEco = codigo;
    impresionEstudioEco.textContent = plantilla.nombre;
    ecoIncluirImagenes.checked = true;
    modalImpresionEco.showModal();
}

function confirmarImpresionEco() {
    const ids = [...idsImpresionEco];
    const codigo = codigoImpresionEco;
    const incluirImagenes = ecoIncluirImagenes.checked;
    modalImpresionEco.close();
    enviarInformeEco(ids, codigo, incluirImagenes);
}

function enviarInformeEco(ids, codigo, incluirImagenes) {
    if (!plantillasEco.some(plantilla => plantilla.codigo === codigo)) {
        Salus.toast('Seleccione un estudio válido.', 'error');
        return;
    }
    if (!ids.length) {
        Salus.toast('No hay postulantes compatibles para imprimir.', 'error');
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'reportes/informe_eco.php';
    form.target = '_blank';
    const estudio = document.createElement('input');
    estudio.type = 'hidden';
    estudio.name = 'estudio';
    estudio.value = codigo;
    form.appendChild(estudio);
    const imagenes = document.createElement('input');
    imagenes.type = 'hidden';
    imagenes.name = 'incluir_imagenes';
    imagenes.value = incluirImagenes ? '1' : '0';
    form.appendChild(imagenes);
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

function imprimirTodos(codigo) {
    const plantilla = plantillasEco.find(item => item.codigo === codigo);
    if (!plantilla) return;
    const compatibles = pacientesEco.filter(paciente => estudiosCompatiblesEco(paciente).some(item => item.codigo === codigo));
    prepararImpresionEco(compatibles.map(paciente => Number(paciente.id_postulante)), codigo);
}

// ---- Carga masiva desde un comprimido (zip, rar, 7z, tar…) ----
const LOTE_ECO_DESCARTAR = 'DESCARTAR';
let configLoteEco = null; // {posiciones, general, escuelas:{id:{MASCULINO, FEMENINO}}, elegibles}
let escuelaConfigLoteEco = ''; // escuela que muestra la sección

const nombreEstudioEco = codigo => plantillasEco.find(item => item.codigo === codigo)?.nombre || codigo;
const estudiosEscuelaLoteEco = idEscuela => configLoteEco.escuelas[String(Number(idEscuela))] || configLoteEco.general;
function estudiosLoteEcoPaciente(paciente) {
    return estudiosEscuelaLoteEco(paciente.id_escuela)[String(paciente.sexo).toUpperCase() === 'FEMENINO' ? 'FEMENINO' : 'MASCULINO'];
}

// ---- Sección "Imagen de cada estudio" ----
// Se guarda como lista: el estudio de la imagen 1, el de la 2… y DESCARTAR en las que no se usan.
function leerConfigLoteEco() {
    const leer = sexo => {
        const lista = [];
        loteEcoPosiciones.querySelectorAll(`[data-sexo="${sexo}"]`).forEach(select => {
            if (select.value) lista[Number(select.value) - 1] = select.dataset.estudio;
        });
        return Array.from(lista, codigo => codigo || LOTE_ECO_DESCARTAR);
    };
    return {MASCULINO: leer('MASCULINO'), FEMENINO: leer('FEMENINO')};
}

function configLoteEcoSinGuardar() {
    const guardada = estudiosEscuelaLoteEco(escuelaConfigLoteEco), actual = leerConfigLoteEco();
    return ['MASCULINO', 'FEMENINO'].some(sexo => configLoteEco.elegibles[sexo].some(codigo =>
        actual[sexo].indexOf(codigo) !== guardada[sexo].indexOf(codigo)));
}

// Una imagen es de un solo estudio: si ya era de otro, los dos intercambian el número.
function cambiarImagenEstudioLoteEco(select) {
    const otro = [...loteEcoPosiciones.querySelectorAll(`[data-sexo="${select.dataset.sexo}"]`)]
        .find(item => item !== select && item.value && item.value === select.value);
    if (otro) otro.value = otro.dataset.anterior = select.dataset.anterior;
    select.dataset.anterior = select.value;
    estadoConfigLoteEco();
}

function estadoConfigLoteEco() {
    const cambios = configLoteEcoSinGuardar();
    loteEcoGuardarConfig.disabled = !escuelaConfigLoteEco || !cambios;
    loteEcoConfigEstado.textContent = !escuelaConfigLoteEco ? 'No hay escuelas para configurar.'
        : cambios ? 'Hay cambios sin guardar.'
        : configLoteEco.escuelas[escuelaConfigLoteEco] ? 'Esta escuela tiene su propia configuración.'
        : 'Esta escuela usa la configuración general.';
}

function renderConfigLoteEco() {
    const estudios = estudiosEscuelaLoteEco(escuelaConfigLoteEco);
    loteEcoEscuela.value = escuelaConfigLoteEco;
    loteEcoPosiciones.innerHTML = [['MASCULINO', 'Varón'], ['FEMENINO', 'Mujer']].map(([sexo, titulo]) => {
        const codigos = [...new Set([...configLoteEco.general[sexo], ...configLoteEco.elegibles[sexo]])];
        return `<fieldset><legend>${titulo}</legend>${codigos.map(codigo => {
            const numero = estudios[sexo].indexOf(codigo) + 1;
            return `<label><span>${Salus.escape(nombreEstudioEco(codigo))}</span><select data-sexo="${sexo}" data-estudio="${codigo}" data-anterior="${numero || ''}">
                ${Array.from({length: configLoteEco.posiciones}, (_, i) => `<option value="${i + 1}" ${i + 1 === numero ? 'selected' : ''}>Imagen ${i + 1}</option>`).join('')}
                <option value="" ${numero ? '' : 'selected'}>No se carga</option></select></label>`;
        }).join('')}</fieldset>`;
    }).join('');
    estadoConfigLoteEco();
}

function avisarConfigSinGuardarLoteEco() {
    if (!configLoteEcoSinGuardar()) return false;
    loteEcoConfig.open = true;
    loteEcoConfig.scrollIntoView({block:'nearest'});
    Salus.toast('Guarde primero los cambios de «Imagen de cada estudio».', 'error');
    return true;
}

async function guardarConfigLoteEco() {
    const controles = [loteEcoEscuela, loteEcoGuardarConfig, ...loteEcoPosiciones.querySelectorAll('select')];
    const cuerpo = Salus.form({id_escuela:escuelaConfigLoteEco, estudios:JSON.stringify(leerConfigLoteEco())});
    controles.forEach(control => { control.disabled = true; });
    try {
        configLoteEco = await Salus.json('backend/informesEcoDAO.php?q=lote_configurar', {method:'POST', body:cuerpo});
        renderConfigLoteEco();
        if (loteEco) actualizarLoteEco();
        Salus.toast('Configuración guardada.');
    } catch (error) {
        Salus.toast(error.message, 'error');
    } finally {
        controles.forEach(control => { control.disabled = false; });
        estadoConfigLoteEco();
    }
}
const ESTADOS_LOTE_ECO = {
    ok: ['badge-success', 'Coincide'],
    ambiguo: ['badge-warn', 'Varios posibles'],
    conflicto: ['badge-warn', 'Repetido'],
    sin_coincidencia: ['badge-danger', 'Sin coincidencia'],
};
let loteEco = null; // {lote, carpetas:[...]}

const LOTE_ECO_MAX_BYTES = 40 * 1024 * 1024;
const LOTE_ECO_IMAGEN = /\.(jpe?g|png|webp)$/i;
let loteEcoCarpetas = new Map(); // ruta relativa "carpeta/sub/imagen.jpg" -> File

async function abrirLoteEco() {
    if (!puedeEditarEco) return;
    try {
        configLoteEco = await Salus.json('backend/informesEcoDAO.php?q=lote_configuracion');
    } catch (error) {
        return Salus.toast(error.message, 'error');
    }
    if (modalLoteEco.open) return;
    // Arranca en la escuela del filtro o, si no hay, en la del primer postulante de la lista.
    loteEcoEscuela.innerHTML = [...f_designacion.options].filter(opcion => opcion.value).map(opcion => `<option value="${Number(opcion.value)}">${Salus.escape(opcion.text)}</option>`).join('');
    const escuelas = [...loteEcoEscuela.options].map(opcion => opcion.value);
    escuelaConfigLoteEco = [f_designacion.value, ...pacientesEco.map(paciente => String(paciente.id_escuela ?? ''))].find(id => id && escuelas.includes(id)) || escuelas[0] || '';
    renderConfigLoteEco();
    loteEcoConfig.open = true;
    loteEco = null;
    loteEcoArchivo.value = '';
    loteEcoCarpetaInput.value = '';
    loteEcoCarpetas = new Map();
    loteEcoDesmarcadas = new Set();
    renderCarpetasLoteEco();
    loteEcoCantidad.textContent = pacientesEco.length;
    loteEcoPaso1.hidden = false;
    loteEcoPaso2.hidden = true;
    loteEcoAnalizar.hidden = false;
    loteEcoAplicar.hidden = true;
    modalLoteEco.showModal();
}

// ---- Selección de carpetas: se agregan una o varias carpetas (botón o arrastrar) y
// se listan las carpetas de postulante encontradas, cada una con su casilla. ----
let loteEcoDesmarcadas = new Set(); // nombres de carpeta de postulante que no se analizarán
const LOTE_ECO_PATRON_CARPETA = /[a-z]{3,}.*\d{8}-\d{6}/i;

function agregarImagenesLoteEco(lista) {
    let nuevas = 0;
    lista.forEach(({ruta, archivo}) => {
        ruta = String(ruta).replace(/\\/g, '/').replace(/^\/+/, '');
        if (!LOTE_ECO_IMAGEN.test(ruta) || !ruta.includes('/') || loteEcoCarpetas.has(ruta)) return;
        if (ruta.split('/').some(parte => parte === '__MACOSX' || parte.startsWith('.'))) return;
        loteEcoCarpetas.set(ruta, archivo);
        nuevas++;
    });
    if (nuevas) loteEcoArchivo.value = ''; // carpetas y comprimido no se combinan
    else Salus.toast('No se encontraron imágenes nuevas (JPG, PNG o WEBP) dentro de carpetas.', 'error');
    renderCarpetasLoteEco();
}

// Misma regla que el servidor (carpetasLoteEco): ruta de imagen -> carpeta de postulante.
function carpetaPorRutaLoteEco() {
    const rutas = [...loteEcoCarpetas.keys()];
    let directorios = rutas.map(ruta => ruta.split('/').filter(parte => parte && parte !== '.' && parte !== '..').slice(0, -1));
    while (directorios.length && Math.min(...directorios.map(d => d.length)) > 1
        && new Set(directorios.map(d => d[0])).size === 1
        && !LOTE_ECO_PATRON_CARPETA.test(directorios[0][0])) {
        directorios = directorios.map(d => d.slice(1));
    }
    const mapa = new Map();
    rutas.forEach((ruta, i) => mapa.set(ruta, directorios[i].find(s => LOTE_ECO_PATRON_CARPETA.test(s)) || directorios[i][0]));
    return mapa;
}

function rutasSeleccionadasLoteEco() {
    return [...carpetaPorRutaLoteEco()].filter(([, carpeta]) => !loteEcoDesmarcadas.has(carpeta)).map(([ruta]) => ruta);
}

function renderCarpetasLoteEco() {
    const grupos = new Map();
    carpetaPorRutaLoteEco().forEach((carpeta, ruta) => grupos.set(carpeta, (grupos.get(carpeta) || 0) + 1));
    const nombres = [...grupos.keys()].sort((a, b) => a.localeCompare(b, 'es', {numeric: true, sensitivity: 'base'}));
    [...loteEcoDesmarcadas].forEach(nombre => { if (!grupos.has(nombre)) loteEcoDesmarcadas.delete(nombre); });
    const marcadas = nombres.filter(nombre => !loteEcoDesmarcadas.has(nombre));
    const imagenes = marcadas.reduce((total, nombre) => total + grupos.get(nombre), 0);
    loteEcoCarpetasAcciones.hidden = nombres.length === 0;
    loteEcoCarpetasResumen.textContent = `${marcadas.length} de ${nombres.length} carpeta(s) seleccionada(s) · ${imagenes} imagen(es)`;
    loteEcoCarpetasLista.innerHTML = nombres.map(nombre => `<li><label>
        <input type="checkbox" data-carpeta-lote="${Salus.escape(nombre)}" ${loteEcoDesmarcadas.has(nombre) ? '' : 'checked'}>
        <span title="${Salus.escape(nombre)}">📁 <strong>${Salus.escape(nombre)}</strong> · ${grupos.get(nombre)} imagen(es)</span>
    </label></li>`).join('');
}

function marcarCarpetasLoteEco(todas) {
    loteEcoDesmarcadas = todas ? new Set() : new Set(carpetaPorRutaLoteEco().values());
    renderCarpetasLoteEco();
}

function quitarCarpetasLoteEco() {
    loteEcoCarpetas = new Map();
    loteEcoDesmarcadas = new Set();
    renderCarpetasLoteEco();
}

loteEcoCarpetasLista?.addEventListener('change', evento => {
    const casilla = evento.target.closest('[data-carpeta-lote]');
    if (!casilla) return;
    casilla.checked ? loteEcoDesmarcadas.delete(casilla.dataset.carpetaLote) : loteEcoDesmarcadas.add(casilla.dataset.carpetaLote);
    renderCarpetasLoteEco();
});

loteEcoCarpetaInput?.addEventListener('change', () => {
    agregarImagenesLoteEco([...loteEcoCarpetaInput.files].map(archivo => ({ruta: archivo.webkitRelativePath || archivo.name, archivo})));
    loteEcoCarpetaInput.value = '';
});

loteEcoArchivo?.addEventListener('change', () => {
    if (loteEcoArchivo.files.length && loteEcoCarpetas.size) {
        loteEcoCarpetas = new Map();
        renderCarpetasLoteEco();
    }
});

// Recorre una carpeta arrastrada (File System Entries API) y devuelve sus archivos con la ruta relativa.
async function leerEntradaLoteEco(entrada) {
    if (entrada.isFile) {
        const archivo = await new Promise((ok, falla) => entrada.file(ok, falla));
        return [{ruta: entrada.fullPath, archivo}];
    }
    if (!entrada.isDirectory) return [];
    const lector = entrada.createReader();
    const hijos = [];
    for (;;) { // readEntries devuelve por tandas hasta que viene vacío
        const tanda = await new Promise((ok, falla) => lector.readEntries(ok, falla));
        if (!tanda.length) break;
        hijos.push(...tanda);
    }
    return (await Promise.all(hijos.map(leerEntradaLoteEco))).flat();
}

if (window.loteEcoSoltar) {
    ['dragenter', 'dragover'].forEach(tipo => loteEcoSoltar.addEventListener(tipo, evento => {
        evento.preventDefault();
        loteEcoSoltar.classList.add('arrastrando');
    }));
    ['dragleave', 'drop'].forEach(tipo => loteEcoSoltar.addEventListener(tipo, () => loteEcoSoltar.classList.remove('arrastrando')));
    loteEcoSoltar.addEventListener('drop', async evento => {
        evento.preventDefault();
        const entradas = [...evento.dataTransfer.items].map(item => item.webkitGetAsEntry?.()).filter(Boolean);
        try {
            agregarImagenesLoteEco((await Promise.all(entradas.map(leerEntradaLoteEco))).flat());
        } catch (error) {
            Salus.toast('No se pudieron leer las carpetas arrastradas.', 'error');
        }
    });
}

// ---- Empaquetado ZIP (sin compresión) de las carpetas elegidas, para reutilizar el análisis del servidor ----
const CRC_LOTE_ECO = (() => {
    const tabla = new Uint32Array(256);
    for (let n = 0; n < 256; n++) {
        let c = n;
        for (let k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1;
        tabla[n] = c >>> 0;
    }
    return tabla;
})();

function crc32LoteEco(bytes) {
    let crc = 0xFFFFFFFF;
    for (let i = 0; i < bytes.length; i++) crc = CRC_LOTE_ECO[(crc ^ bytes[i]) & 0xFF] ^ (crc >>> 8);
    return (crc ^ 0xFFFFFFFF) >>> 0;
}

// Entradas del zip para las carpetas marcadas: "carpeta/0001-imagen.jpg". Se aplana cada
// carpeta de postulante (numerando en el orden de captura) para que el servidor la
// reconozca igual, sin importar desde qué nivel se eligió la carpeta.
function entradasZipLoteEco() {
    const porCarpeta = new Map();
    const mapa = carpetaPorRutaLoteEco();
    rutasSeleccionadasLoteEco().forEach(ruta => {
        const carpeta = mapa.get(ruta);
        if (!porCarpeta.has(carpeta)) porCarpeta.set(carpeta, []);
        porCarpeta.get(carpeta).push(ruta);
    });
    const base = ruta => ruta.split('/').pop();
    const comparar = (a, b) => (base(a) < base(b) ? -1 : base(a) > base(b) ? 1 : a < b ? -1 : a > b ? 1 : 0);
    const entradas = [];
    porCarpeta.forEach((rutas, carpeta) => rutas.sort(comparar).forEach((ruta, i) =>
        entradas.push([`${carpeta}/${String(i + 1).padStart(4, '0')}-${base(ruta)}`, loteEcoCarpetas.get(ruta)])));
    return entradas;
}

async function zipCarpetasLoteEco(entradas) {
    const codificador = new TextEncoder();
    const partes = [], central = [];
    let desplazamiento = 0;
    const ahora = new Date();
    const hora = (ahora.getHours() << 11) | (ahora.getMinutes() << 5) | (ahora.getSeconds() >> 1);
    const fecha = ((ahora.getFullYear() - 1980) << 9) | ((ahora.getMonth() + 1) << 5) | ahora.getDate();
    for (const [ruta, archivo] of entradas) {
        const nombre = codificador.encode(ruta);
        const datos = new Uint8Array(await archivo.arrayBuffer());
        const crc = crc32LoteEco(datos);
        const cabecera = (firma, extra) => {
            const b = new DataView(new ArrayBuffer(extra ? 46 : 30));
            let p = 0;
            const u32 = v => { b.setUint32(p, v, true); p += 4; };
            const u16 = v => { b.setUint16(p, v, true); p += 2; };
            u32(firma);
            if (extra) u16(20);              // versión que lo creó
            u16(20); u16(0x0800); u16(0);    // versión mínima, nombres UTF-8, sin compresión
            u16(hora); u16(fecha); u32(crc); u32(datos.length); u32(datos.length);
            u16(nombre.length); u16(0);
            if (extra) { u16(0); u16(0); u16(0); u32(0); u32(desplazamiento); }
            return new Uint8Array(b.buffer);
        };
        central.push(cabecera(0x02014B50, true), nombre);
        const local = cabecera(0x04034B50, false);
        partes.push(local, nombre, datos);
        desplazamiento += local.length + nombre.length + datos.length;
    }
    const tamanoCentral = central.reduce((total, parte) => total + parte.length, 0);
    const fin = new DataView(new ArrayBuffer(22));
    fin.setUint32(0, 0x06054B50, true);
    fin.setUint16(8, entradas.length, true);
    fin.setUint16(10, entradas.length, true);
    fin.setUint32(12, tamanoCentral, true);
    fin.setUint32(16, desplazamiento, true);
    return new File([...partes, ...central, new Uint8Array(fin.buffer)], 'carpetas.zip', {type: 'application/zip'});
}

async function analizarLoteEco() {
    if (avisarConfigSinGuardarLoteEco()) return;
    let archivo = loteEcoArchivo.files[0];
    if (!archivo && !loteEcoCarpetas.size) return Salus.toast('Seleccione un comprimido o elija carpetas.', 'error');
    const entradas = archivo ? [] : entradasZipLoteEco();
    if (!archivo && !entradas.length) return Salus.toast('Marque al menos una carpeta para analizar.', 'error');
    if (archivo && !/\.(zip|rar|7z|tar|gz|tgz|bz2|tbz2?|xz|txz)$/i.test(archivo.name)) return Salus.toast('El archivo debe ser un comprimido: .zip, .rar, .7z, .tar, .tar.gz…', 'error');
    if (!archivo) {
        const total = entradas.reduce((suma, [, item]) => suma + item.size, 0);
        if (total > LOTE_ECO_MAX_BYTES - 1024 * 1024) return Salus.toast('Las carpetas marcadas superan los 40 MB. Desmarque algunas y cárguelas en otra tanda.', 'error');
    } else if (archivo.size > LOTE_ECO_MAX_BYTES) {
        return Salus.toast('El comprimido puede pesar como máximo 40 MB.', 'error');
    }
    if (!pacientesEco.length) return Salus.toast('No hay postulantes en la lista. Ajuste los filtros.', 'error');
    loteEcoAnalizar.disabled = true;
    loteEcoAnalizar.textContent = archivo ? 'Analizando…' : 'Preparando carpetas…';
    try {
        if (!archivo) {
            archivo = await zipCarpetasLoteEco(entradas);
            loteEcoAnalizar.textContent = 'Analizando…';
        }
        const cuerpo = Salus.form();
        cuerpo.append('comprimido', archivo);
        pacientesEco.forEach(paciente => cuerpo.append('ids[]', paciente.id_postulante));
        loteEco = await Salus.json('backend/informesEcoDAO.php?q=lote_analizar', {method:'POST', body:cuerpo});
        renderLoteEco();
        loteEcoConfig.open = false;
        loteEcoPaso1.hidden = true;
        loteEcoPaso2.hidden = false;
        loteEcoAnalizar.hidden = true;
        loteEcoAplicar.hidden = false;
    } catch (error) {
        Salus.toast(error.message, 'error');
    } finally {
        loteEcoAnalizar.disabled = false;
        loteEcoAnalizar.textContent = 'Analizar imágenes';
    }
}

function pacienteEcoPorId(id) {
    return pacientesEco.find(item => Number(item.id_postulante) === Number(id)) || null;
}

function renderLoteEco() {
    const ordenados = [...pacientesEco].sort((a, b) => String(a.nombre).localeCompare(String(b.nombre)));
    loteEcoFilas.innerHTML = loteEco.carpetas.map((fila, indice) => {
        const sugeridos = (fila.candidatos || []).map(Number);
        const opcion = paciente => {
            const id = Number(paciente.id_postulante);
            return `<option value="${id}" ${id === Number(fila.id_postulante) ? 'selected' : ''}>${Salus.escape(Salus.ordenNombre(paciente))} · ${Salus.escape(paciente.sexo)}</option>`;
        };
        const grupoSugeridos = sugeridos.map(pacienteEcoPorId).filter(Boolean);
        const resto = ordenados.filter(paciente => !sugeridos.includes(Number(paciente.id_postulante)));
        const [clase, texto] = ESTADOS_LOTE_ECO[fila.estado] || ESTADOS_LOTE_ECO.sin_coincidencia;
        return `<tr data-lote-fila="${indice}">
            <td><strong>${Salus.escape(fila.apellidos || fila.carpeta)}</strong><br>
                <small>${Number(fila.imagenes)} imagen(es)</small> <span class="badge ${clase}">${texto}</span></td>
            <td><select data-lote-select="${indice}">
                <option value="">— No cargar —</option>
                ${grupoSugeridos.length ? `<optgroup label="Sugeridos">${grupoSugeridos.map(opcion).join('')}</optgroup>` : ''}
                <optgroup label="Todos los de la lista">${resto.map(opcion).join('')}</optgroup>
            </select></td>
            <td class="eco-lote-estudios" data-lote-estudios="${indice}"></td>
        </tr>`;
    }).join('');
    loteEcoFilas.querySelectorAll('[data-lote-select]').forEach(select => select.addEventListener('change', actualizarLoteEco));
    actualizarLoteEco();
}

function urlImagenLoteEco(entrada) {
    return 'backend/informesEcoDAO.php?' + new URLSearchParams({q:'lote_imagen', lote:loteEco.lote, entrada});
}

// Miniatura de una imagen del lote; al hacer clic se abre en grande.
function miniaturaLoteEco(entrada, etiqueta) {
    if (!entrada) return etiqueta;
    const url = Salus.escape(urlImagenLoteEco(entrada));
    return `<button type="button" class="eco-lote-miniatura" data-lote-ver="${url}" title="Ver en grande">
        <img src="${url}" alt="" loading="lazy">${etiqueta}
    </button>`;
}

// Recalcula los estudios de cada fila, los repetidos y el resumen al cambiar una asignación.
function actualizarLoteEco() {
    const imagenLote = (indice, entrada, etiqueta) => {
        const descartada = loteEco.carpetas[indice].descartadas?.has(entrada);
        return `<div class="eco-lote-imagen ${descartada ? 'descartada' : ''}">${miniaturaLoteEco(entrada, descartada ? '<span class="badge badge-muted">Descartada</span>' : etiqueta)}
            <button type="button" class="btn-small btn-secondary" data-lote-descartar="${indice}" data-entrada="${Salus.escape(entrada).replace(/"/g, '&quot;')}">${descartada ? 'Usar' : 'Descartar'}</button></div>`;
    };
    const elegidos = [...loteEcoFilas.querySelectorAll('[data-lote-select]')].map(select => select.value);
    const usos = elegidos.reduce((mapa, id) => (id && (mapa[id] = (mapa[id] || 0) + 1), mapa), {});
    let listas = 0, imagenes = 0, problemas = 0;
    loteEco.carpetas.forEach((fila, indice) => {
        const celda = loteEcoFilas.querySelector(`[data-lote-estudios="${indice}"]`);
        const tr = celda.closest('tr');
        const id = elegidos[indice];
        const paciente = id ? pacienteEcoPorId(id) : null;
        // Sin estudio asignado igual se muestran las imágenes, para identificar la carpeta.
        const activas = (fila.entradas || []).filter(entrada => !fila.descartadas?.has(entrada));
        const genericas = () => (fila.entradas || []).map((entrada, posicion) =>
            imagenLote(indice, entrada, `<span class="badge badge-muted">Imagen ${posicion + 1}</span>`)).join('');
        tr.classList.remove('eco-lote-fila-error');
        if (!paciente) { celda.innerHTML = genericas() + '<small class="help-text">No se cargará</small>'; return; }
        if (usos[id] > 1) {
            tr.classList.add('eco-lote-fila-error');
            celda.innerHTML = '<span class="badge badge-danger">Postulante asignado a otra carpeta</span>';
            problemas++;
            return;
        }
        const codigos = estudiosLoteEcoPaciente(paciente);
        const cantidad = activas.length;
        if (!cantidad) { celda.innerHTML = genericas() + '<small class="help-text">No se cargará</small>'; return; }
        const faltan = codigos.slice(cantidad).filter(codigo => codigo !== LOTE_ECO_DESCARTAR).length;
        celda.innerHTML = fila.entradas.map(entrada => {
            const codigo = codigos[activas.indexOf(entrada)];
            if (!codigo || codigo === LOTE_ECO_DESCARTAR) return imagenLote(indice, entrada, '<span class="badge badge-muted" title="No corresponde a ningún estudio en la configuración de la escuela">No se carga</span>');
            const nombre = nombreEstudioEco(codigo);
            const reemplaza = tieneImagenEco(paciente.id_postulante, codigo);
            return imagenLote(indice, entrada,
                `<span class="badge ${reemplaza ? 'badge-warn' : 'badge-success'}" title="${reemplaza ? 'Ya tiene imagen' : 'Sin imagen todavía'}">${Salus.escape(nombre)}${reemplaza ? ' ↻' : ''}</span>`);
        }).join('') + (faltan ? ` <small class="help-text">(faltan ${faltan})</small>` : '');
        const aCargar = codigos.slice(0, cantidad).filter(codigo => codigo !== LOTE_ECO_DESCARTAR).length;
        if (aCargar) listas++;
        imagenes += aCargar;
    });
    const sinCarpeta = pacientesEco.filter(paciente => !usos[String(Number(paciente.id_postulante))]);
    loteEcoResumen.innerHTML = `<span class="badge badge-success">${listas} postulante(s) · ${imagenes} imagen(es)</span>`
        + (problemas ? `<span class="badge badge-danger">${problemas} con problemas</span>` : '')
        + `<span class="badge badge-muted">${loteEco.carpetas.length} carpeta(s) encontradas</span>`;
    loteEcoSinCarpeta.textContent = sinCarpeta.length
        ? `Postulantes de la lista sin carpeta (${sinCarpeta.length}): ` + sinCarpeta.map(paciente => paciente.nombre).join(', ')
        : 'Todos los postulantes de la lista tienen carpeta.';
    loteEcoAplicar.disabled = problemas > 0 || imagenes === 0;
    loteEcoAplicar.textContent = `Cargar ${imagenes} imagen(es)`;
}

async function aplicarLoteEco() {
    if (!loteEco || avisarConfigSinGuardarLoteEco()) return;
    const asignaciones = loteEco.carpetas.map((fila, indice) => {
        const paciente = pacienteEcoPorId(loteEcoFilas.querySelector(`[data-lote-select="${indice}"]`).value);
        return {
            carpeta: fila.carpeta,
            id_postulante: Number(paciente?.id_postulante) || 0,
            estudios: paciente ? estudiosLoteEcoPaciente(paciente) : [],
            descartadas: [...(fila.descartadas || [])],
        };
    }).filter(item => item.id_postulante > 0);
    loteEcoAplicar.disabled = true;
    loteEcoAplicar.textContent = 'Cargando…';
    try {
        const respuesta = await Salus.json('backend/informesEcoDAO.php?q=lote_aplicar', {
            method:'POST',
            body:Salus.form({lote:loteEco.lote, asignaciones:JSON.stringify(asignaciones), reemplazar:loteEcoReemplazar.checked ? '1' : '0'}),
        });
        modalLoteEco.close();
        let mensaje = `${respuesta.cargadas} imagen(es) cargadas para ${respuesta.postulantes} postulante(s).`;
        if (respuesta.omitidas) mensaje += ` ${respuesta.omitidas} omitida(s) porque ya tenían imagen.`;
        if (respuesta.descartadas) mensaje += ` ${respuesta.descartadas} descartada(s).`;
        Salus.toast(mensaje, respuesta.errores?.length ? 'error' : undefined);
        if (respuesta.errores?.length) alert('Algunas imágenes no se cargaron:\n\n' + respuesta.errores.join('\n'));
        await cargarImagenesEco();
        renderEco();
    } catch (error) {
        Salus.toast(error.message, 'error');
        actualizarLoteEco();
    }
}

modalImagenesEco.addEventListener('close', liberarVistasImagenEco);
if (puedeEditarEco) {
    loteEcoPosiciones.addEventListener('change', event => cambiarImagenEstudioLoteEco(event.target));
    loteEcoEscuela.addEventListener('change', () => {
        if (configLoteEcoSinGuardar() && !confirm('Hay cambios sin guardar en esta escuela. ¿Descartarlos?')) {
            loteEcoEscuela.value = escuelaConfigLoteEco;
            return;
        }
        escuelaConfigLoteEco = loteEcoEscuela.value;
        renderConfigLoteEco();
    });
    loteEcoFilas.addEventListener('click', event => {
        const boton = event.target.closest('[data-lote-ver]');
        if (boton) verImagenEco(boton.dataset.loteVer);
        const descartar = event.target.closest('[data-lote-descartar]');
        if (!descartar) return;
        const {loteDescartar: indice, entrada} = descartar.dataset, fila = loteEco.carpetas[indice];
        fila.descartadas ??= new Set();
        if (!fila.descartadas.delete(entrada)) fila.descartadas.add(entrada);
        actualizarLoteEco();
        // La celda se volvió a dibujar: el foco vuelve al mismo botón.
        [...loteEcoFilas.querySelectorAll(`[data-lote-descartar="${indice}"]`)].find(b => b.dataset.entrada === entrada)?.focus({preventScroll: true});
    });
}
Salus.filtrosAutomaticos([txtBuscar, f_designacion, f_fecha], buscar);
iniciarEco().then(buscar);
</script>
<?php include 'footer.php'; ?>
