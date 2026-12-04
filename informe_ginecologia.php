<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'reportes.ginecologia.imprimir');
$tituloPagina = 'Informe ginecológico';
include 'menu.php';
?>

<div class="page-header">
    <div>
        <span class="eyebrow">Postulantes · Documentos</span>
        <h1>Informe ginecológico</h1>
        <p>Busque postulantes y genere el informe de inspección ginecológica en forma individual o masiva. Solo se listan postulantes de sexo femenino.</p>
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
        <div>
            <h2>Resultados</h2>
            <p class="help-text" id="resumen">Use los filtros para comenzar.</p>
        </div>
        <div class="acciones-impresion">
            <button type="button" class="btn-secondary btn-print" onclick="imprimirTodos()">Imprimir todos</button>
        </div>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr><th>Postulante</th><th>Documento</th><th>Edad / sexo</th><th>Escuela</th><th></th></tr>
            </thead>
            <tbody id="tabla">
                <tr><td colspan="5" class="empty-state">No se realizó ninguna búsqueda.</td></tr>
            </tbody>
        </table>
    </div>
</section>

<script>
let idsActuales = [];
let postulantesActuales = [];

async function cargarEscuelas() {
    try {
        const data = await Salus.json('backend/designacionesDAO.php?q=listar');
        f_designacion.innerHTML = '<option value="">Todas las escuelas</option>' + data.map(escuela =>
            `<option value="${Number(escuela.id_escuela)}">${Salus.escape(escuela.nombre)}</option>`
        ).join('');
    } catch (error) {
        Salus.toast(error.message, 'error');
    }
}

async function buscar() {
    const params = new URLSearchParams({
        q: 'buscar',
        texto: txtBuscar.value,
        designacion: f_designacion.value,
        fecha: f_fecha.value,
        sexo: 'FEMENINO',
        orden: 'orden_dia'
    });

    try {
        const data = await Salus.json('backend/postulantesDAO.php?' + params);
        postulantesActuales = data;
        idsActuales = data.map(postulante => Number(postulante.id_postulante));
        resumen.textContent = `${data.length} postulante(s) encontrado(s)`;
        tabla.innerHTML = data.length ? data.map(postulante => `<tr>
            <td><strong>${Salus.escape(Salus.ordenNombre(postulante))}</strong><br><small>${Salus.escape(postulante.codigo_informe || '')}</small></td>
            <td>${Salus.escape(Salus.cedula(postulante.ci))}</td>
            <td>${Salus.escape(postulante.edad)} años<br><small>${Salus.escape(postulante.sexo)}</small></td>
            <td>${Salus.escape(postulante.escuela || '—')}</td>
            <td><button class="btn-small btn-secondary btn-print" type="button" onclick="imprimirUno(${Number(postulante.id_postulante)})">Imprimir individualmente</button></td>
        </tr>`).join('') : '<tr><td colspan="5" class="empty-state">No hay coincidencias para esos filtros.</td></tr>';
    } catch (error) {
        postulantesActuales = [];
        idsActuales = [];
        resumen.textContent = 'No se pudo completar la búsqueda.';
        tabla.innerHTML = '<tr><td colspan="5" class="empty-state">No fue posible cargar los resultados.</td></tr>';
        Salus.toast(error.message, 'error');
    }
}

function obtenerEscuelaSeleccionada() {
    if (!f_designacion.value) return '';
    return f_designacion.options[f_designacion.selectedIndex].text.trim();
}

function enviarInforme(ids, escuela) {
    if (!ids.length) {
        Salus.toast('No hay postulantes para imprimir.', 'error');
        return;
    }
    if (!escuela) {
        Salus.toast('Seleccione una escuela.', 'error');
        return;
    }

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'reportes/index_ginecologia.php';
    form.target = '_blank';

    ids.forEach(id => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = ids.length === 1 ? 'id' : 'ids[]';
        input.value = String(id);
        form.appendChild(input);
    });

    const inputEscuela = document.createElement('input');
    inputEscuela.type = 'hidden';
    inputEscuela.name = 'designacion';
    inputEscuela.value = escuela;
    form.appendChild(inputEscuela);

    document.body.appendChild(form);
    form.submit();
    form.remove();
}

function imprimirTodos() {
    enviarInforme(idsActuales, obtenerEscuelaSeleccionada());
}

function imprimirUno(id) {
    const postulante = postulantesActuales.find(item => Number(item.id_postulante) === Number(id));
    enviarInforme([id], postulante?.escuela || obtenerEscuelaSeleccionada());
}

Salus.filtrosAutomaticos([txtBuscar, f_designacion, f_fecha], buscar);
cargarEscuelas().then(buscar);
</script>
<?php include 'footer.php'; ?>
