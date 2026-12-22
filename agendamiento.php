<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'agendamientos.ver');
$puedeAgendar = tienePermiso($usuarioAutenticado, 'agendamientos.editar');
$tituloPagina = 'Agendamiento';
include 'menu.php';
include 'consultorio_scripts.php';
?>

<div class="page-header">
    <div><span class="eyebrow">Consultorio</span><h1>Agendamiento</h1><p><?= $puedeAgendar ? 'Toque un horario libre para agendar o una consulta para ver sus opciones.' : 'Consultas agendadas.' ?></p></div>
    <?php if ($puedeAgendar): ?><div class="header-actions"><button type="button" id="btnNuevo">+ Nuevo agendamiento</button></div><?php endif; ?>
</div>

<section class="card agenda">
    <div class="agenda-barra">
        <div class="agenda-navegar">
            <button type="button" class="btn-secondary" id="btnHoy">Hoy</button>
            <button type="button" class="icon-button" id="btnAnterior" aria-label="Anterior">‹</button>
            <button type="button" class="icon-button" id="btnSiguiente" aria-label="Siguiente">›</button>
            <h2 id="tituloPeriodo" aria-live="polite"></h2>
        </div>
        <div class="agenda-vistas" role="group" aria-label="Vista del calendario">
            <button type="button" data-vista="mes">Mes</button><button type="button" data-vista="semana">Semana</button><button type="button" data-vista="dia">Día</button>
        </div>
        <button type="button" class="btn-secondary btn-filtros" id="btnFiltros" aria-expanded="false" aria-controls="filtros">Filtros</button>
    </div>
    <div class="agenda-filtros" id="filtros">
        <div class="campo"><label for="irFecha">Ir a la fecha</label><input type="date" id="irFecha" required></div>
        <div class="campo"><label for="filtroProfesional">Profesional</label><select id="filtroProfesional"></select></div>
        <div class="campo"><label for="filtroEspecialidad">Especialidad</label><select id="filtroEspecialidad"></select></div>
        <div class="campo"><label for="filtroEstado">Estado</label><select id="filtroEstado"></select></div>
    </div>
    <div class="agenda-leyenda" id="leyenda"></div>
    <div id="calendario" class="agenda-calendario"><p class="empty-state">Cargando…</p></div>
</section>

<script>
const { escapar, pedir, permisos, fecha: fechaPantalla, esMovil } = Consultorio;
const DIAS = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
const PIXELES_MINUTO = 1.6; // Un turno de 15 minutos tiene lugar para leer la hora y el nombre.
let hoy = Consultorio.hoy, vista = esMovil() ? 'dia' : 'semana', fecha = hoy;
let agendamientos = [], pedido = 0;

