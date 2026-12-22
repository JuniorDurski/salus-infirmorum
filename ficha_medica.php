<?php
include 'conexion.php';
$usuarioAutenticado = requerirAlgunPermiso($conexion, ['consultorio.atender', 'historial_medico.ver']);
$idConsulta = (int) ($_GET['consulta'] ?? 0);
require_once __DIR__ . '/backend/consultorio_ficha_service.php';
$volverA = tienePermiso($usuarioAutenticado, 'consultorio.atender') ? 'consultorio.php' : 'pacientes.php';
$tituloPagina = 'Ficha médica';
$clasePagina = 'pantalla-completa';
include 'menu.php';
include 'consultorio_scripts.php';
?>

<div class="ficha" id="ficha">
    <header class="ficha-barra">
        <button type="button" class="btn-secondary" id="btnVolver">‹ Volver</button>
        <div class="ficha-titulo"><h1>Ficha médica</h1><span id="estadoGuardado" class="estado-guardado" role="status"></span></div>
        <div class="ficha-acciones">
            <button type="button" class="btn-secondary" id="btnRectificar" hidden>Rectificar</button>
            <button type="button" class="btn-secondary" id="btnImprimir" hidden>Imprimir</button>
            <button type="button" id="btnGuardar" hidden>Guardar</button>
        </div>
    </header>
    <div class="notice aviso-ficha" id="aviso" role="alert" hidden><span id="textoAviso"></span> <span id="accionesAviso"></span></div>
    <section class="card" id="datosPaciente"><p class="empty-state">Cargando…</p></section>
    <div class="card campo" id="cajaMotivo" hidden><label for="motivo">Motivo de la rectificación *</label><input id="motivo" maxlength="500"><small>La versión anterior se conserva en el historial del documento.</small></div>
    <div id="secciones"></div>
    <button type="button" class="btn-secondary" id="btnSeccion" hidden>+ Agregar sección</button>
    <section class="card ficha-firma" id="datosProfesional" hidden></section>
</div>

