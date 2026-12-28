<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'usuarios.ver');
$puedeEditar = tienePermiso($usuarioAutenticado, 'usuarios.editar');
$tituloPagina = 'Usuarios';
include 'menu.php';
include 'consultorio_scripts.php';
?>
<script src="assets/js/identidad.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/identidad.js') ?>"></script>
<style>
/* En PC las acciones quedan a la vista aunque la tabla se deslice. */
@media (min-width: 821px) {
    #tablaListaUsuarios th:last-child, #tablaListaUsuarios td:last-child:not(.empty-state) { position: sticky; right: 0; }
    #tablaListaUsuarios td:last-child:not(.empty-state) { background: var(--surface); }
    /* Opaco, para tapar lo que pasa por debajo, pero con el mismo color del resto de la fila elegida. */
    #tablaListaUsuarios tbody tr:hover td:last-child:not(.empty-state) { background: color-mix(in srgb, var(--primary-soft) 34%, var(--surface)); }
}
</style>
<div class="page-header">
    <div><span class="eyebrow">Seguridad</span><h1>Usuarios</h1><p>Administre identidades, roles y el acceso inicial al sistema.</p></div>
    <div class="acciones-pagina"><input type="search" id="buscarUsuarios" placeholder="CI, nombre, usuario, rol…" aria-label="Buscar usuarios"><?php if ($puedeEditar): ?><button type="button" class="boton-principal" onclick="nuevoUsuario()">+ Nuevo usuario</button><?php endif; ?></div>
</div>
<main>
    <section class="panel-seguridad">
        <div class="card-header"><div><h2>Usuarios</h2><p class="help-text" id="resumenUsuarios">Cargando…</p></div></div>
        <div class="table-wrap"><table class="tabla-seguridad tabla-movil" id="tablaListaUsuarios">
            <thead><tr><th data-orden="ci">CI</th><th data-orden="nombre" data-principal>Nombre</th><th data-orden="usuario">Usuario</th><th data-orden="telefono">Celular</th><th data-orden="correo">Correo</th><th data-orden="roles">Roles</th><th data-orden="estado">Estado</th><th>Acciones</th></tr></thead>
            <tbody id="tablaUsuarios"></tbody>
        </table></div>
    </section>
</main>
<dialog class="modal" id="modalUsuario">
    <div class="modal-header">
        <div><span class="eyebrow">Seguridad</span><h2 id="tituloUsuario">Nuevo usuario</h2></div>
        <button class="icon-button" type="button" onclick="modalUsuario.close()" aria-label="Cerrar">×</button>
    </div>
    <form id="formUsuario" class="modal-form" autocomplete="off">
        <input type="hidden" name="id_usuario" id="id_usuario">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES) ?>">
        <div class="modal-body">
            <div class="field-grid compacta">
                <div class="campo"><label for="ci">CI</label><div class="campo-con-boton"><input name="ci" id="ci" maxlength="30" autocomplete="off" required><button class="btn-secondary" type="button" id="btnBuscarCi" title="Buscar en el padrón de cédulas">Buscar</button></div><small id="avisoCi" role="status"></small></div>
                <div class="campo"><label for="usuario">Usuario</label><input name="usuario" id="usuario" maxlength="60" autocomplete="off" autocapitalize="characters" data-uppercase required pattern="[A-Za-z0-9._\-]{3,60}" title="De 3 a 60 letras sin acento, números, punto, guion o guion bajo"></div>
                <div class="campo full"><label for="nombre">Nombre</label><input name="nombre" id="nombre" maxlength="250" autocomplete="off" data-uppercase></div>
                <div class="campo full"><label for="es_femenino">Sexo</label><select name="es_femenino" id="es_femenino" required><option value="">Seleccione</option><option value="0">Masculino</option><option value="1">Femenino</option></select></div>
                <div class="campo full" id="grupoClave"><label for="clave">Contraseña predeterminada</label><input type="password" name="clave" id="clave" autocomplete="new-password" required data-password-field><label class="password-visibility"><input type="checkbox" data-password-toggle="#clave"> Mostrar contraseña</label><small>Al ingresar por primera vez, el usuario elige una nueva o sigue usando esta.</small></div>
                <div id="cajaTelefono"></div>
                <div class="campo full"><label for="correo">Correo</label><input type="email" name="correo" id="correo" maxlength="150"></div>
                <div class="campo full"><label>Roles</label><div id="listaRoles" class="checks"></div></div>
            </div>
            <div id="mensaje" class="mensaje" role="alert"></div>
        </div>
        <div class="modal-footer"><button class="btn-secondary" type="button" onclick="modalUsuario.close()">Cancelar</button><button type="submit">Guardar</button></div>
    </form>
