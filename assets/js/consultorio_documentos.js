/*
 * Documentos clínicos: historial médico, vista de un documento, certificados y recetario.
 * Lo usan Pacientes y Consultorio. Se carga después de consultorio.js.
 */
(function () {
    'use strict';
    const C = window.Consultorio, { escapar, pedir, permisos, campo, crearVentana } = C;
    const DAO = 'backend/consultorioDAO.php?q=';
    const TIPOS = { FICHA: 'Ficha médica', CERTIFICADO: 'Certificado', RECETA: 'Receta' };
    const avisarError = error => Salus.toast(error.message, 'error');
    const imprimir = datos => C.imprimir(datos).catch(avisarError);

    /** Página del documento dentro de un marco aislado: sin scripts ni acceso a la sesión. */
    const marcoDocumento = html => {
        const marco = document.createElement('iframe');
        marco.className = 'marco-documento'; marco.title = 'Vista del documento';
        marco.setAttribute('sandbox', ''); marco.srcdoc = html;
        return marco;
    };

    /* ---------- Lista de documentos (historial y consulta en curso) ---------- */

    /** Filas de documentos con Ver e Imprimir. Los clics se atienden en atenderDocumentos(). */
    function filasDocumentos(documentos) {
        return `<ul class="lista-documentos">${documentos.map(d => `<li class="${d.anulado ? 'anulado' : ''}">
            <div><strong>${escapar(d.titulo)}</strong><small>${TIPOS[d.tipo]} · ${escapar(d.fecha)}${d.rectificado ? ' · Rectificado' : ''}${d.anulado ? ` · Anulado: ${escapar(d.motivo_anulacion)}` : ''}</small></div>
            <div class="table-actions"><button type="button" class="btn-small btn-secondary" data-ver="${d.id_documento}">Ver</button>
            <button type="button" class="btn-small btn-secondary" data-imprimir="${d.id_documento}">Imprimir</button></div></li>`).join('')}</ul>`;
    }
    /** preparar() se ejecuta antes de imprimir: guarda lo que esté pendiente. */
    function atenderDocumentos(caja, alCambiar, preparar = async () => {}) {
        const imprimirListo = datos => imprimir(async () => { await preparar(); return datos; });
        caja.addEventListener('click', evento => {
            const boton = evento.target.closest('button');
            if (!boton) return;
            if (boton.dataset.ver) verDocumento(boton.dataset.ver, { alCambiar });
            else if (boton.dataset.imprimir) imprimirListo({ documento: boton.dataset.imprimir });
            else if (boton.dataset.imprimirConsulta) imprimirListo({ consulta: boton.dataset.imprimirConsulta });
        });
    }

    /* ---------- Historial médico ---------- */

    let ventanaHistorial = null, pacienteHistorial = null;
    async function abrirHistorial(idPaciente, nombre = '') {
        if (!ventanaHistorial) {
            ventanaHistorial = crearVentana({
                clase: 'modal-medium', antetitulo: 'Historial médico',
                cuerpo: '<div data-ref="lista"></div>',
                pie: '<button type="button" class="btn-secondary" data-cerrar>Cerrar</button><button type="button" data-ref="imprimir" hidden>Imprimir historial completo</button>'
            });
            atenderDocumentos(ventanaHistorial.refs.lista, () => cargarHistorial());
            ventanaHistorial.refs.imprimir.addEventListener('click', () => imprimir({ historial: pacienteHistorial }));
        }
        pacienteHistorial = Number(idPaciente);
        ventanaHistorial.refs.titulo.textContent = nombre || 'Paciente';
        ventanaHistorial.refs.lista.innerHTML = '<p class="empty-state">Cargando…</p>';
        ventanaHistorial.refs.imprimir.hidden = true;
        ventanaHistorial.abrir();
        await cargarHistorial();
    }
    async function cargarHistorial() {
        const { refs } = ventanaHistorial, id = pacienteHistorial;
        try {
            const h = await pedir(`backend/historialMedicoDAO.php?id_paciente=${id}`);
            if (id !== pacienteHistorial) return;
            refs.titulo.textContent = h.paciente.nombre;
            const conDocumentos = h.consultas.some(c => c.documentos.some(d => !d.anulado));
            refs.imprimir.hidden = !conDocumentos;
            refs.lista.innerHTML = `<div class="con-foto">${C.foto(h.paciente)}<p class="help-text">${escapar(Salus.cedula(h.paciente.documento))} · ${escapar(h.paciente.edad)} · ${h.consultas.length} consulta(s)${h.parcial ? '. Se muestran solamente las consultas que atendió usted.' : ''}</p></div>`
                + (h.consultas.length ? h.consultas.map(c => `<section class="consulta-historial">
                    <header><div><h3>${escapar(c.fecha)} · ${escapar(c.hora)}${c.hora_fin ? ` a ${escapar(c.hora_fin)}` : ''}</h3>
                        <small>${escapar(c.profesional)}${c.especialidad ? ` · ${escapar(c.especialidad)}` : ''}</small></div>
                        <span class="badge ${c.finalizada ? 'badge-success' : 'badge-warn'}">${c.finalizada ? 'Finalizada' : 'En curso'}</span></header>
                    ${c.documentos.length ? filasDocumentos(c.documentos) : '<p class="help-text">Sin documentos.</p>'}
                    ${c.documentos.filter(d => !d.anulado).length > 1 ? `<button type="button" class="btn-small btn-secondary" data-imprimir-consulta="${c.id_consulta}">Imprimir todos los documentos de esta consulta</button>` : ''}
                </section>`).join('') : '<p class="empty-state">Todavía no tiene consultas.</p>');
        } catch (error) { refs.lista.innerHTML = `<p class="empty-state">${escapar(error.message)}</p>`; }
    }

    /* ---------- Vista de un documento ---------- */

    let ventanaVista = null, trabajoVista = null;
    async function verDocumento(id, { alCambiar = () => {} } = {}) {
        ventanaVista ??= crearVentanaVista();
        const ocupada = trabajoVista = { id: Number(id), alCambiar, datos: null };
        ventanaVista.refs.marco.innerHTML = '<p class="empty-state">Cargando…</p>';
        ventanaVista.refs.opciones.hidden = true;
        ventanaVista.refs.titulo.textContent = 'Documento';
        ventanaVista.abrir();
        try { await cargarDocumento(); }
        catch (error) { if (trabajoVista === ocupada) { ventanaVista.cerrar(); avisarError(error); } }
    }
    function crearVentanaVista() {
        const ventana = crearVentana({
            clase: 'modal-medium modal-documento',
            cuerpo: `<div data-ref="opciones" class="opciones-documento">${campo('version', 'Versión', '<select></select>')}<p class="help-text" data-ref="motivo"></p></div><div data-ref="marco"></div>`,
            pie: `<button type="button" class="btn-danger" data-ref="anular">Anular</button>
                <button type="button" class="btn-secondary" data-ref="cambiarFecha">Cambiar fecha</button>
                <button type="button" class="btn-secondary" data-ref="editar">Editar</button>
                <button type="button" class="btn-secondary" data-cerrar>Cerrar</button><button type="button" data-ref="imprimir">Imprimir</button>`
        });
        const { refs } = ventana;
        refs.version.addEventListener('change', () => cargarDocumento(refs.version.value).catch(avisarError));
        refs.imprimir.addEventListener('click', () => imprimir({ documento: trabajoVista.id, version: refs.version.value }));
        refs.editar.addEventListener('click', editarDocumento);
        refs.anular.addEventListener('click', anularDocumento);
        refs.cambiarFecha.addEventListener('click', cambiarFecha);
        return ventana;
    }
    async function cargarDocumento(version = '') {
        const trabajo = trabajoVista, { refs } = ventanaVista;
        const r = await pedir(`${DAO}documento&id_documento=${trabajo.id}${version ? `&version=${Number(version)}` : ''}`);
        if (trabajo !== trabajoVista) return;
        trabajo.datos = r;
        const d = r.documento, mostrada = Number(version) || d.version, elegida = r.versiones.find(v => Number(v.version) === mostrada);
        refs.antetitulo.textContent = TIPOS[d.tipo]; refs.titulo.textContent = d.titulo;
        refs.opciones.hidden = r.versiones.length < 2;
        refs.version.innerHTML = r.versiones.map(v => `<option value="${Number(v.version)}">Versión ${Number(v.version)} · ${escapar(v.guardado)} · ${escapar(v.usuario)}${Number(v.es_rectificacion) ? ' · Rectificación' : ''}</option>`).join('');
        refs.version.value = mostrada;
        refs.motivo.textContent = elegida?.motivo ? `Motivo: ${elegida.motivo}` : '';
        refs.marco.replaceChildren(marcoDocumento(r.html));
        const esUltima = mostrada === d.version;
        refs.editar.hidden = !d.editable || !esUltima;
        refs.editar.textContent = d.finalizada ? 'Rectificar' : 'Editar';
        refs.anular.hidden = !d.editable || !esUltima || d.tipo === 'FICHA';
        refs.cambiarFecha.hidden = !d.puede_cambiar_fecha || !esUltima;
    }
    function editarDocumento() {
        const { datos: { documento: d, variables }, alCambiar } = trabajoVista;
        if (d.tipo === 'FICHA') { location.href = `ficha_medica.php?consulta=${d.id_consulta}${d.finalizada ? '&rectificar=1' : ''}`; return; }
        ventanaVista.cerrar();
        (d.tipo === 'CERTIFICADO' ? abrirCertificado : abrirReceta)({ consulta: { id_consulta: d.id_consulta }, documento: d, variables, alGuardar: alCambiar });
    }
    async function anularDocumento() {
        const { id, alCambiar } = trabajoVista;
        const motivo = await C.pedirTexto({ titulo: 'Anular documento', detalle: 'El documento queda en el historial, marcado como anulado. No se puede deshacer.', boton: 'Anular documento', peligro: true, minimo: 5 });
        if (motivo === null) return;
        ventanaVista.ocupar(async () => {
            await pedir(`${DAO}anular`, { id_documento: id, motivo });
            Salus.toast('Documento anulado.'); ventanaVista.cerrar(); alCambiar();
        });
    }
    function cambiarFecha() {
        const { id, datos, alCambiar } = trabajoVista;
        const ventana = crearVentana({
            clase: 'modal-small', titulo: 'Cambiar la fecha de emisión', cuerpo: campo('fecha_emision', 'Fecha de emisión *', '<input type="date" required>'),
            pie: `${C.botonCancelar}<button type="submit">Guardar</button>`,
            alEnviar: async () => {
                await pedir(`${DAO}cambiar_fecha_receta`, { id_documento: id, fecha_emision: ventana.refs.fecha_emision.value });
                Salus.toast('Fecha actualizada.'); ventana.cerrar(); await cargarDocumento(); alCambiar();
            }
        });
        ventana.refs.fecha_emision.value = datos.documento.fecha_emision;
        ventana.dialogo.addEventListener('close', () => ventana.dialogo.remove());
        ventana.abrir();
    }

    /* ---------- Guardar, ver e imprimir desde una ventana de edición ---------- */

    const PIE_EDICION = `${C.botonCancelar}<button type="button" class="btn-secondary" data-ref="previa">Vista previa</button>
        <button type="submit" class="btn-secondary" value="guardar">Guardar</button><button type="submit" value="imprimir">Imprimir</button>`;
    const CAMPO_MOTIVO = `<div data-ref="cajaMotivo" hidden>${campo('motivo', 'Motivo de la rectificación *', '<input maxlength="500">', 'La consulta está finalizada: la versión anterior se conserva.')}</div>`;

    /**
     * Estado de un documento que se está escribiendo. El token identifica el documento nuevo:
     * si la respuesta del servidor se pierde y se vuelve a guardar, no se duplica.
     */
    const nuevoTrabajo = ({ consulta, documento, variables, alGuardar }) => ({
        idConsulta: Number(consulta.id_consulta), documento, variables, alGuardar: alGuardar || (() => {}),
        token: C.uuid(), idDocumento: documento?.id_documento || 0, version: documento?.version || 0, rectifica: Boolean(documento?.finalizada)
    });
    const prepararMotivo = (refs, trabajo) => { refs.cajaMotivo.hidden = !trabajo.rectifica; refs.motivo.value = ''; refs.motivo.required = trabajo.rectifica; };

    async function guardarDocumento(ventana, trabajo, operacion, datos, boton) {
        const guardar = async () => {
            const r = await pedir(`${DAO}${operacion}`, {
                id_consulta: trabajo.idConsulta, id_documento: trabajo.idDocumento, version: trabajo.version, token: trabajo.token,
                motivo: ventana.refs.motivo.value.trim(), ...datos
            });
            trabajo.idDocumento = r.id_documento; trabajo.version = r.version;
            return { documento: r.id_documento };
        };
        if (boton?.value === 'imprimir') await C.imprimir(guardar);
        else { await guardar(); Salus.toast('Documento guardado.'); }
        ventana.cerrar();
        trabajo.alGuardar();
    }
    async function mostrarPrevia(ventana, trabajo, tipo, datos) {
        const { html } = await pedir(`${DAO}vista_previa`, { id_consulta: trabajo.idConsulta, id_documento: trabajo.idDocumento, token: trabajo.token, tipo, ...datos });
        const previa = crearVentana({
            clase: 'modal-medium modal-documento', antetitulo: 'Vista previa', titulo: 'Así se va a imprimir', cuerpo: '<div data-ref="marco"></div>',
            pie: '<button type="button" class="btn-secondary" data-cerrar>Volver a editar</button><button type="button" class="btn-secondary" value="guardar">Guardar</button><button type="button" value="imprimir">Imprimir</button>'
        });
        previa.refs.marco.replaceChildren(marcoDocumento(html));
        previa.dialogo.addEventListener('close', () => previa.dialogo.remove());
        // Guardar e Imprimir son los mismos botones de la ventana de edición, con sus validaciones.
        previa.dialogo.querySelectorAll('.modal-footer button[value]').forEach(boton => boton.addEventListener('click', () => {
            previa.cerrar();
            ventana.dialogo.querySelector(`.modal-footer button[value="${boton.value}"]`).click();
        }));
        previa.abrir();
    }

    /* ---------- Certificados ---------- */

    let ventanaCertificado = null, trabajoCertificado = null;
    /** Mismas reglas que resolverTextoPlantilla() en consultorio_plantillas_service.php, que es la que vale. */
    function resolverTexto(texto, valores) {
        const dato = clave => String(valores[clave] ?? '').trim();
        return texto
            .replace(/\[\[([\s\S]*?)\]\]/g, (_, tramo) => [...tramo.matchAll(/\{\{\s*([a-z0-9_.]+)\s*\}\}/g)].some(m => !dato(m[1])) ? '' : tramo)
            .replace(/\{\{\s*([a-z0-9_.]+)\s*\}\}(?=([\s\S]?))/g, (_, clave, sigue) => {
                const valor = /^\d{4}-\d{2}-\d{2}$/.test(dato(clave)) ? C.fecha(dato(clave)) : dato(clave);
                return sigue === '.' || sigue === ',' ? valor.replace(/[\s.,;]+$/, '') : valor;
            })
            .split('\n').map(linea => linea.trim()).filter(Boolean).join('\n');
    }
    async function abrirCertificado(opciones) {
        ventanaCertificado ??= crearVentanaCertificado();
        const { refs } = ventanaCertificado, trabajo = trabajoCertificado = nuevoTrabajo(opciones);
        refs.antetitulo.textContent = opciones.consulta.paciente || 'Consulta';
        refs.titulo.textContent = trabajo.documento ? `${trabajo.rectifica ? 'Rectificar' : 'Editar'}: ${trabajo.documento.titulo}` : 'Nuevo certificado o constancia';
        refs.cajaPlantilla.hidden = Boolean(trabajo.documento);
        prepararMotivo(refs, trabajo);
        refs.formulario.innerHTML = '';
        trabajo.estructura = null;
        ventanaCertificado.hayCambios = () => Boolean(trabajo.tocado);
        try {
            if (trabajo.documento) {
                const c = trabajo.documento.contenido;
                trabajo.idPlantilla = c.plantilla.id;
                pintarCertificado(c.plantilla.estructura, trabajo.variables, c.campos || {}, c.manuales || {}, c.verificado);
            } else {
                const { plantillas } = await pedir(`${DAO}plantillas`);
                const grupos = new Map();
                plantillas.forEach(p => grupos.set(p.categoria, [...(grupos.get(p.categoria) || []), p]));
                trabajo.plantillas = plantillas;
                refs.plantilla.innerHTML = '<option value="">Seleccione una plantilla</option>' + [...grupos].map(([categoria, lista]) =>
                    `<optgroup label="${escapar(categoria)}">${lista.map(p => `<option value="${Number(p.id_plantilla)}">${escapar(p.nombre)}</option>`).join('')}</optgroup>`).join('');
                refs.finalidad.textContent = '';
            }
        } catch (error) { avisarError(error); return; }
        ventanaCertificado.abrir();
    }
    function crearVentanaCertificado() {
        const ventana = crearVentana({
            clase: 'modal-medium',
            cuerpo: `<div data-ref="cajaPlantilla">${campo('plantilla', 'Plantilla *', '<select></select>')}<p class="help-text" data-ref="finalidad"></p></div>
                ${CAMPO_MOTIVO}<div data-ref="formulario"></div>`,
            pie: PIE_EDICION,
            alEnviar: boton => {
                exigirPlantilla();
                return guardarDocumento(ventanaCertificado, trabajoCertificado, 'guardar_certificado', datosCertificado(), boton);
            }
        });
        const { refs } = ventana;
        refs.plantilla.addEventListener('change', () => ventana.ocupar(elegirPlantilla));
        refs.previa.addEventListener('click', () => ventana.ocupar(async () => {
            exigirPlantilla();
            await mostrarPrevia(ventana, trabajoCertificado, 'CERTIFICADO', datosCertificado());
        }));
        refs.formulario.addEventListener('input', evento => {
            trabajoCertificado.tocado = true;
            if (evento.target.dataset.seccion) marcarManual(evento.target.closest('.seccion-certificado'), true);
            else actualizarTextos();
        });
        refs.formulario.addEventListener('click', evento => {
            const boton = evento.target.closest('[data-restablecer]');
            if (boton) { marcarManual(boton.closest('.seccion-certificado'), false); actualizarTextos(); }
        });
        return ventana;
    }
    const exigirPlantilla = () => { if (!trabajoCertificado.estructura) throw new Error('Seleccione una plantilla.'); };
    async function elegirPlantilla() {
        const { refs } = ventanaCertificado, trabajo = trabajoCertificado, id = Number(refs.plantilla.value);
        if (trabajo.tocado && !confirm('Se perderá lo escrito en esta plantilla. ¿Cambiar de todos modos?')) { refs.plantilla.value = trabajo.idPlantilla; return; }
        trabajo.tocado = false; trabajo.estructura = null; trabajo.idPlantilla = id; refs.formulario.innerHTML = '';
        refs.finalidad.textContent = trabajo.plantillas.find(p => Number(p.id_plantilla) === id)?.finalidad || '';
        if (!id) return;
        const r = await pedir(`${DAO}plantilla&id_consulta=${trabajo.idConsulta}&id_plantilla=${id}`);
        if (trabajo !== trabajoCertificado || trabajo.idPlantilla !== id) return;
        const e = r.plantilla.estructura;
        pintarCertificado(e, r.variables, Object.fromEntries(e.campos.map(c => [c.id, c.valor])), {}, false);
    }
    function pintarCertificado(estructura, variables, valores, manuales, verificado) {
        const { refs } = ventanaCertificado, trabajo = trabajoCertificado;
        trabajo.estructura = estructura; trabajo.variables = variables;
        const control = c => {
            const extra = c.obligatorio ? ' required' : '';
            if (c.tipo === 'textarea') return `<textarea maxlength="3000" rows="3"${extra}></textarea>`;
            if (c.tipo === 'select') return `<select${extra}><option value="">Seleccione</option>${c.opciones.map(o => `<option>${escapar(o)}</option>`).join('')}</select>`;
            if (c.tipo === 'number') return `<input inputmode="decimal" maxlength="9" pattern="\\d{1,6}([.,]\\d{1,2})?" title="${escapar(`«${c.etiqueta}» debe ser un número.`)}"${extra}>`;
            return `<input type="${c.tipo === 'text' ? 'text' : c.tipo}" maxlength="250"${extra}>`;
        };
        refs.formulario.innerHTML = (estructura.campos.length ? `<div class="field-grid compacta">${estructura.campos.map(c =>
                campo(`campo_${c.id}`, escapar(c.etiqueta) + (c.obligatorio ? ' *' : ''), control(c), escapar(c.ayuda || ''), c.tipo === 'textarea' ? 'full' : '')).join('')}</div>` : '')
            + `<h3 class="titulo-bloque">Texto del documento</h3>${estructura.secciones.map(s => `<section class="seccion-certificado" data-id="${escapar(s.id)}">
                ${s.titulo ? `<strong>${escapar(s.titulo)}</strong>` : ''}
                ${s.editable ? `<textarea data-seccion="1" rows="6" maxlength="8000" aria-label="${escapar(s.titulo || 'Texto del documento')}"></textarea>
                    <p class="help-text" data-manual hidden>Texto modificado a mano: los datos de arriba ya no lo actualizan. <button type="button" class="btn-small btn-secondary" data-restablecer>Restablecer</button></p>`
                : '<p class="texto-fijo"></p>'}</section>`).join('')}
            <p class="help-text">Se imprime en mayúsculas, respetando unidades y símbolos.</p>
            ${estructura.requiere_verificacion ? '<label class="inline-check notice"><input type="checkbox" data-ref="verificado"> Declaro que lo que certifico ocurrió y puede verificarse.</label>' : ''}`;
        ventanaCertificado.enlazar(refs.formulario);
        estructura.campos.forEach(c => {
            refs[`campo_${c.id}`].value = valores[c.id] ?? '';
        });
        if (estructura.requiere_verificacion) refs.verificado.checked = Boolean(verificado);
        refs.formulario.querySelectorAll('.seccion-certificado').forEach(caja => {
            if (typeof manuales[caja.dataset.id] !== 'string') return;
            caja.querySelector('textarea').value = manuales[caja.dataset.id];
            marcarManual(caja, true);
        });
        actualizarTextos();
    }
    function marcarManual(caja, manual) {
        caja.classList.toggle('manual', manual);
        caja.querySelector('[data-manual]').hidden = !manual;
    }
    const valoresCertificado = () => Object.fromEntries(trabajoCertificado.estructura.campos.map(c => [c.id, ventanaCertificado.refs[`campo_${c.id}`].value.trim()]));
    /** Arma el texto con lo cargado, salvo en las secciones escritas a mano. */
    function actualizarTextos() {
        const { estructura, variables } = trabajoCertificado, valores = { ...variables };
        Object.entries(valoresCertificado()).forEach(([id, valor]) => { valores[`campo.${id}`] = valor; });
        ventanaCertificado.refs.formulario.querySelectorAll('.seccion-certificado:not(.manual)').forEach(caja => {
            const texto = resolverTexto(estructura.secciones.find(s => s.id === caja.dataset.id).contenido, valores);
            const area = caja.querySelector('textarea');
            if (area) area.value = texto; else caja.querySelector('.texto-fijo').textContent = texto;
        });
    }
    function datosCertificado() {
        const { refs } = ventanaCertificado, manuales = {};
        refs.formulario.querySelectorAll('.seccion-certificado.manual').forEach(caja => { manuales[caja.dataset.id] = caja.querySelector('textarea').value; });
        return {
            id_plantilla: trabajoCertificado.idPlantilla,
            contenido: { campos: valoresCertificado(), manuales, verificado: Boolean(trabajoCertificado.estructura.requiere_verificacion && refs.verificado.checked) }
        };
    }

    /* ---------- Recetario ---------- */

    let ventanaReceta = null, trabajoReceta = null, numeroMedicamento = 0;
    function abrirReceta(opciones) {
        ventanaReceta ??= crearVentanaReceta();
        const { refs } = ventanaReceta, trabajo = trabajoReceta = nuevoTrabajo(opciones);
        const c = trabajo.documento?.contenido;
        refs.antetitulo.textContent = opciones.consulta.paciente || 'Consulta';
        refs.titulo.textContent = trabajo.documento ? `${trabajo.rectifica ? 'Rectificar' : 'Editar'} receta` : 'Nueva receta';
        prepararMotivo(refs, trabajo);
        refs.medicamentos.innerHTML = ''; refs.indicaciones.innerHTML = ''; refs.nuevo.value = '';
        refs.generales.value = c?.indicaciones_generales || '';
        refs.fecha_emision.value = trabajo.documento?.fecha_emision || C.hoy;
        refs.fecha_emision.disabled = !permisos['consultorio.recetas.fecha'];
        (c?.medicamentos || []).forEach(m => agregarMedicamento(m.nombre, m.indicacion));
        actualizarVacios();
        const antes = JSON.stringify(datosReceta());
        ventanaReceta.hayCambios = () => refs.nuevo.value.trim() !== '' || JSON.stringify(datosReceta()) !== antes;
        ventanaReceta.abrir();
        if (!C.esMovil()) refs.nuevo.focus();
    }
    function crearVentanaReceta() {
        const ventana = crearVentana({
            clase: 'modal-medium',
            cuerpo: `${CAMPO_MOTIVO}<section class="bloque-receta"><h3 class="titulo-bloque">Prescripción</h3>
                    <div data-ref="medicamentos" class="lista-medicamentos"></div>
                    ${campo('nuevo', 'Agregar medicamento', '<div class="campo-con-boton"><input maxlength="250" placeholder="Nombre, concentración y presentación"><button type="button" class="btn-secondary" data-ref="agregar">Agregar</button></div>')}</section>
                <section class="bloque-receta"><h3 class="titulo-bloque">Indicaciones</h3>
                    <p class="help-text" data-ref="sinMedicamentos">Al agregar un medicamento aparece aquí el lugar para escribir cómo tomarlo.</p>
                    <div data-ref="indicaciones"></div>
                    ${campo('generales', 'Tratamiento e indicaciones generales', '<textarea maxlength="4000" rows="3"></textarea>')}</section>
                ${campo('fecha_emision', 'Fecha de emisión', '<input type="date" required>', permisos['consultorio.recetas.fecha'] ? '' : 'La cambia solamente la administración.')}
                <p class="help-text">Se imprime en mayúsculas, respetando unidades y símbolos.</p>`,
            pie: PIE_EDICION,
            alEnviar: boton => { tomarPendiente(); return guardarDocumento(ventanaReceta, trabajoReceta, 'guardar_receta', datosReceta(), boton); }
        });
        const { refs } = ventana;
        refs.agregar.addEventListener('click', () => { tomarPendiente(); refs.nuevo.focus(); });
        refs.nuevo.addEventListener('keydown', evento => { if (evento.key === 'Enter') { evento.preventDefault(); tomarPendiente(); } });
        refs.previa.addEventListener('click', () => ventana.ocupar(() => { tomarPendiente(); return mostrarPrevia(ventana, trabajoReceta, 'RECETA', datosReceta()); }));
        return ventana;
    }
    /** Lo escrito en "Agregar medicamento" sin tocar el botón también cuenta. */
    function tomarPendiente() {
        const { nuevo } = ventanaReceta.refs, nombre = nuevo.value.trim();
        if (nombre) { agregarMedicamento(nombre); nuevo.value = ''; actualizarVacios(); }
    }
    function agregarMedicamento(nombre, indicacion = '') {
        const { medicamentos, indicaciones } = ventanaReceta.refs, id = `medicamento${++numeroMedicamento}`;
        const fila = document.createElement('div');
        fila.className = 'fila-medicamento'; fila.dataset.id = id;
        fila.innerHTML = `<input maxlength="250" aria-label="Medicamento"><button type="button" class="btn-danger" aria-label="Quitar medicamento">Quitar</button>`;
        const caja = document.createElement('div');
        caja.className = 'campo'; caja.dataset.id = id;
        caja.innerHTML = `<label for="${id}"></label><textarea id="${id}" maxlength="1500" rows="2" placeholder="Dosis, frecuencia y duración"></textarea>`;
        const entrada = fila.querySelector('input'), etiqueta = caja.querySelector('label');
        entrada.value = nombre; caja.querySelector('textarea').value = indicacion;
        const nombrar = () => { etiqueta.textContent = entrada.value.trim() || 'Medicamento sin nombre'; };
        nombrar();
        entrada.addEventListener('input', nombrar);
        fila.querySelector('button').addEventListener('click', () => {
            if (caja.querySelector('textarea').value.trim() && !confirm(`¿Quitar ${etiqueta.textContent} y su indicación?`)) return;
            fila.remove(); caja.remove(); actualizarVacios();
        });
        medicamentos.appendChild(fila); indicaciones.appendChild(caja);
    }
    function actualizarVacios() { ventanaReceta.refs.sinMedicamentos.hidden = ventanaReceta.refs.medicamentos.children.length > 0; }
    function datosReceta() {
        const { refs } = ventanaReceta;
        return {
            fecha_emision: refs.fecha_emision.value,
            contenido: {
                medicamentos: [...refs.medicamentos.children].map(fila => ({
                    nombre: fila.querySelector('input').value.trim(),
                    indicacion: refs.indicaciones.querySelector(`[data-id="${fila.dataset.id}"] textarea`).value.trim()
                })),
                indicaciones_generales: refs.generales.value.trim()
            }
        };
    }

    Object.assign(C, { abrirHistorial, verDocumento, abrirCertificado, abrirReceta, filasDocumentos, atenderDocumentos });
})();
