(function () {
    'use strict';
    const Salus = {
        csrf: document.documentElement.dataset.csrf || '',
        escape(value) {
            const node = document.createElement('div');
            node.textContent = value ?? '';
            return node.innerHTML;
        },
        form(extra = {}) {
            const data = new FormData();
            data.append('csrf_token', this.csrf);
            Object.entries(extra).forEach(([key, value]) => data.append(key, value));
            return data;
        },
        async json(url, options = {}) {
            const response = await fetch(url, options);
            let data;
            try { data = await response.json(); }
            catch (_) { throw new Error('El servidor devolvió una respuesta no válida.'); }
            // sinRedirigir: la pantalla tiene datos sin guardar y maneja ella misma la sesión vencida.
            if (response.status === 401 && !options.sinRedirigir) {
                location.href = 'login.php';
                throw new Error('La sesión expiró.');
            }
            if (!response.ok || data?.status === 'error') {
                // estado y datos permiten reaccionar al motivo (por ejemplo, datos.codigo).
                throw Object.assign(new Error(data?.mensaje || 'No se pudo completar la operación.'), { estado: response.status, datos: data || {} });
            }
            return data;
        },
        // "001 · NOMBRE" cuando el postulante tiene orden en su registro; si no, solo el nombre.
        ordenNombre(persona) {
            const orden = String(persona?.orden_dia ?? '').trim();
            const nombre = persona?.nombre ?? '';
            return orden ? `${orden} · ${nombre}` : nombre;
        },
        // Cédula con separador de miles para mostrar en pantalla ("5860649" -> "5.860.649").
        // Solo para tablas: los PDF siguen usando el valor original.
        cedula(valor) {
            const texto = String(valor ?? '').trim();
            return /^\d+$/.test(texto) ? texto.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : texto;
        },
        // Pantallas chicas: deja a la vista el buscador (primer campo) y agrega el botón
        // "Filtros (n)" y una etiqueta por cada filtro activo. En PC no se ven.
        filtrosMovil(campos, limpiar) {
            const grilla = campos[0]?.closest('.filtros-informe');
            if (!grilla) return () => {};
            const etiqueta = campo => grilla.querySelector(`label[for="${campo.id}"]`)?.textContent.trim() || '';
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'btn-secondary btn-filtros';
            boton.setAttribute('aria-expanded', 'false');
            boton.addEventListener('click', () => {
                boton.setAttribute('aria-expanded', String(grilla.classList.toggle('abierto')));
            });
            const activos = document.createElement('div');
            activos.className = 'filtros-activos';
            grilla.classList.add('filtros-movil');
            grilla.appendChild(boton);
            grilla.after(activos);

            const buscador = campos[0], textoPc = buscador.placeholder;
            const movil = window.matchMedia('(max-width: 820px)');
            const ajustarTexto = () => { buscador.placeholder = movil.matches ? (buscador.dataset.textoMovil || etiqueta(buscador)) : textoPc; };
            movil.addEventListener('change', ajustarTexto);
            ajustarTexto();

            return () => Salus.pintarFiltros({
                boton, activos, limpiar, buscador, campos: campos.slice(1), etiqueta
            });
        },
        // Actualiza "Filtros (n)" y las etiquetas de los filtros activos.
        pintarFiltros({ boton, activos, limpiar, buscador, campos, etiqueta }) {
            const valorVisible = campo => {
                if (campo.tagName === 'SELECT') {
                    const opcion = campo.selectedOptions[0];
                    return opcion?.dataset.corto || opcion?.textContent.trim() || '';
                }
                if (campo.type !== 'date') return campo.value;
                // El valor inicial de la fecha es el día actual.
                return campo.value === campo.defaultValue ? 'Hoy' : campo.value.split('-').reverse().join('/');
            };
            const usados = campos.filter(campo => campo.value);
            boton.textContent = usados.length ? `Filtros (${usados.length})` : 'Filtros';
            activos.replaceChildren(...usados.map(campo => {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'filtro-activo';
                item.textContent = `${valorVisible(campo)} ×`;
                item.setAttribute('aria-label', `Quitar filtro ${etiqueta(campo)}: ${valorVisible(campo)}`);
                item.addEventListener('click', () => {
                    campo.value = '';
                    campo.dispatchEvent(new Event('change', { bubbles: true }));
                });
                return item;
            }));
            activos.hidden = !usados.length && !buscador.value;
            const todos = document.createElement('button');
            todos.type = 'button';
            todos.className = 'filtro-ver-todos';
            todos.textContent = 'Ver todos';
            todos.addEventListener('click', limpiar);
            activos.appendChild(todos);
        },
        // Páginas con los filtros repartidos (Postulantes, Pacientes): en pantallas chicas los
        // reúne en un panel debajo del buscador y en PC los devuelve a su lugar.
        filtrosPagina({ buscador, grupos, campos, limpiar }) {
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'btn-secondary btn-filtros';
            const panel = document.createElement('div');
            panel.className = 'panel-filtros';
            const activos = document.createElement('div');
            activos.className = 'filtros-activos';
            buscador.after(boton);
            buscador.closest('.page-header').after(panel, activos);
            const alternar = abierto => {
                panel.classList.toggle('abierto', abierto);
                boton.setAttribute('aria-expanded', String(abierto));
            };
            alternar(false);
            boton.addEventListener('click', () => alternar(!panel.classList.contains('abierto')));

            const lugares = grupos.map(grupo => {
                const marca = document.createComment('filtros');
                grupo.before(marca);
                return marca;
            });
            const movil = window.matchMedia('(max-width: 820px)'), textoPc = buscador.placeholder;
            const ubicar = () => {
                grupos.forEach((grupo, i) => movil.matches ? panel.appendChild(grupo) : lugares[i].after(grupo));
                buscador.placeholder = movil.matches ? (buscador.dataset.textoMovil || textoPc) : textoPc;
            };
            movil.addEventListener('change', ubicar);
            ubicar();
            const etiqueta = campo => document.querySelector(`label[for="${campo.id}"]`)?.textContent.trim() || '';
            return {
                abrir: () => alternar(true),
                pintar: () => Salus.pintarFiltros({ boton, activos, limpiar, buscador, campos, etiqueta })
            };
        },
        // En pantallas chicas el formulario queda oculto detrás de un botón "+ Nuevo".
        // Al cerrar vuelve al punto de la lista donde estaba la persona. Sin texto no hay
        // botón: quien no puede editar solo ve la lista.
        formularioMovil(seccion, texto, alAbrir = () => {}) {
            const boton = document.createElement('button');
            const movil = window.matchMedia('(max-width: 820px)');
            let posicion = 0;
            boton.type = 'button';
            boton.className = 'btn-nuevo';
            boton.textContent = texto;
            boton.hidden = !texto;
            seccion.classList.add('formulario-movil');
            seccion.before(boton);
            const panel = {
                abrir() {
                    if (!seccion.classList.contains('abierto')) posicion = window.scrollY;
                    seccion.classList.add('abierto');
                    boton.hidden = true;
                    if (movil.matches) seccion.scrollIntoView({ block: 'start' });
                },
                cerrar() {
                    if (!seccion.classList.contains('abierto')) return;
                    seccion.classList.remove('abierto');
                    boton.hidden = !texto;
                    if (movil.matches) window.scrollTo(0, posicion);
                }
            };
            boton.addEventListener('click', () => { panel.abrir(); alAbrir(); });
            return panel;
        },
        // Copia el título de cada columna en sus celdas para que app.css pueda mostrar
        // las filas como tarjetas. Se repite sola cuando la tabla se vuelve a cargar.
        tablaMovil(tabla) {
            const etiquetar = () => {
                const columnas = [...tabla.querySelectorAll('thead th')];
                const marcada = columnas.findIndex(th => 'principal' in th.dataset);
                const principal = marcada >= 0 ? marcada : columnas.findIndex(th => !th.querySelector('input'));
                [...tabla.tBodies].forEach(cuerpo => [...cuerpo.rows].forEach(fila => {
                    if (fila.cells.length !== columnas.length) return;
                    [...fila.cells].forEach((celda, i) => {
                        const titulo = columnas[i].dataset.etiqueta || columnas[i].textContent.trim();
                        if (columnas[i].querySelector('input')) celda.classList.add('celda-check');
                        else if (i === principal) celda.classList.add('celda-principal');
                        else if (!titulo || titulo === 'Acciones') celda.classList.add('celda-acciones');
                        else celda.dataset.etiqueta = titulo;
                        celda.classList.toggle('celda-ancha', 'ancho' in columnas[i].dataset);
                    });
                }));
            };
            etiquetar();
            [...tabla.tBodies].forEach(cuerpo => new MutationObserver(etiquetar).observe(cuerpo, { childList: true }));
        },
        // Ordena una lista por columna. Cada <th data-orden="campo"> pasa a ser un botón; en
        // celular, donde no hay encabezado, se elige en la lista "Ordenar por". Devuelve la
        // función que ordena los datos antes de pintarlos. Los vacíos quedan al final.
        ordenarTabla(tabla, repintar, inicial) {
            const columnas = [...tabla.querySelectorAll('th[data-orden]')];
            const comparar = new Intl.Collator('es', { numeric: true, sensitivity: 'base' }).compare;
            let campo = inicial, sentido = 1;
            const caja = document.createElement('div');
            caja.className = 'campo orden-movil';
            caja.innerHTML = `<label>Ordenar por</label><select aria-label="Ordenar por">${columnas.map(th =>
                [1, -1].map(s => `<option value="${th.dataset.orden}|${s}">${Salus.escape(th.textContent.trim())} ${s === 1 ? '↑' : '↓'}</option>`).join('')).join('')}</select>`;
            const lista = caja.querySelector('select');
            const marcar = () => {
                columnas.forEach(th => th.setAttribute('aria-sort', th.dataset.orden !== campo ? 'none' : sentido === 1 ? 'ascending' : 'descending'));
                lista.value = `${campo}|${sentido}`;
            };
            lista.addEventListener('change', () => {
                const [c, s] = lista.value.split('|');
                campo = c; sentido = Number(s); marcar(); repintar();
            });
            columnas.forEach(th => {
                const boton = document.createElement('button');
                boton.type = 'button'; boton.className = 'th-orden'; boton.textContent = th.textContent.trim();
                boton.addEventListener('click', () => {
                    sentido = campo === th.dataset.orden ? -sentido : 1;
                    campo = th.dataset.orden; marcar(); repintar();
                });
                th.replaceChildren(boton);
            });
            tabla.closest('.table-wrap').before(caja);
            marcar();
            return datos => [...datos].sort((a, b) => {
                const x = String(a[campo] ?? ''), y = String(b[campo] ?? '');
                return !x || !y ? Number(!x) - Number(!y) : comparar(x, y) * sentido;
            });
        },
        // Reúne varias opciones de impresión en un botón desplegable (solo pantallas chicas).
        menuImpresion(caja) {
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'menu-impresion-boton';
            boton.textContent = `${caja.dataset.menuImpresion} ▾`;
            const alternar = abierto => {
                caja.classList.toggle('abierto', abierto);
                boton.setAttribute('aria-expanded', String(abierto));
            };
            boton.addEventListener('click', () => alternar(!caja.classList.contains('abierto')));
            caja.addEventListener('click', evento => { if (evento.target.closest('button') && evento.target !== boton) alternar(false); });
            caja.classList.add('menu-impresion', 'con-menu');
            caja.prepend(boton);
            alternar(false);
        },
        // Filtros que se aplican solos al cambiar: el texto espera una breve pausa al
        // escribir; selects y fechas buscan al instante. El botón [data-ver-todos]
        // de la misma tarjeta limpia todos los filtros y muestra todo.
        filtrosAutomaticos(campos, buscar) {
            let espera = null;
            const limpiar = () => {
                campos.forEach(campo => { campo.value = ''; });
                ejecutar();
            };
            const pintarActivos = Salus.filtrosMovil(campos, limpiar);
            const ejecutar = () => { clearTimeout(espera); pintarActivos(); buscar(); };
            pintarActivos();
            campos.forEach(campo => {
                if (campo.tagName === 'SELECT' || campo.type === 'date') {
                    campo.addEventListener('change', ejecutar);
                } else {
                    campo.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(ejecutar, 350); });
                    campo.addEventListener('keydown', evento => { if (evento.key === 'Enter') { evento.preventDefault(); ejecutar(); } });
                }
            });
            campos[0]?.closest('section, .card')?.querySelector('[data-ver-todos]')?.addEventListener('click', limpiar);
        },
        // Deja los postulantes cuya escuela tiene informe y avisa cuáles quedan afuera.
        conInformeDeEscuela(postulantes, escuelas) {
            if (!postulantes.length) Salus.toast('No hay postulantes para imprimir.', 'error');
            const escuelaDe = postulante => String(postulante.escuela ?? '').trim().toUpperCase();
            const afuera = postulantes.filter(postulante => !escuelas.includes(escuelaDe(postulante)));
            if (afuera.length) {
                const motivos = [...new Set(afuera.map(postulante => escuelaDe(postulante) || 'sin escuela'))].join(', ');
                Salus.toast(`${afuera.length} postulante(s) sin imprimir: no hay informe para ${motivos}.`, 'warn');
            }
            return postulantes.filter(postulante => !afuera.includes(postulante));
        },
        toast(message, type = 'ok') {
            let region = document.querySelector('.toast-region');
            if (!region) {
                region = document.createElement('div');
                region.className = 'toast-region';
                document.body.appendChild(region);
            }
            const item = document.createElement('div');
            // type: 'ok' (verde), 'warn' (amarillo, se queda un poco más) o 'error' (rojo)
            item.className = `toast ${type === 'error' ? 'error' : type === 'warn' ? 'warn' : ''}`;
            item.textContent = message;
            region.appendChild(item);
            setTimeout(() => item.remove(), type === 'ok' ? 3500 : 6000);
        }
    };
    window.Salus = Salus;
    window.escaparHtml = Salus.escape;
    window.formatoGrupoSanguineo = function (texto) {
        const valor = String(texto || '').toUpperCase().trim();
        const grupo = valor.startsWith('AB') ? 'AB' : ['A', 'B', 'O'].find(x => valor.startsWith(x)) || '';
        const signo = valor.includes('POSITIVO') ? '+' : valor.includes('NEGATIVO') ? '-' : '';
        return grupo + signo;
    };

    function iniciarApp() {
        Salus.csrf = document.documentElement.dataset.csrf || Salus.csrf;
        document.addEventListener('input', event => {
            const campo = event.target.closest?.('[data-uppercase]');
            if (!campo || typeof campo.value !== 'string') return;
            const inicio = campo.selectionStart;
            const fin = campo.selectionEnd;
            const mayusculas = campo.value.toLocaleUpperCase('es');
            if (campo.value === mayusculas) return;
            campo.value = mayusculas;
            if (inicio !== null && fin !== null && typeof campo.setSelectionRange === 'function') {
                campo.setSelectionRange(inicio, fin);
            }
        });
        document.addEventListener('change', event => {
            const control = event.target.closest?.('[data-password-toggle]');
            if (!control) return;
            document.querySelectorAll(control.dataset.passwordToggle).forEach(campo => {
                if (campo.matches('[data-password-field]')) {
                    campo.type = control.checked ? 'text' : 'password';
                }
            });
        });
        document.addEventListener('reset', event => {
            setTimeout(() => {
                event.target.querySelectorAll?.('[data-password-field]').forEach(campo => { campo.type = 'password'; });
            }, 0);
        });
        document.querySelectorAll('.tabla-movil').forEach(tabla => Salus.tablaMovil(tabla));
        document.querySelectorAll('[data-menu-impresion]').forEach(caja => Salus.menuImpresion(caja));
        document.querySelectorAll('[data-sidebar-toggle]').forEach(button => {
            button.addEventListener('click', () => document.body.classList.toggle('sidebar-open'));
        });
        document.querySelector('.sidebar-backdrop')?.addEventListener('click', () => document.body.classList.remove('sidebar-open'));
        document.querySelector('[data-theme-toggle]')?.addEventListener('click', async () => {
            try {
                await Salus.json('backend/usuariosDAO.php?q=cambiar_fuente', { method: 'POST', body: Salus.form() });
                document.body.classList.toggle('theme-dark');
            } catch (error) { Salus.toast(error.message, 'error'); }
        });
        document.querySelector('[data-logout]')?.addEventListener('click', async () => {
            try {
                await Salus.json('backend/usuariosDAO.php?q=logout', { method: 'POST', body: Salus.form() });
            } catch (_) { /* La sesión local se abandona igualmente. */ }
            location.href = 'login.php';
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciarApp);
    else iniciarApp();
})();
