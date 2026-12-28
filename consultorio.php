<?php
include 'conexion.php';
require_once __DIR__ . '/backend/consultorio_comun.php';
$usuarioAutenticado = requerirAlgunPermiso($conexion, ['consultorio.atender', 'consultorio.ver_todos']);
$puedeVerTodos = tienePermiso($usuarioAutenticado, 'consultorio.ver_todos');
$datosProfesional = profesionalConsultorio($conexion, (int) $usuarioAutenticado['id_usuario']);
$otrosProfesionales = $puedeVerTodos
    ? array_filter(profesionalesConsultorio($conexion), static fn(array $p): bool => (int) $p['id_profesional'] !== (int) $usuarioAutenticado['id_usuario'])
    : [];
$tituloPagina = 'Consultorio';
include 'menu.php';
include 'consultorio_scripts.php';
?>

<div class="page-header">
    <div><span class="eyebrow">Consultorio</span><h1>Pacientes de hoy</h1><p id="fechaHoy"></p></div>
    <?php if ($otrosProfesionales !== []): ?>
    <div class="campo campo-cabecera"><label for="profesional">Profesional</label><select id="profesional">
        <option value=""><?= $datosProfesional === null ? 'Seleccione' : 'Mis pacientes' ?></option>
        <?php foreach ($otrosProfesionales as $p): ?><option value="<?= (int) $p['id_profesional'] ?>"><?= htmlspecialchars(trim(($p['titulo_abreviatura'] ?? '') . ' ' . $p['nombre']), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
    </select></div>
    <?php endif; ?>
</div>

<?php if ($datosProfesional === null): ?>
<p class="notice">Su usuario no figura como profesional. Para atender pacientes, cargue su título, especialidades y número de registro en <a href="perfil.php">Mi perfil</a>.</p>
<?php elseif (($datosProfesional['registro'] ?? '') === ''): ?>
<p class="notice">Falta su número de registro profesional: sin él no se pueden emitir certificados ni recetas. Cárguelo en <a href="perfil.php">Mi perfil</a>.</p>
<?php endif; ?>

<section class="card consulta-actual" id="consultaActual" hidden></section>

<section class="card">
    <div class="card-header"><div><h2>En espera</h2><p class="help-text" id="resumen" role="status">Cargando…</p></div></div>
    <div class="table-wrap"><table class="data-table tabla-movil">
        <thead><tr><th data-principal>Paciente</th><th>Documento</th><th>Edad</th><th>Hora agendada</th><th>Hora de llegada</th><th>Estado</th><th>Acciones</th></tr></thead>
        <tbody id="tabla"><tr><td colspan="7" class="empty-state">Cargando…</td></tr></tbody>
    </table></div>
</section>

<script>
const { escapar, pedir, permisos } = Consultorio;
const DAO = 'backend/consultorioDAO.php?q=';
const figura = <?= $datosProfesional === null ? 'false' : 'true' ?>; // El usuario atiende pacientes propios.
const selectorProfesional = document.getElementById('profesional');
let pacientes = [], actual = null, soloLectura = false, pedido = 0;

async function cargar(silencioso = false) {
    const este = ++pedido;
    try {
        const r = await pedir(`${DAO}listar&profesional=${selectorProfesional?.value || ''}`);
        if (este !== pedido) return;
        pacientes = r.pacientes; soloLectura = r.solo_lectura;
        actual = pacientes.find(p => p.consulta) || null;
        fechaHoy.textContent = r.fecha;
        pintar();
    } catch (error) {
        if (este !== pedido || silencioso) return;
        tabla.innerHTML = `<tr><td colspan="7" class="empty-state">${escapar(error.message)}</td></tr>`; resumen.textContent = '';
    }
}
function pintar() {
    const espera = pacientes.filter(p => p !== actual);
    const sinElegir = !figura && selectorProfesional && !selectorProfesional.value;
    resumen.textContent = sinElegir ? (espera.length ? `${espera.length} paciente(s) sin profesional asignado` : '') : `${espera.length} paciente(s), ${espera.filter(p => p.llegada).length} ya en la clínica`;
    tabla.innerHTML = espera.length ? espera.map(p => `<tr>
        <td><strong>${escapar(p.paciente)}</strong>${p.sin_asignar ? ' <span class="badge badge-warn sin-corte" title="Queda a cargo del profesional que lo atienda">Sin asignar</span>' : ''}${p.observaciones ? `<br><small>${escapar(p.observaciones)}</small>` : ''}</td>
        <td class="sin-corte">${escapar(Salus.cedula(p.documento))}</td><td class="sin-corte">${escapar(p.edad)}</td>
        <td>${p.entrada_directa ? 'Sin agendar' : escapar(p.hora)}</td><td>${escapar(p.llegada || 'No llegó')}</td><td>${Consultorio.estado(p.estado, p.estado_color)}</td>
        <td><div class="table-actions acciones-juntas">${soloLectura || !figura || !permisos['consultorio.atender'] ? '' : `<button type="button" class="btn-small" data-atender="${p.id_agendamiento}">Atender</button>`}
            ${permisos['historial_medico.ver'] ? `<button type="button" class="btn-small btn-secondary" data-historial="${p.id_paciente}">Historial</button>` : ''}</div></td></tr>`).join('')
        : `<tr><td colspan="7" class="empty-state">${sinElegir ? 'Elija un profesional para ver sus pacientes de hoy.' : actual ? 'No hay más pacientes en espera.' : 'No hay pacientes confirmados para hoy.'}</td></tr>`;
    consultaActual.hidden = !actual;
    if (!actual) { consultaActual.innerHTML = ''; return; }
    const c = actual.consulta;
    consultaActual.innerHTML = `<div class="card-header"><div><span class="eyebrow">Consulta en curso</span><h2>${escapar(actual.paciente)}</h2>
            <p class="help-text">${escapar(Salus.cedula(actual.documento))} · ${escapar(actual.edad)} · ${actual.entrada_directa ? '' : `Agendado ${escapar(actual.hora)} · `}Llegó ${escapar(actual.llegada || '—')} · Inicio ${actual.fecha === Consultorio.hoy ? '' : `${escapar(c.iniciada_fecha)} `}${escapar(c.iniciada)}</p></div>
            ${Consultorio.estado(actual.estado, actual.estado_color)}</div>
        ${soloLectura ? '' : `<div class="acciones-consulta">
            <a class="btn" href="ficha_medica.php?consulta=${c.id_consulta}">Ficha médica</a>
            <button type="button" class="btn-secondary" data-accion="certificado">Certificado</button>
            <button type="button" class="btn-secondary" data-accion="receta">Recetario</button>
            ${permisos['historial_medico.ver'] ? '<button type="button" class="btn-secondary" data-accion="historial">Historial</button>' : ''}
            <button type="button" class="btn-secondary" data-accion="imprimir" ${c.documentos.some(d => !d.anulado) || c.borrador ? '' : 'disabled title="Todavía no hay documentos"'}>Imprimir todo</button>
            <button type="button" class="btn-danger" data-accion="finalizar">Finalizar consulta</button></div>`}
        ${c.borrador ? '<p class="notice">La ficha médica tiene un borrador sin guardar.</p>' : ''}
        ${c.documentos.length ? Consultorio.filasDocumentos(c.documentos, !soloLectura) : '<p class="help-text">Todavía no hay documentos en esta consulta.</p>'}`;
}
const nombrada = () => ({ id_consulta: actual.consulta.id_consulta, paciente: actual.paciente });

/** Lo escrito en la ficha y no guardado se guarda antes de imprimir. */
async function guardarFichaPendiente() {
    if (!actual?.consulta.borrador || soloLectura) return;
    const id_consulta = actual.consulta.id_consulta, f = await pedir(`${DAO}ficha&id_consulta=${id_consulta}`);
    if (!f.es_borrador) return;
    try { await pedir(`${DAO}guardar_ficha`, { id_consulta, contenido: f.contenido, version: f.version }); }
    catch (error) { throw new Error(`No se pudo guardar el borrador de la ficha: ${error.message} Ábrala y revísela.`); }
    cargar(true);
}
const acciones = {
    certificado: () => Consultorio.abrirCertificado({ consulta: nombrada(), alGuardar: cargar }),
    receta: () => Consultorio.abrirReceta({ consulta: nombrada(), alGuardar: cargar }),
    historial: () => Consultorio.abrirHistorial(actual.id_paciente, actual.paciente),
    imprimir: () => {
        const consulta = actual.consulta.id_consulta;
        Consultorio.imprimir(async () => { await guardarFichaPendiente(); return { consulta }; }).catch(error => Salus.toast(error.message, 'error'));
    },
    finalizar
};
consultaActual.addEventListener('click', evento => acciones[evento.target.closest('button')?.dataset.accion]?.());
Consultorio.atenderDocumentos(consultaActual, () => cargar(), guardarFichaPendiente);

tabla.addEventListener('click', async evento => {
    const boton = evento.target.closest('button');
    if (!boton) return;
    if (boton.dataset.historial) {
        Consultorio.abrirHistorial(boton.dataset.historial, pacientes.find(p => p.id_paciente === Number(boton.dataset.historial))?.paciente);
    } else if (boton.dataset.atender) {
        const p = pacientes.find(x => x.id_agendamiento === Number(boton.dataset.atender));
        if (!p.llegada && !confirm(`${p.paciente} todavía no tiene registrada la llegada. ¿Atender igual?`)) return;
        boton.disabled = true;
        try {
            await pedir(`${DAO}iniciar`, { id_agendamiento: boton.dataset.atender });
            await cargar();
            consultaActual.scrollIntoView({ block: 'center', behavior: 'smooth' });
        } catch (error) { Salus.toast(error.message, 'error'); boton.disabled = false; cargar(true); }
    }
});

async function finalizar() {
    await cargar(true); // Con lo último guardado, por si la ficha se editó en otra pestaña.
    if (!actual) return;
    const c = actual.consulta, vigentes = c.documentos.filter(d => !d.anulado), sinFicha = !c.borrador && !vigentes.some(d => d.tipo === 'FICHA');
    const acepta = await Consultorio.confirmar({
        titulo: 'Finalizar consulta', boton: 'Finalizar', peligro: sinFicha,
        html: `<p>Paciente: <strong>${escapar(actual.paciente)}</strong></p>
            ${sinFicha ? '<p class="notice">Esta consulta no tiene ficha médica. Después de finalizar no se podrá cargar.</p>' : ''}
            ${c.borrador ? '<p>El borrador de la ficha médica se guardará.</p>' : ''}
            <p>${vigentes.length ? `Documentos: ${escapar(vigentes.map(d => d.titulo).join(', '))}.` : 'Sin documentos guardados.'}</p>
            <p class="help-text">Los documentos quedan cerrados. Una corrección posterior se registra como rectificación.</p>`
    });
    if (!acepta) return;
    try {
        await pedir(`${DAO}finalizar`, { id_consulta: c.id_consulta, sin_ficha: sinFicha ? 1 : 0 });
        Salus.toast('Consulta finalizada.');
    } catch (error) {
        Salus.toast(error.message, 'error');
        if (error.datos?.codigo === 'FICHA_PENDIENTE' && confirm(`${error.message}\n\n¿Abrir la ficha ahora?`)) { location.href = `ficha_medica.php?consulta=${c.id_consulta}`; return; }
    }
    cargar();
}

selectorProfesional?.addEventListener('change', () => cargar());
cargar();
Consultorio.refrescar(() => cargar(true));
</script>
<?php include 'footer.php'; ?>
