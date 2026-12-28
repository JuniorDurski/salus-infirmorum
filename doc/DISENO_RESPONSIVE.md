# Guía de diseño responsive

Cómo deben verse y programarse las pantallas del sistema en celulares. Leer antes de crear o
modificar una pantalla, tabla, filtro o ventana emergente.

El código manda: si esta guía y el código no coinciden, revisar `assets/css/app.css` y
`assets/js/app.js`, y corregir la guía.

## 1. Reglas que no se rompen

1. **La PC no cambia.** Un arreglo para celular no mueve nada en 1024, 1280 ni 1440 px.
2. **Un solo punto de corte: `820px`.** En CSS, `@media (max-width: 820px)`; en JS,
   `window.matchMedia('(max-width: 820px)')`.
3. **Sin Bootstrap ni DataTables.** Bootstrap usa los mismos nombres que el sistema (`.btn`,
   `.card`, `.modal`, `.badge`) y rompería los estilos. Todo se resuelve con `app.css` y `app.js`.
4. **Nada se sale del ancho** a 360 px. Solo las tablas técnicas se deslizan de costado, y dentro
   de su propio recuadro.
5. **Los colores salen de las variables** (`--surface`, `--surface-2`, `--text`, `--muted`,
   `--border`, `--primary`, `--primary-soft`, `--danger`, `--warn-text`…). Así el modo oscuro
   (`body.theme-dark`) funciona solo. No escribir colores fijos ni inventar variables: una que no
   existe falla sin avisar.
6. **Tamaños:** botones de 44 px de alto como mínimo (40 px los `.btn-small` y los de la barra
   superior) y campos con letra de 16 px, porque con menos el iPhone hace zoom al tocarlos.
7. **Primero la lista, después el formulario.** En celular se entra a consultar, no a cargar.

## 2. Tablas: cada fila es una tarjeta

Agregar `tabla-movil` a la tabla, que debe estar directamente dentro de `.table-wrap`:

```html
<div class="table-wrap"><table class="data-table tabla-movil">
    <thead><tr>
        <th>Código</th>
        <th data-principal>Nombre</th>
        <th data-ancho>Descripción</th>
        <th>Estado</th>
        <th>Acciones</th>
    </tr></thead>
    <tbody id="tabla"></tbody>
</table></div>
```

`app.js` copia el título de cada columna en sus celdas, también cuando el `tbody` se vuelve a cargar.
Funciona igual con `data-table` o `tabla-seguridad`.

| En el `<th>` | Efecto en la tarjeta |
|---|---|
| `data-principal` | Es el título de la tarjeta. Sin esto, lo es la primera columna que no tenga casilla. |
| `data-ancho` | Ocupa todo el ancho. Para textos largos o varios botones. |
| `data-etiqueta="Texto"` | Muestra ese texto en lugar del título de la columna. |
| Vacío o `Acciones` | Los botones van abajo, a todo el ancho. |
| Con una casilla adentro | La casilla va arriba a la derecha. |

- Los botones de acción van en `<div class="table-actions">`. "Desactivar" y "Quitar" usan `btn-danger`.
- Las filas de "Cargando…" o "sin resultados" usan `<td colspan="N" class="empty-state">`.
- Cada fila debe tener tantas celdas como títulos; si no, queda sin etiquetas.
- Para que un dato aparezca antes, usar `order` en CSS dentro del corte de 820 px, no mover la columna.
- Un `tfoot` se muestra como un recuadro de totales al final.
- **Selección múltiple:** agregar `con-seleccion` a la tabla, `<label class="check-todos">` en el
  primer `<th>` y una `<div class="barra-seleccion" hidden>` con el botón de la acción. Ver `recibos.php`.
- Botones que no deben apilarse en PC: `table-actions acciones-juntas`. Textos cortos que no deben
  partirse (cédula, edad): `sin-corte` en la celda. Tabla de pocas columnas junto a un formulario:
  `tabla-compacta`, que le quita el ancho mínimo.
- **Muchas acciones por fila:** un solo botón que abre `Consultorio.menu(boton, opciones)`. Ver `pacientes.php`.
- **Ordenar por columna:** `data-orden="campo"` en cada `<th>` y
  `const ordenar = Salus.ordenarTabla(tabla, pintar, 'nombre')`; al pintar, usar `ordenar(datos)`. En
  celular aparece la lista "Ordenar por". Ver `usuarios.php`.
- **Tablas técnicas** (ergometría, `.ergo-tabla`): no se convierten en tarjetas. Llevan un
  `min-width` para que las celdas se lean y se deslizan dentro de `.table-wrap`.

## 3. Filtros

En celular quedan a la vista el buscador, el botón "Filtros (n)" y una etiqueta por cada filtro
activo ("Hoy ×") con "Ver todos". El resto se despliega.