</dialog>
<dialog class="modal modal-small" id="modalRolesUsuario">
    <div class="modal-header">
        <div><span class="eyebrow">Roles asignados</span><h2 id="tituloRolesUsuario">Usuario</h2></div>
        <button class="icon-button" type="button" onclick="modalRolesUsuario.close()" aria-label="Cerrar">×</button>
    </div>
    <div class="modal-body"><ul class="role-list" id="listaRolesUsuario"></ul></div>
</dialog>
<?php if ($puedeEditar): ?>
<dialog class="modal" id="modalRestablecerClave">
    <div class="modal-header">
        <div><span class="eyebrow">Acceso temporal</span><h2 id="tituloRestablecerClave">Restablecer contraseña</h2></div>
        <button class="icon-button" type="button" onclick="modalRestablecerClave.close()" aria-label="Cerrar">×</button>
    </div>
    <form id="formRestablecerClave" autocomplete="off">
        <input type="hidden" name="id_usuario" id="id_usuario_clave">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES) ?>">
        <div class="modal-body">
            <div class="campo">
                <label for="clave_temporal">Nueva contraseña temporal</label>
                <input type="password" name="clave" id="clave_temporal" required data-password-field autocomplete="new-password">
                <label class="password-visibility"><input type="checkbox" data-password-toggle="#clave_temporal"> Mostrar contraseña</label>
                <small>Al ingresar, el usuario elige una nueva o sigue usando esta.</small>
            </div>
            <div id="mensajeClaveTemporal" class="mensaje"></div>
        </div>
        <div class="modal-footer"><button class="btn-secondary" type="button" onclick="modalRestablecerClave.close()">Cancelar</button><button type="submit">Restablecer</button></div>
    </form>
</dialog>
<?php endif; ?>
<script>
const puedeEditarPerfiles = <?= tienePermiso($usuarioAutenticado, 'usuarios.perfil.editar') ? 'true' : 'false' ?>;
const idPropio = <?= (int) $usuarioAutenticado['id_usuario'] ?>;
const puedeEditarUsuarios = <?= $puedeEditar ? 'true' : 'false' ?>;
const csrfUsuarios = <?= json_encode(tokenCsrf()) ?>;
let usuariosDatos = [];
let rolesDatos = [];
cajaTelefono.outerHTML = Consultorio.campoTelefono('Celular', 'full');
const telefono = document.querySelector('.campo-telefono input');
telefono.id = 'telefono';
telefono.closest('.campo').querySelector('label').htmlFor = 'telefono';
const identidad = camposIdentidad({ ci, boton: btnBuscarCi, aviso: avisoCi, nombre, sexo: es_femenino, idUsuario: () => id_usuario.value });
const ordenarUsuarios = Salus.ordenarTabla(tablaListaUsuarios, () => renderUsuarios(), 'nombre');

async function cargarUsuarios() {
    try {
        const [usuarios, roles] = await Promise.all([
            Salus.json('backend/usuariosDAO.php?q=listar'),
            Salus.json('backend/rolesDAO.php?q=listar'),
            Consultorio.cargarPaises()
        ]);
        if (!telefono.previousElementSibling.options.length) Consultorio.ponerTelefono(telefono, '');
        usuariosDatos = usuarios.map(u => ({ ...u, estado: Number(u.activo) ? 'Activo' : 'Inactivo' }));
        rolesDatos = roles.filter(r => Number(r.activo) === 1 && r.gestionable);
        listaRoles.innerHTML = rolesDatos.map(r => `<label><input type="checkbox" name="roles[]" value="${r.id_rol}"> ${esc(r.nombre)}</label>`).join('');
        renderUsuarios();
    } catch (error) { Salus.toast(error.message, 'error'); }
}

