<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'certificado_plantillas.ver');
$puedeEditar = tienePermiso($usuarioAutenticado, 'certificado_plantillas.editar');
$tituloPagina = 'Plantillas de certificados';
include 'menu.php';
include 'consultorio_scripts.php';
?>

<div class="page-header">
    <div><span class="eyebrow">Referenciales</span><h1>Plantillas de certificados</h1><p>Certificados y constancias que se emiten desde el consultorio.</p></div>
    <div class="acciones-pagina">
        <input type="search" id="buscar" placeholder="Buscar plantilla…" aria-label="Buscar plantilla">
        <?php if ($puedeEditar): ?><button type="button" id="btnNueva">+ Nueva plantilla</button><?php endif; ?>
    </div>
</div>

<section class="card">
    <div class="card-header"><div><h2>Plantillas</h2><p class="help-text" id="resumen" role="status">Cargando…</p></div>
        <select id="filtroEstado" style="width:auto" aria-label="Estado"><option value="activos">Activas</option><option value="todos">Todas</option><option value="inactivos">Inactivas</option></select></div>
    <div class="table-wrap"><table class="data-table tabla-movil">
        <thead><tr><th data-principal>Plantilla</th><th>Categoría</th><th data-ancho>Finalidad</th><th>Orden</th><th>Estado</th><th>Acciones</th></tr></thead>
        <tbody id="tabla"><tr><td colspan="6" class="empty-state">Cargando…</td></tr></tbody>
    </table></div>
</section>

<script>
const { escapar, pedir, campo, crearVentana, botonCancelar } = Consultorio;
const puedeEditar = <?= $puedeEditar ? 'true' : 'false' ?>, DAO = 'backend/certificadoPlantillasDAO.php?q=';
const TIPOS = { text: 'Texto corto', textarea: 'Texto largo', number: 'Número', date: 'Fecha', time: 'Hora', select: 'Lista de opciones' };
let plantillas = [], variables = {}, numeroControl = 0;

async function cargar() {
    try { ({ plantillas, variables } = await pedir(`${DAO}listar`)); pintar(); }
    catch (error) { tabla.innerHTML = `<tr><td colspan="6" class="empty-state">${escapar(error.message)}</td></tr>`; resumen.textContent = ''; }
}
function pintar() {
    const termino = buscar.value.trim().toLowerCase(), estado = filtroEstado.value;
    const datos = plantillas.filter(p => (estado === 'todos' || (estado === 'activos') === Boolean(Number(p.activo)))
        && (!termino || `${p.nombre} ${p.categoria} ${p.finalidad || ''}`.toLowerCase().includes(termino)));
    resumen.textContent = `${datos.length} de ${plantillas.length} plantilla(s)`;
    tabla.innerHTML = datos.length ? datos.map(p => {
        const activa = Number(p.activo), id = Number(p.id_plantilla);
        return `<tr><td><strong>${escapar(p.nombre)}</strong></td><td>${escapar(p.categoria)}</td><td>${escapar(p.finalidad || '—')}</td><td>${Number(p.orden)}</td>
            <td><span class="badge ${activa ? 'badge-success' : 'badge-danger'}">${activa ? 'Activa' : 'Inactiva'}</span></td>
            <td><div class="table-actions acciones-juntas"><button type="button" class="btn-small btn-secondary" data-abrir="${id}">${puedeEditar ? 'Editar' : 'Ver'}</button>
                ${puedeEditar ? `<button type="button" class="btn-small ${activa ? 'btn-danger' : 'btn-secondary'}" data-estado="${id}" data-activo="${activa ? 0 : 1}">${activa ? 'Desactivar' : 'Activar'}</button>` : ''}</div></td></tr>`;
    }).join('') : '<tr><td colspan="6" class="empty-state">No se encontraron plantillas.</td></tr>';
}
tabla.addEventListener('click', async evento => {
    const boton = evento.target.closest('button');
    try {
        if (boton?.dataset.abrir) {
            boton.disabled = true;
            abrirPlantilla((await pedir(`${DAO}obtener&id=${boton.dataset.abrir}`)).plantilla);
        } else if (boton?.dataset.estado) {
            await pedir(`${DAO}cambiar_estado`, { id_plantilla: boton.dataset.estado, activo: boton.dataset.activo });
            Salus.toast(boton.dataset.activo === '1' ? 'Plantilla activada.' : 'Plantilla desactivada.'); cargar();
        }
    } catch (error) { Salus.toast(error.message, 'error'); }
    finally { if (boton?.isConnected) boton.disabled = false; }
});