**Filtros dentro de una grilla `.filtros-informe`** (informes, Recibos, Rótulos). El primer campo es el buscador:

```js
Salus.filtrosAutomaticos([txtBuscar, f_designacion, f_fecha], buscar);
```

**Filtros repartidos por la página** (Postulantes, Pacientes). El buscador va dentro de `.page-header`:

```js
const filtrosPagina = Salus.filtrosPagina({
    buscador: filtroPacientes,
    grupos: [grupoFecha],      // bloques que se mudan al panel en celular
    campos: [filtroFecha],     // campos que generan etiqueta
    limpiar: () => { /* vaciar los campos y volver a pintar */ }
});
```

Llamar a `filtrosPagina.pintar()` cada vez que se dibuja la tabla, y a `filtrosPagina.abrir()` si
falta elegir un filtro obligatorio.

- `data-texto-movil="Nombre, CI o código"`: texto corto para el buscador.
- `data-corto="…"` en un `<option>`: texto corto para la etiqueta. `Salus.escape` no escapa
  comillas; en atributos agregar `.replace(/"/g,'&quot;')`.
- Para que la fecha diga "Hoy", asignar también `defaultValue`.
- Con uno a tres filtros simples basta con dejarlos a la vista. Ver `arreadores.php`.

## 4. Formularios junto a una lista

En las pantallas con `.grid-2` o `.seguridad-grid`, el formulario queda detrás de un botón "+ Nuevo…":

```js
const formularioMovil = puedeEditar
    ? Salus.formularioMovil(panelTitulo, '+ Nuevo título', () => titulo.focus())
    : null;
```

- Al final de `editar()`: `formularioMovil?.abrir()`.
- Al principio de `limpiar()`: `formularioMovil?.cerrar()`. Vuelve al punto de la lista donde se estaba.
- Si el formulario existe aunque no se pueda editar, pasar `''` como texto: se oculta sin mostrar el botón.
- Al enfocar un campo después de abrir, usar `focus({preventScroll: true})` en celular.
- Al guardar, avisar con `Salus.toast()`: un mensaje dentro del formulario ya no se vería.
- Las grillas propias usan `minmax(0, 1fr)`, nunca `1fr` solo, porque `1fr` se estira con textos largos.

## 5. Botones agrupados

Varias opciones de impresión o exportación se juntan en un desplegable, solo en celular:

```html
<div class="acciones-impresion" data-menu-impresion="Imprimir todos">…botones…</div>
<div class="menu-exportar" data-menu-impresion="Exportar">…botones…</div>
```

`solo-pc` y `solo-movil` muestran un elemento en un solo tamaño.

**Encabezado de la página:** buscador, filtro y botones van en `<div class="acciones-pagina">` dentro
de `.page-header`, sin estilos en línea. En PC quedan siempre en una sola línea; si falta lugar se
angosta el buscador.

## 6. Ventanas emergentes

Usar siempre la misma estructura; el tamaño en celular sale solo:

```html
<dialog class="modal" id="modalEjemplo">
    <div class="modal-header"><div><h2>Título</h2></div>
        <button class="icon-button" type="button" onclick="modalEjemplo.close()" aria-label="Cerrar">×</button></div>
    <div class="modal-body">…</div>
    <div class="modal-footer">…botones…</div>
</dialog>
```

- El título y los botones quedan siempre a la vista; se desliza el contenido.
- Las tablas de adentro también llevan `tabla-movil`.
- No enfocar un campo al abrir en celular si hay un resumen para leer: el teclado lo tapa.
- Las grillas de dos o más columnas pasan a una, salvo los resúmenes de importes, que quedan en dos.
- **En las pantallas del consultorio** (`consultorio_scripts.php`), crear las ventanas con
  `Consultorio.crearVentana()`: arma esta misma estructura, bloquea los botones mientras guarda,
  muestra los errores y avisa si hay datos sin guardar. Los datos de solo lectura van con
  `Consultorio.listaDatos()`, en dos columnas en celular.
- **Botones de guardar:** dicen solo "Guardar". Si la ventana además registra el ingreso, ese botón va
  entre Cancelar y Guardar, y en celular dice "Ingreso" (`solo-pc` / `solo-movil`).
- **Ingreso y llegada:** `abrirEntrada({ paciente })` registra un ingreso, que es una consulta sin agendar
  y no toca los turnos del paciente; con `turno`, registra la llegada a ese turno.
- **Filtro en el encabezado:** `.campo-cabecera`; etiqueta y lista en una fila en PC, apiladas en celular.
- **Elegir un paciente:** `selectorPaciente()` busca en los pacientes y, si es una cédula que no está,
  en el padrón. No repetir la cédula en otro campo: figura en el recuadro del paciente elegido.