function renderUsuarios() {
    const termino = buscarUsuarios.value.trim().toLowerCase();
    const datos = ordenarUsuarios(usuariosDatos.filter(u => !termino || `${u.usuario} ${u.nombre} ${u.ci} ${Salus.cedula(u.ci)} ${u.telefono || ''} ${u.correo || ''} ${u.roles || ''}`.toLowerCase().includes(termino)));
    resumenUsuarios.textContent = `${datos.length} de ${usuariosDatos.length} usuario(s)`;
    tablaUsuarios.innerHTML = datos.length ? datos.map(u => `<tr>
        <td class="sin-corte">${esc(/^0/.test(u.ci) ? u.ci : Salus.cedula(u.ci))}</td><td>${esc(u.nombre)}</td><td>${esc(u.usuario)}</td>
        <td class="sin-corte">${u.telefono ? Consultorio.enlaceWhatsapp(u.telefono).html ?? esc(u.telefono) : '—'}</td><td>${esc(u.correo || '—')}</td>
        <td>${celdaRoles(u)}</td>
        <td>${Number(u.activo) ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-danger">Inactivo</span>'}${Number(u.clave_predeterminada) ? '<br><small>Clave temporal</small>' : ''}</td>
        <td><div class="table-actions acciones-juntas"><button class="btn-small btn-secondary sin-corte" type="button" onclick="verPerfil(${u.id_usuario})">Ver perfil</button>${puedeEditarUsuarios && u.gestionable ? `<button class="btn-small btn-secondary" type="button" aria-haspopup="menu" onclick="menuUsuario(this, ${u.id_usuario})">Acciones ▾</button>` : ''}</div></td>
    </tr>`).join('') : '<tr><td colspan="8" class="empty-state">No se encontraron usuarios.</td></tr>';
}

