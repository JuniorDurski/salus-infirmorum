# salus-infirmorum
sistema de administracion clinica

## Base de datos

El esquema se gestiona con migraciones versionadas. En XAMPP para Windows:

```powershell
C:\xampp\php\php.exe db\migrar.php info
C:\xampp\php\php.exe db\migrar.php migrate
```

La configuración y la convención de versiones están documentadas en
[`db/README.md`](db/README.md).

Después de aplicar las migraciones, el acceso inicial es con el usuario
`admin`. La contraseña inicial es temporal y el sistema obliga a cambiarla antes
de habilitar el resto de los módulos.

La navegación se administra desde **Seguridad > Menús**. Cada padre o hijo crea
su permiso `menu.<ruta>` y puede limitarse por rol, desactivarse o declararse
visible para todos los usuarios autenticados.

Los catálogos de universidades y títulos profesionales se administran desde
**Referenciales**. La migración V9 incorpora países, prefijos telefónicos y la
nómina de universidades paraguayas.

## Rótulos de postulantes

La migración `V24` incorpora **POSTULANTES > IMPRIMIR RÓTULO**. La pantalla
permite filtrar por escuela, fecha de alta, nombre o cédula y generar un PDF
con un postulante, una selección de cualquier cantidad o todos los resultados.
Cada rótulo se imprime como un rectángulo horizontal de borde grueso, con texto
Arial centrado y la cédula separada por puntos de miles. Los formatos se declaran
en `backend/rotulos_service.php`: ACADEPOL imprime nombre y cédula; LICEMIL agrega
el código del postulante en la línea superior, mostrando solamente la parte
anterior al primer guion. La pantalla crea automáticamente
un botón identificado por cada formato disponible. Al pulsarlo imprime las filas
marcadas y, cuando no hay ninguna selección, imprime toda la tabla filtrada.

El formato **Rótulo DISERSANFA** reproduce el Word en hoja Carta con rótulos
de 199,85 × 87,84 mm, borde de 6 pt y Times New Roman negrita de 28 pt. Imprime
el código manual arriba (o **SIN CODIGO** si está vacío), seguido del nombre y la cédula, para uno, varios o
todos los postulantes seleccionados.

## Pacientes y postulantes

La migración `V25` reactiva **PACIENTES** como módulo permanente en
`pacientes.php` y asigna al módulo estacional **POSTULANTES** su propia ruta
`postulantes.php`. Ambas pantallas comparten los registros y el backend clínico,
pero son archivos completos e independientes para permitir que sus acciones
evolucionen por separado. Desde `V60`, `pacientes.php` pertenece a **CONSULTORIO**. También normaliza `informe_lab.php` y
`estudios_postulantes.php`.

La migración `V26` deja **ESTUDIOS** exclusivamente dentro de POSTULANTES,
inmediatamente debajo de ESCUELAS, y ordena todos los submódulos del área.

## Consultorio

Las migraciones `V59` a `V61` agregan el menú **CONSULTORIO**, con **PACIENTES** (que pasa a
este menú), **AGENDAMIENTO** y **CONSULTORIO**, y en REFERENCIALES las especialidades, los
estados de agendamiento y las plantillas de certificados.

1. **Pacientes:** datos, foto (opcional), historial médico, registro de entrada y de agendamiento.
2. **Agendamiento:** calendario por mes, semana y día. Un paciente entra al consultorio cuando su
   agendamiento de hoy está Confirmado. La cédula y el celular son obligatorios para agendar; el
   celular se guarda con prefijo internacional (`+595981123456`) en los datos del paciente.
3. **Consultorio:** cada profesional ve sus pacientes del día, los atiende de a uno y carga la
   ficha médica, los certificados y las recetas. Al finalizar, los documentos quedan cerrados;
   una corrección posterior es una rectificación con motivo que conserva la versión original.

Un agendamiento o una entrada pueden quedar **sin profesional asignado** (`V62`). Aparecen en el
Consultorio de todos los profesionales y quedan a cargo del primero que toca Atender.

Antes de usarlo:

- Cada profesional carga su título, especialidad y **número de registro** en **MI PERFIL**. Sin el
  registro puede atender, pero no emitir certificados ni recetas.
- En **SEGURIDAD > ROLES** se revisa quién tiene los permisos nuevos (ver `db/README.md`).

Un paciente cargado en CONSULTORIO no aparece en POSTULANTES hasta que se lo registra allí.

## Arreadores y pagos

La migración `V27` estandariza los arreadores dentro de POSTULANTES y agrega
convenios anuales por escuela, precios, comisiones, métodos de pago, abonos
parciales y saldos. La migración `V28` separa la configuración en
`arreadores.php`, permite tarifas diferentes para hombres y mujeres y convierte
el importe de la clínica en un dato manual. `postulantes.php` conserva la lista,
las asignaciones y los pagos; `pacientes.php` no se modifica.

La comisión del arreador y lo que queda para la clínica se pueden editar aunque el
convenio ya tenga pagos; el cobro a hombres y mujeres no, porque define el saldo de
los postulantes. La migración `V70` permite cobros
en 0 y agrega a cada escuela sin convenio PARTICULAR uno del año en curso, con
orden de inicio 100 e importes en 0 para completar desde la pantalla.

Un convenio sigue vigente, aunque cambie el año, hasta que se lo finaliza en
`arreadores.php`. Mientras tanto se puede usar para registrar postulantes; si conviven
el del año anterior y el nuevo, la lista muestra el año de cada uno. Finalizado no recibe
postulantes ni se puede editar, pero los saldos pendientes se siguen cobrando y se puede
reabrir. No puede haber dos convenios del mismo arreador, escuela y año. Un postulante
puede volver a registrarse otro año en un convenio distinto.