/* ---------- Fechas: siempre texto ISO, calculadas en UTC para no depender de la zona ---------- */
const sumarDias = (iso, dias) => new Date(Date.parse(`${iso}T00:00:00Z`) + dias * 864e5).toISOString().slice(0, 10);
const diaSemana = iso => new Date(`${iso}T00:00:00Z`).getUTCDay(); // 0 = domingo, primer día de la semana
const domingoDe = iso => sumarDias(iso, -diaSemana(iso));
const enTexto = (iso, opciones) => new Date(`${iso}T12:00:00`).toLocaleDateString('es-PY', opciones);
const minutos = hora => Number(hora.slice(0, 2)) * 60 + Number(hora.slice(3, 5));
const comoHora = total => `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
const esFecha = iso => /^\d{4}-\d{2}-\d{2}$/.test(iso || '') && !isNaN(Date.parse(iso));
/** Mismo día del mes de destino, sin pasarse: del 31 de enero a febrero queda el 28. */
function sumarMes(iso, cantidad) {
    const [anio, mes, dia] = iso.split('-').map(Number), destino = new Date(Date.UTC(anio, mes - 1 + cantidad, 1));
    const ultimo = new Date(Date.UTC(destino.getUTCFullYear(), destino.getUTCMonth() + 1, 0)).getUTCDate();
    destino.setUTCDate(Math.min(dia, ultimo));
    return destino.toISOString().slice(0, 10);
}
/** Primer y último día visibles. El mes completa sus semanas. */
function periodo() {
    if (vista === 'dia') return [fecha, fecha];
    if (vista === 'semana') return [domingoDe(fecha), sumarDias(domingoDe(fecha), 6)];
    const primero = `${fecha.slice(0, 8)}01`, ultimo = sumarDias(sumarMes(primero, 1), -1);
    return [domingoDe(primero), sumarDias(domingoDe(ultimo), 6)];
}

/* ---------- Carga ---------- */
/** La vista, la fecha y los filtros quedan en la dirección: se conservan al recargar. */
function guardarEnDireccion() {
    const p = new URLSearchParams({ vista, fecha });
    [['profesional', filtroProfesional], ['especialidad', filtroEspecialidad], ['estado', filtroEstado]].forEach(([clave, campo]) => { if (campo.value) p.set(clave, campo.value); });
    history.replaceState(null, '', `?${p}`);
}
async function cargar({ mantener = false } = {}) {
    const actual = ++pedido, [desde, hasta] = periodo();
    pintarBarra(); guardarEnDireccion();
    const consulta = new URLSearchParams({ desde, hasta, profesional: filtroProfesional.value, especialidad: filtroEspecialidad.value });
    if (!['', 'TODOS'].includes(filtroEstado.value)) consulta.set('estado', filtroEstado.value);
    try {
        const r = await pedir(`backend/agendamientosDAO.php?q=listar&${consulta}`);
        if (actual !== pedido) return;
        agendamientos = filtroEstado.value === '' ? r.agendamientos.filter(a => a.estado_codigo !== 'CANCELADO') : r.agendamientos;
        pintar(mantener);
    } catch (error) {
        if (actual !== pedido) return;
        if (mantener) return; // La actualización automática no borra lo que se está viendo.
        calendario.innerHTML = `<p class="empty-state">${escapar(error.message)}</p>`;
    }
}
function pintarBarra() {
    const [desde, hasta] = periodo();
    tituloPeriodo.textContent = vista === 'dia' ? (esMovil() ? enTexto(fecha, { weekday: 'long', day: 'numeric', month: 'long' }).replace(/^./, l => l.toUpperCase()) : Consultorio.fechaLarga(fecha))
        : vista === 'mes' ? enTexto(fecha, { month: 'long', year: 'numeric' }).replace(/^./, l => l.toUpperCase())
        : `${enTexto(desde, { day: 'numeric', month: desde.slice(0, 7) === hasta.slice(0, 7) ? undefined : 'short' })} al ${enTexto(hasta, { day: 'numeric', month: 'long', year: 'numeric' })}`;
    irFecha.value = fecha;
    const usados = [filtroProfesional, filtroEspecialidad, filtroEstado].filter(campo => campo.value).length;
    btnFiltros.textContent = usados ? `Filtros (${usados})` : 'Filtros';
    document.querySelectorAll('[data-vista]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.vista === vista)));
}
function ir(nuevaVista, nuevaFecha) { vista = nuevaVista; fecha = nuevaFecha; cargar(); }
const mover = sentido => ir(vista, vista === 'mes' ? sumarMes(fecha, sentido) : sumarDias(fecha, sentido * (vista === 'semana' ? 7 : 1)));

/* ---------- Dibujo ---------- */
function pintar(mantener) {
    const grilla = calendario.querySelector('.agenda-grilla'), posicion = mantener && grilla ? [grilla.scrollLeft, grilla.scrollTop] : null;
    const porDia = new Map();
    agendamientos.forEach(a => porDia.set(a.fecha, [...(porDia.get(a.fecha) || []), a]));
    if (vista === 'mes') { pintarMes(porDia); return; }
    const [desde] = periodo();
    pintarHorario(Array.from({ length: vista === 'dia' ? 1 : 7 }, (_, i) => sumarDias(desde, i)), porDia, posicion);
}
const color = a => `--color-estado:${/^#[0-9a-f]{6}$/i.test(a.estado_color) ? a.estado_color : 'var(--muted)'}`;
const resumenCita = a => `${a.hora} · ${a.paciente} · ${a.profesional} · ${a.estado}${a.llegada ? ` · Llegó ${a.llegada}` : ''}`;

function pintarMes(porDia) {
    const [desde, hasta] = periodo(), dias = [];
    for (let d = desde; d <= hasta; d = sumarDias(d, 1)) dias.push(d);
    calendario.innerHTML = `<div class="agenda-mes"><div class="agenda-mes-dias">${DIAS.map(d => `<span>${d}</span>`).join('')}</div>
        ${dias.map(d => {
            const citas = porDia.get(d) || [], entran = citas.length > 4 ? 3 : 4;
            return `<div class="agenda-celda ${d.slice(0, 7) !== fecha.slice(0, 7) ? 'otro-mes' : ''} ${d === hoy ? 'hoy' : ''} ${d < hoy ? 'pasado' : ''}" data-dia="${d}">
                <button type="button" class="agenda-numero" data-ver-dia="${d}" aria-label="Ver el ${enTexto(d, { day: 'numeric', month: 'long' })}, ${citas.length} consulta(s)">${Number(d.slice(8))}</button>
                ${citas.slice(0, entran).map(a => `<button type="button" class="cita-mes ${a.estado_codigo === 'CANCELADO' ? 'cancelada' : ''}" style="${color(a)}" data-cita="${Number(a.id_agendamiento)}" title="${escapar(resumenCita(a))}"><b>${escapar(a.hora)}</b> ${escapar(a.paciente)}</button>`).join('')}
                ${citas.length > entran ? `<button type="button" class="agenda-mas" data-ver-dia="${d}">+${citas.length - entran} más</button>` : ''}
                ${citas.length ? `<span class="agenda-cantidad">${citas.length}</span>` : ''}</div>`;
        }).join('')}</div>`;
}

/** Reparte en columnas las citas que se superponen. Devuelve [cita, columna, columnas]. */
function repartir(citas) {
    const resultado = [];
    let grupo = [], fin = -1, columnas = [];
    const cerrar = () => { grupo.forEach(([cita, columna]) => resultado.push([cita, columna, columnas.length])); grupo = []; columnas = []; };
    [...citas].sort((a, b) => a.hora.localeCompare(b.hora)).forEach(cita => {
        const inicio = minutos(cita.hora), termina = inicio + Math.max(15, Number(cita.duracion_min));
        if (inicio >= fin) { cerrar(); fin = -1; }
        let columna = columnas.findIndex(ocupada => ocupada <= inicio);
        if (columna < 0) columna = columnas.length;
        columnas[columna] = termina; fin = Math.max(fin, termina);
        grupo.push([cita, columna]);
    });
    cerrar();
    return resultado;
}
function pintarHorario(dias, porDia, posicion) {
    // De 6 a 21; se extiende si hay consultas fuera de ese horario.
    const todas = dias.flatMap(d => porDia.get(d) || []);
    const primera = Math.min(6, ...todas.map(a => Math.floor(minutos(a.hora) / 60)));
    const ultima = Math.min(24, Math.max(21, ...todas.map(a => Math.ceil((minutos(a.hora) + Number(a.duracion_min)) / 60))));
    const alto = (ultima - primera) * 60 * PIXELES_MINUTO, y = m => (m - primera * 60) * PIXELES_MINUTO;
    const horas = Array.from({ length: ultima - primera }, (_, i) => primera + i);
    const conProfesional = !filtroProfesional.value && filtroProfesional.options.length > 3;
    calendario.innerHTML = `<div class="agenda-grilla ${dias.length === 1 ? 'un-dia' : ''}" style="--dias:${dias.length};--hora:${60 * PIXELES_MINUTO}px" tabindex="0" aria-label="Horario">
        <div class="agenda-esquina"></div>
        ${dias.map(d => `<div class="agenda-dia-titulo ${d === hoy ? 'hoy' : ''}">${dias.length === 1 ? `<span>${(porDia.get(d) || []).length} consulta(s)</span>` : `<button type="button" data-ver-dia="${d}"><span>${DIAS[diaSemana(d)]}</span> <b>${Number(d.slice(8))}</b></button>`}</div>`).join('')}
        <div class="agenda-horas" style="height:${alto}px">${horas.map(h => `<span style="top:${y(h * 60)}px">${comoHora(h * 60)}</span>`).join('')}</div>
        ${dias.map(d => `<div class="agenda-columna ${d < hoy ? 'pasado' : ''}" style="height:${alto}px" data-dia="${d}" data-desde="${primera * 60}">
            ${repartir(porDia.get(d) || []).map(([a, columna, columnas]) => `<button type="button" class="cita ${a.estado_codigo === 'CANCELADO' ? 'cancelada' : ''} ${a.duracion_min < 30 ? 'corta' : ''}" data-cita="${Number(a.id_agendamiento)}" title="${escapar(resumenCita(a))}"
                style="${color(a)};top:${y(minutos(a.hora))}px;height:${Math.max(15, Number(a.duracion_min)) * PIXELES_MINUTO - 2}px;left:${columna / columnas * 100}%;width:calc(${100 / columnas}% - 3px)">
                ${columnas > 1 && (dias.length > 1 || esMovil()) ? '' : `<b>${escapar(a.hora)}</b> `}<span>${escapar(a.paciente)}</span>${a.llegada ? ' <i title="Ya llegó">✓</i>' : ''}${conProfesional ? ` <small>${escapar(a.profesional)}</small>` : ''}</button>`).join('')}
            ${d === hoy ? `<div class="agenda-ahora" style="top:${y(new Date().getHours() * 60 + new Date().getMinutes())}px"></div>` : ''}</div>`).join('')}</div>`;
    const grilla = calendario.querySelector('.agenda-grilla');
    if (posicion) { [grilla.scrollLeft, grilla.scrollTop] = posicion; return; }
    // El día de hoy se abre en la hora actual; lo demás, en la primera consulta que venga.
    const proximas = todas.filter(a => a.fecha >= hoy).concat(todas.some(a => a.fecha >= hoy) ? [] : todas);
    const inicial = vista === 'dia' && fecha === hoy ? new Date().getHours() * 60 - 60 : proximas.length ? Math.min(...proximas.map(a => minutos(a.hora))) - 30 : 7 * 60;
    grilla.scrollTop = y(inicial);
    if (dias.length > 1) grilla.scrollLeft = (grilla.scrollWidth - grilla.clientWidth) * (diaSemana(fecha) / 6);
}

/* ---------- Clics del calendario ---------- */
/** Hora del punto tocado, en bloques de 15 minutos. */
const horaEn = (columna, evento) => {
    const total = Number(columna.dataset.desde) + Math.floor((evento.clientY - columna.getBoundingClientRect().top) / PIXELES_MINUTO / 15) * 15;
    return Math.max(0, Math.min(total, 1425));
};
/** Un horario de hoy que ya pasó tampoco se ofrece. */
const sePuedeAgendar = (dia, total) => permisos['agendamientos.editar'] && (dia > hoy || (dia === hoy && total + 15 > new Date().getHours() * 60 + new Date().getMinutes()));
calendario.addEventListener('click', evento => {
    const cita = evento.target.closest('[data-cita]'), verDia = evento.target.closest('[data-ver-dia]');
    if (cita) { abrirDetalle(cita.dataset.cita); return; }
    if (verDia) { ir('dia', verDia.dataset.verDia); return; }
    const celda = evento.target.closest('.agenda-celda'), columna = evento.target.closest('.agenda-columna');
    if (celda) {
        if (esMovil()) ir('dia', celda.dataset.dia);
        else if (celda.dataset.dia >= hoy) agendar(celda.dataset.dia);
    } else if (columna) {
        const total = horaEn(columna, evento);
        if (sePuedeAgendar(columna.dataset.dia, total)) agendar(columna.dataset.dia, comoHora(total));
    }
});
// Con mouse se anticipa el horario que se va a agendar.
const marca = document.createElement('div');
marca.className = 'agenda-marca';
calendario.addEventListener('mousemove', evento => {
    const columna = evento.target.closest('.agenda-columna');
    const total = columna && !evento.target.closest('.cita') ? horaEn(columna, evento) : null;
    if (total === null || !sePuedeAgendar(columna.dataset.dia, total)) { marca.remove(); return; }
    marca.style.top = `${(total - Number(columna.dataset.desde)) * PIXELES_MINUTO}px`;
    marca.style.height = `${15 * PIXELES_MINUTO}px`;
    marca.textContent = `+ ${comoHora(total)}`;
    if (marca.parentNode !== columna) columna.appendChild(marca);
});
calendario.addEventListener('mouseleave', () => marca.remove());

function agendar(dia = fecha, hora = '') {
    if (!permisos['agendamientos.editar']) return;
    Consultorio.abrirAgendamiento({ fecha: dia, hora, profesional: filtroProfesional.value, alGuardar: mostrarGuardado });
}
/** Lleva el calendario al día de lo que se acaba de guardar. */
function mostrarGuardado(a) {
    const [desde, hasta] = periodo();
    if (a.fecha < desde || a.fecha > hasta) fecha = a.fecha;
    cargar({ mantener: a.fecha >= desde && a.fecha <= hasta });
}

/* ---------- Detalle de una consulta agendada ---------- */
const ACCIONES = { CREAR: 'Creado', REGISTRAR_ENTRADA: 'Entrada registrada', MODIFICAR: 'Modificado', REAGENDAR: 'Reagendado', CAMBIAR_ESTADO: 'Cambio de estado', INICIAR_ATENCION: 'Atención iniciada', FINALIZAR_ATENCION: 'Atención finalizada' };
const CAMPOS = { estado: 'Estado', id_profesional: 'Profesional', fecha: 'Fecha', hora: 'Hora', duracion_min: 'Duración', observaciones: 'Observaciones', llegada_en: 'Llegada', motivo_cancelacion: 'Motivo' };
const valorMovimiento = (campo, valor) => valor === null || valor === '' || valor === undefined ? '—'
    : campo === 'fecha' ? fechaPantalla(valor) : campo === 'llegada_en' ? String(valor).slice(11, 16) : campo === 'duracion_min' ? `${valor} min` : String(valor);

async function abrirDetalle(id) {
    let a;
    try { ({ agendamiento: a } = await pedir(`backend/agendamientosDAO.php?q=obtener&id=${Number(id)}`)); }
    catch (error) { Salus.toast(error.message, 'error'); return; }
    const puede = permisos['agendamientos.editar'], vigente = a.editable;
    const enTiempo = a.fecha >= hoy, conLlegada = Boolean(a.llegada);
    const textoEstado = { CONFIRMADO: 'Confirmar', PENDIENTE: 'Volver a pendiente', CANCELADO: 'Cancelar consulta' };
    const cambios = puede ? a.estados_posibles : [];
    const boton = (ref, texto, clase = 'btn-secondary') => `<button type="button" class="${clase}" data-ref="${ref}">${texto}</button>`;
    const ventana = Consultorio.crearVentana({
        antetitulo: `${escapar(Consultorio.fechaLarga(a.fecha))} · ${escapar(a.hora)}`, titulo: escapar(a.paciente),
        cuerpo: `<p>${Consultorio.estado(a.estado, a.estado_color)}</p>` + Consultorio.listaDatos([
                ['Profesional', [a.profesional, a.especialidad].filter(Boolean).join(' · ')], ['Duración', `${a.duracion_min} minutos`],
                ['Documento', Salus.cedula(a.documento)], ['Edad', a.edad], ['Sexo', Consultorio.sexo(a)], ['Celular', Consultorio.enlaceWhatsapp(a.telefono, Consultorio.mensajeAgendamiento(a))], ['Llegada', a.llegada || 'Todavía no llegó'],
                ['Observaciones', a.observaciones], ...(a.motivo_cancelacion ? [['Motivo de cancelación', a.motivo_cancelacion]] : []),
                ['Creado', `${a.creado_en}${a.creado_por ? ` · ${a.creado_por}` : ''}`]
            ]) + '<details class="movimientos" data-ref="movimientos"><summary>Historial de cambios</summary><div data-ref="listaMovimientos"><p class="help-text">Cargando…</p></div></details>',
        pie: (cambios.some(e => e.codigo === 'CANCELADO') ? boton('estado_CANCELADO', textoEstado.CANCELADO, 'btn-danger') : '')
            + (puede && vigente && !conLlegada ? boton('reagendar', 'Reagendar') : '')
            + (puede && vigente && enTiempo ? boton('editar', 'Editar') : '')
            + cambios.filter(e => e.codigo !== 'CANCELADO').map(e => boton(`estado_${e.codigo}`, escapar(textoEstado[e.codigo] || e.nombre))).join('')
            + (permisos['agendamientos.entrada'] && a.fecha === hoy && !conLlegada && ['PENDIENTE', 'CONFIRMADO'].includes(a.estado_codigo) ? boton('entrada', 'Registrar llegada', '') : '')
            + '<button type="button" class="btn-secondary" data-cerrar>Cerrar</button>'
    });
    const { refs } = ventana;
    const abrir = accion => { ventana.cerrar(); accion(); };
    refs.editar?.addEventListener('click', () => abrir(() => Consultorio.abrirAgendamiento({ modo: 'editar', agendamiento: a, alGuardar: mostrarGuardado })));
    refs.reagendar?.addEventListener('click', () => abrir(() => Consultorio.abrirAgendamiento({ modo: 'reagendar', agendamiento: a, fecha: a.fecha, alGuardar: mostrarGuardado })));
    refs.entrada?.addEventListener('click', () => abrir(() => Consultorio.abrirEntrada({ paciente: { id_paciente: a.id_paciente, nombre: a.paciente }, idAgendamiento: a.id_agendamiento, alGuardar: mostrarGuardado })));
    cambios.forEach(e => refs[`estado_${e.codigo}`].addEventListener('click', async () => {
        const motivo = e.codigo !== 'CANCELADO' ? '' : await Consultorio.pedirTexto({ titulo: 'Cancelar consulta', detalle: `${a.paciente}, ${fechaPantalla(a.fecha)} a las ${a.hora}.`, etiqueta: 'Motivo (opcional)', boton: 'Cancelar consulta', peligro: true });
        if (motivo === null) return;
        ventana.ocupar(async () => {
            try { await pedir('backend/agendamientosDAO.php?q=cambiar_estado', { id_agendamiento: a.id_agendamiento, estado: e.codigo, version: a.version, motivo }); }
            catch (error) {
                if (error.datos?.codigo === 'DESACTUALIZADO') { ventana.cerrar(); cargar({ mantener: true }); abrirDetalle(id); Salus.toast(error.message, 'warn'); return; }
                throw error;
            }
            Salus.toast(`Estado: ${e.nombre}.`); ventana.cerrar(); cargar({ mantener: true });
        });
    }));
    refs.movimientos.addEventListener('toggle', async () => {
        if (!refs.movimientos.open) return;
        try {
            const { movimientos } = await pedir(`backend/agendamientosDAO.php?q=historial&id=${Number(id)}`);
            refs.listaMovimientos.innerHTML = movimientos.map(m => `<div class="comment"><small>${escapar(m.fecha)} · ${escapar(m.usuario)}</small><p><strong>${escapar(ACCIONES[m.accion] || m.accion)}</strong>
                ${Object.keys(CAMPOS).filter(c => m.nuevo && c in m.nuevo && (m.anterior || valorMovimiento(c, m.nuevo[c]) !== '—')).map(c => `<br>${CAMPOS[c]}: ${m.anterior ? `${escapar(valorMovimiento(c, m.anterior[c]))} → ` : ''}${escapar(valorMovimiento(c, m.nuevo[c]))}`).join('')}</p></div>`).join('');
        } catch (error) { refs.listaMovimientos.textContent = error.message; }
    }, { once: true });
    ventana.dialogo.addEventListener('close', () => ventana.dialogo.remove());
    ventana.abrir();
}

/* ---------- Inicio ---------- */
// En celular los filtros se despliegan con un botón, para que el calendario quede a la vista.
btnFiltros.addEventListener('click', () => btnFiltros.setAttribute('aria-expanded', String(filtros.classList.toggle('abierto'))));
// La semana no entra en un celular: si se achica la pantalla, pasa a la vista del día.
window.matchMedia('(max-width: 820px)').addEventListener('change', () => ir(esMovil() && vista === 'semana' ? 'dia' : vista, fecha));
btnHoy.addEventListener('click', () => ir(vista, hoy));
btnAnterior.addEventListener('click', () => mover(-1));
btnSiguiente.addEventListener('click', () => mover(1));
irFecha.addEventListener('change', () => { if (esFecha(irFecha.value)) ir(vista, irFecha.value); });
document.querySelectorAll('[data-vista]').forEach(boton => boton.addEventListener('click', () => ir(boton.dataset.vista, fecha)));
[filtroProfesional, filtroEspecialidad, filtroEstado].forEach(campo => campo.addEventListener('change', () => cargar({ mantener: true })));
document.getElementById('btnNuevo')?.addEventListener('click', () => agendar(fecha < hoy ? hoy : fecha));
(async () => {
    try {
        const datos = await Consultorio.catalogos();
        hoy = datos.hoy;
        filtroProfesional.innerHTML = Consultorio.opcionesProfesionales(datos.profesionales, 'Todos');
        // Quien ve solo su agenda no necesita elegir de quién es.
        if (datos.solo_propios) [filtroProfesional, filtroEspecialidad].forEach(campo => { campo.closest('.campo').hidden = true; });
        else filtroProfesional.options[0].after(new Option('Sin asignar', 'ninguno'));
        const especialidades = new Map(datos.profesionales.filter(p => p.id_especialidad).map(p => [p.id_especialidad, p.especialidad]));
        filtroEspecialidad.innerHTML = '<option value="">Todas</option>' + [...especialidades].map(([id, nombre]) => `<option value="${Number(id)}">${escapar(nombre)}</option>`).join('');
        filtroEstado.innerHTML = '<option value="">Sin las canceladas</option><option value="TODOS">Todos</option>' + datos.estados.map(e => `<option value="${escapar(e.codigo)}">${escapar(e.nombre)}</option>`).join('');
        leyenda.innerHTML = datos.estados.filter(e => Number(e.activo)).map(e => Consultorio.estado(e.nombre, e.color)).join('');
        const p = new URLSearchParams(location.search);
        if (['mes', 'semana', 'dia'].includes(p.get('vista'))) vista = p.get('vista');
        if (esMovil() && vista === 'semana') vista = 'dia';
        if (esFecha(p.get('fecha'))) fecha = p.get('fecha');
        [['profesional', filtroProfesional], ['especialidad', filtroEspecialidad], ['estado', filtroEstado]].forEach(([clave, campo]) => {
            if ([...campo.options].some(o => o.value === p.get(clave))) campo.value = p.get(clave);
        });
        await cargar();
        Consultorio.refrescar(() => cargar({ mantener: true }), 60);
    } catch (error) { calendario.innerHTML = `<p class="empty-state">${escapar(error.message)}</p>`; }
})();
</script>
<?php include 'footer.php'; ?>
