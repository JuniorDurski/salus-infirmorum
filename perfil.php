<?php
include 'conexion.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'perfil.editar');
$cambiaUsuario = tienePermiso($usuarioAutenticado, 'usuarios.editar');
$idPerfil = (int) ($_GET['id'] ?? 0) ?: (int) $usuarioAutenticado['id_usuario'];
$esPropio = $idPerfil === (int) $usuarioAutenticado['id_usuario'];
if (!$esPropio && (!tienePermiso($usuarioAutenticado, 'usuarios.perfil.editar') || !puedeGestionarUsuario($conexion, $usuarioAutenticado, $idPerfil))) {
    http_response_code(403);
    exit('Acceso denegado');
}
$tituloPagina = $esPropio ? 'Mi perfil' : 'Perfil de usuario';
include 'menu.php';
include 'consultorio_scripts.php';
?>
<script src="assets/js/identidad.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/identidad.js') ?>"></script>
<style>
/* El campo de archivo no ensancha el panel de firma y sello. */
#perfil .panel-seguridad:last-child .campo { grid-template-columns: minmax(0, 1fr); }
@media (min-width: 821px) { #perfil { grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); } }
</style>
<div class="page-header">
    <div><span class="eyebrow"><?= $esPropio ? 'Cuenta personal' : 'Seguridad' ?></span><h1><?= $tituloPagina ?></h1><p>Configure los datos personales y profesionales, la apariencia, la firma y el sello.</p></div>
    <?php if (!$esPropio): ?><div class="acciones-pagina"><a class="btn btn-secondary" href="usuarios.php">Volver a Usuarios</a></div><?php endif; ?>
</div>
<main class="grid-2" id="perfil">
    <section class="panel-seguridad">
        <h2>Datos del perfil</h2>
        <form id="formPerfil" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES) ?>">
            <input type="hidden" name="id_usuario" value="<?= $idPerfil ?>">
            <div class="field-grid compacta">
                <div class="campo"><label for="ci">CI</label><div class="campo-con-boton"><input name="ci" id="ci" maxlength="30" required><button class="btn-secondary" type="button" id="btnBuscarCi" title="Buscar en el padrón de cédulas">Buscar</button></div><small id="avisoCi" role="status"></small></div>
                <div class="campo"><label for="usuario">Usuario</label><input name="usuario" id="usuario" maxlength="60" autocapitalize="characters" data-uppercase required pattern="[A-Za-z0-9._\-]{3,60}" title="De 3 a 60 letras sin acento, números, punto, guion o guion bajo"<?= $cambiaUsuario ? '' : ' readonly class="bloqueado"' ?>></div>
                <div class="campo full"><label for="nombre">Nombre</label><input name="nombre" id="nombre" maxlength="250" data-uppercase></div>
                <div class="campo full"><label for="es_femenino">Sexo</label><select name="es_femenino" id="es_femenino" required><option value="">Seleccione</option><option value="0">Masculino</option><option value="1">Femenino</option></select></div>
                <div id="cajaTelefono"></div>
                <div class="campo full"><label for="correo">Correo</label><input type="email" name="correo" id="correo" maxlength="150"></div>
                <div class="campo full"><label for="id_titulo">Título</label><select name="id_titulo" id="id_titulo"></select></div>
                <div class="campo full"><label>Especialidades</label><div id="listaEspecialidades" class="checks"></div></div>
                <div class="campo full"><label for="id_universidad">Universidad</label><select name="id_universidad" id="id_universidad"></select></div>
                <div class="campo full"><label for="numero_registro">Número de registro</label><input name="numero_registro" id="numero_registro" maxlength="80"></div>
                <div class="campo full"><label><input type="checkbox" name="modo_oscuro" id="modo_oscuro" value="1"> Modo oscuro</label></div>
            </div>
            <button class="boton" type="submit" disabled>Guardar perfil</button>
            <?php if ($esPropio): ?><a class="boton secundario" href="cambiar_clave.php">Cambiar contraseña</a><?php endif; ?>
            <div id="mensaje" class="mensaje" role="alert"></div>
        </form>
    </section>
    <section class="panel-seguridad">
        <h2>Firma y sello</h2>
        <p>Use imágenes PNG o WEBP con fondo transparente. Se guardan al subirlas.</p>
        <?php foreach (['firma' => 'Firma', 'sello' => 'Sello', 'firma_sello' => 'Sello y firma'] as $tipo => $etiqueta): ?>
        <div class="campo"><label for="<?= $tipo ?>"><?= $etiqueta ?></label><img id="img_<?= $tipo ?>" class="previsualizacion" alt="<?= $etiqueta ?>" hidden><input type="file" id="<?= $tipo ?>" accept="image/png,image/webp"><button class="boton" type="button" onclick="subir('<?= $tipo ?>', this)">Subir <?= mb_strtolower($etiqueta) ?></button></div>
        <?php endforeach; ?>
        <div id="mensajeUpload" class="mensaje" role="status"></div>
    </section>
