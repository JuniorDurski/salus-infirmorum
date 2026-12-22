/*
 * Componentes comunes del consultorio: ventanas, menú de acciones, impresión y los
 * formularios de paciente, agendamiento y entrada. Cada ventana se crea la primera vez que
 * se usa, así cualquier pantalla puede abrirlas sin repetir su HTML.
 */
(function () {
    'use strict';
    const escapar = valor => Salus.escape(valor).replace(/"/g, '&quot;');
    const { hoy, permisos } = window.CONSULTORIO;
    const esMovil = () => window.matchMedia('(max-width: 820px)').matches;

    /* ---------- Datos ---------- */

    /** GET si no hay datos; POST con token si los hay. Los objetos viajan como JSON. */
    async function pedir(url, datos, opciones = {}) {
        const envio = { ...opciones };
        if (datos) {
            envio.method = 'POST';
            envio.body = Salus.form(Object.fromEntries(Object.entries(datos).map(([clave, valor]) =>
                [clave, valor !== null && typeof valor === 'object' ? JSON.stringify(valor) : valor ?? ''])));
        }
        try { return await Salus.json(url, envio); }
        catch (error) {
            // fetch lanza TypeError cuando no hay conexión.
            throw error instanceof TypeError ? new Error('No se pudo conectar con el servidor. Revise la conexión.') : error;
        }
    }
    const uuid = () => {
        // randomUUID solo existe en HTTPS o localhost; en la red de la clínica se usa HTTP.
        if (crypto.randomUUID) return crypto.randomUUID();
        const b = crypto.getRandomValues(new Uint8Array(16));
        b[6] = b[6] & 15 | 64; b[8] = b[8] & 63 | 128;
        const h = [...b].map(x => x.toString(16).padStart(2, '0')).join('');
        return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
    };
    const fecha = iso => String(iso || '').slice(0, 10).split('-').reverse().join('/');
    const fechaLarga = iso => {
        const texto = new Date(`${iso}T12:00:00`).toLocaleDateString('es-PY', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        return texto.charAt(0).toUpperCase() + texto.slice(1);
    };
    /** El color lo elige la clínica: tiñe un punto, y el texto conserva el contraste del tema. */
    const estado = (nombre, color) => `<span class="estado-cita" style="--color-estado:${/^#[0-9a-f]{6}$/i.test(color) ? color : 'var(--muted)'}">${escapar(nombre)}</span>`;

    let catalogosAgenda = null;
    /** Profesionales y estados. Se piden una sola vez por página. */
    function catalogos() {
        catalogosAgenda ??= pedir('backend/agendamientosDAO.php?q=catalogos').catch(error => { catalogosAgenda = null; throw error; });
        return catalogosAgenda;
    }
    const opcionesProfesionales = (lista, vacio = 'Seleccione') => `<option value="">${vacio}</option>` + lista.map(p =>
        `<option value="${Number(p.id_profesional)}">${escapar(`${p.titulo_abreviatura || ''} ${p.nombre}`.trim())}${p.especialidad ? ` · ${escapar(p.especialidad)}` : ''}</option>`).join('');

    /** Quien maneja solo su agenda queda elegido y no puede cambiarlo. */
    function llenarProfesionales(lista, datos) {
        lista.innerHTML = datos.solo_propios ? opcionesProfesionales(datos.profesionales).replace(/^<option.*?<\/option>/, '') : opcionesProfesionales(datos.profesionales, SIN_ASIGNAR);
        lista.disabled = datos.solo_propios;
    }

    /* ---------- Ventanas ---------- */

    let numeroVentana = 0;
    /**
     * Crea un <dialog> con la estructura común. Los elementos con data-ref y los campos con
     * data-campo quedan disponibles en ventana.refs. alEnviar convierte la ventana en formulario.
     */
    function crearVentana({ clase = '', antetitulo = '', titulo = '', cuerpo, pie = '', alEnviar = null }) {
        const dialogo = document.createElement('dialog');
        dialogo.className = `modal ${clase}`;
        const marco = alEnviar ? 'form' : 'div';
        dialogo.innerHTML = `<${marco} class="modal-form"${alEnviar ? ' novalidate autocomplete="off"' : ''}>
            <div class="modal-header"><div><span class="eyebrow" data-ref="antetitulo">${antetitulo}</span><h2 data-ref="titulo">${titulo}</h2></div>
                <button class="icon-button" type="button" data-cerrar aria-label="Cerrar">×</button></div>
            <div class="modal-body">${cuerpo}<div class="mensaje" data-ref="mensaje" role="alert"></div></div>
            <div class="modal-footer">${pie}</div></${marco}>`;
        document.body.appendChild(dialogo);
        const refs = {};
        const prefijo = `ventana${++numeroVentana}`;
        const ventana = {
            dialogo, refs,
            /** Vuelve a leer data-ref y data-campo: usar después de cambiar el contenido. */
            enlazar(raiz = dialogo) {
                raiz.querySelectorAll('[data-ref]').forEach(nodo => { refs[nodo.dataset.ref] = nodo; });
                raiz.querySelectorAll('[data-campo]').forEach(caja => {
                    const control = caja.querySelector('[data-control]') || caja.querySelector('input, select, textarea');
                    control.id = `${prefijo}_${caja.dataset.campo}`;
                    caja.querySelector('label')?.setAttribute('for', control.id);
                    refs[caja.dataset.campo] = control;
                });
            },
            abrir() { ventana.avisar(''); if (!dialogo.open) dialogo.showModal(); dialogo.querySelector('.modal-body').scrollTop = 0; },
            cerrar() { if (dialogo.open) dialogo.close(); },
            avisar(texto) { refs.mensaje.textContent = texto; if (texto) refs.mensaje.scrollIntoView({ block: 'nearest' }); },
            /** Muestra el error y lleva al campo que lo causó. */
            fallar(error) {
                ventana.avisar(error.message);
                // Los campos de una plantilla llevan prefijo para no chocar con los de la ventana.
                (refs[`campo_${error.datos?.campo}`] || refs[error.datos?.campo])?.focus?.();
            },
            /** Bloquea los botones mientras se guarda: un doble clic no repite la operación. */
            async ocupar(tarea) {
                if (ventana.ocupada) return;
                ventana.ocupada = true;
                const botones = [...dialogo.querySelectorAll('.modal-footer button')].filter(b => !b.disabled);
                botones.forEach(b => { b.disabled = true; });
                ventana.avisar('');
                try { return await tarea(); }
                catch (error) { ventana.fallar(error); }
                finally { ventana.ocupada = false; botones.forEach(b => { b.disabled = false; }); }
            },
            /** Si hay datos sin guardar, pregunta antes de cerrar. */
            hayCambios: () => false
        };
        ventana.enlazar();
        const intentarCerrar = evento => {
            evento.preventDefault();
            if (ventana.ocupada) return;
            if (ventana.hayCambios() && !confirm('Hay datos sin guardar. ¿Cerrar de todos modos?')) return;
            ventana.cerrar();
        };
        dialogo.addEventListener('cancel', intentarCerrar);
        dialogo.addEventListener('click', evento => { if (evento.target.closest('[data-cerrar]')) intentarCerrar(evento); });
        if (alEnviar) {
            const formulario = dialogo.querySelector('form');
            const enviar = accion => {
                const invalido = [...formulario.elements].find(campo => campo.willValidate && !campo.checkValidity() && campo.offsetParent);
                if (invalido) { ventana.avisar(mensajeInvalido(invalido)); invalido.focus(); return; }
                ventana.ocupar(() => alEnviar(accion));
            };
            formulario.addEventListener('submit', evento => { evento.preventDefault(); enviar(''); });
            // Un botón data-accion guarda igual que Enter, y además avisa qué se pidió.
            dialogo.querySelectorAll('[data-accion]').forEach(b => b.addEventListener('click', () => enviar(b.dataset.accion)));
        }
        return ventana;
    }
    function mensajeInvalido(campo) {
        const nombre = campo.closest('.campo')?.querySelector('label')?.textContent.replace('*', '').trim() || 'El campo';
        return campo.validity.valueMissing ? `Complete «${nombre}».` : campo.title || `«${nombre}» no es válido.`;
    }
    const campo = (ref, etiqueta, control, ayuda = '', clase = '') =>
        `<div class="campo ${clase}" data-campo="${ref}"><label>${etiqueta}</label>${control}${ayuda ? `<small>${ayuda}</small>` : ''}</div>`;
    const textoEntrada = '<span class="solo-pc">Registrar entrada</span><span class="solo-movil">Entrada</span>';
    const botonCancelar = '<button type="button" class="btn-secondary" data-cerrar>Cancelar</button>';

    /** Pide un texto (por ejemplo, un motivo). Devuelve null si se cancela. */
    function pedirTexto({ titulo, detalle = '', etiqueta = 'Motivo', boton = 'Aceptar', peligro = false, minimo = 0 }) {
        return new Promise(resolver => {
            let respuesta = null;
            const ventana = crearVentana({
                clase: 'modal-small', titulo: escapar(titulo),
                cuerpo: `${detalle ? `<p class="help-text">${escapar(detalle)}</p>` : ''}${campo('texto', etiqueta + (minimo ? ' *' : ''), `<textarea maxlength="250"${minimo ? ' required' : ''}></textarea>`)}`,
                pie: `<button type="button" class="btn-secondary" data-cerrar>Volver</button><button type="submit" class="${peligro ? 'btn-danger' : ''}">${escapar(boton)}</button>`,
                alEnviar: async () => {
                    const texto = ventana.refs.texto.value.trim();
                    if (texto.length < minimo) throw new Error(`Escriba al menos ${minimo} caracteres.`);
                    respuesta = texto; ventana.cerrar();
                }
            });
            ventana.dialogo.addEventListener('close', () => { ventana.dialogo.remove(); resolver(respuesta); });
            ventana.abrir();
        });
    }

    /** Confirmación con detalle. Devuelve true o false. */
    function confirmar({ titulo, html, boton = 'Aceptar', peligro = false }) {
        return new Promise(resolver => {
            let respuesta = false;
            const ventana = crearVentana({
                clase: 'modal-small', titulo: escapar(titulo), cuerpo: html,
                pie: `<button type="button" class="btn-secondary" data-cerrar>Volver</button><button type="button" data-ref="aceptar" class="${peligro ? 'btn-danger' : ''}">${escapar(boton)}</button>`
            });
            ventana.refs.aceptar.addEventListener('click', () => { respuesta = true; ventana.cerrar(); });
            ventana.dialogo.addEventListener('close', () => { ventana.dialogo.remove(); resolver(respuesta); });
            ventana.abrir();
        });
    }

    /* ---------- Menú de acciones ---------- */

    let cajaMenu = null;
    const cerrarMenu = () => { if (cajaMenu) cajaMenu.hidden = true; };
    /** Menú debajo de un botón. opciones: [texto, acción, clase]; las falsas se ignoran. */
    function menu(boton, opciones) {
        if (!cajaMenu) {
            cajaMenu = document.createElement('div');
            cajaMenu.className = 'actions-menu'; cajaMenu.setAttribute('role', 'menu'); cajaMenu.hidden = true;
            document.body.appendChild(cajaMenu);
            document.addEventListener('click', evento => { if (!cajaMenu.contains(evento.target) && evento.target !== cajaMenu.boton) cerrarMenu(); });
            document.addEventListener('keydown', evento => { if (evento.key === 'Escape' && !cajaMenu.hidden) { cerrarMenu(); cajaMenu.boton?.focus(); } });
            window.addEventListener('scroll', cerrarMenu, true);
            window.addEventListener('resize', cerrarMenu);
        }
        if (!cajaMenu.hidden && cajaMenu.boton === boton) { cerrarMenu(); return; }
        cajaMenu.boton = boton;
        cajaMenu.replaceChildren(...opciones.filter(Boolean).map(([texto, accion, clase]) => {
            const item = document.createElement('button');
            item.type = 'button'; item.textContent = texto; item.className = clase || ''; item.setAttribute('role', 'menuitem');
            item.addEventListener('click', () => { cerrarMenu(); accion(); });
            return item;
        }));
        cajaMenu.hidden = false;
        // Se ubica debajo del botón; si no entra, arriba.
        const caja = boton.getBoundingClientRect(), alto = cajaMenu.offsetHeight, ancho = cajaMenu.offsetWidth;
        const arriba = caja.bottom + alto + 8 > window.innerHeight ? caja.top - alto - 4 : caja.bottom + 4;
        cajaMenu.style.top = `${Math.max(8, arriba)}px`;
        cajaMenu.style.left = `${Math.max(8, Math.min(caja.right - ancho, window.innerWidth - ancho - 8))}px`;
        cajaMenu.querySelector('button')?.focus({ preventScroll: true });
    }

    /* ---------- Impresión ---------- */

    /**
     * Abre un PDF en otra pestaña. La pestaña se crea en el momento del clic (después de una
     * espera el navegador la bloquearía) y recién entonces se ejecuta preparar(), que guarda lo
     * pendiente y devuelve qué imprimir: {documento}, {consulta} o {historial}.
     */
    async function imprimir(preparar) {
        const nombre = `salusPdf${Date.now()}`;
        const pestana = window.open('', nombre);
        if (pestana) pestana.document.write('<!doctype html><title>Preparando…</title><p style="font-family:sans-serif;padding:24px">Preparando el documento…</p>');
        try {
            const datos = typeof preparar === 'function' ? await preparar() : preparar;
            if (!datos) { pestana?.close(); return false; }
            const formulario = document.createElement('form');
            formulario.method = 'POST'; formulario.action = 'reportes/consultorio.php'; formulario.target = pestana ? nombre : '_blank';
            Object.entries({ ...datos, csrf_token: Salus.csrf }).forEach(([clave, valor]) => {
                const entrada = document.createElement('input');
                entrada.type = 'hidden'; entrada.name = clave; entrada.value = valor; formulario.appendChild(entrada);
            });
            document.body.appendChild(formulario); formulario.submit(); formulario.remove();
            if (!pestana) Salus.toast('Si el PDF no se abrió, permita las ventanas emergentes de este sitio.', 'warn');
            return true;
        } catch (error) { pestana?.close(); throw error; }
    }

    /* ---------- Actualización automática ---------- */

    /**
     * Repite una consulta mientras alguien usa la pantalla. Se detiene con la pestaña oculta o
     * tras 10 minutos sin actividad: si no, la sesión nunca vencería.
     */
    function refrescar(tarea, segundos = 30) {
        let actividad = Date.now();
        ['pointerdown', 'keydown', 'scroll'].forEach(tipo => window.addEventListener(tipo, () => { actividad = Date.now(); }, { passive: true, capture: true }));
        const ejecutar = () => {
            if (document.hidden || Date.now() - actividad > 600000 || document.querySelector('dialog[open]')) return;
            tarea();
        };
        setInterval(ejecutar, segundos * 1000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) { actividad = Date.now(); ejecutar(); } });
    }

    /* ---------- Celular con prefijo del país ---------- */

    let paises = null;
    /** El formato y el ejemplo de cada país salen de la tabla paises; el servidor valida lo mismo. */
    const cargarPaises = async () => { paises ??= await pedir('backend/referencialesDAO.php?q=paises'); };
    const LOGO_WHATSAPP = '<svg class="logo-whatsapp" viewBox="0 0 24 24" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>';
    const campoTelefono = (etiqueta, clase = '') => campo('telefono', etiqueta, `<div class="campo-telefono"><span class="prefijo-elegido" aria-hidden="true"></span><select aria-label="País del celular"></select>
        <input type="tel" data-control maxlength="20"><button type="button" class="btn-whatsapp" title="Escribir por WhatsApp" aria-label="Escribir por WhatsApp">${LOGO_WHATSAPP}</button></div>`, '', clase);
    // Países que comparten prefijo y formato: se muestra el principal.
    const PRINCIPALES = ['DO', 'PR', 'JM', 'US', 'GB', 'AU', 'NO', 'IT', 'FI', 'GP', 'MA', 'RE', 'FK', 'NZ'];
    const orden = p => (PRINCIPALES.indexOf(p.codigo_iso2) + 1) || 99;
    const cumpleFormato = (pais, numero) => new RegExp(`^(?:${pais.formato_celular})$`).test(numero);
    /** País de un número completo (+595981123456), o undefined si no cumple ningún formato. */
    const paisDelNumero = completo => paises.filter(p => completo.startsWith(p.prefijo_telefonico) && cumpleFormato(p, completo.slice(p.prefijo_telefonico.length)))
        .sort((a, b) => b.prefijo_telefonico.length - a.prefijo_telefonico.length || orden(a) - orden(b))[0];
    const paisElegido = entrada => paises.find(p => p.codigo_iso2 === entrada.previousElementSibling.value);
    /** Muestra un número guardado separado en país y número. mensaje() da el texto de WhatsApp. */
    function ponerTelefono(entrada, valor, mensaje = saludo) {
        const lista = entrada.previousElementSibling, numero = String(valor || '');
        // Paraguay va primero; al desplegar se ve el nombre de cada país.
        if (!lista.options.length) {
            lista.innerHTML = [...paises].sort((a, b) => (b.codigo_iso2 === 'PY') - (a.codigo_iso2 === 'PY'))
                .map(p => `<option value="${escapar(p.codigo_iso2)}">${escapar(p.prefijo_telefonico)} ${escapar(p.nombre)}</option>`).join('');
        }
        const pais = numero && paisDelNumero(numero);
        lista.value = pais ? pais.codigo_iso2 : 'PY';
        entrada.value = pais ? numero.slice(pais.prefijo_telefonico.length) : numero;
        entrada.numeroGuardado = numero; entrada.mensaje = mensaje;
        revisarTelefono(entrada);
    }
    /** Número completo, sin espacios. "0981 123 456" en Paraguay es +595981123456. */
    function leerTelefono(entrada) {
        const pais = paisElegido(entrada), numero = entrada.value.replace(/[\s().-]/g, '');
        if (!numero || numero.startsWith('+') || !pais) return numero;
        const prefijo = pais.prefijo_telefonico, codigo = prefijo.slice(1);
        // El 0 inicial se quita solo donde no es parte del número (en Costa de Marfil sí lo es).
        const posibles = [numero, numero.replace(/^0+/, ''), ...(numero.startsWith(codigo) ? [numero.slice(codigo.length)] : [])];
        return prefijo + (posibles.find(n => cumpleFormato(pais, n)) ?? numero);
    }
    /** Marca el campo si el número no cumple el formato del país. Uno guardado antes no impide editar lo demás. */
    function revisarTelefono(entrada) {
        const pais = paisElegido(entrada), completo = leerTelefono(entrada);
        // Cerrada, la lista muestra solo el prefijo; abierta, también el país.
        entrada.parentNode.querySelector('.prefijo-elegido').textContent = pais.prefijo_telefonico;
        entrada.placeholder = pais.codigo_iso2 === 'PY' ? '981 123 456' : `Ej.: ${pais.ejemplo_celular}`;
        const valido = !completo || (completo === entrada.numeroGuardado && !entrada.required)
            || (completo.startsWith(pais.prefijo_telefonico) && cumpleFormato(pais, completo.slice(pais.prefijo_telefonico.length)));
        const falla = valido ? '' : `El celular no es válido para ${pais.nombre}. Ejemplo: ${pais.prefijo_telefonico} ${pais.ejemplo_celular}`;
        entrada.setCustomValidity(falla); entrada.title = falla;
        entrada.parentNode.querySelector('.btn-whatsapp').disabled = !completo || !valido;
        return falla;
    }
    const telefonoDe = evento => evento.target.closest?.('.campo-telefono')?.querySelector('input');
    document.addEventListener('input', evento => {
        const entrada = telefonoDe(evento);
        if (!entrada) return;
        const limpio = entrada.value.replace(/[^\d\s()+.-]/g, '');
        if (limpio !== entrada.value) entrada.value = limpio;
        entrada.removeAttribute('aria-invalid');
        revisarTelefono(entrada);
    });
    document.addEventListener('change', evento => {
        const entrada = telefonoDe(evento);
        if (!entrada) return;
        // Un número pegado con su prefijo elige solo el país.
        const pegado = entrada.value.replace(/[\s().-]/g, ''), pais = pegado.startsWith('+') && paisDelNumero(pegado);
        if (pais) { entrada.previousElementSibling.value = pais.codigo_iso2; entrada.value = pegado.slice(pais.prefijo_telefonico.length); }
        if (revisarTelefono(entrada)) entrada.setAttribute('aria-invalid', 'true');
    });
    document.addEventListener('click', evento => {
        if (!evento.target.closest?.('.btn-whatsapp')) return;
        const entrada = telefonoDe(evento);
        window.open(direccionWhatsapp(leerTelefono(entrada), (entrada.mensaje || saludo)()), '_blank', 'noopener,noreferrer');
    });

    /* ---------- WhatsApp ---------- */

    const direccionWhatsapp = (telefono, texto) => `https://wa.me/${telefono.replace(/\D/g, '')}?text=${encodeURIComponent(texto)}`;
    function saludo() {
        const hora = new Date().getHours();
        return hora >= 5 && hora < 12 ? 'Buenos días' : hora >= 12 && hora < 19 ? 'Buenas tardes' : 'Buenas noches';
    }
    const comoNombre = texto => String(texto || '').toLocaleLowerCase('es').replace(/(^|[\s'-])\p{L}/gu, letra => letra.toLocaleUpperCase('es'));
    /** Texto según el estado. Si ya no corresponde (consulta pasada, paciente que llegó o ya reagendado), solo saluda. */
    function mensajeAgendamiento(a) {
        const inicio = `${saludo()}, ${comoNombre(a.paciente)}. Le escribimos de Salus Infirmorum`;
        const manana = new Date(Date.parse(`${hoy}T00:00:00Z`) + 864e5).toISOString().slice(0, 10);
        const dia = new Date(`${a.fecha}T12:00:00`).toLocaleDateString('es-PY', { weekday: 'long', day: 'numeric', month: 'long' }).replace(',', '');
        const cuando = `${a.fecha === hoy ? 'hoy, ' : a.fecha === manana ? 'mañana, ' : 'el '}${dia}, a las ${a.hora}`;
        const consulta = `su consulta${a.id_profesional ? ` con ${comoNombre(a.profesional)}` : ''}`;
        const porVenir = a.fecha >= hoy && !a.llegada;
        if (a.estado_codigo === 'PENDIENTE' && porVenir) return `${inicio} para confirmar ${consulta}, agendada para ${cuando}. ¿Podrá asistir? Por favor, responda este mensaje para confirmar.`;
        if (a.estado_codigo === 'CONFIRMADO' && porVenir) return `${inicio} para recordarle ${consulta}: ${cuando}. ¡Le esperamos!`;
        if (a.estado_codigo === 'CANCELADO' && !a.id_reagendado) return `${inicio}. ${consulta.replace(/^s/, 'S')} del ${fecha(a.fecha)} a las ${a.hora} fue cancelada. ¿Desea reagendarla para otro día?`;
        return saludo();
    }
    /** El número y el logo abren la conversación en otra pestaña. Para listaDatos(). */
    const enlaceWhatsapp = (telefono, texto = saludo()) => !/^\+\d{8,15}$/.test(telefono || '') ? telefono
        : { html: `<a class="enlace-whatsapp" href="${escapar(direccionWhatsapp(telefono, texto))}" target="_blank" rel="noopener noreferrer" title="Escribir por WhatsApp">${escapar(telefono)}${LOGO_WHATSAPP}</a>` };

    /* ---------- Paciente ---------- */

    const sexo = p => Number(p.es_femenino) ? 'Femenino' : 'Masculino';
    const foto = p => p.foto ? `<img class="foto-paciente" src="${escapar(p.foto)}" alt="Foto del paciente">` : '';
    const GRUPOS = ['A', 'B', 'AB', 'O'].flatMap(g => [`${g} Rh Positivo`, `${g} Rh Negativo`]);
    let ventanaPaciente = null, trabajoPaciente = null, pacienteInicial = '';

    /**
     * Alta, edición o vista de un paciente. rapido: solo lo indispensable, para crearlo sin
     * salir de otra ventana, y con el celular obligatorio. alGuardar recibe el paciente guardado (o el ya existente elegido).
     * Los datos básicos se cargan a mano solo si la persona no figura en el sistema ni en el padrón;
     * un administrador siempre puede cambiarlos. El servidor aplica la misma regla.
     */
    async function abrirPaciente({ id = 0, rapido = false, inicial = {}, alGuardar = () => {} } = {}) {
        ventanaPaciente ??= crearVentanaPaciente();
        const { refs } = ventanaPaciente;
        const trabajo = trabajoPaciente = { id: Number(id), rapido, alGuardar, foto: null, consultada: null };
        ventanaPaciente.dialogo.querySelector('form').reset();
        ventanaPaciente.dialogo.querySelectorAll('[data-completo]').forEach(caja => { caja.hidden = rapido; });
        refs.antetitulo.textContent = id ? 'Editar paciente' : 'Nuevo paciente';
        refs.titulo.textContent = 'Datos del paciente';
        refs.usarExistente.hidden = true;
        refs.entrada.hidden = rapido || !permisos['agendamientos.entrada'];
        bloquearBasicos(BASICOS);
        refs.documento.value = inicial.documento || ''; refs.nombre.value = inicial.nombre || '';
        refs.telefono.required = rapido;
        refs.telefono.closest('.campo').querySelector('label').textContent = rapido ? 'Celular *' : 'Celular';
        pintarFoto(null);
        try {
            await cargarPaises();
            ponerTelefono(refs.telefono, '');
            if (!rapido) {
                refs.id_pais.innerHTML = paises.map(p => `<option value="${Number(p.id_pais)}">${escapar(p.nombre)}</option>`).join('');
                refs.id_pais.value = paises.find(p => p.codigo_iso2 === 'PY')?.id_pais ?? '';
            }
            if (id) await cargarPaciente(id);
        } catch (error) { Salus.toast(error.message, 'error'); return; }
        if (trabajo !== trabajoPaciente) return;
        pacienteInicial = JSON.stringify(leerPaciente());
        ventanaPaciente.abrir();
        if (id) return;
        refs[refs.documento.value && !refs.nombre.value ? 'nombre' : 'documento'].focus();
        // Si ya se escribió la cédula en el buscador, los datos se completan solos.
        if (inicial.documento) await buscarCedula();
    }
    function crearVentanaPaciente() {
        const ventana = crearVentana({
            antetitulo: 'Paciente',
            cuerpo: `<div class="field-grid compacta">
                ${campo('documento', 'Documento *', '<div class="campo-con-boton"><input maxlength="30" required inputmode="numeric"><button type="button" class="btn-secondary" data-ref="buscar" title="Buscar en el sistema y en el padrón de cédulas">Buscar</button></div>')}
                ${campo('nombre', 'Nombre y apellido *', '<input maxlength="250" data-uppercase required>')}
                ${campo('fecha_nacimiento', 'Fecha de nacimiento *', `<input type="date" max="${hoy}" min="1900-01-01" required>`)}
                ${campo('es_femenino', 'Sexo *', '<select required><option value="">Seleccione</option><option value="0">Masculino</option><option value="1">Femenino</option></select>')}
                ${campoTelefono('Celular')}
                <div data-completo>${campo('grupo_sanguineo', 'Grupo sanguíneo', `<select><option value="">Sin especificar</option>${GRUPOS.map(g => `<option>${g}</option>`).join('')}</select>`)}</div>
                <div data-completo>${campo('direccion', 'Dirección', '<input maxlength="250">')}</div>
                <div data-completo>${campo('id_pais', 'País', '<select></select>')}</div>
                <div data-completo class="full">${campo('foto', 'Foto', '<div class="campo-foto"><img class="foto-paciente" data-ref="fotoVista" alt="Foto del paciente" hidden><input type="file" accept="image/jpeg,image/png,image/webp"><button type="button" class="btn-secondary btn-small" data-ref="quitarFoto" hidden>Quitar foto</button></div>', 'Opcional. JPG, PNG o WEBP.')}</div>
            </div>`,
            pie: `<button type="button" class="btn-secondary" data-ref="usarExistente" hidden>Usar el paciente existente</button>${botonCancelar}<button type="button" class="btn-secondary" data-ref="entrada" data-accion="entrada">${textoEntrada}</button><button type="submit">Guardar</button>`,
            alEnviar: guardarPaciente
        });
        ventana.refs.buscar.addEventListener('click', buscarCedula);
        // Otra cédula es otra persona: se descarta lo que había traído la búsqueda anterior.
        ventana.refs.documento.addEventListener('input', () => {
            if (trabajoPaciente.id || trabajoPaciente.consultada === null || trabajoPaciente.consultada === ventana.refs.documento.value.trim()) return;
            trabajoPaciente.consultada = null; ventana.avisar(''); ventana.refs.usarExistente.hidden = true;
            if (corrigeBasicos) return;
            ['nombre', 'fecha_nacimiento', 'es_femenino'].forEach(c => { ventana.refs[c].value = ''; });
            bloquearBasicos(BASICOS);
        });
        ventana.refs.documento.addEventListener('change', () => { if (!corrigeBasicos && !trabajoPaciente.id && ventana.refs.documento.value.trim() && trabajoPaciente.consultada === null) buscarCedula(); });
        ventana.refs.documento.addEventListener('keydown', evento => { if (evento.key === 'Enter') { evento.preventDefault(); buscarCedula(); } });
        ventana.hayCambios = () => trabajoPaciente.foto !== null || JSON.stringify(leerPaciente()) !== pacienteInicial;
        ventana.refs.foto.addEventListener('change', async evento => {
            const archivo = evento.target.files[0], trabajo = trabajoPaciente;
            if (!archivo) return;
            ventana.avisar('');
            try {
                const reducida = await reducirFoto(archivo);
                if (trabajo !== trabajoPaciente) return;
                trabajo.foto = reducida;
                pintarFoto(URL.createObjectURL(reducida));
            } catch (error) { evento.target.value = ''; ventana.avisar(error.message); }
        });
        ventana.refs.quitarFoto.addEventListener('click', () => { trabajoPaciente.foto = 'quitar'; ventana.refs.foto.value = ''; pintarFoto(null); });
        return ventana;
    }
    const BASICOS = ['nombre', 'fecha_nacimiento', 'es_femenino', 'id_pais'], corrigeBasicos = permisos['pacientes.datos_basicos'];
    /** Bloquea los campos indicados y habilita los demás. */
    function bloquearBasicos(campos) {
        ['documento', ...BASICOS].forEach(c => { ventanaPaciente.refs[c].disabled = !corrigeBasicos && campos.includes(c); });
        ventanaPaciente.refs.buscar.hidden = ventanaPaciente.refs.documento.disabled;
        ventanaPaciente.refs.nombre.placeholder = ventanaPaciente.refs.nombre.disabled ? 'Busque primero la cédula' : '';
    }
    function pintarFoto(direccion) {
        const { fotoVista, quitarFoto } = ventanaPaciente.refs;
        if (fotoVista.src.startsWith('blob:')) URL.revokeObjectURL(fotoVista.src);
        if (direccion) fotoVista.src = direccion; else fotoVista.removeAttribute('src');
        fotoVista.hidden = quitarFoto.hidden = !direccion;
    }
    /** Las fotos de celular pesan varios MB: se achican a 1000 px y pierden la ubicación que traen. */
    async function reducirFoto(archivo) {
        const imagen = await createImageBitmap(archivo).catch(() => { throw new Error('No se pudo leer la foto. Use JPG, PNG o WEBP.'); });
        const escala = Math.min(1, 1000 / Math.max(imagen.width, imagen.height)), lienzo = document.createElement('canvas');
        lienzo.width = Math.max(1, Math.round(imagen.width * escala)); lienzo.height = Math.max(1, Math.round(imagen.height * escala));
        const pincel = lienzo.getContext('2d');
        pincel.fillStyle = '#fff'; pincel.fillRect(0, 0, lienzo.width, lienzo.height);
        pincel.drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
        return new Promise((resolver, rechazar) => lienzo.toBlob(b => b ? resolver(b) : rechazar(new Error('No se pudo preparar la foto.')), 'image/jpeg', .85));
    }
    async function subirFoto(idPaciente, archivo) {
        const envio = Salus.form({ tipo: 'paciente_foto', id_paciente: idPaciente });
        envio.append('archivo', archivo, 'foto.jpg');
        await Salus.json('backend/uploadDAO.php', { method: 'POST', body: envio });
    }
    const camposPaciente = ['documento', 'nombre', 'fecha_nacimiento', 'es_femenino', 'telefono', 'grupo_sanguineo', 'direccion', 'id_pais'];
    const leerPaciente = () => Object.fromEntries(camposPaciente.map(c => [c, c === 'telefono' ? leerTelefono(ventanaPaciente.refs.telefono) : ventanaPaciente.refs[c].value.trim()]));
    async function cargarPaciente(id) {
        const { paciente } = await pedir(`backend/pacientesDAO.php?q=obtener&id=${Number(id)}`);
        camposPaciente.forEach(c => { if (c !== 'id_pais' || paciente[c]) ventanaPaciente.refs[c].value = paciente[c] ?? ''; });
        ponerTelefono(ventanaPaciente.refs.telefono, paciente.telefono);
        pintarFoto(paciente.foto);
        trabajoPaciente.id = Number(paciente.id_paciente);
        bloquearBasicos(['documento', ...BASICOS]);
        ventanaPaciente.refs.entrada.hidden ||= !Number(paciente.activo);
        ventanaPaciente.refs.antetitulo.textContent = 'Editar paciente';
        ventanaPaciente.refs.titulo.textContent = paciente.nombre;
    }
    async function guardarPaciente(accion) {
        const { refs } = ventanaPaciente;
        if (!corrigeBasicos && !trabajoPaciente.id && trabajoPaciente.consultada === null) { await buscarCedula(); return; }
        const datos = leerPaciente();
        if (trabajoPaciente.rapido) datos.id_pais = ''; // Vacío es Paraguay.
        refs.usarExistente.hidden = true;
        let respuesta;
        try { respuesta = await pedir('backend/pacientesDAO.php?q=guardar', { id_paciente: trabajoPaciente.id, ...datos, quitar_foto: trabajoPaciente.foto === 'quitar' ? 1 : 0 }); }
        catch (error) {
            const existente = error.datos?.codigo === 'DOCUMENTO_DUPLICADO' && error.datos.activo && error.datos.id_paciente;
            if (existente && !trabajoPaciente.id) ofrecerExistente(existente);
            throw error;
        }
        let falla = '';
        if (trabajoPaciente.foto instanceof Blob) await subirFoto(respuesta.paciente.id_paciente, trabajoPaciente.foto).catch(error => { falla = error.message; });
        if (falla) Salus.toast(`El paciente se guardó, pero la foto no: ${falla}`, 'warn'); else Salus.toast('Paciente guardado.');
        ventanaPaciente.cerrar();
        const { alGuardar } = trabajoPaciente;
        alGuardar(respuesta.paciente);
        if (accion === 'entrada') await abrirEntrada({ paciente: respuesta.paciente, alGuardar });
    }
    function ofrecerExistente(id) {
        const { usarExistente } = ventanaPaciente.refs;
        usarExistente.textContent = trabajoPaciente.rapido ? 'Usar el paciente existente' : 'Abrir el paciente existente';
        usarExistente.hidden = false;
        usarExistente.onclick = () => ventanaPaciente.ocupar(async () => {
            if (!trabajoPaciente.rapido) { await editarExistente(id); usarExistente.hidden = true; return; }
            const { paciente } = await pedir(`backend/pacientesDAO.php?q=obtener&id=${Number(id)}`);
            ventanaPaciente.cerrar();
            trabajoPaciente.alGuardar(paciente);
        });
    }
    async function editarExistente(id) {
        await cargarPaciente(id);
        pacienteInicial = JSON.stringify(leerPaciente());
    }
    /**
     * Completa los datos desde el padrón. Si la persona ya es paciente, en Pacientes carga
     * sus datos para editarlos y en el alta rápida ofrece usarla.
     */
    async function buscarCedula() {
        const trabajo = trabajoPaciente, { refs } = ventanaPaciente, cedula = refs.documento.value.trim();
        if (!cedula) { ventanaPaciente.avisar('Ingrese un número de cédula.'); return; }
        if (refs.buscar.disabled) return; // Ya se está buscando.
        refs.buscar.disabled = true; ventanaPaciente.avisar(''); refs.usarExistente.hidden = true;
        try {
            const r = await pedir(`backend/cedulasDAO.php?q=buscar&cedula=${encodeURIComponent(cedula)}`);
            // Mientras se buscaba, se cerró la ventana o se cambió la cédula.
            if (trabajo !== trabajoPaciente || refs.documento.value.trim() !== cedula) return;
            trabajo.consultada = cedula;
            if (!r.encontrado) {
                bloquearBasicos([]);
                ventanaPaciente.avisar('No se encontró la cédula. Cargue los datos a mano.');
                refs[refs.nombre.value ? 'fecha_nacimiento' : 'nombre'].focus();
                return;
            }
            if (r.fuente === 'sistema') {
                if (r.id_paciente === trabajoPaciente.id) return;
                if (r.activo && !trabajoPaciente.id && !trabajoPaciente.rapido) {
                    await editarExistente(r.id_paciente);
                    ventanaPaciente.avisar('Ya está registrado: se cargaron sus datos para editarlos.');
                    return;
                }
                ventanaPaciente.avisar(r.activo ? `${r.nombre} ya está registrado como paciente.` : `${r.nombre} está registrado, pero desactivado. Actívelo desde Pacientes.`);
                if (r.activo && !trabajoPaciente.id) ofrecerExistente(r.id_paciente);
                return;
            }
            bloquearBasicos(r.bloqueados);
            if (r.nombre) refs.nombre.value = r.nombre;
            if (r.fecha_nacimiento) refs.fecha_nacimiento.value = r.fecha_nacimiento;
            if (r.sexo) refs.es_femenino.value = r.sexo === 'F' ? '1' : '0';
            const faltan = [!r.nombre && 'nombre', !r.fecha_nacimiento && 'fecha de nacimiento', !r.sexo && 'sexo'].filter(Boolean);
            if (faltan.length) ventanaPaciente.avisar(`El padrón no tiene: ${faltan.join(', ')}.`);
            else if (r.origen && r.origen !== 'principal') ventanaPaciente.avisar('Los datos figuran como familiar de otra persona: revíselos.');
            // Lleva a lo primero que falte completar.
            ['nombre', 'fecha_nacimiento', 'es_femenino', 'telefono'].map(c => refs[c]).find(c => !c.value)?.focus();
        } catch (error) {
            ventanaPaciente.avisar(error.message);
            if (trabajo !== trabajoPaciente || error.datos?.codigo !== 'PADRON_NO_DISPONIBLE') return;
            trabajo.consultada = cedula; bloquearBasicos([]);
            ventanaPaciente.avisar(`${error.message} Cargue los datos a mano.`);
        }
        finally { refs.buscar.disabled = false; }
    }

    const FICHA_PACIENTE = [
        ['Documento', p => Salus.cedula(p.documento)], ['Edad', p => p.edad], ['Fecha de nacimiento', p => fecha(p.fecha_nacimiento)],
        ['Sexo', sexo], ['Celular', p => enlaceWhatsapp(p.telefono)], ['Dirección', p => p.direccion],
        ['Grupo sanguíneo', p => p.grupo_sanguineo], ['País', p => p.pais],
        ['Creado', p => [p.creado_en, p.creado_por].filter(Boolean).join(' · ')],
        ['Última modificación', p => p.actualizado_por ? `${p.actualizado_en} · ${p.actualizado_por}` : '']
    ];
    /** Pares [etiqueta, valor]. Un valor {html} se muestra tal cual: debe venir ya escapado. */
    const listaDatos = pares => `<dl class="datos">${pares.map(([etiqueta, valor]) => `<div><dt>${etiqueta}</dt><dd>${valor?.html ?? escapar(valor || '—')}</dd></div>`).join('')}</dl>`;

    /** Datos del paciente, sin editar. */
    async function verPaciente(id, { alEditar = null } = {}) {
        const { paciente } = await pedir(`backend/pacientesDAO.php?q=obtener&id=${Number(id)}`);
        const ventana = crearVentana({
            antetitulo: 'Paciente', titulo: escapar(paciente.nombre),
            cuerpo: (paciente.foto ? `<div class="con-foto">${foto(paciente)}</div>` : '') + listaDatos(FICHA_PACIENTE.map(([etiqueta, valor]) => [etiqueta, valor(paciente)])),
            pie: `${alEditar && permisos['pacientes.editar'] ? '<button type="button" class="btn-secondary" data-ref="editar">Editar</button>' : ''}<button type="button" data-cerrar>Cerrar</button>`
        });
        ventana.refs.editar?.addEventListener('click', () => { ventana.cerrar(); alEditar(); });
        ventana.dialogo.addEventListener('close', () => ventana.dialogo.remove());
        ventana.abrir();
    }

    /* ---------- Mayúsculas ---------- */

    // Mismas reglas que mayusculasClinicas() del servidor: "500 mg" o "pH" no se cambian.
    const UNIDAD = '(?:mmHg|cmH2O|mcg|[µμ]g|ug|ng|pg|mg|kg|gr|g|mL|ml|dL|dl|cL|cl|[µμ]L|L|l|cc|mUI|UI|mU|mEq|mmol|[µμ]mol|nmol|mOsm|mol'
        + '|kcal|cal|kJ|mm[²³]?|cm[²³]?|km|m[²³]?|mSv|Gy|MHz|kHz|Hz|lpm|rpm|lat|resp|min|seg|hs|h|s|°C)';
    const EXPRESION = '(?:HbA1c|pH|p[OC]O?2|PaO2|PaCO2|FiO2|SpO2|SatO2|mmHg|cmH2O|mEq|mcg|Ig[AGMED]|HCO3|(?:Na|K|Ca|Mg|Cl)\\+{1,2}|Rh)';
    const PROTEGIDO = new RegExp(`((?<=\\d)\\s*${UNIDAD}(?:\\/${UNIDAD})*(?![\\p{L}\\d])|(?<![\\p{L}\\d])${EXPRESION}(?![\\p{L}\\d])|[α-ωµ])`, 'u');
    const mayusculas = texto => String(texto ?? '').split(PROTEGIDO).map((tramo, i) => i % 2 ? tramo : tramo.toLocaleUpperCase('es')).join('');
    // Mientras se escribe, las mayúsculas las muestra el estilo; el valor cambia al salir del
    // campo, porque letra por letra "5 kg" terminaría en "5 KG".
    document.addEventListener('change', evento => {
        if (evento.target.matches?.('[data-mayusculas]')) evento.target.value = mayusculas(evento.target.value);
    }, true);

    /* ---------- Lista con buscador ---------- */

    const sinAcentos = texto => String(texto).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    /**
     * Lista para elegir escribiendo parte del nombre. opciones: [{valor, texto, detalle}].
     * Devuelve {poner, enfocar, valor}; alElegir recibe el valor elegido o ''.
     */
    function listaConBuscador(caja, { etiqueta, placeholder = 'Escriba para buscar', opciones, alElegir }) {
        const id = `lista${uuid().slice(0, 8)}`;
        caja.classList.add('selector-paciente');
        caja.innerHTML = `<div class="campo"><label for="${id}">${etiqueta}</label><input type="search" id="${id}" role="combobox" aria-expanded="false"
            aria-controls="${id}_opciones" aria-autocomplete="list" autocomplete="off" placeholder="${escapar(placeholder)}"></div>
            <div class="opciones-paciente" id="${id}_opciones" role="listbox" hidden></div>`;
        const entrada = caja.querySelector('input'), lista = caja.querySelector('.opciones-paciente');
        let valor = '', activa = -1;
        const textoDe = v => opciones.find(o => String(o.valor) === String(v))?.texto || '';
        const poner = v => { valor = textoDe(v) ? v : ''; entrada.value = textoDe(valor); cerrar(); };
        const cerrar = () => { lista.hidden = true; activa = -1; entrada.setAttribute('aria-expanded', 'false'); entrada.removeAttribute('aria-activedescendant'); };
        const elegir = v => { const cambia = String(v) !== String(valor); poner(v); if (cambia) alElegir(v); };
        const marcar = indice => {
            const botones = [...lista.querySelectorAll('button')];
            if (!botones.length) return;
            activa = (indice + botones.length) % botones.length;
            botones.forEach((b, i) => { b.classList.toggle('activa', i === activa); b.setAttribute('aria-selected', i === activa); });
            botones[activa].scrollIntoView({ block: 'nearest' });
            entrada.setAttribute('aria-activedescendant', botones[activa].id);
        };
        const mostrar = (filtro = '') => {
            const palabras = sinAcentos(filtro).split(/\s+/).filter(Boolean);
            const halladas = opciones.filter(o => palabras.every(p => sinAcentos(`${o.texto} ${o.detalle || ''}`).includes(p)));
            lista.innerHTML = halladas.map((o, i) => `<button type="button" tabindex="-1" class="opcion-paciente" role="option" id="${id}_${i}" data-valor="${escapar(o.valor)}">
                <strong>${escapar(o.texto)}</strong>${o.detalle ? `<small>${escapar(o.detalle)}</small>` : ''}</button>`).join('') || '<p class="help-text">No hay coincidencias.</p>';
            lista.hidden = false; activa = -1; entrada.setAttribute('aria-expanded', 'true'); entrada.removeAttribute('aria-activedescendant');
        };
        entrada.addEventListener('focus', () => { entrada.select(); mostrar(); });
        entrada.addEventListener('click', () => { if (lista.hidden) mostrar(); });
        entrada.addEventListener('input', () => mostrar(entrada.value));
        // Sin elegir nada, vuelve a mostrarse lo que estaba elegido.
        entrada.addEventListener('blur', () => poner(valor));
        lista.addEventListener('mousedown', evento => evento.preventDefault());
        lista.addEventListener('click', evento => { const boton = evento.target.closest('button'); if (boton) elegir(boton.dataset.valor); });
        entrada.addEventListener('keydown', evento => {
            if (evento.key === 'ArrowDown' || evento.key === 'ArrowUp') {
                evento.preventDefault();
                if (lista.hidden) mostrar();
                marcar(evento.key === 'ArrowDown' ? activa + 1 : activa < 0 ? -1 : activa - 1);
            } else if (evento.key === 'Enter') {
                evento.preventDefault();
                const botones = lista.querySelectorAll('button');
                if (!lista.hidden && botones.length) elegir(botones[Math.max(activa, 0)].dataset.valor);
            } else if (evento.key === 'Escape' && !lista.hidden) { evento.preventDefault(); evento.stopPropagation(); poner(valor); }
        });
        return { poner, enfocar: () => entrada.focus(), get valor() { return valor; } };
    }

    /* ---------- Selector de paciente ---------- */

    /** "5.461.004 · 24 años · Masculino", con la cédula y el aviso de paciente nuevo en negrita. */
    const datosCortos = (documento, edad, textoSexo, esNuevo = false) => [
        documento && `<b>${escapar(Salus.cedula(documento))}</b>`, escapar(edad || ''), escapar(textoSexo), esNuevo && '<b>Paciente nuevo</b>'
    ].filter(Boolean).join(' · ');

    /**
     * Buscador con resultados y alta rápida. Una cédula que no es de ningún paciente se busca en el
     * padrón: al elegirla queda como paciente nuevo (sin id_paciente), que se crea al guardar.
     */
    function selectorPaciente(caja, alCambiar = () => {}) {
        caja.classList.add('selector-paciente');
        caja.innerHTML = `<div class="campo"><label for="buscarPacienteAgenda">Paciente *</label>
            <input type="search" id="buscarPacienteAgenda" placeholder="Nombre o cédula" autocomplete="off"></div>
            <div class="opciones-paciente" role="listbox" aria-label="Pacientes encontrados" hidden></div>
            <div class="paciente-elegido" hidden></div>`;
        const buscador = caja.querySelector('input'), opciones = caja.querySelector('.opciones-paciente'), elegido = caja.querySelector('.paciente-elegido');
        let valor = null, espera = null, pedido = 0;
        const elegir = (paciente, fijo = false) => {
            valor = paciente;
            caja.querySelector('.campo').hidden = Boolean(paciente); opciones.hidden = true; elegido.hidden = !paciente;
            if (paciente) {
                elegido.innerHTML = `<div><strong>${escapar(paciente.nombre)}</strong><small>${datosCortos(paciente.documento, paciente.edad, sexo(paciente), !paciente.id_paciente)}</small></div>
                    ${fijo ? '' : '<button type="button" class="btn-secondary btn-small">Cambiar</button>'}`;
                elegido.querySelector('button')?.addEventListener('click', () => { elegir(null); buscador.focus(); });
            } else { buscador.value = ''; }
            alCambiar(paciente);
        };
        const buscar = async () => {
            const texto = buscador.value.trim(), actual = ++pedido;
            if (texto.length < 2) { opciones.hidden = true; return; }
            const esDocumento = /^[\d.\s]+$/.test(texto), cedula = esDocumento ? texto.replace(/\D/g, '').replace(/^0+/, '') : '';
            const puedeCrear = permisos['pacientes.editar'] || permisos['pacientes.crear'];
            let pacientes = [], falla = '', persona = null;
            try {
                ({ pacientes } = await pedir(`backend/pacientesDAO.php?q=buscar&texto=${encodeURIComponent(cedula || texto)}`));
                const yaEsta = pacientes.some(p => String(p.documento).replace(/\D/g, '') === cedula);
                if (puedeCrear && cedula.length >= 5 && !yaEsta && actual === pedido) {
                    // Sin padrón se puede crear a mano.
                    persona = await pedir(`backend/cedulasDAO.php?q=buscar&cedula=${cedula}`).catch(() => null);
                }
            } catch (error) { falla = error.message; }
            if (actual !== pedido) return; // Ya hay una búsqueda más nueva.
            opciones.replaceChildren(...pacientes.map(p => {
                const boton = document.createElement('button');
                boton.type = 'button'; boton.className = 'opcion-paciente'; boton.setAttribute('role', 'option');
                boton.innerHTML = `<strong>${escapar(p.nombre)}</strong><small>${datosCortos(p.documento, p.edad, sexo(p))}</small>`;
                boton.addEventListener('click', () => elegir(p));
                return boton;
            }));
            const inactivo = persona?.fuente === 'sistema', delPadron = persona?.fuente === 'padron';
            if (delPadron) {
                const boton = document.createElement('button'), nueva = { documento: persona.cedula, nombre: persona.nombre, edad: persona.edad, fecha_nacimiento: persona.fecha_nacimiento, es_femenino: persona.sexo === 'F' ? 1 : 0 };
                const completa = persona.nombre && persona.fecha_nacimiento && persona.sexo && persona.origen === 'principal';
                boton.type = 'button'; boton.className = 'opcion-paciente'; boton.setAttribute('role', 'option');
                boton.innerHTML = `<strong>${escapar(persona.nombre || 'Sin nombre')}</strong><small>${datosCortos(persona.cedula, persona.edad, completa ? sexo(nueva) : 'faltan datos', true)}</small>`;
                // Si al padrón le falta algún dato, se completa en la ventana del paciente.
                boton.addEventListener('click', () => completa ? elegir(nueva) : abrirPaciente({ rapido: true, inicial: { documento: persona.cedula }, alGuardar: p => elegir(p) }));
                opciones.appendChild(boton);
            }
            const aviso = falla || (inactivo ? `${persona.nombre} está registrado, pero desactivado. Debe activarse desde Pacientes.` : !pacientes.length && !delPadron ? 'No se encontraron pacientes.' : '');
            if (aviso) opciones.insertAdjacentHTML('beforeend', `<p class="help-text">${escapar(aviso)}</p>`);
            if (puedeCrear && !falla && !inactivo && !delPadron && !pacientes.some(p => cedula && String(p.documento).replace(/\D/g, '') === cedula)) {
                const nuevo = document.createElement('button');
                nuevo.type = 'button'; nuevo.className = 'opcion-paciente nueva'; nuevo.textContent = '+ Crear un paciente nuevo';
                nuevo.addEventListener('click', () => {
                    abrirPaciente({ rapido: true, inicial: esDocumento ? { documento: cedula } : { nombre: texto.toLocaleUpperCase('es') }, alGuardar: p => elegir(p) });
                });
                opciones.appendChild(nuevo);
            }
            opciones.hidden = false;
        };
        buscador.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(buscar, 300); });
        buscador.addEventListener('keydown', evento => { if (evento.key === 'Enter') { evento.preventDefault(); clearTimeout(espera); buscar(); } });
        return { elegir, enfocar: () => buscador.focus(), get valor() { return valor; } };
    }

    /* ---------- Agendamiento ---------- */

    const SIN_ASIGNAR = 'Sin asignar: lo toma quien lo atienda';
    let ventanaAgenda = null, trabajoAgenda = null, pacienteAgenda = null;
    const TEXTOS_AGENDA = {
        crear: ['Nuevo agendamiento', 'Registrar agendamiento', 'Guardar'],
        editar: ['Agendamiento', 'Editar agendamiento', 'Guardar'],
        reagendar: ['Agendamiento', 'Reagendar', 'Reagendar']
    };

    /**
     * modo: crear | editar | reagendar. paciente llega preseleccionado desde Pacientes;
     * fecha, hora y profesional, desde el calendario.
     */
    async function abrirAgendamiento({ modo = 'crear', paciente = null, agendamiento = null, fecha: dia = '', hora = '', profesional = '', alGuardar = () => {} } = {}) {
        ventanaAgenda ??= crearVentanaAgenda();
        const { refs } = ventanaAgenda;
        let datos;
        try { [datos] = await Promise.all([catalogos(), cargarPaises()]); }
        catch (error) { Salus.toast(error.message, 'error'); return; }
        trabajoAgenda = { modo, agendamiento, alGuardar };
        const a = agendamiento;
        [refs.antetitulo.textContent, refs.titulo.textContent, refs.guardar.textContent] = TEXTOS_AGENDA[modo];
        refs.entrada.hidden = modo !== 'crear' || !permisos['agendamientos.entrada'];
        llenarProfesionales(refs.id_profesional, datos);
        // Quien ya no atiende sigue figurando en su agendamiento, para poder pasarlo a otro.
        if (a?.id_profesional && !datos.profesionales.some(p => Number(p.id_profesional) === Number(a.id_profesional))) refs.id_profesional.add(new Option(`${a.profesional} (ya no atiende)`, a.id_profesional));
        if (!datos.solo_propios) refs.id_profesional.value = a ? a.id_profesional ?? '' : Number(profesional) || '';
        refs.fecha.min = datos.hoy;
        refs.fecha.value = modo === 'editar' ? a.fecha : (dia || datos.hoy) < datos.hoy ? datos.hoy : (dia || datos.hoy);
        refs.fecha.disabled = modo === 'editar';
        refs.hora.value = a?.hora ?? hora;
        refs.duracion_min.value = a?.duracion_min ?? datos.duracion;
        refs.observaciones.value = a?.observaciones ?? '';
        refs.nota.textContent = modo === 'editar' ? 'Para cambiar el día use Reagendar.'
            : modo === 'reagendar' ? `El agendamiento del ${fecha(a.fecha)} a las ${a.hora} quedará cancelado y se creará uno nuevo, pendiente.` : '';
        refs.nota.hidden = !refs.nota.textContent;
        pacienteAgenda.elegir(a ? { id_paciente: a.id_paciente, nombre: a.paciente, documento: a.documento, edad: a.edad, es_femenino: a.es_femenino, telefono: a.telefono } : paciente, Boolean(a || paciente));
        const antes = leerAgenda();
        ventanaAgenda.hayCambios = () => JSON.stringify(leerAgenda()) !== JSON.stringify(antes);
        ventanaAgenda.abrir();
        if (!a && !paciente && !esMovil()) pacienteAgenda.enfocar();
    }
    function crearVentanaAgenda() {
        const ventana = crearVentana({
            cuerpo: `<p class="notice" data-ref="nota" hidden></p><div data-ref="paciente"></div>
                <div class="field-grid compacta">
                    ${campo('fecha', 'Fecha *', '<input type="date" required title="Indique una fecha de hoy en adelante.">')}
                    ${campo('hora', 'Hora *', '<input type="time" required>')}
                    ${campoTelefono('Celular *', 'full')}
                    ${campo('id_profesional', 'Profesional', '<select></select>')}
                    ${campo('duracion_min', 'Duración (minutos) *', '<input type="number" min="5" max="480" step="5" required inputmode="numeric" title="La duración debe ser de 5 a 480 minutos, de 5 en 5.">')}
                    ${campo('observaciones', 'Observaciones', '<textarea maxlength="500" rows="2"></textarea>', '', 'full')}
                </div>`,
            pie: `${botonCancelar}<button type="button" class="btn-secondary" data-ref="entrada" title="El paciente ya está en la clínica: registra su llegada ahora">${textoEntrada}</button><button type="submit" data-ref="guardar">Guardar</button>`,
            alEnviar: guardarAgenda
        });
        ventana.refs.telefono.required = true;
        pacienteAgenda = selectorPaciente(ventana.refs.paciente, paciente => {
            // El celular ya escrito no se pierde al crear al paciente.
            const { agendamiento } = trabajoAgenda || {};
            if (paciente?.telefono || !paciente) ponerTelefono(ventana.refs.telefono, paciente?.telefono, agendamiento ? () => mensajeAgendamiento(agendamiento) : saludo);
        });
        ventana.refs.entrada.addEventListener('click', () => ventana.ocupar(entradaDesdeAgenda));
        return ventana;
    }
    const leerAgenda = () => ({
        id_paciente: pacienteAgenda.valor?.id_paciente ?? '', documento: pacienteAgenda.valor?.documento ?? '', telefono: leerTelefono(ventanaAgenda.refs.telefono),
        ...Object.fromEntries(['id_profesional', 'fecha', 'hora', 'duracion_min', 'observaciones'].map(c => [c, ventanaAgenda.refs[c].value.trim()]))
    });
    /** Exige paciente y celular. Si vino del padrón, primero lo crea. */
    async function asegurarPaciente() {
        const { valor } = pacienteAgenda, telefono = leerTelefono(ventanaAgenda.refs.telefono);
        if (!valor) { pacienteAgenda.enfocar(); throw new Error('Seleccione el paciente.'); }
        if (!telefono) { ventanaAgenda.refs.telefono.focus(); throw new Error('Complete «Celular».'); }
        const falla = revisarTelefono(ventanaAgenda.refs.telefono);
        if (falla) { ventanaAgenda.refs.telefono.focus(); throw new Error(falla); }
        if (valor.id_paciente) return;
        const { documento, nombre, fecha_nacimiento, es_femenino } = valor;
        const { paciente } = await pedir('backend/pacientesDAO.php?q=guardar', { documento, nombre, fecha_nacimiento, es_femenino, telefono });
        pacienteAgenda.elegir(paciente);
    }
    /** El paciente ya está en la clínica. Si hoy tiene un turno, se pregunta si vino por ese. */
    async function entradaDesdeAgenda() {
        const { alGuardar } = trabajoAgenda, { refs } = ventanaAgenda;
        if (pacienteAgenda.valor && refs.fecha.value !== refs.fecha.min && !confirm('La entrada se registra con la fecha y la hora de ahora, no con las del formulario. ¿Continuar?')) return;
        await asegurarPaciente();
        const { id_paciente, telefono, id_profesional, observaciones } = leerAgenda(), paciente = pacienteAgenda.valor;
        const { agendamientos } = await pedir(`backend/agendamientosDAO.php?q=hoy&id_paciente=${Number(id_paciente)}`);
        if (agendamientos.length) {
            ventanaAgenda.cerrar();
            await abrirEntrada({ paciente, profesional: id_profesional, observaciones, telefono, alGuardar });
            return;
        }
        const respuesta = await pedir('backend/agendamientosDAO.php?q=entrada', { id_paciente, id_profesional, observaciones, telefono });
        avisarEntrada(respuesta.agendamiento);
        ventanaAgenda.cerrar();
        alGuardar(respuesta.agendamiento);
    }
    async function guardarAgenda() {
        const { modo, agendamiento, alGuardar } = trabajoAgenda;
        await asegurarPaciente();
        const datos = leerAgenda();
        const enviar = extra => pedir(`backend/agendamientosDAO.php?q=${modo}`, {
            ...datos, ...extra, ...(agendamiento ? { id_agendamiento: agendamiento.id_agendamiento, version: agendamiento.version } : {})
        });
        let respuesta;
        try { respuesta = await enviar(); }
        catch (error) {
            if (error.datos?.codigo !== 'SUPERPOSICION') throw error;
            if (!confirm(`${error.message}\n\n¿Agendar igual en ese horario?`)) return;
            respuesta = await enviar({ permitir_superposicion: 1 });
        }
        Salus.toast({ crear: 'Agendamiento registrado.', editar: 'Agendamiento actualizado.', reagendar: 'Consulta reagendada.' }[modo]);
        ventanaAgenda.cerrar();
        alGuardar(respuesta.agendamiento);
    }

    /* ---------- Entrada ---------- */

    let ventanaEntrada = null, trabajoEntrada = null;
    /** Registra la llegada del paciente, con o sin agendamiento previo. */
    async function abrirEntrada({ paciente, idAgendamiento = 0, profesional = '', observaciones = '', telefono = null, alGuardar = () => {} }) {
        ventanaEntrada ??= crearVentana({
            antetitulo: 'Registrar entrada',
            cuerpo: `<div data-ref="previos"></div>${campo('id_profesional', 'Profesional que lo atenderá', '<select></select>')}
                ${campo('observaciones', 'Observaciones', '<textarea maxlength="500" rows="2"></textarea>')}
                <p class="help-text" data-ref="ayuda"></p>`,
            pie: `${botonCancelar}<button type="submit">Registrar entrada</button>`,
            alEnviar: guardarEntrada
        });
        const { refs } = ventanaEntrada;
        let datos, previos;
        try {
            [datos, { agendamientos: previos }] = await Promise.all([catalogos(), pedir(`backend/agendamientosDAO.php?q=hoy&id_paciente=${Number(paciente.id_paciente)}`)]);
        } catch (error) { Salus.toast(error.message, 'error'); return; }
        const usables = previos.filter(a => !a.llegada && ['PENDIENTE', 'CONFIRMADO'].includes(a.estado_codigo));
        const llegados = previos.filter(a => a.llegada);
        trabajoEntrada = { paciente, alGuardar, usables, telefono };
        refs.titulo.textContent = paciente.nombre;
        refs.observaciones.value = observaciones;
        llenarProfesionales(refs.id_profesional, datos);
        if (!datos.solo_propios) refs.id_profesional.value = Number(profesional) || '';
        refs.ayuda.textContent = datos.solo_propios ? 'El paciente aparecerá en su Consultorio.'
            : 'El paciente aparecerá en el Consultorio del profesional. Sin asignar, aparece en el de todos y queda a cargo de quien lo atienda.';
        refs.previos.innerHTML = llegados.map(a => `<p class="notice">Ya registró su entrada a las ${escapar(a.llegada)} (${escapar(a.profesional)}, ${escapar(a.estado)}).</p>`).join('')
            + (usables.length ? `<fieldset class="opciones-entrada"><legend>Agendamientos de hoy</legend>${usables.map(a => `<label><input type="radio" name="agendamientoEntrada" value="${Number(a.id_agendamiento)}">
                <span><strong>Vino por su turno de las ${escapar(a.hora)}</strong><small>${escapar(a.profesional)} · ${escapar(a.estado)}${a.observaciones ? ` · ${escapar(a.observaciones)}` : ''}</small></span></label>`).join('')}
                ${datos.solo_propios ? '' : `<label><input type="radio" name="agendamientoEntrada" value="0"><span><strong>Vino por otra consulta</strong><small>${usables.length > 1 ? 'Los turnos quedan como están' : `El turno de las ${escapar(usables[0].hora)} queda ${escapar(usables[0].estado.toLowerCase())}`}</small></span></label>`}</fieldset>`
                : llegados.length ? '' : '<p class="notice">No tiene un agendamiento para hoy: se creará uno, ya confirmado.</p>');
        refs.previos.onchange = evento => {
            const a = usables.find(x => Number(x.id_agendamiento) === Number(evento.target.value));
            if (a && !datos.solo_propios) refs.id_profesional.value = a.id_profesional ?? '';
        };
        const primero = refs.previos.querySelector(`input[value="${Number(idAgendamiento)}"]`) || refs.previos.querySelector('input');
        if (primero) { primero.checked = true; refs.previos.onchange({ target: primero }); }
        ventanaEntrada.abrir();
    }
    const avisarEntrada = a => Salus.toast(a.id_profesional ? `Entrada registrada con ${a.profesional}.` : 'Entrada registrada, sin profesional asignado.');
    async function guardarEntrada() {
        const { refs } = ventanaEntrada, { paciente, alGuardar, usables, telefono } = trabajoEntrada;
        const elegido = refs.previos.querySelector('input:checked')?.value;
        // Con el mismo profesional sería el mismo turno: el servidor no crea otro.
        const mismo = elegido === '0' && usables.find(a => String(a.id_profesional ?? '') === refs.id_profesional.value);
        if (mismo) {
            refs.id_profesional.focus();
            throw new Error(`Elija qué profesional lo atenderá por la otra consulta: ${mismo.id_profesional ? `con ${mismo.profesional}` : 'sin asignar'} ya tiene el turno de las ${mismo.hora}.`);
        }
        const respuesta = await pedir('backend/agendamientosDAO.php?q=entrada', {
            id_paciente: paciente.id_paciente, id_agendamiento: elegido || 0,
            id_profesional: refs.id_profesional.value, observaciones: refs.observaciones.value.trim(), ...(telefono ? { telefono } : {})
        });
        avisarEntrada(respuesta.agendamiento);
        ventanaEntrada.cerrar();
        alGuardar(respuesta.agendamiento);
    }

    window.Consultorio = {
        hoy, permisos, sexo, foto, escapar, esMovil, pedir, uuid, fecha, fechaLarga, estado, catalogos, opcionesProfesionales, crearVentana, campo, botonCancelar,
        listaDatos, enlaceWhatsapp, mensajeAgendamiento, mayusculas, listaConBuscador, pedirTexto, confirmar, menu, imprimir, refrescar, abrirPaciente, verPaciente, abrirAgendamiento, abrirEntrada
    };
})();
