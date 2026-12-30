<?php
include 'conexion.php';
require_once __DIR__ . '/backend/informes_certificados_service.php';
require_once __DIR__ . '/backend/certificados_profesionales_service.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'reportes.certificados.imprimir');
$puedeEditarCertificados = tienePermiso($usuarioAutenticado, 'reportes.certificados.editar');
$catalogoCertificados = [];
foreach (plantillasCertificados() as $codigo => $plantilla) {
    $catalogoCertificados[] = ['codigo' => $codigo, 'nombre' => $plantilla['nombre'], 'corto' => $plantilla['corto'], 'sexo' => $plantilla['sexo'] ?? null, 'a_pedido' => $plantilla['a_pedido'] ?? false];
}
$tituloPagina = 'Certificados';
include 'menu.php';
?>

<style>
.cert-print-modal { width: min(760px, calc(100vw - 30px)); }
/* Los botones van en una sola línea. Si no entran, acomodarBotones() quita «Resultados», después
   los compacta y recién al final los deja bajar de línea. */
.cert-encabezado > .acciones-impresion { flex: 0 0 auto; flex-wrap: nowrap; max-width: none; margin: 0 0 0 auto; }
.cert-encabezado, #botonesImpresion { flex-wrap: nowrap !important; }
.cert-resumen { flex-shrink: 0; white-space: nowrap; }
#botonesImpresion { display: flex; gap: 6px; }
#botonesImpresion button { flex-shrink: 0; white-space: nowrap; }
.cert-encabezado.sin-resumen .cert-resumen { display: none; }
.cert-encabezado.compacto:not(.en-filas) > .acciones-impresion { gap: 5px; }
.cert-encabezado.compacto:not(.en-filas) #botonesImpresion { gap: 4px; }
.cert-encabezado.compacto:not(.en-filas) #botonesImpresion button { padding: .35rem .5rem; font-size: .78rem; }
.cert-encabezado.compacto:not(.en-filas) #botonesImpresion button::before { display: none; }
.cert-encabezado.en-filas > .acciones-impresion { flex: 1 1 auto; flex-wrap: wrap; justify-content: flex-start; margin: 0; }
.cert-encabezado.en-filas #botonesImpresion { flex-wrap: wrap !important; justify-content: flex-start; }
.cert-opciones { display: grid; gap: 8px; }
.cert-opcion { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr); align-items: center; gap: 8px 14px; padding: 10px 13px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-2); }
.cert-opcion.unica { grid-template-columns: 1fr; }
.cert-opcion > label { display: flex; align-items: center; gap: 10px; margin: 0; color: var(--text); font-weight: 650; }
.cert-opcion > label:has(input) { cursor: pointer; }
.cert-firmante { display: flex; gap: 6px; }
.cert-firmante select { flex: 1 1 auto; min-width: 0; }
.cert-firmante button { flex-shrink: 0; }
.cert-profesionales { display: grid; gap: 8px; margin-bottom: 18px; }
.cert-profesional { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 4px 12px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; }
.cert-profesional small { color: var(--muted); }
.cert-profesional .cert-estado { max-width: none; margin-top: 4px; }
.cert-form-profesional { padding: 14px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
.cert-form-profesional h3 { margin: 0 0 10px; font-size: .98rem; }
.cert-form-profesional fieldset { margin: 4px 0 0; padding: 0; border: 0; }
.cert-form-profesional .form-actions { margin-top: 14px; }
.cert-form-profesional legend { margin-bottom: 8px; padding: 0; font-weight: 700; }
.cert-fichas { display: flex; flex-wrap: wrap; gap: 6px; }
.cert-fichas label { display: inline-flex; align-items: center; gap: 7px; margin: 0; padding: 6px 11px; border: 1px solid var(--border); border-radius: 999px; background: var(--surface); color: var(--text); cursor: pointer; font-size: .86rem; font-weight: 650; }
.cert-fichas label:has(:checked) { border-color: var(--primary); background: var(--primary-soft); }
.cert-marcar { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
.cert-marcar p { margin: 0; }
.cert-editor-modal { width: min(980px, calc(100vw - 30px)); max-height: 94vh; }
.cert-editor { display: grid; gap: 16px; }
.cert-editor .campo { margin: 0; }
.cert-editor-grid { display: grid; gap: 13px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.cert-rico { border: 1px solid var(--border); border-radius: 12px; overflow: hidden; }
.cert-rico:focus-within { border-color: var(--primary); }
.cert-herramientas { display: flex; flex-wrap: wrap; gap: 4px; padding: 7px; border-bottom: 1px solid var(--border); background: var(--surface-2); }
.cert-herramientas button { min-width: 36px; min-height: 34px; padding: 4px 9px; border: 1px solid transparent; border-radius: 8px; background: transparent; color: var(--text); font-weight: 700; }
.cert-herramientas button:hover { transform: none; background: var(--surface); border-color: var(--border); color: var(--text); }
.cert-herramientas button[aria-pressed="true"] { background: var(--primary-soft); border-color: var(--primary); color: var(--primary-strong); }
.cert-herramientas button svg { width: 17px; height: 17px; display: block; }
.cert-herramientas .separador { width: 1px; margin: 4px 4px; background: var(--border); }
.cert-texto-rico { min-height: 230px; padding: 18px 22px; outline: none; background: #fff; color: #111; font: 1.02rem/1.6 Calibri, Carlito, Arial, sans-serif; overflow-wrap: anywhere; }
.cert-texto-rico p { margin: 0 0 12px; }
.cert-texto-rico ul, .cert-texto-rico ol { margin: 0 0 12px; padding-left: 26px; }
.cert-estado { display: inline-flex; flex-wrap: wrap; gap: 5px; max-width: 330px; }
@media (max-width: 820px) { .cert-encabezado { flex-wrap: wrap !important; } }
@media (max-width: 700px) { .cert-editor-grid, .cert-opcion { grid-template-columns: 1fr; } }
</style>

<div class="page-header">
    <div>
        <span class="eyebrow">Postulantes · Documentos</span>
        <h1>Certificados</h1>
        <p>Edite e imprima los certificados y evaluaciones por especialidad, en forma individual o masiva.</p>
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
    <div class="card-header cert-encabezado" id="encabezadoResultados">
        <div class="cert-resumen"><h2>Resultados</h2><p class="help-text" id="resumen">Use los filtros para buscar postulantes.</p></div>
        <div class="acciones-impresion" data-menu-impresion="Imprimir todos">
            <span class="eco-print-label">Imprimir todos:</span>
            <span id="botonesImpresion">
                <?php foreach ($catalogoCertificados as $certificado): ?>
                <button type="button" class="btn-secondary btn-small btn-print" onclick="imprimirTodos('<?= $certificado['codigo'] ?>')"><?= htmlspecialchars($certificado['corto'], ENT_QUOTES, 'UTF-8') ?></button>
                <?php endforeach; ?>
            </span>
        </div>
    </div>
    <div class="table-wrap"><table class="data-table tabla-movil">
        <thead><tr><th>Postulante</th><th>Documento</th><th>Edad / sexo</th><th>Escuela</th><th>Certificados editados</th><th></th></tr></thead>
        <tbody id="tabla"><tr><td colspan="6" class="empty-state">No se realizó ninguna búsqueda.</td></tr></tbody>
    </table></div>
</section>

<dialog class="modal cert-print-modal" id="modalImpresion">
    <div class="modal-header">
        <div><span class="eyebrow" id="impresionRotulo">Imprimir certificados</span><h2 id="impresionTitulo">Seleccionar certificados</h2></div>
        <button class="icon-button" type="button" onclick="modalImpresion.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <div class="cert-marcar">
            <p class="help-text" id="impresionAyuda"></p>
            <button type="button" class="btn-small btn-secondary" id="btnMarcarTodos" onclick="marcarTodos()">Marcar todos</button>
        </div>
        <div class="cert-opciones" id="opcionesImpresion"></div>
    </div>
    <div class="modal-footer">
        <?php if ($puedeEditarCertificados): ?>
        <button class="btn-secondary" type="button" onclick="abrirProfesionales()" style="margin-right:auto">Administrar profesionales</button>
        <?php endif; ?>
        <button class="btn-secondary" type="button" onclick="modalImpresion.close()">Cancelar</button>
        <button type="button" class="btn-print" onclick="imprimirSeleccion()">Imprimir</button>
    </div>
</dialog>

<?php if ($puedeEditarCertificados): ?>
<dialog class="modal cert-print-modal" id="modalProfesionales">
    <div class="modal-header">
        <div><span class="eyebrow">Certificados</span><h2>Profesionales que firman</h2></div>
        <button class="icon-button" type="button" onclick="modalProfesionales.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <div class="cert-profesionales" id="listaProfesionales"></div>
        <form id="frmProfesional" class="cert-form-profesional" autocomplete="off">
            <h3 id="profesionalFormTitulo">Nuevo profesional</h3>
            <div class="cert-editor-grid">
                <div class="campo"><label for="profesionalNombre">Nombre completo</label><input id="profesionalNombre" maxlength="<?= LARGO_MAXIMO_NOMBRE_PROFESIONAL ?>" placeholder="Ej.: Dr. Nombre Apellido" required></div>
                <div class="campo"><label for="profesionalRegistro">Registro profesional (R.P.)</label><input id="profesionalRegistro" maxlength="<?= LARGO_MAXIMO_REGISTRO_PROFESIONAL ?>" placeholder="Ej.: 12345" required></div>
            </div>
            <fieldset>
                <legend>Predeterminado para</legend>
                <div class="cert-fichas" id="profesionalPredeterminado">
                    <?php foreach ($catalogoCertificados as $certificado): ?>
                    <label><input type="checkbox" value="<?= $certificado['codigo'] ?>"><?= htmlspecialchars($certificado['corto'], ENT_QUOTES, 'UTF-8') ?></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="form-actions">
                <button type="button" class="btn-secondary" id="btnCancelarProfesional" hidden>Cancelar edición</button>
                <button type="submit" id="btnGuardarProfesional">Agregar profesional</button>
            </div>
        </form>
    </div>
    <div class="modal-footer"><button class="btn-secondary" type="button" onclick="modalProfesionales.close()">Cerrar</button></div>
</dialog>
<?php endif; ?>

<dialog class="modal cert-editor-modal" id="modalEditor">
    <form id="frmCertificado" class="modal-form">
        <div class="modal-header">
            <div><span class="eyebrow">Editar certificado</span><h2 id="editorTitulo">Postulante</h2></div>
            <button class="icon-button" type="button" onclick="cerrarEditor()" aria-label="Cerrar">×</button>
        </div>
        <div class="modal-body">
            <div class="cert-editor">
                <div class="cert-editor-grid">
                    <div class="campo"><label for="selCertificado">Certificado</label><select id="selCertificado"></select></div>
                    <div class="campo" id="campoVariante" hidden><label for="selVariante" id="etiquetaVariante">Opción</label><select id="selVariante"></select></div>
                </div>
                <div>
                    <label id="etiquetaTexto">Texto del certificado</label>
                    <div class="cert-rico">
                        <div class="cert-herramientas" id="herramientas" role="toolbar" aria-label="Formato del texto">
                            <button type="button" data-formato="bold" title="Negrita (Ctrl+B)" aria-label="Negrita"><strong>N</strong></button>
                            <button type="button" data-formato="italic" title="Cursiva (Ctrl+I)" aria-label="Cursiva"><em>K</em></button>
                            <button type="button" data-formato="underline" title="Subrayado (Ctrl+U)" aria-label="Subrayado"><u>S</u></button>
                            <span class="separador"></span>
                            <button type="button" data-formato="insertUnorderedList" title="Lista con viñetas" aria-label="Lista con viñetas"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/></svg></button>
                            <button type="button" data-formato="insertOrderedList" title="Lista numerada" aria-label="Lista numerada">1.</button>
                            <span class="separador"></span>
                            <button type="button" data-formato="justifyLeft" title="Alinear a la izquierda" aria-label="Alinear a la izquierda"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h10M4 18h13"/></svg></button>
                            <button type="button" data-formato="justifyCenter" title="Centrar" aria-label="Centrar"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M7 12h10M5.5 18h13"/></svg></button>
                            <button type="button" data-formato="justifyFull" title="Justificar" aria-label="Justificar"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
                            <span class="separador"></span>
                            <button type="button" data-formato="removeFormat" title="Quitar el formato de la selección">Quitar formato</button>
                            <button type="button" data-formato="undo" title="Deshacer (Ctrl+Z)">Deshacer</button>
                        </div>
                        <div class="cert-texto-rico" id="textoRico" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="etiquetaTexto" spellcheck="true" lang="es"></div>
                    </div>
                    <p class="help-text">El membrete, los datos del postulante y la firma se agregan solos. El profesional se elige al imprimir.</p>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" type="button" id="btnRestablecer" style="margin-right:auto">Restablecer original</button>
            <button class="btn-secondary" type="button" onclick="cerrarEditor()">Cerrar</button>
            <button type="submit">Guardar</button>
        </div>
    </form>
</dialog>

<script>
const puedeEditar = <?= $puedeEditarCertificados ? 'true' : 'false' ?>;
const CATALOGO = <?= json_encode($catalogoCertificados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
let profesionales = <?= json_encode(profesionalesCertificados($conexion), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const NOMBRES = Object.fromEntries(CATALOGO.map(certificado => [certificado.codigo, certificado.nombre]));
let postulantes = [];
let editados = {};
let impresion = null; // { ids, certificados, unico, firmas: {certificado: id elegido a mano} }
let editor = null; // { id, certificados, actual, inicial }

// Los avisos van dentro del cuadro abierto: si no, quedan tapados por el fondo del modal.
function avisar(mensaje, tipo = 'ok') {
    Salus.toast(mensaje, tipo);
    ([...document.querySelectorAll('dialog[open]')].pop() || document.body).appendChild(document.querySelector('.toast-region'));
}

// Prueba de lo más cómodo a lo más apretado hasta que los botones entren en una línea.
function acomodarBotones() {
    const pasos = ['sin-resumen', 'compacto', 'en-filas'];
    encabezadoResultados.classList.remove(...pasos);
    if (window.matchMedia('(max-width: 820px)').matches) return; // En celulares van en un menú desplegable.
    for (const paso of pasos) {
        if (encabezadoResultados.scrollWidth <= encabezadoResultados.clientWidth) return;
        encabezadoResultados.classList.add(paso);
    }
}

let anchoEncabezado = 0;
new ResizeObserver(([entrada]) => {
    if (entrada.contentRect.width === anchoEncabezado) return;
    anchoEncabezado = entrada.contentRect.width;
    acomodarBotones();
}).observe(encabezadoResultados);

async function iniciar() {
    try {
        const escuelas = await Salus.json('backend/designacionesDAO.php?q=listar');
        f_designacion.innerHTML = '<option value="">Todas las escuelas</option>' + escuelas.map(escuela =>
            `<option value="${Number(escuela.id_escuela)}">${Salus.escape(escuela.nombre)}</option>`
        ).join('');
    } catch (error) {
        avisar(error.message, 'error');
    }
}

async function buscar() {
    const params = new URLSearchParams({q:'buscar', texto:txtBuscar.value, designacion:f_designacion.value, fecha:f_fecha.value, orden:'orden_dia'});
    try {
        postulantes = await Salus.json('backend/postulantesDAO.php?' + params);
        editados = {};
        if (postulantes.length) {
            const ids = new URLSearchParams({q:'estados'});
            postulantes.forEach(postulante => ids.append('ids[]', postulante.id_postulante));
            editados = (await Salus.json('backend/informesCertificadosDAO.php?' + ids)).editados || {};
        }
        renderTabla();
    } catch (error) {
        postulantes = [];
        resumen.textContent = 'No se pudo completar la búsqueda.';
        acomodarBotones();
        tabla.innerHTML = '<tr><td colspan="6" class="empty-state">No fue posible cargar los resultados.</td></tr>';
        avisar(error.message, 'error');
    }
}

function renderTabla() {
    resumen.textContent = `${postulantes.length} postulante(s) encontrado(s)`;
    acomodarBotones();
    if (!postulantes.length) {
        tabla.innerHTML = '<tr><td colspan="6" class="empty-state">No hay coincidencias para esos filtros.</td></tr>';
        return;
    }
    tabla.innerHTML = postulantes.map(postulante => {
        const id = Number(postulante.id_postulante);
        const propios = editados[id] || [];
        const estado = propios.length
            ? `<span class="cert-estado">${propios.map(codigo => `<span class="badge badge-success">${Salus.escape(NOMBRES[codigo] || codigo)}</span>`).join('')}</span>`
            : '<span class="help-text">Predeterminados</span>';
        const editar = puedeEditar
            ? `<button class="btn-small btn-secondary" type="button" onclick="abrirEditor(${id})">Editar</button>`
            : '';
        return `<tr>
            <td><strong>${Salus.escape(Salus.ordenNombre(postulante))}</strong><br><small>${Salus.escape(postulante.codigo_informe || '')}</small></td>
            <td>${Salus.escape(Salus.cedula(postulante.ci))}</td>
            <td>${Salus.escape(postulante.edad)} años<br><small>${Salus.escape(postulante.sexo)}</small></td>
            <td>${Salus.escape(postulante.escuela || '—')}</td>
            <td>${estado}</td>
            <td><div class="table-actions">${editar}<button class="btn-small btn-secondary btn-print" type="button" onclick="abrirImpresion(${id})"><span>Imprimir<span class="solo-pc"> individualmente</span></span></button></div></td>
        </tr>`;
    }).join('');
}

/* ---------- Impresión ---------- */

function correspondeCertificado(certificado, postulante) {
    return !certificado.sexo || certificado.sexo === postulante.sexo;
}

// Un botón por certificado: a quienes no les corresponde por sexo se los omite.
function imprimirTodos(codigo) {
    const certificado = CATALOGO.find(item => item.codigo === codigo);
    const ids = postulantes.filter(postulante => correspondeCertificado(certificado, postulante)).map(postulante => Number(postulante.id_postulante));
    if (!ids.length) {
        avisar('No hay postulantes para imprimir.', 'error');
        return;
    }
    impresionRotulo.textContent = `Imprimir todos · ${ids.length} postulante(s)`;
    impresionTitulo.textContent = certificado.nombre;
    impresionAyuda.textContent = 'Elija el profesional que firma.';
    mostrarImpresion({ ids, certificados: [certificado], unico: true, firmas: {} });
}

function abrirImpresion(id) {
    const postulante = postulantes.find(item => Number(item.id_postulante) === id);
    if (!postulante) return;
    impresionRotulo.textContent = 'Imprimir certificados';
    impresionTitulo.textContent = Salus.ordenNombre(postulante);
    impresionAyuda.textContent = 'Marque los certificados y elija el profesional que firma cada uno.';
    mostrarImpresion({
        ids: [id],
        certificados: CATALOGO.filter(certificado => correspondeCertificado(certificado, postulante)),
        unico: false,
        firmas: {},
    });
}

function mostrarImpresion(datos) {
    impresion = datos;
    btnMarcarTodos.hidden = datos.unico;
    opcionesImpresion.innerHTML = datos.certificados.map(({codigo, nombre}) => `<div class="cert-opcion${datos.unico ? ' unica' : ''}" data-certificado="${codigo}">
        ${datos.unico
            ? `<label for="firmante_${codigo}">Profesional</label>`
            : `<label><input type="checkbox" value="${codigo}"><span>${Salus.escape(nombre)}</span></label>`}
        <div class="cert-firmante">
            <select id="firmante_${codigo}" aria-label="Profesional que firma: ${Salus.escape(nombre)}"></select>
            ${puedeEditar ? '<button type="button" class="btn-small btn-secondary" data-predeterminar hidden>Predeterminar</button>' : ''}
        </div>
    </div>`).join('');
    pintarFirmantes();
    actualizarMarcarTodos();
    modalImpresion.showModal();
}

function idPredeterminado(codigo) {
    return String(profesionales.find(profesional => profesional.predeterminado_en.includes(codigo))?.id ?? '');
}

// Cada certificado propone su predeterminado, salvo que se haya elegido otro a mano.
function pintarFirmantes() {
    if (!impresion) return;
    opcionesImpresion.querySelectorAll('[data-certificado]').forEach(fila => {
        const codigo = fila.dataset.certificado;
        const predeterminado = idPredeterminado(codigo);
        const elegido = impresion.firmas[codigo];
        const vigente = elegido === '' || profesionales.some(profesional => String(profesional.id) === elegido);
        const select = fila.querySelector('select');
        select.innerHTML = '<option value="">Sin nombre: línea para firma y sello</option>' + profesionales.map(profesional =>
            `<option value="${profesional.id}">${Salus.escape(profesional.nombre)} · R.P. ${Salus.escape(profesional.registro)}${String(profesional.id) === predeterminado ? ' (predeterminado)' : ''}</option>`
        ).join('');
        select.value = elegido !== undefined && vigente ? elegido : predeterminado;
        const boton = fila.querySelector('[data-predeterminar]');
        if (boton) boton.hidden = select.value === predeterminado;
    });
}

opcionesImpresion.addEventListener('change', event => {
    const fila = event.target.closest('[data-certificado]');
    if (event.target.matches('select')) {
        impresion.firmas[fila.dataset.certificado] = event.target.value;
        const casilla = fila.querySelector('input');
        if (casilla) casilla.checked = true;
        pintarFirmantes();
    }
    actualizarMarcarTodos();
});

opcionesImpresion.addEventListener('click', event => {
    if (!event.target.matches('[data-predeterminar]')) return;
    const fila = event.target.closest('[data-certificado]');
    const id = fila.querySelector('select').value;
    operarProfesional('predeterminar_profesional', { certificado: fila.dataset.certificado, id },
        `${NOMBRES[fila.dataset.certificado]}: ${id ? 'profesional predeterminado actualizado' : 'queda sin profesional predeterminado'}.`);
});

function casillasImpresion() { return [...opcionesImpresion.querySelectorAll('input[type="checkbox"]')]; }

// Los certificados a pedido (corrección RX) solo se marcan a mano.
function casillasHabituales() {
    return casillasImpresion().filter(casilla => !CATALOGO.find(item => item.codigo === casilla.value).a_pedido);
}

function actualizarMarcarTodos() {
    btnMarcarTodos.textContent = casillasHabituales().every(casilla => casilla.checked) ? 'Desmarcar todos' : 'Marcar todos';
}

function marcarTodos() {
    const marcar = !casillasHabituales().every(casilla => casilla.checked);
    (marcar ? casillasHabituales() : casillasImpresion()).forEach(casilla => { casilla.checked = marcar; });
    actualizarMarcarTodos();
}

function imprimirSeleccion() {
    const certificados = impresion.unico
        ? impresion.certificados.map(certificado => certificado.codigo)
        : casillasImpresion().filter(casilla => casilla.checked).map(casilla => casilla.value);
    if (!certificados.length) {
        avisar('Marque al menos un certificado.', 'error');
        return;
    }
    enviarImpresion(impresion.ids, certificados);
    modalImpresion.close();
}

function enviarImpresion(ids, certificados) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'reportes/informe_certificados.php';
    form.target = '_blank';
    const agregar = (nombre, valor) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = nombre;
        input.value = valor;
        form.appendChild(input);
    };
    ids.forEach(id => agregar('ids[]', id));
    certificados.forEach(codigo => {
        agregar('certificados[]', codigo);
        agregar(`profesionales[${codigo}]`, document.getElementById('firmante_' + codigo).value);
    });
    document.body.appendChild(form);
    form.submit();
    form.remove();
}

/* ---------- Profesionales que firman ---------- */

async function operarProfesional(operacion, datos, mensaje) {
    try {
        const respuesta = await Salus.json('backend/informesCertificadosDAO.php?q=' + operacion, { method: 'POST', body: Salus.form(datos) });
        profesionales = respuesta.profesionales;
        pintarFirmantes();
        pintarProfesionales();
        avisar(mensaje);
        return respuesta;
    } catch (error) {
        avisar(error.message, 'error');
        return null;
    }
}

<?php if ($puedeEditarCertificados): ?>
let idProfesional = 0; // El que se está editando; 0 = nuevo.

function abrirProfesionales() {
    pintarProfesionales();
    editarProfesional();
    modalProfesionales.showModal();
}

function pintarProfesionales() {
    const cortos = Object.fromEntries(CATALOGO.map(certificado => [certificado.codigo, certificado.corto]));
    listaProfesionales.innerHTML = profesionales.map(({id, nombre, registro, predeterminado_en}) => `<div class="cert-profesional">
        <div>
            <strong>${Salus.escape(nombre)}</strong> <small>R.P. ${Salus.escape(registro)}</small>
            ${predeterminado_en.length ? `<br><span class="cert-estado">${predeterminado_en.map(codigo => `<span class="badge badge-success">${Salus.escape(cortos[codigo] || codigo)}</span>`).join('')}</span>` : ''}
        </div>
        <div class="table-actions">
            <button type="button" class="btn-small btn-secondary" data-editar="${id}">Editar</button>
            <button type="button" class="btn-small btn-danger" data-quitar="${id}">Quitar</button>
        </div>
    </div>`).join('') || '<p class="empty-state">Todavía no hay profesionales. Agregue el primero.</p>';
}

// Sin id prepara el alta. Si se vino de un certificado que no tiene predeterminado, lo propone.
function editarProfesional(id = 0) {
    const profesional = profesionales.find(item => item.id === id);
    idProfesional = profesional ? id : 0;
    const unico = impresion?.unico ? impresion.certificados[0].codigo : null;
    const marcados = profesional ? profesional.predeterminado_en : (unico && !idPredeterminado(unico) ? [unico] : []);
    profesionalNombre.value = profesional?.nombre ?? '';
    profesionalRegistro.value = profesional?.registro ?? '';
    profesionalPredeterminado.querySelectorAll('input').forEach(casilla => { casilla.checked = marcados.includes(casilla.value); });
    profesionalFormTitulo.textContent = profesional ? 'Editar profesional' : 'Nuevo profesional';
    btnGuardarProfesional.textContent = profesional ? 'Guardar cambios' : 'Agregar profesional';
    btnCancelarProfesional.hidden = !profesional;
    if (profesional) profesionalNombre.focus();
}

btnCancelarProfesional.addEventListener('click', () => editarProfesional());

listaProfesionales.addEventListener('click', async event => {
    const { editar, quitar } = event.target.dataset;
    if (editar) editarProfesional(Number(editar));
    if (!quitar) return;
    const profesional = profesionales.find(item => item.id === Number(quitar));
    if (!confirm(`¿Quitar a ${profesional.nombre} de los profesionales que firman?`)) return;
    if (await operarProfesional('quitar_profesional', { id: quitar }, 'Profesional quitado.')) editarProfesional();
});

frmProfesional.addEventListener('submit', async event => {
    event.preventDefault();
    const nuevo = !idProfesional;
    const respuesta = await operarProfesional('guardar_profesional', {
        id: idProfesional,
        nombre: profesionalNombre.value,
        registro: profesionalRegistro.value,
        predeterminado_en: JSON.stringify([...profesionalPredeterminado.querySelectorAll('input:checked')].map(casilla => casilla.value)),
    }, nuevo ? 'Profesional agregado.' : 'Profesional actualizado.');
    if (!respuesta) return;
    // El recién agregado queda elegido para el certificado que se está por imprimir.
    if (nuevo && impresion?.unico) {
        impresion.firmas[impresion.certificados[0].codigo] = String(respuesta.id);
        pintarFirmantes();
    }
    editarProfesional();
});
<?php endif; ?>

/* ---------- Editor ---------- */

async function abrirEditor(id) {
    const postulante = postulantes.find(item => Number(item.id_postulante) === id);
    if (!puedeEditar || !postulante) return;
    try {
        const detalle = await Salus.json('backend/informesCertificadosDAO.php?' + new URLSearchParams({q:'detalle', id_postulante:id}));
        editor = { id, certificados: detalle.certificados, actual: null, inicial: '' };
        editorTitulo.textContent = Salus.ordenNombre(postulante);
        mostrarCertificado(detalle.certificados[0].codigo);
        modalEditor.showModal();
    } catch (error) {
        avisar(error.message, 'error');
    }
}

function listarCertificados() {
    selCertificado.innerHTML = editor.certificados.map(certificado =>
        `<option value="${certificado.codigo}">${Salus.escape(certificado.nombre)}${certificado.editado ? ' · editado' : ''}</option>`
    ).join('');
    selCertificado.value = editor.actual.codigo;
}

function mostrarCertificado(codigo) {
    const certificado = editor.certificados.find(item => item.codigo === codigo);
    editor.actual = certificado;
    listarCertificados();

    campoVariante.hidden = !certificado.resultado.variante;
    etiquetaVariante.textContent = certificado.etiqueta_variantes;
    selVariante.innerHTML = certificado.predeterminados.map(opcion =>
        `<option value="${opcion.variante ?? ''}">${Salus.escape(opcion.nombre)}</option>`
    ).join('');
    selVariante.value = certificado.resultado.variante ?? '';

    ponerContenido(certificado.resultado);
    editor.inicial = huellaEditor();
}

// El HTML llega saneado por el servidor.
function ponerContenido(contenido) { textoRico.innerHTML = contenido.texto; }

function leerEditor() {
    return { variante: campoVariante.hidden ? null : selVariante.value, texto: textoRico.innerHTML };
}

function huellaEditor() { return JSON.stringify(leerEditor()); }

function hayCambios() { return editor?.actual && huellaEditor() !== editor.inicial; }

function confirmarDescarte() {
    return !hayCambios() || confirm('Hay cambios sin guardar en este certificado. ¿Descartarlos?');
}

function cerrarEditor() {
    if (!confirmarDescarte()) return;
    modalEditor.close();
}

modalEditor.addEventListener('cancel', event => { if (!confirmarDescarte()) event.preventDefault(); });

selCertificado.addEventListener('change', () => {
    const codigo = selCertificado.value;
    if (!confirmarDescarte()) {
        selCertificado.value = editor.actual.codigo;
        return;
    }
    mostrarCertificado(codigo);
});

// Al cambiar la opción (p. ej. falta un testículo) se reescribe el texto que le corresponde.
let varianteAnterior = '';
selVariante.addEventListener('focus', () => { varianteAnterior = selVariante.value; });
selVariante.addEventListener('change', () => {
    const opcion = editor.actual.predeterminados.find(item => item.variante === selVariante.value);
    const previa = editor.actual.predeterminados.find(item => item.variante === varianteAnterior);
    if (previa && contenidoPersonalizado(previa) && !confirm('El texto de este certificado fue modificado. ¿Reemplazarlo por el que corresponde a la opción elegida?')) {
        selVariante.value = varianteAnterior;
        return;
    }
    varianteAnterior = selVariante.value;
    ponerContenido(opcion);
});

function contenidoPersonalizado(predeterminado) {
    const comparar = document.createElement('div');
    comparar.innerHTML = predeterminado.texto;
    return textoRico.innerHTML !== comparar.innerHTML;
}

async function enviarCertificado(accion, datos) {
    const certificado = editor.actual;
    const respuesta = await Salus.json('backend/informesCertificadosDAO.php?q=' + accion, {
        method: 'POST',
        body: Salus.form({ id_postulante: editor.id, certificado: certificado.codigo, ...datos })
    });
    certificado.resultado = respuesta.resultado;
    certificado.editado = respuesta.editado;
    editados[editor.id] = editor.certificados.filter(item => item.editado).map(item => item.codigo);
    renderTabla();
    mostrarCertificado(certificado.codigo);
}

frmCertificado.addEventListener('submit', async event => {
    event.preventDefault();
    try {
        await enviarCertificado('guardar', { resultado: JSON.stringify(leerEditor()) });
        avisar(`${editor.actual.nombre}: cambios guardados.`);
    } catch (error) {
        avisar(error.message, 'error');
    }
});

btnRestablecer.addEventListener('click', async () => {
    if (!confirm('¿Volver al texto original de este certificado? Se pierden los cambios guardados.')) return;
    try {
        await enviarCertificado('restablecer', {});
        avisar(`${editor.actual.nombre}: se restableció el texto original.`);
    } catch (error) {
        avisar(error.message, 'error');
    }
});

/* ---------- Texto enriquecido ---------- */

document.execCommand('defaultParagraphSeparator', false, 'p');

// mousedown: evita que el botón le quite la selección al texto.
herramientas.addEventListener('mousedown', event => event.preventDefault());
herramientas.addEventListener('click', event => {
    const boton = event.target.closest('[data-formato]');
    if (!boton) return;
    textoRico.focus();
    document.execCommand(boton.dataset.formato);
    actualizarHerramientas();
});

function actualizarHerramientas() {
    if (!textoRico.contains(document.getSelection()?.anchorNode)) return;
    herramientas.querySelectorAll('[data-formato]').forEach(boton => {
        const formato = boton.dataset.formato;
        if (['removeFormat', 'undo'].includes(formato)) return;
        boton.setAttribute('aria-pressed', document.queryCommandState(formato) ? 'true' : 'false');
    });
}
document.addEventListener('selectionchange', actualizarHerramientas);

// Se pega solo el texto: los estilos de Word o de una web no van al certificado.
textoRico.addEventListener('paste', event => {
    event.preventDefault();
    document.execCommand('insertText', false, (event.clipboardData || window.clipboardData).getData('text/plain'));
});
textoRico.addEventListener('drop', event => event.preventDefault());

Salus.filtrosAutomaticos([txtBuscar, f_designacion, f_fecha], buscar);
iniciar().then(buscar);
</script>
<?php include 'footer.php'; ?>
