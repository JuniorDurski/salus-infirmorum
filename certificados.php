<?php
include 'conexion.php';
require_once __DIR__ . '/backend/informes_certificados_service.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'reportes.certificados.imprimir');
$puedeEditarCertificados = tienePermiso($usuarioAutenticado, 'reportes.certificados.editar');
$catalogoCertificados = [];
foreach (plantillasCertificados() as $codigo => $plantilla) {
    $catalogoCertificados[] = ['codigo' => $codigo, 'nombre' => $plantilla['nombre'], 'corto' => $plantilla['corto'], 'sexo' => $plantilla['sexo'] ?? null];
}
$tituloPagina = 'Certificados';
include 'menu.php';
?>

<style>
.cert-print-modal { width: min(560px, calc(100vw - 30px)); }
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
.cert-opciones label { display: flex; align-items: center; gap: 10px; margin: 0; padding: 11px 13px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-2); color: var(--text); cursor: pointer; font-weight: 650; }
.cert-opciones label:hover { border-color: var(--primary); }
.cert-marcar { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
.cert-marcar p { margin: 0; }
.cert-editor-modal { width: min(980px, calc(100vw - 30px)); max-height: 94vh; }
.cert-editor { display: grid; gap: 16px; }
.cert-editor .campo { margin: 0; }
.cert-editor-grid { display: grid; gap: 13px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.cert-seccion { border: 1px solid var(--border); border-radius: 12px; padding: 15px; }
.cert-seccion h3 { margin: 0 0 13px; }
.cert-seccion[hidden], .cert-editor .campo[hidden] { display: none; }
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
@media (max-width: 700px) { .cert-editor-grid { grid-template-columns: 1fr; } }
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
        <div class="acciones-impresion">
            <span class="eco-print-label">Imprimir todos:</span>
            <span id="botonesImpresion">
                <?php foreach ($catalogoCertificados as $certificado): ?>
                <button type="button" class="btn-secondary btn-small btn-print" onclick="imprimirTodos('<?= $certificado['codigo'] ?>')"><?= htmlspecialchars($certificado['corto'], ENT_QUOTES, 'UTF-8') ?></button>
                <?php endforeach; ?>
            </span>
        </div>
    </div>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Postulante</th><th>Documento</th><th>Edad / sexo</th><th>Escuela</th><th>Certificados editados</th><th></th></tr></thead>
        <tbody id="tabla"><tr><td colspan="6" class="empty-state">No se realizó ninguna búsqueda.</td></tr></tbody>
    </table></div>
</section>

<dialog class="modal cert-print-modal" id="modalImpresion">
    <div class="modal-header">
        <div><span class="eyebrow">Imprimir certificados</span><h2 id="impresionTitulo">Seleccionar certificados</h2></div>
        <button class="icon-button" type="button" onclick="modalImpresion.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <div class="cert-marcar">
            <p class="help-text">Marque los certificados que desea imprimir.</p>
            <button type="button" class="btn-small btn-secondary" id="btnMarcarTodos" onclick="marcarTodos()">Marcar todos</button>
        </div>
        <div class="cert-opciones" id="opcionesImpresion"></div>
    </div>
    <div class="modal-footer">
        <button class="btn-secondary" type="button" onclick="modalImpresion.close()">Cancelar</button>
        <button type="button" onclick="imprimirSeleccion()">Imprimir</button>
    </div>
</dialog>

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
                <section class="cert-seccion" id="seccionHallazgos" hidden>
                    <h3>Examen físico</h3>
                    <div class="cert-editor-grid" id="camposHallazgos"></div>
                </section>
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
                    <p class="help-text">El membrete, los datos del postulante y la firma se agregan solos al imprimir.</p>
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
const NOMBRES = Object.fromEntries(CATALOGO.map(certificado => [certificado.codigo, certificado.nombre]));
let postulantes = [];
let editados = {};
let idImpresion = null;
let editor = null; // { id, certificados, actual, inicial }

// Los avisos van dentro del cuadro abierto: si no, quedan tapados por el fondo del modal.
function avisar(mensaje, tipo = 'ok') {
    Salus.toast(mensaje, tipo);
    (document.querySelector('dialog[open]') || document.body).appendChild(document.querySelector('.toast-region'));
}

// Prueba de lo más cómodo a lo más apretado hasta que los botones entren en una línea.
function acomodarBotones() {
    const pasos = ['sin-resumen', 'compacto', 'en-filas'];
    encabezadoResultados.classList.remove(...pasos);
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
            <td><div class="table-actions">${editar}<button class="btn-small btn-secondary btn-print" type="button" onclick="abrirImpresion(${id})">Imprimir individualmente</button></div></td>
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
    const compatibles = postulantes.filter(postulante => correspondeCertificado(certificado, postulante));
    enviarImpresion(compatibles.map(postulante => Number(postulante.id_postulante)), [codigo]);
}

function abrirImpresion(id) {
    const postulante = postulantes.find(item => Number(item.id_postulante) === id);
    if (!postulante) return;
    idImpresion = id;
    impresionTitulo.textContent = Salus.ordenNombre(postulante);
    opcionesImpresion.innerHTML = CATALOGO.filter(certificado => correspondeCertificado(certificado, postulante)).map(certificado =>
        `<label><input type="checkbox" value="${certificado.codigo}"><span>${Salus.escape(certificado.nombre)}</span></label>`
    ).join('');
    actualizarMarcarTodos();
    modalImpresion.showModal();
}

function casillasImpresion() { return [...opcionesImpresion.querySelectorAll('input')]; }

function actualizarMarcarTodos() {
    btnMarcarTodos.textContent = casillasImpresion().every(casilla => casilla.checked) ? 'Desmarcar todos' : 'Marcar todos';
}

function marcarTodos() {
    const marcar = !casillasImpresion().every(casilla => casilla.checked);
    casillasImpresion().forEach(casilla => { casilla.checked = marcar; });
    actualizarMarcarTodos();
}

function imprimirSeleccion() {
    const certificados = casillasImpresion().filter(casilla => casilla.checked).map(casilla => casilla.value);
    if (!certificados.length) {
        avisar('Marque al menos un certificado.', 'error');
        return;
    }
    enviarImpresion([idImpresion], certificados);
    modalImpresion.close();
}

function enviarImpresion(ids, certificados) {
    if (!ids.length) {
        avisar('No hay postulantes para imprimir.', 'error');
        return;
    }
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
    certificados.forEach(codigo => agregar('certificados[]', codigo));
    document.body.appendChild(form);
    form.submit();
    form.remove();
}

opcionesImpresion.addEventListener('change', actualizarMarcarTodos);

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

    seccionHallazgos.hidden = !certificado.campos.length;
    camposHallazgos.innerHTML = certificado.campos.map(campo => `<div class="campo">
        <label for="hallazgo_${campo.clave}">${Salus.escape(campo.etiqueta)}</label>
        <input id="hallazgo_${campo.clave}" data-hallazgo="${campo.clave}" maxlength="<?= LARGO_MAXIMO_HALLAZGO_CERTIFICADO ?>" required>
    </div>`).join('');
    ponerContenido(certificado.resultado);
    editor.inicial = huellaEditor();
}

// Escribe hallazgos y texto. El HTML llega saneado por el servidor.
function ponerContenido(contenido) {
    camposHallazgos.querySelectorAll('[data-hallazgo]').forEach(campo => {
        campo.value = contenido.hallazgos[campo.dataset.hallazgo] ?? '';
    });
    textoRico.innerHTML = contenido.texto;
}

function leerEditor() {
    const hallazgos = {};
    camposHallazgos.querySelectorAll('[data-hallazgo]').forEach(campo => { hallazgos[campo.dataset.hallazgo] = campo.value; });
    return { variante: campoVariante.hidden ? null : selVariante.value, hallazgos, texto: textoRico.innerHTML };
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

// Al cambiar la opción (p. ej. falta un testículo) se reescriben los hallazgos y el texto que le corresponden.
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
    return textoRico.innerHTML !== comparar.innerHTML
        || [...camposHallazgos.querySelectorAll('[data-hallazgo]')].some(campo => campo.value !== predeterminado.hallazgos[campo.dataset.hallazgo]);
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