<script>
const { escapar, pedir, fecha: fechaPantalla } = Consultorio;
const DAO = 'backend/consultorioDAO.php?q=', idConsulta = <?= $idConsulta ?>, volverA = <?= json_encode($volverA) ?>;
const MOTIVOS = <?= json_encode(array_map('mayusculasClinicas', MOTIVOS_FRECUENTES), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
const TIPOS_DATO = { text: 'Texto corto', textarea: 'Texto largo', number: 'Número', date: 'Fecha', boolean: 'Sí o No' };
const ventanaId = Consultorio.uuid(); // Distingue esta pestaña de otra con la misma ficha.
let ficha = null, contenido = null, rectificando = false, saliendo = false, guardandoFicha = false;

/* ---------- Carga ---------- */
(async () => {
    try {
        ficha = await pedir(`${DAO}ficha&id_consulta=${idConsulta}`);
        contenido = ficha.contenido;
        pintarPersonas();
        if (new URLSearchParams(location.search).get('rectificar') && ficha.rectificable) rectificar();
        else pintar();
        if (ficha.es_borrador) mostrarEstado('guardado', 'Borrador recuperado');
        else if (!ficha.editable) mostrarEstado('', ficha.consulta.finalizada ? 'Consulta finalizada' : 'Solo lectura');
    } catch (error) { datosPaciente.innerHTML = `<p class="empty-state">${escapar(error.message)}</p>`; }
})();
const puedeEscribir = () => Boolean(ficha?.editable || rectificando);

function pintarPersonas() {
    const p = ficha.paciente, m = ficha.profesional;
    datosPaciente.innerHTML = `<h2>${escapar(p.nombre)}</h2>` + Consultorio.listaDatos([
        ['Fecha', `${ficha.consulta.fecha} ${ficha.consulta.hora}`], ['C.I.', Salus.cedula(p.documento)], ['Edad', p.edad],
        ['Fecha de nacimiento', fechaPantalla(p.fecha_nacimiento)], ['Sexo', p.sexo], ['Celular', p.telefono], ['Dirección', p.direccion]
    ]);
    datosProfesional.hidden = false;
    datosProfesional.innerHTML = `<div><strong>${escapar(`${m.titulo_abreviatura || ''} ${m.nombre}`.trim())}</strong>
        <span>${escapar([m.titulo, m.especialidad].filter(Boolean).join(' · '))}</span>
        <span>${m.registro ? `Reg. Prof. N° ${escapar(m.registro)}` : 'Sin número de registro'}</span><small>Firma y sello en la versión impresa</small></div>`;
}

/* ---------- Dibujo de la ficha ---------- */
function pintar() {
    const escribir = puedeEscribir();
    btnGuardar.hidden = !escribir; btnSeccion.hidden = !escribir;
    btnImprimir.hidden = !escribir && !ficha.id_documento;
    btnImprimir.textContent = escribir ? 'Guardar e imprimir' : 'Imprimir';
    btnRectificar.hidden = rectificando || !ficha.rectificable;
    cajaMotivo.hidden = !rectificando;
    secciones.replaceChildren(...contenido.sections.map(seccion => {
        const caja = document.createElement('section');
        caja.className = 'card ficha-seccion';
        caja.innerHTML = `<div class="card-header"><h2>${escapar(seccion.title)}</h2>${escribir ? `<div class="table-actions">
            <button type="button" class="btn-small btn-secondary" data-agregar>+ Agregar dato</button>
            ${seccion.custom ? '<button type="button" class="btn-small btn-danger" data-quitar-seccion>Quitar sección</button>' : ''}</div>` : ''}</div>`;
        const grilla = document.createElement('div');
        grilla.className = 'ficha-campos';
        grilla.append(...seccion.fields.map(campo => cajaCampo(campo, seccion)));
        if (!seccion.fields.length) grilla.innerHTML = '<p class="help-text">Todavía no tiene datos.</p>';
        caja.appendChild(grilla);
        caja.querySelector('[data-agregar]')?.addEventListener('click', () => agregarDato(seccion));
        caja.querySelector('[data-quitar-seccion]')?.addEventListener('click', () => {
            if (seccion.fields.some(tieneValor) && !confirm(`¿Quitar la sección «${seccion.title}» con sus datos?`)) return;
            contenido.sections = contenido.sections.filter(s => s !== seccion);
            pintar(); cambio();
        });
        return caja;
    }));
}
const tieneValor = campo => campo.value !== '' && campo.value !== null;
function cajaCampo(campo, seccion) {
    const caja = document.createElement('div'), id = `dato_${campo.id}`;
    const enMayusculas = seccion.id === 'consulta' && ['text', 'textarea'].includes(campo.type);
    caja.className = `campo dato-${campo.type}`;
    const control = campo.type === 'textarea' ? `<textarea id="${id}" maxlength="8000" rows="2"></textarea>`
        : campo.type === 'boolean' ? `<select id="${id}"><option value="">—</option><option value="1">Sí</option><option value="0">No</option></select>`
        : `<input id="${id}" ${campo.type === 'date' ? 'type="date"' : campo.type === 'number' ? 'inputmode="decimal" maxlength="14"' : 'maxlength="500"'} autocomplete="off">`;
    caja.innerHTML = `<div class="etiqueta-dato"><label for="${id}">${escapar(campo.label)}${campo.required ? ' *' : ''}</label>
        ${campo.custom && puedeEscribir() ? `<button type="button" class="quitar-dato" aria-label="Quitar ${escapar(campo.label)}">Quitar</button>` : ''}</div>
        ${campo.unit ? `<div class="con-unidad">${control}<span>${escapar(campo.unit)}</span></div>` : control}${campo.hint ? `<small>${escapar(campo.hint)}</small>` : ''}`;
    const entrada = caja.querySelector(`#${id}`);
    entrada.value = campo.type === 'boolean' ? (campo.value === null ? '' : campo.value ? '1' : '0')
        : campo.type === 'number' ? String(campo.value ?? '').replace('.', ',') : campo.value ?? '';
    entrada.disabled = !puedeEscribir();
    if (enMayusculas) { entrada.dataset.mayusculas = ''; entrada.value = Consultorio.mayusculas(entrada.value); }
    if (campo.id === 'motivo_consulta' && !entrada.disabled) caja.querySelector('.etiqueta-dato').after(selectorMotivos(entrada));
    if (campo.type === 'textarea') { entrada.addEventListener('input', () => ajustarAlto(entrada)); requestAnimationFrame(() => ajustarAlto(entrada)); }
    entrada.addEventListener('input', () => {
        campo.value = campo.type === 'boolean' ? (entrada.value === '' ? null : entrada.value === '1') : enMayusculas ? Consultorio.mayusculas(entrada.value) : entrada.value;
        entrada.removeAttribute('aria-invalid');
        if (campo.id === 'peso' || campo.id === 'talla') calcularImc();
        cambio();
    });
    caja.querySelector('.quitar-dato')?.addEventListener('click', () => {
        if (tieneValor(campo) && !confirm(`¿Quitar «${campo.label}» y su valor?`)) return;
        seccion.fields = seccion.fields.filter(c => c !== campo);
        pintar(); cambio();
    });
    return caja;
}
/** Agrega el motivo elegido a lo ya escrito; después se puede corregir a mano. */
function selectorMotivos(entrada) {
    const lista = document.createElement('select');
    lista.className = 'motivos-frecuentes';
    lista.setAttribute('aria-label', 'Agregar un motivo frecuente');
    lista.innerHTML = '<option value="">Elegir un motivo frecuente…</option>' + MOTIVOS.map(m => `<option>${escapar(m)}</option>`).join('');
    lista.addEventListener('change', () => {
        if (!lista.value) return;
        const escrito = entrada.value.trim().replace(/[,;]+$/, '');
        entrada.value = escrito ? `${escrito}${/[.:]$/.test(escrito) ? ' ' : ', '}${lista.value}` : lista.value;
        lista.value = '';
        entrada.dispatchEvent(new Event('input', { bubbles: true }));
        entrada.focus();
    });
    return lista;
}
function ajustarAlto(area) { area.style.height = 'auto'; area.style.height = `${area.scrollHeight + 2}px`; }

/** IMC = peso / talla². Se recalcula al cambiar uno de los dos; después se puede corregir a mano. */
function calcularImc() {
    const campos = contenido.sections.flatMap(s => s.fields), buscar = id => campos.find(c => c.id === id && !c.custom);
    const numero = id => Number(String(buscar(id)?.value ?? '').replace(',', '.')), imc = buscar('imc'), peso = numero('peso'), talla = numero('talla');
    if (!imc) return;
    imc.value = peso > 0 && talla >= 20 ? String(Math.round(peso / (talla / 100) ** 2 * 10) / 10).replace('.', ',') : '';
    document.getElementById('dato_imc').value = imc.value;
}

/* ---------- Datos y secciones agregados ---------- */
const idNuevo = prefijo => `${prefijo}_${Consultorio.uuid().replace(/-/g, '').slice(0, 12)}`;
function agregarDato(seccion) {
    const ventana = Consultorio.crearVentana({
        clase: 'modal-small', antetitulo: escapar(seccion.title), titulo: 'Agregar dato',
        cuerpo: Consultorio.campo('nombre', 'Nombre *', '<input maxlength="120" required placeholder="Presión arterial">')
            + Consultorio.campo('tipo', 'Tipo', `<select>${Object.entries(TIPOS_DATO).map(([valor, texto]) => `<option value="${valor}">${texto}</option>`).join('')}</select>`)
            + Consultorio.campo('unidad', 'Unidad de medida', '<input maxlength="30" placeholder="mmHg">', 'Opcional')
            + Consultorio.campo('valor', 'Valor', '<input maxlength="500">', 'También se puede completar después en la ficha'),
        pie: `${Consultorio.botonCancelar}<button type="submit">Agregar</button>`,
        alEnviar: async () => {
            const type = refs.tipo.value, valor = refs.valor.value.trim();
            if (!refs.nombre.value.trim()) throw new Error('Escriba el nombre del dato.');
            const campo = { id: idNuevo('c'), label: refs.nombre.value.trim(), type, value: type === 'boolean' ? (valor === '' ? null : valor === '1') : valor, custom: true };
            if (refs.unidad.value.trim() && conUnidad()) campo.unit = refs.unidad.value.trim();
            seccion.fields.push(campo);
            ventana.cerrar(); pintar(); cambio();
            document.getElementById(`dato_${campo.id}`).focus();
        }
    }), { refs } = ventana;
    const conUnidad = () => ['text', 'number'].includes(refs.tipo.value);
    // El valor se carga con el control que corresponde al tipo elegido.
    refs.tipo.addEventListener('change', () => {
        refs.unidad.closest('.campo').hidden = !conUnidad();
        const caja = refs.valor.closest('.campo');
        refs.valor.outerHTML = refs.tipo.value === 'boolean' ? '<select><option value="">—</option><option value="1">Sí</option><option value="0">No</option></select>'
            : refs.tipo.value === 'textarea' ? '<textarea maxlength="8000" rows="3"></textarea>'
            : `<input maxlength="500" ${refs.tipo.value === 'date' ? 'type="date"' : refs.tipo.value === 'number' ? 'inputmode="decimal"' : ''}>`;
        ventana.enlazar(caja.parentNode);
    });
    ventana.dialogo.addEventListener('close', () => ventana.dialogo.remove());
    ventana.abrir(); refs.nombre.focus();
}
btnSeccion.addEventListener('click', () => {
    const ventana = Consultorio.crearVentana({
        clase: 'modal-small', titulo: 'Agregar sección', cuerpo: Consultorio.campo('nombre', 'Título de la sección *', '<input maxlength="120" required placeholder="Antecedentes">'),
        pie: `${Consultorio.botonCancelar}<button type="submit">Agregar</button>`,
        alEnviar: async () => {
            const title = ventana.refs.nombre.value.trim();
            if (!title) throw new Error('Escriba el título de la sección.');
            contenido.sections.push({ id: idNuevo('s'), title, custom: true, fields: [] });
            ventana.cerrar(); pintar(); cambio();
            secciones.lastElementChild.scrollIntoView({ block: 'center' });
        }
    });
    ventana.dialogo.addEventListener('close', () => ventana.dialogo.remove());
    ventana.abrir(); ventana.refs.nombre.focus();
});

/* ---------- Guardado automático del borrador ----------
 * Se guarda en el servidor, nunca en el navegador. Hay un solo envío a la vez; lo que se
 * escribe mientras tanto sale en el siguiente. Si falla, lo escrito sigue en la pantalla y se reintenta.
 */
const borrador = { cambios: 0, guardados: 0, enCurso: null, espera: null, desde: 0, fallas: 0, detenido: false };
const hayPendientes = () => borrador.cambios !== borrador.guardados;
function mostrarEstado(tipo, texto) { estadoGuardado.dataset.tipo = tipo; estadoGuardado.textContent = texto; }
function avisar(texto, ...botones) {
    aviso.hidden = !texto; textoAviso.textContent = texto;
    accionesAviso.replaceChildren(...botones.map(([nombre, accion]) => {
        const boton = document.createElement('button');
        boton.type = 'button'; boton.className = 'btn-small btn-secondary'; boton.textContent = nombre; boton.addEventListener('click', accion);
        return boton;
    }));
}
function cambio() {
    borrador.cambios++;
    if (borrador.detenido) return;
    mostrarEstado('pendiente', rectificando ? 'Cambios sin guardar' : 'Cambios pendientes');
    if (rectificando) return; // Una rectificación se guarda entera, con su motivo.
    borrador.desde ||= Date.now();
    clearTimeout(borrador.espera);
    // Espera una pausa al escribir, pero nunca más de 8 segundos.
    borrador.espera = setTimeout(guardarBorrador, Math.min(1200, Math.max(0, borrador.desde + 8000 - Date.now())));
}
function guardarBorrador(opciones = {}) {
    clearTimeout(borrador.espera);
    if (borrador.enCurso) return borrador.enCurso.then(ok => ok && hayPendientes() ? guardarBorrador(opciones) : ok);
    // Mientras se guarda la ficha no va el borrador: llegaría con la versión anterior.
    if (guardandoFicha) return Promise.resolve(true);
    if (!hayPendientes() || borrador.detenido || rectificando) return Promise.resolve(!hayPendientes());
    const enviado = borrador.cambios;
    mostrarEstado('guardando', 'Guardando…');
    borrador.enCurso = (async () => {
        try {
            const r = await pedirConSesion(`${DAO}borrador`, { id_consulta: idConsulta, contenido, ventana: ventanaId, revision: ficha.revision, version: ficha.version }, opciones);
            ficha.revision = r.revision;
            borrador.guardados = enviado; borrador.desde = 0; borrador.fallas = 0;
            avisar('');
            mostrarEstado(hayPendientes() ? 'pendiente' : 'guardado', hayPendientes() ? 'Cambios pendientes' : `Borrador guardado ${r.hora}`);
            return true;
        } catch (error) { atenderFalla(error); return false; }
        finally { borrador.enCurso = null; }
    })();
    return borrador.enCurso.then(ok => {
        if (ok && hayPendientes()) borrador.espera = setTimeout(guardarBorrador, 1200);
        return ok;
    });
}
function atenderFalla(error) {
    mostrarEstado('error', 'Error de guardado');
    const reintentar = ['Reintentar', () => guardarBorrador()];
    if (['OTRA_VENTANA', 'FINALIZADA'].includes(error.datos?.codigo)) {
        borrador.detenido = true;
        avisar(`${error.message} Lo que escribió aquí sigue en pantalla: cópielo antes de recargar.`, ['Recargar', () => { saliendo = true; location.reload(); }]);
    } else if (error.estado === 401) {
        avisar('La sesión venció. Lo escrito sigue en esta pantalla. Inicie sesión en otra pestaña y después presione Reintentar.', ['Iniciar sesión', () => window.open('login.php', '_blank')], reintentar);
    } else {
        avisar(`${error.message} Lo escrito sigue en esta pantalla y se volverá a intentar.`, reintentar);
        borrador.espera = setTimeout(guardarBorrador, [5000, 15000, 30000][Math.min(borrador.fallas++, 2)]);
    }
}
/** Si el token venció (se inició sesión de nuevo en otra pestaña), pide uno y repite una vez. */
async function pedirConSesion(url, datos, opciones = {}) {
    const envio = { sinRedirigir: true, ...opciones };
    try { return await pedir(url, datos, envio); }
    catch (error) {
        if (error.estado !== 419) throw error;
        Salus.csrf = (await pedir('backend/usuariosDAO.php?q=sesion', null, { sinRedirigir: true })).csrf_token;
        return pedir(url, datos, envio);
    }
}
window.addEventListener('online', () => { if (hayPendientes()) guardarBorrador(); });
document.addEventListener('visibilitychange', () => { if (document.hidden && !saliendo && hayPendientes()) guardarBorrador({ keepalive: JSON.stringify(contenido).length < 50000 }); });
window.addEventListener('beforeunload', evento => { if (!saliendo && hayPendientes()) evento.preventDefault(); });

/* ---------- Acciones ---------- */
async function guardarFicha(extra = {}) {
    clearTimeout(borrador.espera);
    if (borrador.enCurso) await borrador.enCurso;
    clearTimeout(borrador.espera);
    const enviado = borrador.cambios;
    guardandoFicha = true;
    try {
        const r = await pedirConSesion(`${DAO}guardar_ficha`, { id_consulta: idConsulta, contenido, version: ficha.version, motivo: rectificando ? motivo.value.trim() : '', ...extra });
        ficha.version = r.version; ficha.id_documento = r.id_documento; borrador.guardados = enviado; borrador.desde = 0;
        avisar('');
        return r;
    } catch (error) {
        const campo = error.datos?.campo === 'motivo' ? motivo : document.getElementById(`dato_${error.datos?.campo}`);
        if (campo) { campo.setAttribute('aria-invalid', 'true'); campo.focus(); }
        avisar(error.estado === 401 ? 'La sesión venció. Lo escrito sigue en esta pantalla. Inicie sesión en otra pestaña y vuelva a guardar.' : error.message,
            ...(error.estado === 401 ? [['Iniciar sesión', () => window.open('login.php', '_blank')]] : []));
        if (hayPendientes() && !rectificando) borrador.espera = setTimeout(guardarBorrador, 3000);
        throw error;
    } finally { guardandoFicha = false; }
}
const conBotones = async tarea => {
    const botones = [btnGuardar, btnImprimir, btnVolver];
    botones.forEach(b => { b.disabled = true; });
    try { await tarea(); } catch (error) { Salus.toast(error.message, 'error'); }
    finally { botones.forEach(b => { b.disabled = false; }); }
};
const salir = () => { saliendo = true; location.href = volverA; };
btnGuardar.addEventListener('click', () => conBotones(async () => { await guardarFicha(); salir(); }));
btnImprimir.addEventListener('click', () => conBotones(() => Consultorio.imprimir(async () => {
    if (puedeEscribir() && (!rectificando || hayPendientes())) {
        await guardarFicha({ conservar_borrador: 1 });
        mostrarEstado(hayPendientes() ? 'pendiente' : 'guardado', hayPendientes() ? 'Cambios pendientes' : 'Ficha guardada');
        if (hayPendientes() && !rectificando) borrador.espera = setTimeout(guardarBorrador, 1200);
    }
    return { documento: ficha.id_documento };
})));
btnVolver.addEventListener('click', () => conBotones(async () => {
    if (rectificando ? hayPendientes() && !confirm('La rectificación no se guardó. ¿Salir de todos modos?')
        : hayPendientes() && !await guardarBorrador() && !confirm('No se pudo guardar el borrador. Si sale, se pierden los últimos cambios. ¿Salir de todos modos?')) return;
    salir();
}));
btnRectificar.addEventListener('click', rectificar);
function rectificar() { rectificando = true; mostrarEstado('', 'Rectificación'); pintar(); motivo.focus(); }
</script>
<?php include 'footer.php'; ?>
