/*
 * CI, nombre y sexo de un usuario (Usuarios y Mi perfil). La CI se busca en el padrón de cédulas y
 * completa el nombre y el sexo. El nombre queda bloqueado: solo se escribe si la CI no se encontró.
 * El servidor aplica la misma regla al guardar (datosUsuarioRecibidos).
 */
window.camposIdentidad = function ({ ci, boton, aviso, nombre, sexo, idUsuario }) {
    let guardado = { ci: '', nombre: '', sexo: null }, consultada = null, enCurso = null;
    const leer = () => ci.value.trim();
    const bloquear = si => {
        nombre.readOnly = si;
        nombre.classList.toggle('bloqueado', si);
        nombre.title = si ? 'Se completa al buscar la CI' : '';
    };
    const ponerSexo = valor => {
        sexo.value = valor === null || valor === undefined ? '' : String(Number(valor));
        sexo.dispatchEvent(new Event('change'));
    };

    /** Devuelve true si la CI se puede usar: encontrada, o no encontrada y con nombre a mano. */
    async function consultar(valor) {
        aviso.textContent = 'Buscando…';
        const url = `backend/usuariosDAO.php?q=buscar_cedula&ci=${encodeURIComponent(valor)}&id_usuario=${Number(idUsuario()) || 0}`;
        let persona = null, texto = 'No se encontró la CI: escriba el nombre a mano.';
        try { persona = await Salus.json(url); }
        catch (error) {
            if (leer() !== valor) return false;
            // 503: el padrón no está disponible, así que el nombre se carga a mano.
            if (error.estado !== 503) { aviso.textContent = error.message; return false; }
            texto = error.message;
        }
        if (leer() !== valor) return false;
        consultada = valor;
        if (persona?.encontrado) {
            nombre.value = persona.nombre;
            bloquear(true);
            if (persona.es_femenino !== null) ponerSexo(persona.es_femenino);
            texto = `Nombre${persona.es_femenino !== null ? ' y sexo completados' : ' completado'} según la CI.`;
        } else bloquear(false);
        aviso.textContent = texto;
        return true;
    }
    /** El clic en Buscar también dispara el cambio del campo: se comparte la misma consulta. */
    function buscar() {
        const valor = leer();
        if (!valor) { aviso.textContent = 'Ingrese un número de CI.'; return Promise.resolve(false); }
        if (enCurso?.valor === valor) return enCurso.promesa;
        const promesa = consultar(valor).finally(() => { if (enCurso?.promesa === promesa) enCurso = null; });
        enCurso = { valor, promesa };
        return promesa;
    }
    const pendiente = () => leer() !== guardado.ci && leer() !== consultada;

    boton.addEventListener('click', async () => { if (await buscar() && !nombre.readOnly) nombre.focus(); });
    ci.addEventListener('input', () => { aviso.textContent = ''; consultada = null; nombre.value = guardado.nombre; ponerSexo(guardado.sexo); bloquear(true); });
    ci.addEventListener('change', () => { if (leer() && pendiente()) buscar(); });
    ci.addEventListener('keydown', evento => { if (evento.key === 'Enter') { evento.preventDefault(); boton.click(); } });
    bloquear(true);

    return {
        poner(datos = {}) {
            guardado = { ci: datos.ci || '', nombre: datos.nombre || '', sexo: datos.es_femenino ?? null };
            consultada = null; enCurso = null; aviso.textContent = '';
            ci.value = guardado.ci; nombre.value = guardado.nombre;
            bloquear(true); ponerSexo(guardado.sexo);
        },
        /** Antes de guardar: devuelve el problema, o '' si está todo listo. */
        async revisar() {
            if (pendiente()) return await buscar() ? 'Revise el nombre de la CI ingresada y vuelva a guardar.' : aviso.textContent;
            if (!nombre.value.trim()) return nombre.readOnly ? 'Busque la CI para completar el nombre.' : 'Escriba el nombre.';
            return '';
        }
    };
};