</main>
<script>
const idPerfil = <?= $idPerfil ?>, esPropio = <?= $esPropio ? 'true' : 'false' ?>;
const esc = Consultorio.escapar;
cajaTelefono.outerHTML = Consultorio.campoTelefono('Celular', 'full');
const telefono = document.querySelector('.campo-telefono input');
telefono.id = 'telefono';
telefono.closest('.campo').querySelector('label').htmlFor = 'telefono';
let titulos = [];
const identidad = camposIdentidad({ ci, boton: btnBuscarCi, aviso: avisoCi, nombre, sexo: es_femenino, idUsuario: () => idPerfil });

/** Agrega lo ya elegido aunque se haya desactivado en Referenciales, para no perderlo al guardar. */
const conElegidos = (lista, clave, elegidos) => [...lista, ...elegidos.filter(e => e[clave] && !lista.some(x => Number(x[clave]) === Number(e[clave])))];
/** Solo los títulos del sexo elegido. */
function pintarTitulos(elegido = id_titulo.value) {
    const sexo = es_femenino.value;
    const lista = titulos.filter(t => sexo !== '' && Number(t.es_femenino) === Number(sexo));
    id_titulo.innerHTML = `<option value="">${sexo === '' ? 'Elija primero el sexo' : 'Sin título'}</option>`
        + lista.map(t => `<option value="${t.id_titulo}">${esc(`${t.abreviatura} ${t.titulo}`)}</option>`).join('');
    id_titulo.disabled = sexo === '';
    id_titulo.value = lista.some(t => String(t.id_titulo) === String(elegido)) ? elegido : '';
}
es_femenino.addEventListener('change', () => pintarTitulos());

async function cargarPerfil() {
    try {
        const [{ perfil: p }, t, universidades, especialidades] = await Promise.all([
            Salus.json(`backend/usuariosDAO.php?q=configuracion&id=${idPerfil}`),
            Salus.json('backend/referencialesDAO.php?q=titulos'),
            Salus.json('backend/referencialesDAO.php?q=universidades'),
            Salus.json('backend/referencialesDAO.php?q=especialidades'),
            Consultorio.cargarPaises()
        ]);
        titulos = conElegidos(t, 'id_titulo', [{ id_titulo: p.id_titulo, titulo: p.titulo, abreviatura: p.titulo_abreviatura, es_femenino: p.es_femenino }]);
        id_universidad.innerHTML = '<option value="">Sin universidad</option>' + conElegidos(universidades, 'id_universidad', [{ id_universidad: p.id_universidad, nombre: p.universidad }])
            .map(u => `<option value="${u.id_universidad}">${esc(u.nombre)}${u.pais ? ` (${esc(u.pais)})` : ''}</option>`).join('');
        const elegidas = p.especialidades.map(e => Number(e.id_especialidad));
        listaEspecialidades.innerHTML = conElegidos(especialidades, 'id_especialidad', p.especialidades)
            .map(e => `<label><input type="checkbox" name="especialidades[]" value="${e.id_especialidad}"${elegidas.includes(Number(e.id_especialidad)) ? ' checked' : ''}> ${esc(e.nombre)}</label>`).join('');
        ponerDatos(p);
        id_universidad.value = p.id_universidad || ''; numero_registro.value = p.numero_registro || '';
        modo_oscuro.checked = Number(p.modo_oscuro) === 1;
        ['firma', 'firma_sello', 'sello'].forEach(tipo => mostrarImagen(tipo, p[`url_${tipo}`]));
        formPerfil.querySelector('[type="submit"]').disabled = false;
    } catch (error) { mensaje.textContent = error.message; }
}
function ponerDatos(p) {
    identidad.poner(p); usuario.value = p.usuario; correo.value = p.correo || '';
    Consultorio.ponerTelefono(telefono, p.telefono);
    pintarTitulos(p.id_titulo || '');
}
formPerfil.addEventListener('submit', async evento => {
    evento.preventDefault();
    const boton = formPerfil.querySelector('[type="submit"]');
    boton.disabled = true; mensaje.textContent = '';
    try {
        const problema = await identidad.revisar();
        if (problema) throw new Error(problema);
        const datos = new FormData(formPerfil);
        datos.append('telefono', Consultorio.leerTelefono(telefono));
        const { perfil } = await Salus.json('backend/usuariosDAO.php?q=guardar_configuracion', { method: 'POST', body: datos });
        ponerDatos(perfil);
        if (esPropio) document.body.classList.toggle('theme-dark', modo_oscuro.checked);
        Salus.toast('Perfil guardado.');
    } catch (error) { mensaje.textContent = error.message; }
    finally { boton.disabled = false; }
});
async function subir(tipo, boton) {
    const entrada = document.getElementById(tipo), archivo = entrada.files[0];
    if (!archivo) { mensajeUpload.textContent = 'Seleccione una imagen.'; return; }
    boton.disabled = true; mensajeUpload.textContent = '';
    try {
        const d = await Salus.json('backend/uploadDAO.php', { method: 'POST', body: Salus.form({ tipo, id_usuario: idPerfil, archivo }) });
        mostrarImagen(tipo, d.url); entrada.value = '';
        mensajeUpload.textContent = d.aviso || '';
        Salus.toast('Imagen guardada.');
    } catch (error) { mensajeUpload.textContent = error.message; }
    finally { boton.disabled = false; }
}
function mostrarImagen(tipo, url) { const img = document.getElementById(`img_${tipo}`); img.hidden = !url; if (url) img.src = url; }
cargarPerfil();
</script>
<?php include 'footer.php'; ?>