- **Celular:** usar `campoTelefono()` de `consultorio.js`: lista de prefijos (sale de `paises` y
  arranca en +595), número y botón de WhatsApp. Se guarda como `+595981123456`. El formato de cada país
  está en `paises.formato_celular` (sin el prefijo) y el ejemplo en `ejemplo_celular`; se valida igual
  en la pantalla y en el servidor (`exigirCelular()`).
  La lista cerrada muestra solo el prefijo; abierta, el prefijo y el país.
- **CI, nombre y sexo de un usuario:** `camposIdentidad()` de `identidad.js`. Busca la CI, completa nombre y
  sexo y bloquea el nombre (`input.bloqueado`). Ver `usuarios.php` y `perfil.php`.
- **WhatsApp:** un celular de solo lectura se muestra con `Consultorio.enlaceWhatsapp(telefono, texto)`
  dentro de `listaDatos()`. Sin texto, solo saluda; para un turno, `Consultorio.mensajeAgendamiento(a)`.
  El nombre de la clínica sale de `NOMBRE_EMPRESA`, en la tabla `configuraciones`.
- **Lista larga para elegir:** `Consultorio.listaConBuscador()` en lugar de un `<select>`: se escribe
  parte del nombre, sin importar los acentos, y también se maneja con el teclado. Ver la plantilla en
  "Nuevo certificado".
- **Textos clínicos en mayúsculas:** atributo `data-mayusculas`, que respeta unidades y símbolos
  ("500 mg", "pH"). Para nombres y otros datos se sigue usando `data-uppercase`.
- **Documentos del consultorio:** Ver, Editar e Imprimir están en la lista. Las ventanas de certificado
  y receta solo guardan; cada cambio conserva la versión anterior, que se elige en Ver.
- **Foto del paciente:** `Consultorio.foto(paciente)`, dentro de `.con-foto` si lleva texto al lado.

## 7. Calendario y pantalla completa

- **Calendario** (`agendamiento.php`): la semana empieza en domingo. En celular hay solo Mes y Día (la
  semana no entra) y se abre en el día. La fecha va en una línea con las flechas; Mes, Día y Filtros,
  en la siguiente. "Ir a la fecha" está dentro de Filtros. El mes muestra la cantidad de consultas
  por día y al tocar un día abre su vista diaria.
- **Color de los estados:** lo elige la clínica, así que solo tiñe un punto o un borde
  (`--color-estado`, con `Consultorio.estado()`); el texto usa siempre los colores del tema.
- **Pantalla completa** (`ficha_medica.php`): `$clasePagina = 'pantalla-completa'` antes de incluir
  `menu.php` oculta el menú y la barra superior. La página pone su propia barra fija con "Volver".

## 8. Textos

- Los textos largos se cortan entre líneas (`overflow-wrap: anywhere`).
- Los botones y las etiquetas de estado (`.badge`) no se parten: "Activo" nunca debe quedar "Act / ivo".
- La descripción debajo del título de la página se oculta en celular; no poner ahí nada indispensable.

## 9. Dónde va cada cosa

- **Estilos comunes:** en `app.css`, bloque "Celulares y tablets", antes de la regla final `[hidden]`.
- **Estilos de una sola pantalla:** en el `<style>` de esa página, dentro de `@media (max-width: 820px)`.
- **Comportamiento común:** en `app.js`, dentro de `Salus`. Antes de escribir algo nuevo, revisar si ya existe.
- **Fin de línea:** conservar el que tenga cada archivo (`app.js` e `informe_cardio.php` usan CRLF).
- No cambiar clases ni `id` que use el JavaScript de la página.

## 10. Qué revisar antes de terminar

- [ ] 360, 390 y 768 px: nada se sale del ancho, tampoco con filtros, formularios y ventanas abiertos.
- [ ] 1024, 1280 y 1440 px: igual que antes del cambio.
- [ ] Modo claro y modo oscuro.
- [ ] Nombres y escuelas largos, lista vacía y usuario sin permiso de edición.
- [ ] Editar, cancelar y guardar; quitar una etiqueta de filtro y "Ver todos".
- [ ] Consola del navegador sin errores.
- [ ] Probar con datos cargados: una tabla vacía no demuestra nada.

## 11. Pantallas de ejemplo

| Para hacer… | Mirar |
|---|---|
| Lista con formulario al costado | `titulos.php` |
| Lista con filtros repartidos y exportación | `postulantes.php`, `pacientes.php` |
| Lista con menú de acciones por fila | `pacientes.php` |
| Calendario | `agendamiento.php` |
| Formulario a pantalla completa con guardado automático | `ficha_medica.php` |
| Informe con filtros e impresión agrupada | `informe_ojo.php` |
| Selección múltiple con barra fija | `recibos.php` |
| Tarjetas con totales al pie | `atenciones.php` |
| Tabla técnica que se desliza | `informe_cardio.php` |