La escuela y el convenio de cobro se conservan en el navegador hasta borrar la
selección. Después de guardar o localizar un postulante se pueden preparar uno
o varios medios de pago; la asignación y todos los pagos se registran juntos en
una única transacción. Los listados de postulantes se exportan a Excel o PDF en
versión básica, con comisión de gestión o con ganancia de la clínica, incluyendo
el logo institucional.

## Recibos de postulantes

La migración `V54` incorpora **POSTULANTES > RECIBOS** (`recibos.php`), debajo
de POSTULANTES. Cada cobro (los pagos de una inscripción registrados en el mismo
momento, aunque usen varios métodos) genera un recibo con numeración correlativa
única. Los pagos cargados desde POSTULANTES reciben su número la primera vez que
se imprimen; los registrados desde RECIBOS lo reciben al guardarse. El total, los
pagos anteriores y el saldo se calculan siempre desde `postulantes_pago`, por lo
que el historial muestra cada abono parcial hasta cancelar la deuda.

La descripción se elige desde un select de plantillas
(`postulantes_recibo_descripcion`) y admite los comodines `{ESCUELA}` y
`{ARREADOR}`; la predeterminada es `ESTUDIOS MEDICOS - {ESCUELA} - {ARREADOR}`.
Desde la misma pantalla se pueden crear, predeterminar o quitar plantillas. El
texto resuelto se guarda en el recibo al imprimirlo.

El PDF (`reportes/recibos.php`) usa hoja oficio de 215,9 × 330 mm con 4 recibos por página y línea
de corte, para uno, varios o todos los postulantes filtrados. Cada recibo
distingue la fecha de impresión, la fecha del estudio médico y la fecha de pago.
Al pie lleva "Firma autorizada - {usuario que lo emitió} - {id de quien imprime}"
y un código de control (`recibosCodigoControl` / `recibosDecodificarControl` en
`backend/recibos_service.php`) con ids, fechas, importes y un verificador que
detecta si el código fue alterado.
Registrar cobros requiere el permiso `pacientes.editar`; imprimir, el permiso
`reportes.recibos.imprimir`.

## Permisos de POSTULANTES e iconos

La migración `V34` renombra el área heredada `informes` a `postulantes`: los
permisos `menu.informes.*` pasan a `menu.postulantes.*` conservando su
`id_permiso`, por lo que los roles mantienen sus accesos. También reemplaza los
emojis del menú por claves de iconos minimalistas (SVG monocromo) definidos en
`backend/iconos.php`; un texto que no sea una clave conocida se muestra tal cual.

## Código del postulante

La migración `V37` mueve `pacientes.codigo` a `postulantes_arreador_postulante.codigo`,
al lado de `orden`: el código pertenece al registro del postulante en un convenio.
Si el postulante todavía no está registrado, el código del formulario se guarda
junto con el cobro que crea el registro. En los informes se imprime
`orden-código` (`036-A12`) cuando hay código cargado y `orden-id paciente`
(`036-58`) cuando no lo hay.

## Informes RX

**POSTULANTES > INFORME RX** elige el contenido por la escuela registrada del
postulante, tanto en impresión individual como en lotes con varias escuelas.
Las rutas se declaran en `backend/radiologia_catalogo.php`; todos los informes
comparten la plantilla `reportes/informe_rx.php` y los textos y estilos de
`reportes/rx_html.php`. Conservan el membrete, los datos del postulante, la hoja
legal y la firma; los hallazgos usan viñetas en negrita cursiva y los títulos de
los estudios están centrados.

| Escuela | Estudios RX |
|---|---|
| ISEPOL, ACADEPOL, COLEPOL, COMISOE, DIGETREN, DROGAS | Tórax PA y columna lumbar AP y lateral. |
| DISERGEMIL | Tórax PA y lateral, y columna lumbar AP y lateral. |
| LICEMIL | Tórax PA y lateral, y senos paranasales; sin columna lumbar. |
| ACADEMIL | Tórax PA y lateral, columna lumbo sacra AP/LAT y senos paranasales. |
| EMABEL | Tórax PA y lateral, columna lumbo sacra AP/LAT y senos paranasales. |
| DISERSANFA | Tórax PA y cráneo AP. |

## Informes odontológicos

La migración `V46` incorpora **POSTULANTES > INFORMES ODONTO**. El módulo
genera por separado el informe de radiografía panorámica y la ficha
odontológica, tanto individualmente como para todos los resultados filtrados.
La ficha conserva el odontograma del modelo de Word y propone resultados de
boca sana para caries, dientes a extraer, prótesis fija y otros. Los cuatro
campos se pueden personalizar por postulante; la impresión siempre marca
**APTO**. Ambos PDF usan el mismo membrete que los informes de ecografía y
completan automáticamente los datos del postulante.

## Informes oftalmológicos

La migración `V47` incorpora **POSTULANTES > INFORMES OJO**. Desde una sola
pantalla se puede imprimir, individualmente o en lote, la Certificación
Oftalmológica y el `INFORME DE AGUDEZA VISUAL`. El botón individual abre un
selector de documento y ambos PDF usan el membrete de los informes de ecografía
con los datos del postulante completados automáticamente. La certificación es la
misma de **POSTULANTES > CERTIFICADOS** y su texto se edita en esa sección.

La migración `V48` guarda en JSON todos los resultados editables de Oftalmología
y Odonto. Las presiones oculares iniciales se generan una sola vez con valores
aleatorios entre 12 y 18 mmHg y se conservan para las impresiones posteriores.