function menuUsuario(boton, id) {
    const activo = Number(usuariosDatos.find(u => Number(u.id_usuario) === id).activo);
    // La clave y el estado propios no se cambian desde acá.
    const esPropio = id === idPropio;
    Consultorio.menu(boton, [
        ['Editar Rol', () => editarUsuario(id)],
        puedeEditarPerfiles && ['Editar perfil', () => editarPerfil(id)],
        !esPropio && ['Restablecer clave', () => resetClave(id)],
        !esPropio && (activo ? ['Desactivar', () => estadoUsuario(id, 0), 'peligro'] : ['Activar', () => estadoUsuario(id, 1)])
    ]);
}
function editarPerfil(id) { location.href = `perfil.php?id=${id}`; }
/** Lo que cada usuario configuró en Mi perfil, sin editar. */
async function verPerfil(id) {
    let p;
    try { ({ perfil: p } = await Salus.json(`backend/usuariosDAO.php?q=perfil&id=${id}`)); }
    catch (error) { Salus.toast(error.message, 'error'); return; }
    const imagen = url => url ? { html: `<img class="previsualizacion" src="${Consultorio.escapar(url)}" alt="">` } : 'Sin cargar';
    const ventana = Consultorio.crearVentana({
        antetitulo: 'Perfil del usuario', titulo: esc(p.nombre),
        cuerpo: Consultorio.listaDatos([
            ['CI', p.ci], ['Usuario', p.usuario], ['Sexo', p.es_femenino === null ? '' : Consultorio.sexo(p)], ['Celular', Consultorio.enlaceWhatsapp(p.telefono)], ['Correo', p.correo],
            ['Título', [p.titulo_abreviatura, p.titulo].filter(Boolean).join(' ')], ['Especialidades', p.especialidades.map(e => e.nombre).join(', ')],
            ['Universidad', p.universidad], ['Número de registro', p.numero_registro],
            ['Apariencia', Number(p.modo_oscuro) ? 'Modo oscuro' : 'Modo claro'],
            ['Último ingreso', p.ultimo_login_en ? `${Consultorio.fecha(p.ultimo_login_en)} ${p.ultimo_login_en.slice(11, 16)}` : 'Nunca ingresó'],
            ['Firma', imagen(p.url_firma)], ['Sello', imagen(p.url_sello)], ['Sello y firma', imagen(p.url_firma_sello)]
        ]),
        pie: `${puedeEditarPerfiles && usuariosDatos.find(u => Number(u.id_usuario) === id).gestionable ? '<button type="button" class="btn-secondary" data-ref="editar">Editar perfil</button>' : ''}<button type="button" data-cerrar>Cerrar</button>`
    });
    ventana.refs.editar?.addEventListener('click', () => editarPerfil(id));
    ventana.dialogo.addEventListener('close', () => ventana.dialogo.remove());
    ventana.abrir();
}
function rolesDe(u) { return String(u.roles || '').split(', ').filter(Boolean); }
function celdaRoles(u) {
    const roles = rolesDe(u);
    if (roles.length <= 1) return roles.length ? esc(roles[0]) : '<small>Sin rol</small>';
    return `<button class="btn-small btn-secondary" type="button" onclick="verRoles(${Number(u.id_usuario)})">Ver ${roles.length} roles</button>`;
}
function verRoles(id) {
    const u = usuariosDatos.find(x => Number(x.id_usuario) === Number(id));
    if (!u) return;
    tituloRolesUsuario.textContent = u.nombre || u.usuario;
    listaRolesUsuario.innerHTML = rolesDe(u).map(r => `<li>${esc(r)}</li>`).join('');
    modalRolesUsuario.showModal();
}
function editarUsuario(id) {
    const u = usuariosDatos.find(x => Number(x.id_usuario) === Number(id));
    limpiarUsuario();
    id_usuario.value = u.id_usuario; usuario.value = u.usuario; identidad.poner(u);
    Consultorio.ponerTelefono(telefono, u.telefono); correo.value = u.correo || ''; grupoClave.hidden = clave.disabled = true;
    document.querySelectorAll('#listaRoles input').forEach(c => c.checked = u.rol_ids.map(Number).includes(Number(c.value)));
    tituloUsuario.textContent = 'Editar usuario';
    modalUsuario.showModal();
}
function nuevoUsuario() { limpiarUsuario(); tituloUsuario.textContent = 'Nuevo usuario'; modalUsuario.showModal(); ci.focus(); }
function limpiarUsuario() { formUsuario.reset(); id_usuario.value = ''; identidad.poner(); mensaje.textContent = ''; Consultorio.ponerTelefono(telefono, ''); grupoClave.hidden = clave.disabled = false; }
formUsuario.addEventListener('submit', async evento => {
    evento.preventDefault();
    const boton = formUsuario.querySelector('[type="submit"]');
    if (boton.disabled) return;
    boton.disabled = true; mensaje.textContent = '';
    try {
        const problema = await identidad.revisar();
        if (problema) throw new Error(problema);
        const datos = new FormData(formUsuario);
        datos.append('telefono', Consultorio.leerTelefono(telefono));
        const d = await Salus.json('backend/usuariosDAO.php?q=guardar', { method: 'POST', body: datos });
        modalUsuario.close();
        Salus.toast(d.mensaje || 'Usuario guardado.');
        cargarUsuarios();
    } catch (error) { mensaje.textContent = error.message; mensaje.scrollIntoView({ block: 'nearest' }); }
    finally { boton.disabled = false; }
});
async function estadoUsuario(id, activo) {
    if (!confirm(activo ? '¿Activar usuario?' : '¿Desactivar usuario?')) return;
    const f = new FormData(); f.append('id', id); f.append('csrf_token', csrfUsuarios);
    const r = await fetch(`backend/usuariosDAO.php?q=${activo ? 'activar' : 'eliminar'}`, {method:'POST',body:f}); const d=await r.json();
    if (d.status !== 'ok') alert(d.mensaje); else cargarUsuarios();
}
async function resetClave(id) {
    const usuario = usuariosDatos.find(item => Number(item.id_usuario) === Number(id));
    formRestablecerClave.reset(); id_usuario_clave.value = id; mensajeClaveTemporal.textContent = '';
    tituloRestablecerClave.textContent = `Restablecer contraseña · ${usuario?.nombre || usuario?.usuario || ''}`;
    modalRestablecerClave.showModal(); clave_temporal.focus();
}
if (puedeEditarUsuarios) formRestablecerClave.addEventListener('submit', async evento => {
    evento.preventDefault(); mensajeClaveTemporal.textContent = '';
    const r = await fetch('backend/usuariosDAO.php?q=restablecer_clave',{method:'POST',body:new FormData(formRestablecerClave)}); const d=await r.json();
    if(d.status!=='ok'){mensajeClaveTemporal.textContent=d.mensaje||'No se pudo restablecer la contraseña.';return;}
    modalRestablecerClave.close(); Salus.toast(d.mensaje||'Contraseña restablecida.'); cargarUsuarios();
});
function esc(v){const d=document.createElement('div');d.textContent=v??'';return d.innerHTML;}
buscarUsuarios.addEventListener('input', renderUsuarios);
cargarUsuarios();
</script>
<?php include 'footer.php'; ?>