/* ---------- Edición ----------
 * Los documentos ya emitidos guardan su propia copia: cambiar una plantilla no los modifica. */
function abrirPlantilla(p = null) {
    const ventana = crearVentana({
        clase: 'modal-medium', antetitulo: 'Plantilla', titulo: p ? escapar(p.nombre) : 'Nueva plantilla',
        cuerpo: `<div class="field-grid compacta">
                ${campo('nombre', 'Nombre *', '<input maxlength="150" required>')}
                ${campo('categoria', 'Categoría *', '<input maxlength="60" list="categorias" required>')}
                ${campo('titulo_documento', 'Título del documento *', '<input maxlength="150" required>', 'Encabeza el documento impreso')}
                ${campo('orden', 'Orden dentro de la categoría', '<input type="number" min="0" max="65000">')}
                ${campo('finalidad', 'Finalidad', '<input maxlength="255">', 'Ayuda a elegir la plantilla', 'full')}</div>
            <datalist id="categorias"></datalist>
            <h3 class="titulo-bloque">Datos que completa el profesional</h3>
            <div data-ref="campos"></div>
            <button type="button" class="btn-secondary btn-small" data-ref="agregarCampo">+ Agregar dato</button>
            <h3 class="titulo-bloque separado">Contenido</h3>
            <p class="help-text">Los datos van entre llaves, por ejemplo <span class="code">{{paciente.nombre}}</span>. Un tramo entre <span class="code">[[</span> y <span class="code">]]</span> no se imprime si su dato queda vacío.</p>
            <div data-ref="secciones"></div>
            <button type="button" class="btn-secondary btn-small" data-ref="agregarSeccion">+ Agregar sección</button>
            <label class="inline-check notice"><input type="checkbox" data-ref="verificacion"> Exigir que el profesional declare que lo certificado ocurrió y puede verificarse.</label>`,
        pie: puedeEditar ? `${botonCancelar}<button type="button" class="btn-secondary" data-ref="previa">Vista previa</button><button type="submit">Guardar plantilla</button>`
            : '<button type="button" class="btn-secondary" data-ref="previa">Vista previa</button><button type="button" data-cerrar>Cerrar</button>',
        alEnviar: async () => {
            if (!puedeEditar) return;
            await pedir(`${DAO}guardar`, {
                id_plantilla: p?.id_plantilla || 0, version: p?.version || 0, nombre: refs.nombre.value, categoria: refs.categoria.value,
                finalidad: refs.finalidad.value, titulo: refs.titulo_documento.value, orden: refs.orden.value || 0, estructura: leer()
            });
            Salus.toast('Plantilla guardada.'); ventana.cerrar(); cargar();
        }
    });
    const { refs, dialogo } = ventana;
    dialogo.querySelector('#categorias').innerHTML = [...new Set(plantillas.map(x => x.categoria))].map(c => `<option value="${escapar(c)}">`).join('');
    refs.nombre.value = p?.nombre || ''; refs.categoria.value = p?.categoria || ''; refs.titulo_documento.value = p?.titulo || '';
    refs.orden.value = p?.orden ?? 100; refs.finalidad.value = p?.finalidad || '';
    refs.verificacion.checked = Boolean(p?.estructura.requiere_verificacion);

    /* Datos del profesional: el código se arma con el nombre al crearlos y después no cambia,
     * porque el contenido lo usa. */
    const cajas = lista => [...lista.children];
    const etiquetar = caja => caja.querySelectorAll('.campo').forEach(c => {
        const control = c.querySelector('input, select, textarea');
        control.id = `plantilla_${++numeroControl}`; c.querySelector('label').htmlFor = control.id;
    });
    const datosCampos = () => cajas(refs.campos).map(caja => {
        const c = clave => caja.querySelector(`[data-dato="${clave}"]`);
        return {
            id: caja.dataset.id || '', etiqueta: c('etiqueta').value.trim(), tipo: c('tipo').value, obligatorio: c('obligatorio').checked,
            opciones: c('opciones').value.split('\n').map(o => o.trim()).filter(Boolean), predeterminado: c('predeterminado').value.trim(), ayuda: c('ayuda').value.trim()
        };
    });
    const codigoLibre = texto => {
        const base = texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^[^a-z]+|_+$/g, '').slice(0, 32) || 'dato';
        const usados = datosCampos().map(c => c.id);
        let codigo = base;
        for (let n = 2; usados.includes(codigo); n++) codigo = `${base}_${n}`;
        return codigo;
    };
    function agregarCampo(c = {}) {
        const caja = document.createElement('section');
        caja.className = 'bloque-receta campo-plantilla'; caja.dataset.id = c.id || '';
        caja.innerHTML = `<div class="field-grid compacta">
                <div class="campo"><label>Nombre del dato *</label><input data-dato="etiqueta" maxlength="120" required><small data-codigo></small></div>
                <div class="campo"><label>Tipo</label><select data-dato="tipo">${Object.entries(TIPOS).map(([valor, texto]) => `<option value="${valor}">${texto}</option>`).join('')}</select></div>
                <div class="campo full" data-opciones><label>Opciones *</label><textarea data-dato="opciones" rows="3"></textarea><small>Una por línea</small></div>
                <div class="campo"><label>Valor inicial</label><input data-dato="predeterminado" maxlength="250"></div>
                <div class="campo"><label>Ayuda para quien lo completa</label><input data-dato="ayuda" maxlength="200"></div></div>
            <div class="pie-bloque"><label class="inline-check"><input type="checkbox" data-dato="obligatorio"> Obligatorio</label>
                <button type="button" class="btn-small btn-danger" data-quitar>Quitar</button></div>`;
        const dato = clave => caja.querySelector(`[data-dato="${clave}"]`);
        dato('etiqueta').value = c.etiqueta || ''; dato('tipo').value = c.tipo || 'text'; dato('obligatorio').checked = Boolean(c.obligatorio);
        dato('opciones').value = (c.opciones || []).join('\n'); dato('predeterminado').value = c.predeterminado || ''; dato('ayuda').value = c.ayuda || '';
        const mostrar = () => {
            caja.querySelector('[data-opciones]').hidden = dato('tipo').value !== 'select';
            caja.querySelector('[data-codigo]').textContent = caja.dataset.id ? `En el contenido: {{campo.${caja.dataset.id}}}` : '';
        };
        dato('tipo').addEventListener('change', mostrar);
        dato('etiqueta').addEventListener('change', () => {
            if (!caja.dataset.id && dato('etiqueta').value.trim()) caja.dataset.id = codigoLibre(dato('etiqueta').value);
            mostrar(); actualizarInsertar();
        });
        caja.querySelector('[data-quitar]').addEventListener('click', () => { caja.remove(); tocado = true; actualizarInsertar(); });
        etiquetar(caja); mostrar(); refs.campos.appendChild(caja);
        return caja;
    }
    function agregarSeccion(s = { editable: true }) {
        const caja = document.createElement('section');
        caja.className = 'bloque-receta';
        caja.innerHTML = `<div class="field-grid compacta">
                <div class="campo"><label>Título de la sección</label><input data-dato="titulo" maxlength="120" placeholder="Opcional"></div>
                <div class="campo"><label>Insertar un dato</label><select data-insertar></select></div>
                <div class="campo full"><label>Texto *</label><textarea data-dato="contenido" rows="7" maxlength="8000" required></textarea></div></div>
            <div class="pie-bloque"><label class="inline-check"><input type="checkbox" data-dato="editable"> El profesional puede modificar este texto</label>
                <button type="button" class="btn-small btn-danger" data-quitar>Quitar</button></div>`;
        const texto = caja.querySelector('[data-dato="contenido"]'), insertar = caja.querySelector('[data-insertar]');
        caja.querySelector('[data-dato="titulo"]').value = s.titulo || ''; texto.value = s.contenido || '';
        caja.querySelector('[data-dato="editable"]').checked = Boolean(s.editable);
        insertar.addEventListener('change', () => {
            if (!insertar.value) return;
            texto.setRangeText(`{{${insertar.value}}}`, texto.selectionStart, texto.selectionEnd, 'end');
            insertar.value = ''; tocado = true; texto.focus();
        });
        caja.querySelector('[data-quitar]').addEventListener('click', () => { caja.remove(); tocado = true; });
        etiquetar(caja); refs.secciones.appendChild(caja); actualizarInsertar();
        return caja;
    }
    function actualizarInsertar() {
        const propios = datosCampos().filter(c => c.id);
        const opciones = '<option value="">Elija un dato…</option>'
            + (propios.length ? `<optgroup label="Los completa el profesional">${propios.map(c => `<option value="campo.${escapar(c.id)}">${escapar(c.etiqueta)}</option>`).join('')}</optgroup>` : '')
            + `<optgroup label="Automáticos">${Object.entries(variables).map(([clave, texto]) => `<option value="${escapar(clave)}">${escapar(texto)}</option>`).join('')}</optgroup>`;
        refs.secciones.querySelectorAll('[data-insertar]').forEach(lista => { lista.innerHTML = opciones; });
    }
    const leer = () => ({
        requiere_verificacion: refs.verificacion.checked, campos: datosCampos(),
        secciones: cajas(refs.secciones).map(caja => ({
            titulo: caja.querySelector('[data-dato="titulo"]').value.trim(), editable: caja.querySelector('[data-dato="editable"]').checked,
            contenido: caja.querySelector('[data-dato="contenido"]').value
        }))
    });
    /** Texto con el nombre de cada dato en su lugar, para leer la redacción completa. */
    function mostrarPrevia() {
        const e = leer(), nombres = { ...variables };
        e.campos.forEach(c => { nombres[`campo.${c.id}`] = c.etiqueta; });
        const previa = crearVentana({
            clase: 'modal-medium', antetitulo: 'Vista previa', titulo: escapar(refs.titulo_documento.value || 'Sin título'),
            cuerpo: `<div class="previa-plantilla">${e.secciones.map(s => `${s.titulo ? `<h3>${escapar(s.titulo)}</h3>` : ''}<p>${escapar(s.contenido)
                .replace(/\{\{\s*([a-z0-9_.]+)\s*\}\}/g, (todo, clave) => nombres[clave] ? `<mark>${escapar(nombres[clave])}</mark>` : `<mark class="desconocido">${todo}</mark>`)
                .replace(/\[\[|\]\]/g, '')}</p>`).join('')}</div>`,
            pie: '<button type="button" data-cerrar>Volver</button>'
        });
        previa.dialogo.addEventListener('close', () => previa.dialogo.remove());
        previa.abrir();
    }

    (p?.estructura.campos || []).forEach(agregarCampo);
    (p?.estructura.secciones || [{ editable: true }]).forEach(s => agregarSeccion(s));
    let tocado = false;
    dialogo.addEventListener('input', () => { tocado = true; });
    ventana.hayCambios = () => puedeEditar && tocado;
    refs.agregarCampo.addEventListener('click', () => { tocado = true; agregarCampo({ obligatorio: true }).querySelector('input').focus(); });
    refs.agregarSeccion.addEventListener('click', () => { tocado = true; agregarSeccion().querySelector('textarea').focus(); });
    refs.previa.addEventListener('click', mostrarPrevia);
    if (!puedeEditar) {
        dialogo.querySelectorAll('.modal-body input, .modal-body select, .modal-body textarea').forEach(c => { c.disabled = true; });
        dialogo.querySelectorAll('.modal-body button').forEach(b => { b.hidden = true; });
    }
    dialogo.addEventListener('close', () => dialogo.remove());
    ventana.abrir();
}
document.getElementById('btnNueva')?.addEventListener('click', () => abrirPlantilla());
buscar.addEventListener('input', pintar); filtroEstado.addEventListener('change', pintar); cargar();
</script>
<?php include 'footer.php'; ?>
