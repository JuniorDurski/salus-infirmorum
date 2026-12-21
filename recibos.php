<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'reportes.recibos.imprimir');
$puedeCobrar = tienePermiso($usuarioAutenticado, 'pacientes.editar');
$hoyRecibos = (string) $conexion->query("SELECT DATE_FORMAT(CURDATE(), '%Y-%m-%d') AS hoy")->fetch_assoc()['hoy'];
$tituloPagina = 'Recibos';
include 'menu.php';
?>

<style>
.recibos-filtros { grid-template-columns: minmax(200px, 1.8fr) minmax(150px, 1.1fr) minmax(150px, 1.1fr) minmax(140px, .9fr) minmax(170px, 1.1fr) auto; }
.recibos-card-header { align-items: flex-start; flex-wrap: wrap; gap: 10px 24px; }
.recibos-resumen-meta { align-items: center; display: flex; flex-wrap: wrap; gap: 6px 14px; }
.recibos-resumen-meta .help-text { margin: 0; }
.recibos-seleccion { color: var(--muted); font-size: .9rem; font-weight: 700; }
.recibos-toolbar { align-items: end; background: var(--surface-2); border: 1px solid var(--border); border-radius: 12px; display: grid; gap: 10px 14px; grid-template-columns: minmax(260px, 2fr) minmax(200px, 1fr) auto; margin-bottom: 14px; padding: 12px 14px; }
.recibos-toolbar .campo { margin-bottom: 0; }
.recibos-descripcion-control { display: flex; gap: 6px; }
.recibos-descripcion-control select { flex: 1 1 auto; min-width: 0; }
.recibos-descripcion-control button { flex-shrink: 0; }
.recibos-vista-previa { color: var(--muted); font-size: .8rem; grid-column: 1 / -1; margin: -2px 0 0; }
.recibos-vista-previa strong { color: var(--text); }
.recibos-tabla { min-width: 940px; }
.recibos-tabla td:nth-child(2) { min-width: 240px; }
.recibos-check { text-align: center !important; width: 52px; }
.recibos-check input { cursor: pointer; }
.recibos-tabla td small { line-height: 1.55; }
.recibos-tabla .badge { margin-top: 4px; }
.recibos-numero { font-variant-numeric: tabular-nums; font-weight: 800; }
.recibos-modal-historial .payment-layout { grid-template-columns: minmax(0, 1.45fr) minmax(340px, 1fr); }
.recibos-modal-historial .payment-layout.solo-historial { grid-template-columns: 1fr; }
.recibos-modal-descripcion { margin-bottom: 14px; max-width: 640px; }
.recibos-historial { min-width: 620px; }
.recibos-historial th, .recibos-historial td { font-size: .86rem; padding: 8px 10px; }
.recibos-historial td:first-child { min-width: 190px; }
.recibos-historial tr.recibo-sin-emitir td { background: color-mix(in srgb, var(--accent) 8%, transparent); }
.recibos-cobro-fila { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto !important; grid-template-areas: none !important; }
.recibos-cobro-fila > * { grid-area: auto !important; }
.recibos-imprimir-al-guardar { align-items: center; display: flex; font-weight: 650; gap: 8px; margin: 6px 0 10px; }
.recibos-descripciones-lista { display: grid; gap: 8px; margin-bottom: 18px; }
.recibos-descripcion-item { align-items: center; border: 1px solid var(--border); border-radius: 10px; display: grid; gap: 4px 12px; grid-template-columns: 1fr auto; padding: 10px 12px; }
.recibos-descripcion-item small { grid-column: 1; }
.recibos-descripcion-item .table-actions { grid-column: 2; grid-row: 1 / span 2; }
.recibos-comodines { display: flex; flex-wrap: wrap; gap: 6px; margin: 6px 0 2px; }
.recibos-control-ejemplo { margin: 0 0 8px; }
.recibos-toolbar .acciones-impresion { align-items: center; display: flex; gap: 8px; justify-content: flex-end; }
.recibos-metadata-estado { align-items: center; display: flex; flex-wrap: wrap; gap: 8px 12px; justify-content: space-between; margin: 10px 0 8px; }
.recibos-control-ejemplo code { font-size: .95rem; letter-spacing: .5px; }
.recibos-control-tabla th, .recibos-control-tabla td { font-size: .86rem; padding: 7px 10px; text-align: left; }
.recibos-nueva-descripcion { background: var(--surface-2); border: 1px solid var(--border); border-radius: 12px; padding: 14px; }
@media (max-width: 1360px) {
    .recibos-toolbar { grid-template-columns: minmax(0, 1fr) auto; }
    .recibos-toolbar > .campo:first-child { grid-column: 1 / -1; }
}
@media (max-width: 1320px) { .recibos-filtros { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 1180px) { .recibos-modal-historial .payment-layout { grid-template-columns: 1fr; } }
@media (max-width: 900px) { .recibos-toolbar { grid-template-columns: 1fr; } }
@media (max-width: 820px) {
    .recibos-filtros { grid-template-columns: 1fr; }
    .recibos-cobro-fila { grid-template-columns: minmax(0, 1fr) !important; }
    .recibos-toolbar .acciones-impresion button { flex: 1 1 auto; }
    /* En la tarjeta el saldo va primero. */
    .recibos-tabla td:nth-child(6) { order: 1; }
    .recibos-tabla td:nth-child(4) { order: 2; }
    .recibos-tabla td:nth-child(5) { order: 3; }
    .recibos-tabla td:nth-child(3) { order: 4; }
    .recibos-tabla td:nth-child(7) { order: 5; }
    .recibos-tabla td:nth-child(8) { order: 6; }
}
</style>

<div class="page-header">
    <div>
        <span class="eyebrow">Postulantes · Cobros</span>
        <h1>Recibos</h1>
        <p>Cada cobro genera un recibo numerado con el saldo pendiente. Si el postulante paga en varias veces, queda el historial de pagos hasta saldar la deuda.</p>
    </div>
</div>

<section class="card">
    <div class="field-grid filtros-informe recibos-filtros">
        <div class="campo">
            <label for="reciboTexto">Nombre, documento o código</label>
            <input type="search" id="reciboTexto" data-texto-movil="Nombre, CI o código" placeholder="Escriba para buscar…">
        </div>
        <div class="campo">
            <label for="reciboEscuela">Escuela</label>
            <select id="reciboEscuela"><option value="">Cargando…</option></select>
        </div>
        <div class="campo">
            <label for="reciboArreador">Arreador</label>
            <select id="reciboArreador"><option value="">Cargando…</option></select>
        </div>
        <div class="campo">
            <label for="reciboFecha">Fecha del estudio</label>
            <input type="date" id="reciboFecha" value="<?= htmlspecialchars($hoyRecibos, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo">
            <label for="reciboEstado">Estado</label>
            <select id="reciboEstado">
                <option value="">Todos</option>
                <option value="por_imprimir">Con recibos por imprimir</option>
                <option value="saldo">Con saldo pendiente</option>
                <option value="saldado">Saldados</option>
                <option value="sin_pagos">Sin pagos</option>
            </select>
        </div>
        <div class="campo campo-boton"><button type="button" class="btn-secondary" data-ver-todos>Ver todos</button></div>
    </div>
</section>

<section class="card" style="margin-top:12px">
    <div class="card-header recibos-card-header">
        <div>
            <h2>Postulantes</h2>
            <div class="recibos-resumen-meta">
                <p class="help-text" id="reciboResumen">Use los filtros para buscar postulantes.</p>
                <span class="recibos-seleccion" id="reciboCantidadSeleccionada">0 seleccionados</span>
            </div>
        </div>
    </div>

    <div class="recibos-toolbar">
        <div class="campo">
            <label for="reciboDescripcion">Descripción del recibo</label>
            <div class="recibos-descripcion-control">
                <select id="reciboDescripcion"><option value="">Cargando…</option></select>
            </div>
        </div>
        <div class="campo">
            <label for="reciboModo">Recibos a imprimir</label>
            <select id="reciboModo">
                <option value="ultimo">Nuevos o el último de cada uno</option>
                <option value="todos">Historial completo</option>
            </select>
        </div>
        <div class="acciones-impresion" style="margin:0">
            <button type="button" class="btn-secondary" id="btnInfoControl" title="Qué significa la metadata al pie del recibo y cómo verificarla">Metadata</button>
            <button type="button" class="btn-print" id="btnImprimirRecibos" disabled>Imprimir recibos</button>
        </div>
        <p class="recibos-vista-previa" id="reciboVistaPrevia"></p>
    </div>

    <div class="table-wrap">
        <table class="data-table tabla-movil con-seleccion recibos-tabla">
            <thead>
                <tr>
                    <th class="recibos-check"><label class="check-todos"><input type="checkbox" id="reciboSeleccionarTodos" aria-label="Seleccionar todos los postulantes" disabled><span class="solo-movil">Seleccionar todos</span></label></th>
                    <th>Postulante</th>
                    <th>Fecha del estudio</th>
                    <th>Total</th>
                    <th>Pagado</th>
                    <th>Saldo</th>
                    <th>Recibos</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody id="reciboTabla"><tr><td colspan="8" class="empty-state">No se realizó ninguna búsqueda.</td></tr></tbody>
        </table>
    </div>
</section>
<div class="barra-seleccion" id="reciboBarra" hidden><button type="button" class="btn-print" id="reciboBarraImprimir"></button></div>

<dialog class="modal modal-wide payment-modal recibos-modal-historial" id="modalHistorialRecibos">
    <div class="modal-header">
        <div><span class="eyebrow">Recibos del postulante</span><h2 id="historialTitulo">Postulante</h2><p class="help-text" id="historialSubtitulo"></p></div>
        <button class="icon-button" type="button" onclick="modalHistorialRecibos.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <div class="payment-summary-grid">
            <div><span>Fecha del estudio médico</span><strong id="historialFechaEstudio">—</strong></div>
            <div><span>Total del estudio</span><strong id="historialTotal" class="finance-money">Gs. 0</strong></div>
            <div><span>Pagado</span><strong id="historialPagado" class="finance-money">Gs. 0</strong></div>
            <div><span>Saldo pendiente</span><strong id="historialSaldo" class="finance-money">Gs. 0</strong></div>
        </div>
        <div class="campo recibos-modal-descripcion">
            <label for="cobroDescripcion">Descripción del recibo (al emitir y al reimprimir)</label>
            <select id="cobroDescripcion"></select>
        </div>
        <div class="payment-layout" id="historialLayout">
            <section class="payment-section">
                <header><h3>Historial de pagos y recibos</h3><small id="historialCantidad"></small></header>
                <div class="table-wrap"><table class="data-table tabla-movil recibos-historial">
                    <thead><tr><th>Recibo</th><th>Fecha de pago</th><th>Forma de pago</th><th>Importe</th><th>Saldo después</th><th data-ancho>Impresión</th><th></th></tr></thead>
                    <tbody id="historialTabla"></tbody>
                </table></div>
            </section>
            <section class="payment-section" id="historialCobro">
                <header><h3>Registrar pago</h3><small>Con fecha y hora actuales</small></header>
                <form id="formCobroRecibo" class="payment-workflow" autocomplete="off">
                    <div id="cobroFilas" class="payment-method-list"></div>
                    <button type="button" class="btn-secondary btn-small" id="btnAgregarMetodoRecibo">+ Agregar otro método</button>
                    <div class="campo" style="margin-top:12px"><label for="cobroObservacion">Observación</label><input id="cobroObservacion" maxlength="500" placeholder="Opcional"></div>
                    <div class="payment-final-balance"><span>Saldo después de este pago</span><strong id="cobroSaldoFinal">Gs. 0</strong></div>
                    <label class="recibos-imprimir-al-guardar"><input type="checkbox" id="cobroImprimir" checked> Imprimir el recibo al guardar</label>
                    <div id="cobroMensaje" class="mensaje" role="status"></div>
                    <button type="submit" id="btnRegistrarCobro">Registrar pago y emitir recibo</button>
                </form>
            </section>
        </div>
    </div>
    <div class="modal-footer" style="gap:10px">
        <button type="button" class="btn-secondary" onclick="modalHistorialRecibos.close()">Cerrar</button>
        <button type="button" id="btnImprimirHistorial">Imprimir historial completo</button>
    </div>
</dialog>

<dialog class="modal modal-medium" id="modalCodigoControl">
    <div class="modal-header">
        <div><span class="eyebrow">Recibos</span><h2>Metadata del recibo</h2><p class="help-text">La línea pequeña al pie de cada recibo identifica cómo y por quién fue emitido e impreso.</p></div>
        <button class="icon-button" type="button" onclick="modalCodigoControl.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <p class="recibos-control-ejemplo"><code>SI3T.3.3.3.A.26F3E.26F4H.2.9N80.0.391QK-NO</code></p>
        <p class="help-text">Empieza con <strong>SI</strong>, sigue con once datos separados por puntos, escritos en base 36 (dígitos 0-9 y letras A-Z), y termina con un <strong>verificador</strong> de dos caracteres después del guion.</p>
        <div class="table-wrap">
            <table class="recibos-control-tabla">
                <thead><tr><th>#</th><th>Dato</th><th>Ejemplo</th><th>Significa</th></tr></thead>
                <tbody>
                    <tr><td>1</td><td>Número del recibo</td><td><code>3T</code></td><td>137 → Nº 000137</td></tr>
                    <tr><td>2</td><td>Id del recibo</td><td><code>3</code></td><td>Registro interno del recibo</td></tr>
                    <tr><td>3</td><td>Id de la inscripción</td><td><code>3</code></td><td>Registro del postulante en su convenio</td></tr>
                    <tr><td>4</td><td>Emitido por</td><td><code>3</code></td><td>Id del usuario que generó el recibo</td></tr>
                    <tr><td>5</td><td>Impreso por</td><td><code>A</code></td><td>Id del usuario que imprimió esta copia (10)</td></tr>
                    <tr><td>6</td><td>Fecha de emisión</td><td><code>26F3E</code></td><td>Minutos desde 01/01/2020</td></tr>
                    <tr><td>7</td><td>Fecha de impresión</td><td><code>26F4H</code></td><td>Minutos desde 01/01/2020</td></tr>
                    <tr><td>8</td><td>Impresiones</td><td><code>2</code></td><td>Cuántas veces se imprimió el recibo hasta esta copia</td></tr>
                    <tr><td>9</td><td>Importe</td><td><code>9N80</code></td><td>Gs. 450.000</td></tr>
                    <tr><td>10</td><td>Saldo</td><td><code>0</code></td><td>Saldo pendiente después del pago</td></tr>
                    <tr><td>11</td><td>Cédula</td><td><code>391QK</code></td><td>C.I. del postulante, solo números</td></tr>
                    <tr><td>✓</td><td>Verificador</td><td><code>NO</code></td><td>Si se cambia cualquier carácter de la metadata, deja de coincidir</td></tr>
                </tbody>
            </table>
        </div>
        <form id="formCodigoControl" class="recibos-nueva-descripcion" autocomplete="off" style="margin-top:16px">
            <h3 style="margin:0 0 10px; font-size:.98rem">Verificar un recibo</h3>
            <div class="campo">
                <label for="codigoControl">Metadata impresa</label>
                <div class="recibos-descripcion-control">
                    <input id="codigoControl" maxlength="120" placeholder="Pegue o escriba la metadata del pie del recibo" required>
                    <button type="submit" id="btnVerificarCodigo">Verificar</button>
                </div>
            </div>
            <div id="resultadoCodigoControl" role="status"></div>
        </form>
    </div>
    <div class="modal-footer"><button type="button" class="btn-secondary" onclick="modalCodigoControl.close()">Cerrar</button></div>
</dialog>

<dialog class="modal modal-medium" id="modalDescripciones">
    <div class="modal-header">
        <div><span class="eyebrow">Recibos</span><h2>Descripciones del recibo</h2><p class="help-text">{ESCUELA} y {ARREADOR} se reemplazan por los datos del convenio de cada postulante.</p></div>
        <button class="icon-button" type="button" onclick="modalDescripciones.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body">
        <div class="recibos-descripciones-lista" id="listaDescripciones"></div>
        <form id="formDescripcion" class="recibos-nueva-descripcion" autocomplete="off">
            <h3 style="margin:0 0 10px; font-size:.98rem">Nueva descripción</h3>
            <div class="campo">
                <label for="nuevaPlantilla">Texto</label>
                <input id="nuevaPlantilla" maxlength="250" data-uppercase placeholder="Ej.: ESTUDIOS MEDICOS - {ESCUELA} - {ARREADOR}" required>
                <div class="recibos-comodines">
                    <button type="button" class="btn-secondary btn-small" data-comodin="{ESCUELA}">+ Escuela</button>
                    <button type="button" class="btn-secondary btn-small" data-comodin="{ARREADOR}">+ Arreador</button>
                    <button type="button" class="btn-secondary btn-small" data-comodin=" - ">+ Separador “-”</button>
                </div>
                <small id="nuevaVistaPrevia"></small>
            </div>
            <label class="inline-check"><input type="checkbox" id="nuevaPredeterminada"> Usar como predeterminada</label>
            <div id="mensajeDescripcion" class="mensaje" role="status"></div>
            <div class="form-actions"><button type="submit" id="btnGuardarDescripcion">Guardar descripción</button></div>
        </form>
    </div>
    <div class="modal-footer"><button type="button" class="btn-secondary" onclick="modalDescripciones.close()">Cerrar</button></div>
</dialog>

<script>
const puedeCobrarRecibos = <?= $puedeCobrar ? 'true' : 'false' ?>;
const claveDescripcionRecibo = 'salus.recibos.descripcion';
let registrosRecibos = [];
let descripcionesRecibo = [];
let metodosPagoRecibo = [];
let historialActual = null; // {registro, recibos, sin_recibo}
let refrescarAlVolver = false;
const idsRecibosSeleccionados = new Set();
const almacenRecibos = {
    get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
};

/* ---------- Formatos ---------- */
function dineroRecibo(valor) {
    return 'Gs. ' + Math.round(Number(valor) || 0).toLocaleString('es-PY');
}
function fechaRecibo(valor) {
    const [fecha, hora] = String(valor || '').split(' ');
    const partes = (fecha || '').split('-');
    if (partes.length !== 3) return String(valor || '—');
    return `${partes[2]}/${partes[1]}/${partes[0]}` + (hora ? ` ${hora.slice(0, 5)}` : '');
}
function numeroRecibo(numero) { return String(Number(numero) || 0).padStart(6, '0'); }
function montoEntero(texto) { return Number(String(texto ?? '').replace(/\D/g, '')) || 0; }
function formatearMilesRecibo(texto) {
    const digitos = String(texto ?? '').replace(/\D/g, '');
    return digitos === '' ? '' : Number(digitos).toLocaleString('es-PY');
}
// Misma regla que el servidor (recibosResolverDescripcion).
function resolverDescripcion(plantilla, registro) {
    return String(plantilla || '')
        .replaceAll('{ESCUELA}', registro?.escuela || '')
        .replaceAll('{ARREADOR}', registro?.arreador || '')
        .replace(/(\s*-\s*){2,}/g, ' - ')
        .replace(/\s+/g, ' ')
        .replace(/^[\s-]+|[\s-]+$/g, '');
}

/* ---------- Carga ---------- */
async function iniciarRecibos() {
    try {
        const datos = await Salus.json('backend/recibosDAO.php?q=catalogos');
        reciboEscuela.innerHTML = '<option value="">Todas las escuelas</option>' + datos.escuelas.map(e =>
            `<option value="${Number(e.id_escuela)}">${Salus.escape(e.nombre)}</option>`).join('');
        reciboArreador.innerHTML = '<option value="">Todos los arreadores</option>' + datos.arreadores.map(a =>
            `<option value="${Number(a.id_arreador)}">${Salus.escape(a.nombre)}</option>`).join('');
        metodosPagoRecibo = datos.metodos_pago;
        pintarDescripciones(datos.descripciones);
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

async function buscarRecibos() {
    const params = new URLSearchParams({
        q: 'buscar',
        texto: reciboTexto.value.trim(),
        escuela: reciboEscuela.value,
        arreador: reciboArreador.value,
        fecha: reciboFecha.value,
        estado: reciboEstado.value
    });
    try {
        const respuesta = await Salus.json('backend/recibosDAO.php?' + params);
        registrosRecibos = respuesta.registros;
    } catch (error) {
        registrosRecibos = [];
        Salus.toast(error.message, 'error');
    }
    // Conserva la selección de los que siguen en la lista.
    const visibles = new Set(registrosRecibos.map(r => Number(r.id_arreador_postulante)));
    [...idsRecibosSeleccionados].forEach(id => { if (!visibles.has(id)) idsRecibosSeleccionados.delete(id); });
    renderRecibos();
}

/* ---------- Tabla (misma nomenclatura que POSTULANTES) ---------- */
function estadoCobro(registro) {
    const saldo = Number(registro.saldo), pagado = Number(registro.pagado);
    if (saldo <= 0) return '<span class="badge badge-success">Saldado</span>';
    if (pagado > 0) return '<span class="badge badge-warn">Saldo pendiente</span>';
    return '<span class="badge badge-muted">Sin pagos</span>';
}

function renderRecibos() {
    let total = 0, pagado = 0, saldo = 0;
    reciboTabla.innerHTML = registrosRecibos.length ? registrosRecibos.map(r => {
        const id = Number(r.id_arreador_postulante);
        total += Number(r.total); pagado += Number(r.pagado); saldo += Number(r.saldo);
        const codigo = r.codigo ? ` · Cód. ${Salus.escape(r.codigo)}` : '';
        const porImprimir = Number(r.por_imprimir) > 0
            ? ` <span class="badge badge-warn">${Number(r.por_imprimir)} por imprimir</span>` : '';
        const recibos = Number(r.recibos) > 0
            ? `<span class="recibos-numero">${Number(r.recibos)}</span> emitido(s)<br><small>Último Nº ${numeroRecibo(r.ultimo_numero)}${r.ultima_impresion ? '<br>Impreso ' + fechaRecibo(r.ultima_impresion) : '<br>Sin imprimir'}</small>`
            : (Number(r.pagado) > 0 ? '<small>Se emite al imprimir</small>' : '<small>—</small>');
        const sinPagos = Number(r.pagado) <= 0;
        return `<tr>
            <td class="recibos-check"><input type="checkbox" data-recibo-id="${id}" ${idsRecibosSeleccionados.has(id) ? 'checked' : ''} aria-label="Seleccionar a ${Salus.escape(r.nombre)}"></td>
            <td><strong>${Salus.escape(Salus.ordenNombre(r))}</strong><br>
                <small>ID ${Number(r.id_paciente)}${codigo} · ${Salus.escape(Salus.cedula(r.ci))} · ${Salus.escape(r.sexo)} · ${Salus.escape(r.escuela)} · ${Salus.escape(r.arreador)}</small><br>
                ${estadoCobro(r)}${porImprimir}</td>
            <td>${fechaRecibo(r.fecha_estudio)}</td>
            <td class="finance-money">${dineroRecibo(r.total)}</td>
            <td class="finance-money">${dineroRecibo(r.pagado)}</td>
            <td class="finance-money"><strong class="${Number(r.saldo) <= 0 ? 'estado-activo' : ''}">${dineroRecibo(r.saldo)}</strong></td>
            <td>${recibos}</td>
            <td><div class="table-actions">
                <button type="button" class="btn-small btn-secondary" data-historial="${id}">${puedeCobrarRecibos && Number(r.saldo) > 0 ? 'Cobrar / historial' : 'Historial'}</button>
                <button type="button" class="btn-small btn-print" data-imprimir="${id}" ${sinPagos ? 'disabled title="Sin pagos registrados"' : ''}>Imprimir</button>
            </div></td>
        </tr>`;
    }).join('') : '<tr><td colspan="8" class="empty-state">No hay postulantes para esos filtros.</td></tr>';
    reciboResumen.textContent = `${registrosRecibos.length} postulante(s) · Total ${dineroRecibo(total)} · Pagado ${dineroRecibo(pagado)} · Saldo ${dineroRecibo(saldo)}`;
    actualizarSeleccionRecibos();
}

function actualizarSeleccionRecibos() {
    const total = registrosRecibos.length, seleccionados = idsRecibosSeleccionados.size;
    reciboCantidadSeleccionada.textContent = `${seleccionados} seleccionado(s)`;
    reciboSeleccionarTodos.disabled = total === 0;
    reciboSeleccionarTodos.checked = total > 0 && seleccionados === total;
    reciboSeleccionarTodos.indeterminate = seleccionados > 0 && seleccionados < total;
    btnImprimirRecibos.disabled = total === 0;
    btnImprimirRecibos.textContent = seleccionados
        ? `Imprimir ${seleccionados} seleccionado(s)`
        : (total ? `Imprimir todos (${total})` : 'Imprimir recibos');
    reciboBarra.hidden = !seleccionados;
    reciboBarraImprimir.textContent = btnImprimirRecibos.textContent;
    actualizarVistaPrevia();
}

/* ---------- Descripciones ---------- */
function descripcionElegida() {
    return descripcionesRecibo.find(d => String(d.id_descripcion) === reciboDescripcion.value) || descripcionesRecibo[0] || null;
}
function opcionesDescripcion() {
    return descripcionesRecibo.map(d =>
        `<option value="${Number(d.id_descripcion)}">${Salus.escape(d.plantilla)}${Number(d.predeterminada) ? ' (predeterminada)' : ''}</option>`
    ).join('') + '<option value="nueva">＋ Nueva descripción…</option>';
}
function pintarDescripciones(lista, idElegido = null) {
    descripcionesRecibo = lista;
    const guardado = idElegido ?? almacenRecibos.get(claveDescripcionRecibo);
    reciboDescripcion.innerHTML = opcionesDescripcion();
    const existe = lista.some(d => String(d.id_descripcion) === String(guardado));
    reciboDescripcion.value = existe ? String(guardado) : String(lista[0]?.id_descripcion ?? '');
    cobroDescripcion.innerHTML = opcionesDescripcion();
    cobroDescripcion.value = reciboDescripcion.value;
    pintarListaDescripciones();
    actualizarVistaPrevia();
}
function registroEjemplo() {
    const seleccionado = registrosRecibos.find(r => idsRecibosSeleccionados.has(Number(r.id_arreador_postulante)));
    return seleccionado || registrosRecibos[0] || {escuela: 'ESCUELA', arreador: 'ARREADOR'};
}
function actualizarVistaPrevia() {
    const descripcion = descripcionElegida();
    if (!descripcion) { reciboVistaPrevia.textContent = ''; return; }
    const ejemplo = registroEjemplo();
    reciboVistaPrevia.innerHTML = `Se imprimirá: <strong>${Salus.escape(resolverDescripcion(descripcion.plantilla, ejemplo))}</strong>`
        + (ejemplo.nombre ? ` <span>(ej.: ${Salus.escape(ejemplo.nombre)})</span>` : '')
        + ' · La descripción elegida queda guardada en los recibos que imprima.';
}
function pintarListaDescripciones() {
    const ejemplo = registroEjemplo();
    listaDescripciones.innerHTML = descripcionesRecibo.map(d => `
        <div class="recibos-descripcion-item">
            <strong>${Salus.escape(d.plantilla)} ${Number(d.predeterminada) ? '<span class="badge badge-success">Predeterminada</span>' : ''}</strong>
            <small>Ej.: ${Salus.escape(resolverDescripcion(d.plantilla, ejemplo))}</small>
            <div class="table-actions">
                ${Number(d.predeterminada) ? '' : `<button type="button" class="btn-small btn-secondary" data-predeterminar="${Number(d.id_descripcion)}">Predeterminar</button>
                <button type="button" class="btn-small btn-danger" data-quitar="${Number(d.id_descripcion)}">Quitar</button>`}
            </div>
        </div>`).join('') || '<p class="empty-state">No hay descripciones.</p>';
}
function abrirDescripciones() {
    formDescripcion.reset();
    mensajeDescripcion.textContent = '';
    nuevaVistaPrevia.textContent = '';
    pintarListaDescripciones();
    modalDescripciones.showModal();
    nuevaPlantilla.focus();
}
async function accionDescripcion(operacion, id) {
    try {
        const r = await Salus.json(`backend/recibosDAO.php?q=${operacion}`, {method: 'POST', body: Salus.form({id_descripcion: id})});
        Salus.toast(r.mensaje);
        pintarDescripciones(r.descripciones, reciboDescripcion.value);
    } catch (error) { Salus.toast(error.message, 'error'); }
}

/* ---------- Impresión ---------- */
function imprimirRecibos({asignaciones = [], recibos = [], modo = reciboModo.value, idDescripcion = reciboDescripcion.value}) {
    const campos = {
        asignaciones: asignaciones.join(','),
        recibos: recibos.join(','),
        modo,
        id_descripcion: idDescripcion === 'nueva' ? '' : idDescripcion,
        csrf_token: Salus.csrf
    };
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'reportes/recibos.php';
    form.target = '_blank';
    Object.entries(campos).forEach(([name, value]) => {
        const input = document.createElement('input');
        input.type = 'hidden'; input.name = name; input.value = value;
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
    form.remove();
    // La impresión emite números y registra la fecha: se actualiza la lista al volver.
    refrescarAlVolver = true;
    setTimeout(refrescarTrasImprimir, 2500);
}
async function refrescarTrasImprimir() {
    if (!refrescarAlVolver) return;
    refrescarAlVolver = false;
    await buscarRecibos();
    if (modalHistorialRecibos.open && historialActual) await abrirHistorial(historialActual.registro.id_arreador_postulante, false);
}
function imprimirSeleccion() {
    const base = idsRecibosSeleccionados.size
        ? registrosRecibos.filter(r => idsRecibosSeleccionados.has(Number(r.id_arreador_postulante)))
        : registrosRecibos;
    const conPagos = base.filter(r => Number(r.pagado) > 0);
    if (!conPagos.length) {
        Salus.toast('Ninguno de esos postulantes tiene pagos registrados: no hay recibos para imprimir.', 'warn');
        return;
    }
    const omitidos = base.length - conPagos.length;
    if (omitidos) Salus.toast(`${omitidos} postulante(s) sin pagos no se incluyen.`, 'warn');
    imprimirRecibos({asignaciones: conPagos.map(r => Number(r.id_arreador_postulante))});
}

/* ---------- Historial y cobro ---------- */
async function abrirHistorial(id, limpiarCobro = true) {
    try {
        historialActual = await Salus.json(`backend/recibosDAO.php?q=historial&id=${Number(id)}`);
    } catch (error) { Salus.toast(error.message, 'error'); return; }
    const {registro, recibos, sin_recibo: sinRecibo} = historialActual;
    const saldo = Number(registro.saldo);
    historialTitulo.textContent = Salus.ordenNombre({orden_dia: registro.orden_dia, nombre: registro.nombre});
    historialSubtitulo.textContent = `CI ${Salus.cedula(registro.documento)} · Cód. ${registro.codigo_informe} · ${registro.escuela} · ${registro.arreador}`;
    historialFechaEstudio.textContent = fechaRecibo(registro.fecha_estudio);
    historialTotal.textContent = dineroRecibo(registro.total);
    historialPagado.textContent = dineroRecibo(registro.pagado);
    historialSaldo.textContent = dineroRecibo(saldo);
    historialSaldo.classList.toggle('estado-activo', saldo <= 0);
    historialCantidad.textContent = `${recibos.length} recibo(s)` + (sinRecibo.length ? ` · ${sinRecibo.length} cobro(s) sin recibo` : '');

    const metodos = lista => lista.map(m => `${Salus.escape(m.metodo)} ${dineroRecibo(m.monto)}`).join('<br>');
    const filas = [
        ...recibos.map(r => ({orden: r.fecha_cobro, html: `<tr>
            <td><span class="recibos-numero">Nº ${numeroRecibo(r.numero)}</span><br><small>${Salus.escape(r.descripcion)}</small></td>
            <td>${fechaRecibo(r.fecha_cobro)}</td>
            <td><small>${metodos(r.metodos)}</small></td>
            <td class="finance-money">${dineroRecibo(r.monto)}</td>
            <td class="finance-money">${Number(r.saldo) > 0 ? dineroRecibo(r.saldo) : '<span class="estado-activo">Cancelado</span>'}</td>
            <td><small>${Number(r.impresiones) > 0 ? `${fechaRecibo(r.impreso_en)}<br>${Number(r.impresiones)} ${Number(r.impresiones) === 1 ? 'impresión' : 'impresiones'} · ${Salus.escape(r.impreso_por || '—')}` : '<span class="badge badge-warn">Sin imprimir</span>'}</small></td>
            <td><button type="button" class="btn-small btn-print" data-imprimir-recibo="${Number(r.id_recibo)}">Imprimir</button></td>
        </tr>`})),
        ...sinRecibo.map(c => ({orden: c.fecha, html: `<tr class="recibo-sin-emitir">
            <td><span class="badge badge-warn">Sin recibo</span><br><small>Se numera al imprimir</small></td>
            <td>${fechaRecibo(c.fecha)}</td>
            <td><small>${metodos(c.metodos)}</small></td>
            <td class="finance-money">${dineroRecibo(c.monto)}</td>
            <td class="finance-money">${Number(c.saldo) > 0 ? dineroRecibo(c.saldo) : '<span class="estado-activo">Cancelado</span>'}</td>
            <td><small>—</small></td>
            <td></td>
        </tr>`}))
    ].sort((a, b) => String(a.orden).localeCompare(String(b.orden)));
    historialTabla.innerHTML = filas.length ? filas.map(f => f.html).join('')
        : '<tr><td colspan="7" class="empty-state">Todavía no se registraron pagos.</td></tr>';
    btnImprimirHistorial.disabled = !filas.length;

    if (limpiarCobro) cobroDescripcion.value = reciboDescripcion.value;
    // Con la deuda saldada no hay nada que cobrar: el historial usa todo el ancho.
    const puedeRegistrar = puedeCobrarRecibos && saldo > 0;
    historialCobro.hidden = !puedeRegistrar;
    historialLayout.classList.toggle('solo-historial', !puedeRegistrar);
    if (puedeRegistrar) {
        if (limpiarCobro) {
            cobroFilas.innerHTML = '';
            cobroObservacion.value = '';
            cobroMensaje.textContent = '';
            if (saldo > 0) agregarFilaCobro({monto: ''});
        }
        recalcularCobro();
    }
    if (!modalHistorialRecibos.open) modalHistorialRecibos.showModal();
    // En celulares el foco abriría el teclado y taparía el resumen.
    const movil = window.matchMedia('(max-width: 820px)').matches;
    if (puedeCobrarRecibos && saldo > 0 && limpiarCobro && !movil) cobroFilas.querySelector('.cobro-monto')?.focus();
}

function metodoLibre() {
    const usados = new Set([...cobroFilas.querySelectorAll('.cobro-metodo')].map(c => c.value));
    return metodosPagoRecibo.find(m => !usados.has(String(m.id_metodo_pago)))?.id_metodo_pago ?? '';
}
function agregarFilaCobro({monto = ''} = {}) {
    const fila = document.createElement('div');
    fila.className = 'payment-method-row recibos-cobro-fila';
    fila.innerHTML = `<div class="campo"><label>Método</label><select class="cobro-metodo">${metodosPagoRecibo.map(m =>
            `<option value="${Number(m.id_metodo_pago)}">${Salus.escape(m.nombre)}</option>`).join('')}</select></div>
        <div class="campo"><label>Importe</label><input class="cobro-monto money-input" inputmode="numeric" autocomplete="off" placeholder="Gs."></div>
        <button type="button" class="btn-danger btn-small cobro-quitar" aria-label="Quitar método" style="align-self:end; margin-bottom:4px">Quitar</button>`;
    fila.querySelector('.cobro-metodo').value = String(metodoLibre());
    fila.querySelector('.cobro-monto').value = formatearMilesRecibo(monto);
    fila.querySelector('.cobro-monto').addEventListener('input', evento => {
        evento.target.value = formatearMilesRecibo(evento.target.value);
        recalcularCobro();
    });
    fila.querySelector('.cobro-quitar').addEventListener('click', () => {
        fila.remove();
        if (!cobroFilas.children.length) agregarFilaCobro();
        recalcularCobro();
    });
    cobroFilas.appendChild(fila);
    recalcularCobro();
}
function filasCobro() {
    return [...cobroFilas.querySelectorAll('.payment-method-row')].map(fila => ({
        id_metodo_pago: fila.querySelector('.cobro-metodo').value,
        monto: montoEntero(fila.querySelector('.cobro-monto').value)
    }));
}
function recalcularCobro() {
    if (!historialActual) return 0;
    const saldo = Number(historialActual.registro.saldo) - filasCobro().reduce((suma, f) => suma + f.monto, 0);
    cobroSaldoFinal.textContent = saldo < 0 ? `Excede en ${dineroRecibo(-saldo)}` : dineroRecibo(saldo);
    cobroSaldoFinal.classList.toggle('estado-inactivo', saldo < 0);
    cobroSaldoFinal.classList.toggle('estado-activo', saldo === 0);
    return saldo;
}

/* ---------- Eventos ---------- */
reciboTabla.addEventListener('change', evento => {
    const control = evento.target.closest('[data-recibo-id]');
    if (!control) return;
    const id = Number(control.dataset.reciboId);
    if (control.checked) idsRecibosSeleccionados.add(id); else idsRecibosSeleccionados.delete(id);
    actualizarSeleccionRecibos();
});
reciboTabla.addEventListener('click', evento => {
    const historial = evento.target.closest('[data-historial]');
    if (historial) { abrirHistorial(historial.dataset.historial); return; }
    const imprimir = evento.target.closest('[data-imprimir]');
    if (imprimir) imprimirRecibos({asignaciones: [Number(imprimir.dataset.imprimir)]});
});
reciboSeleccionarTodos.addEventListener('change', () => {
    idsRecibosSeleccionados.clear();
    if (reciboSeleccionarTodos.checked) registrosRecibos.forEach(r => idsRecibosSeleccionados.add(Number(r.id_arreador_postulante)));
    reciboTabla.querySelectorAll('[data-recibo-id]').forEach(control => { control.checked = reciboSeleccionarTodos.checked; });
    actualizarSeleccionRecibos();
});
btnImprimirRecibos.addEventListener('click', imprimirSeleccion);
reciboDescripcion.addEventListener('change', () => {
    if (reciboDescripcion.value === 'nueva') {
        reciboDescripcion.value = almacenRecibos.get(claveDescripcionRecibo) || String(descripcionesRecibo[0]?.id_descripcion ?? '');
        abrirDescripciones();
        return;
    }
    almacenRecibos.set(claveDescripcionRecibo, reciboDescripcion.value);
    actualizarVistaPrevia();
});

historialTabla.addEventListener('click', evento => {
    const boton = evento.target.closest('[data-imprimir-recibo]');
    if (boton) imprimirRecibos({recibos: [Number(boton.dataset.imprimirRecibo)], idDescripcion: cobroDescripcion.value});
});
btnImprimirHistorial.addEventListener('click', () => {
    if (historialActual) imprimirRecibos({asignaciones: [Number(historialActual.registro.id_arreador_postulante)], modo: 'todos', idDescripcion: cobroDescripcion.value});
});
cobroDescripcion.addEventListener('change', () => {
    if (cobroDescripcion.value !== 'nueva') return;
    cobroDescripcion.value = reciboDescripcion.value;
    abrirDescripciones();
});
btnAgregarMetodoRecibo.addEventListener('click', () => {
    if (cobroFilas.children.length >= metodosPagoRecibo.length) { Salus.toast('Ya se usaron todos los métodos de pago.', 'warn'); return; }
    agregarFilaCobro();
});
cobroFilas.addEventListener('change', recalcularCobro);
formCobroRecibo.addEventListener('submit', async evento => {
    evento.preventDefault();
    cobroMensaje.textContent = '';
    if (!historialActual) return;
    const pagos = filasCobro().filter(f => f.monto > 0);
    const metodos = pagos.map(p => p.id_metodo_pago);
    if (!pagos.length) { cobroMensaje.textContent = 'Ingrese el importe del pago.'; return; }
    if (new Set(metodos).size !== metodos.length) { cobroMensaje.textContent = 'Cada método de pago debe aparecer una sola vez.'; return; }
    if (recalcularCobro() < 0) { cobroMensaje.textContent = 'La suma de los pagos supera el saldo pendiente.'; return; }
    const imprimir = cobroImprimir.checked;
    // Se abre la pestaña dentro del clic para que el navegador no la bloquee.
    const ventana = imprimir ? window.open('', 'recibo_pdf') : null;
    btnRegistrarCobro.disabled = true;
    try {
        const r = await Salus.json('backend/recibosDAO.php?q=registrar_pago', {method: 'POST', body: Salus.form({
            id_arreador_postulante: historialActual.registro.id_arreador_postulante,
            pagos: JSON.stringify(pagos.map(p => ({id_metodo_pago: p.id_metodo_pago, monto: String(p.monto)}))),
            observacion: cobroObservacion.value.trim(),
            id_descripcion: cobroDescripcion.value
        })});
        Salus.toast(`${r.mensaje} Saldo: ${dineroRecibo(r.saldo)}.`);
        if (imprimir && r.id_recibo && (!ventana || ventana.closed)) {
            Salus.toast('El navegador bloqueó la pestaña del PDF. Imprima el recibo con el botón “Imprimir” del historial.', 'warn');
        } else if (imprimir && r.id_recibo) {
            const form = document.createElement('form');
            form.method = 'POST'; form.action = 'reportes/recibos.php'; form.target = 'recibo_pdf';
            Object.entries({recibos: r.id_recibo, id_descripcion: cobroDescripcion.value, csrf_token: Salus.csrf}).forEach(([name, value]) => {
                const input = document.createElement('input'); input.type = 'hidden'; input.name = name; input.value = value; form.appendChild(input);
            });
            document.body.appendChild(form); form.submit(); form.remove();
            refrescarAlVolver = true;
            setTimeout(refrescarTrasImprimir, 2500);
        } else {
            ventana?.close();
        }
        await Promise.all([buscarRecibos(), abrirHistorial(historialActual.registro.id_arreador_postulante)]);
    } catch (error) {
        ventana?.close();
        cobroMensaje.textContent = error.message;
    } finally {
        btnRegistrarCobro.disabled = false;
    }
});

listaDescripciones.addEventListener('click', evento => {
    const predeterminar = evento.target.closest('[data-predeterminar]');
    if (predeterminar) { accionDescripcion('predeterminar_descripcion', predeterminar.dataset.predeterminar); return; }
    const quitar = evento.target.closest('[data-quitar]');
    if (quitar && confirm('¿Quitar esta descripción? Los recibos ya impresos conservan su texto.')) accionDescripcion('quitar_descripcion', quitar.dataset.quitar);
});
formDescripcion.addEventListener('click', evento => {
    const boton = evento.target.closest('[data-comodin]');
    if (!boton) return;
    const inicio = nuevaPlantilla.selectionStart ?? nuevaPlantilla.value.length;
    const fin = nuevaPlantilla.selectionEnd ?? inicio;
    nuevaPlantilla.setRangeText(boton.dataset.comodin, inicio, fin, 'end');
    nuevaPlantilla.focus();
    nuevaPlantilla.dispatchEvent(new Event('input', {bubbles: true}));
});
nuevaPlantilla.addEventListener('input', () => {
    const texto = nuevaPlantilla.value.trim().toLocaleUpperCase('es');
    nuevaVistaPrevia.textContent = texto ? `Vista previa: ${resolverDescripcion(texto, registroEjemplo())}` : '';
});
formDescripcion.addEventListener('submit', async evento => {
    evento.preventDefault();
    mensajeDescripcion.textContent = '';
    btnGuardarDescripcion.disabled = true;
    try {
        const r = await Salus.json('backend/recibosDAO.php?q=guardar_descripcion', {method: 'POST', body: Salus.form({
            plantilla: nuevaPlantilla.value, predeterminada: nuevaPredeterminada.checked ? '1' : ''
        })});
        Salus.toast(r.mensaje);
        // La nueva queda elegida para imprimir.
        almacenRecibos.set(claveDescripcionRecibo, String(r.id_descripcion));
        pintarDescripciones(r.descripciones, r.id_descripcion);
        if (modalHistorialRecibos.open) cobroDescripcion.value = String(r.id_descripcion);
        formDescripcion.reset();
        nuevaVistaPrevia.textContent = '';
    } catch (error) {
        mensajeDescripcion.textContent = error.message;
    } finally {
        btnGuardarDescripcion.disabled = false;
    }
});

reciboBarraImprimir.addEventListener('click', () => btnImprimirRecibos.click());
window.addEventListener('focus', refrescarTrasImprimir);
Salus.filtrosAutomaticos([reciboTexto, reciboEscuela, reciboArreador, reciboFecha, reciboEstado], buscarRecibos);
iniciarRecibos().then(buscarRecibos);
/* ---------- Metadata del pie del recibo ---------- */
let metadataVerificada = '';
// Abre la copia tal como se imprimió (fecha, impresor y Nº de impresión de la metadata), sin registrar una impresión nueva.
function verImpresionMetadata() {
    if (!metadataVerificada) return;
    const form = document.createElement('form');
    form.method = 'POST'; form.action = 'reportes/recibos.php'; form.target = '_blank';
    [['codigo', metadataVerificada], ['csrf_token', Salus.csrf]].forEach(([name, value]) => {
        const input = document.createElement('input');
        input.type = 'hidden'; input.name = name; input.value = value;
        form.appendChild(input);
    });
    document.body.appendChild(form); form.submit(); form.remove();
}
function abrirCodigoControl() {
    resultadoCodigoControl.innerHTML = '';
    modalCodigoControl.showModal();
    codigoControl.focus();
}
btnInfoControl.addEventListener('click', abrirCodigoControl);
formCodigoControl.addEventListener('submit', async evento => {
    evento.preventDefault();
    btnVerificarCodigo.disabled = true;
    resultadoCodigoControl.innerHTML = '';
    metadataVerificada = '';
    try {
        const r = await Salus.json(`backend/recibosDAO.php?q=decodificar&codigo=${encodeURIComponent(codigoControl.value.trim())}`);
        const d = r.datos, recibo = r.recibo;
        if (recibo) metadataVerificada = codigoControl.value.trim();
        const estado = !recibo
            ? '<span class="badge badge-warn">La metadata es válida pero el recibo no existe en el sistema</span>'
            : r.coincide
                ? '<span class="badge badge-success">Metadata válida: coincide con el recibo guardado</span>'
                : '<span class="badge badge-warn">La metadata es válida pero no coincide con el recibo guardado</span>';
        const botonVer = recibo ? '<button type="button" class="btn-small" id="btnVerImpresionMetadata" title="Abre esta copia tal como se imprimió, sin registrar una impresión nueva">Ver impresión</button>' : '';
        const fila = (dato, valor) => `<tr><th>${dato}</th><td>${valor}</td></tr>`;
        resultadoCodigoControl.innerHTML = `<div class="recibos-metadata-estado">${estado}${botonVer}</div>
            <div class="table-wrap"><table class="recibos-control-tabla"><tbody>
            ${fila('Recibo', `Nº ${String(d.numero).padStart(6, '0')} · id ${Number(d.id_recibo)}`)}
            ${fila('Postulante', recibo ? `${Salus.escape(recibo.postulante)} · C.I. ${Salus.escape(Salus.cedula(recibo.documento))}` : `C.I. ${Number(d.documento)}`)}
            ${fila('Inscripción', `id ${Number(d.id_asignacion)}`)}
            ${fila('Emitido', `${fechaRecibo(d.emitido_en)} · usuario ${Number(d.emitido_por)}${recibo?.emisor ? ' (' + Salus.escape(recibo.emisor) + ')' : ''}`)}
            ${fila('Esta copia', `impresa el ${fechaRecibo(d.impreso_en)} · usuario ${Number(d.impreso_por)}${r.impresor ? ' (' + Salus.escape(r.impresor) + ')' : ''} · impresión Nº ${Number(d.impresiones)}${recibo ? ' de ' + Number(recibo.impresiones) : ''}`)}
            ${fila('Importe / saldo', `${dineroRecibo(d.monto)} · saldo ${dineroRecibo(d.saldo)}`)}
            </tbody></table></div>`;
        document.getElementById('btnVerImpresionMetadata')?.addEventListener('click', verImpresionMetadata);
    } catch (error) {
        resultadoCodigoControl.innerHTML = `<div class="mensaje" style="margin-top:10px">${Salus.escape(error.message)}</div>`;
    } finally {
        btnVerificarCodigo.disabled = false;
        resultadoCodigoControl.scrollIntoView({block: 'nearest', behavior: 'smooth'});
    }
});

</script>
<?php include 'footer.php'; ?>
