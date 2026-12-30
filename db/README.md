# Base de datos

El esquema se administra mediante migraciones inmutables, inspiradas en Flyway.
La fuente de verdad está en `db/migraciones`; una migración aplicada no se
edita: cualquier cambio posterior se agrega en una nueva versión.

## Configuración

La conexión usa estas variables opcionales: `DB_HOST`, `DB_PORT`, `DB_NAME`,
`DB_USER` y `DB_PASSWORD`. Sin variables usa XAMPP local y la base
`salus_infirmorum_db_01`.

## Comandos

Desde la raíz del proyecto, en PowerShell:

```powershell
C:\xampp\php\php.exe db\migrar.php info
C:\xampp\php\php.exe db\migrar.php migrate
C:\xampp\php\php.exe db\migrar.php validate
```

`repair` elimina exclusivamente entradas fallidas del historial. Antes de
usarlo hay que corregir la causa y verificar los objetos que una migración DDL
pudo haber alcanzado a crear.

## Convención

Los archivos siguen `V<versión>__<descripcion>.sql`. El ejecutor registra fecha,
duración y SHA-256 en `schema_migrations`; si cambia el contenido de una versión
aplicada, la validación falla.

La aplicación asigna `@app_usuario_id` en cada conexión. Los triggers lo usan
para registrar al actor en `auditorias`; los procesos externos deben asignar la
misma variable antes de modificar seguridad o activar/desactivar usuarios y
pacientes.

## Plantillas y cálculos

`plantillas_estudio.calculador` guarda una clave, no código ejecutable. Esa clave
se resuelve contra la lista permitida de `backend/calculos/RegistroCalculos.php`.
Para agregar un cálculo se crea el callable en ese registro y una migración que
asigne su clave a la plantilla. Los resultados momentáneos quedan agrupados en
el JSON de `resultados_estudio` y se reutilizan en impresiones posteriores.

## Acceso inicial

La migración `V6` crea el usuario `admin` con una contraseña temporal.
`clave_predeterminada = 1` impide acceder al sistema hasta que el usuario elija
en `cambiar_clave.php` una contraseña nueva o seguir usando la asignada.
Desde `V71` los nombres de usuario se guardan en mayúsculas (`ADMIN`) y
`usuarios.telefono` lleva el celular como `+595981123456`. `V72` agrega el sexo
(`usuarios.es_femenino`), que limita los títulos que se pueden elegir, y
`usuario_especialidades`, porque un usuario puede tener varias especialidades.

El nombre de un usuario sale de su CI, buscada en el padrón y en los pacientes: solo se
escribe a mano si no se encuentra. Una CI que empieza con 0 es provisoria y no se busca.
Cada uno edita su perfil en `perfil.php`. Para editar el de otra persona (`perfil.php?id=N`) hace
falta el permiso `usuarios.perfil.editar` (`V73`).

La firma y los sellos se aceptan solo en PNG o WEBP, por el fondo transparente.
Las firmas, sellos y fotos no se reciben como URLs escritas manualmente. El
endpoint de carga valida JPG, PNG o WEBP (máximo 5 MB), guarda el archivo bajo
`uploads/` con un nombre aleatorio y persiste su ruta relativa en la base.
Las fotos de pacientes no se abren por su ruta (`uploads/.htaccess` la bloquea):
las entrega `backend/pacienteFoto.php`, que exige sesión.

## Menús y permisos

La migración `V7` separa los permisos funcionales de los permisos de
navegación. Cada nodo de `menus` tiene un permiso generado con el formato
`menu.<ruta>`, por ejemplo `menu.seguridad.usuarios`. Un nodo se muestra cuando
el menú y su permiso están activos y el usuario posee ese permiso mediante uno
de sus roles. `visible_todos = 1` omite la asignación por rol, pero sigue
respetando ambos estados activos.

El módulo `menus.php` permite crear cualquier cantidad de niveles, mover nodos,
configurar una URL interna tanto en padres como en hijos y asignar los roles que
pueden verlos. Al mover o renombrar un padre, se actualizan de forma atómica las
rutas y permisos de todos sus descendientes.

El rol es el control habitual de acceso. El estado de un permiso se administra
desde `permisos.php` y funciona como un bloqueo global: si un permiso `menu.*`
está inactivo, el nodo se oculta para todos los roles. La migración `V8` deja
como universales solamente Inicio y Mi perfil; el resto exige asignación por rol.

El acceso se decide siempre con `tienePermiso()`, nunca por el código del rol. `ADMIN` (Super
Administrador) tiene todos los permisos. `ADMINISTRADOR` (`V74`) tiene los mismos, salvo los módulos
Permisos y Menús: una migración que agregue permisos debe asignarlos a los dos roles.

Nadie administra más de lo que tiene. Quien edita usuarios o roles no puede otorgar permisos que le
faltan, asignar ni editar un rol que los incluya, ni modificar, desactivar o restablecer la clave de
un usuario con ese rol (`rolesFueraDeAlcance()` y `exigirUsuarioGestionable()` en `backend/seguridad.php`).

## Catálogos geográficos y académicos

La migración `V9` carga los 249 códigos ISO 3166-1 asignados, sus nombres en
español y prefijos telefónicos internacionales. También incorpora la nómina de
57 universidades paraguayas publicada por ANEAES y crea los módulos protegidos
`universidades.php` y `titulos.php` bajo el menú Referenciales.

## Asignaciones de atención

La migración `V10` implementa el DER de atención de postulantes. Una cabecera
puede asociar varios profesionales, escuelas y estudios referenciales. Al
guardarla o sincronizarla se incorporan únicamente los pacientes activos cuya
escuela coincide y cuya fecha de creación es la fecha de la jornada.

Los permisos funcionales `postulantes_atencion.*` separan creación, inicio,
sincronización, atención, llamado, comentarios, pagos y exportación. Solo
`ADMIN` los recibe inicialmente; los demás roles se configuran desde el módulo
de roles. Cuando `pago_realizado = 1`, la atención queda en modo de solo lectura
para el profesional.

La migración `V11` simplifica el trabajo del profesional: desactiva el permiso
de llamado y convierte “Guardar atención” en la única acción operativa. La
exportación queda disponible para cualquier usuario que pueda acceder a la
jornada, sin exigir un permiso adicional. Las columnas históricas de llamado se
conservan para no destruir información existente.

`postulantes_atencion.observacion` conserva en JSON las claves históricas
`clinica`, `general` y `doctor` por compatibilidad. La interfaz las presenta
como un único historial de observaciones identificado solamente por usuario y
fecha. El estado de cada estudio se conserva normalizado en
`postulantes_atencion_estudios`, lo que permite la consulta pública de solo
lectura mediante documento y fecha de atención.

## Nombres normalizados

La migración `V12` convierte a mayúsculas los nombres de usuarios, pacientes,
escuelas, universidades y derivadores, además del nombre de institución del
derivador. Disparadores de base de datos mantienen la regla para inserciones y
actualizaciones realizadas fuera de la aplicación. Los formularios aplican la
misma normalización mientras el usuario escribe.

## Estado de atención

Desde `V13`, `postulantes_atencion.atendido` es un estado derivado: vale `1`
solamente cuando el postulante tiene al menos un estudio y todos sus checks
están realizados. Al desmarcar cualquier estudio vuelve a `0`. La migración
también corrige los registros históricos para aplicar la misma regla.

## Estado de las asignaciones

La migración `V14` agrega el estado reversible `activo` a las asignaciones y el
permiso `postulantes_atencion.estado`. Una asignación desactivada queda pausada,
no aparece en las jornadas operativas, no se sincroniza ni puede abrirse o
exportarse. Sus datos se conservan y un usuario autorizado puede restaurarla
desde la sección de asignaciones desactivadas.

## Informe RX

Las migraciones `V15` y `V16` incorporan **POSTULANTES > INFORME RX** con
permisos funcional y de navegación independientes. Inicialmente hereda los
roles habilitados para INFORME LAB; después ambos accesos pueden administrarse
por separado desde el módulo de roles. La pantalla permite imprimir todos los
resultados filtrados o un postulante individual.

## Informe ECO

La migración `V17` incorpora **POSTULANTES > INFORME ECO** y la tabla
`postulantes_informes_eco`. Cada registro combina un postulante y un tipo de
ecografía, y conserva sus resultados editables como JSON. El módulo incluye
plantillas abdominal, mamaria, testicular y ginecológica, impresión individual
o masiva, y permisos independientes para imprimir y editar.

La migración `V18` asigna explícitamente al rol `PROFESIONAL` los permisos para
ver, imprimir y editar INFORME ECO. También reemplaza los símbolos genéricos de
la navegación por emojis descriptivos para cada menú.

## Escuelas de informes LAB

La migración `V19` registra como escuelas activas todas las designaciones que
seleccionan plantillas en `reportes/index.php`. Incluye por separado ACADEPOL,
COLEPOL e ISEPOL aunque compartan informe. `V75` elimina LICEMIL | CARDENAS y
LICEMIL | SANTOS, que no se usaban: queda solo LICEMIL.

Cada postulante se imprime con el informe LAB o RX de la escuela en la que está registrado, sin importar
el filtro (`reportes/impresion_por_escuela.php`). Si hay varias escuelas, sale un solo PDF ordenado por
escuela. El informe RX de cada una está en `backend/radiologia_catalogo.php`.

La migración `V64` agrega el permiso `reportes.lab.editar` (ADMIN y PROFESIONAL) para cargar y
corregir resultados desde INFORME LAB. Los exámenes de cada informe están en `reportes/examenes/` y
la escuela que usa cada uno en `backend/laboratorio_catalogo.php`. Los valores se guardan en
`resultados_estudio`; cada cambio queda en la lista `ediciones` del mismo JSON (anterior, nuevo,
usuario y fecha). Lo que no se carga a mano se sigue completando al imprimir con un valor generado,
y el editor lo muestra como "Generado".

## Imágenes en informes ECO

La migración `V21` permite asociar hasta dos imágenes opcionales a cada informe
ECO. Las rutas se almacenan por separado de los resultados JSON y la impresión
puede incluirlas u omitirlas sin eliminar los archivos guardados.

La migración `V63` crea `escuelas_imagenes_eco`: al cargar un comprimido, qué número de imagen de
la carpeta corresponde a cada estudio, según la escuela y el sexo. Se configura en **Cargar
comprimido > Imagen de cada estudio** y se guarda como lista (el estudio de la imagen 1, el de la
2…). Las imágenes sin estudio se descartan. La escuela sin configuración usa el orden general:
varón Abdominal y Testicular; mujer Abdominal, Ginecológica y Mamaria.

## Informe de audiometría

La migración `V22` crea `postulantes_informes_audiometria` (un DX por postulante),
los permisos `reportes.audiometria.*` y el menú INFORME AUDIOMETRÍA. Se otorgan a
los mismos roles que INFORME RX, además de ADMIN y PROFESIONAL.

## Código de pacientes

Si un paciente no tiene código cargado se muestra e imprime uno generado `NNN-ID`:
`NNN` es su orden (por id) entre los pacientes activos dados de alta ese día, e `ID` su id
(ej.: `003-58`). Se calcula en `backend/codigos_pacientes.php`; si se desactiva
un paciente, los siguientes del mismo día corren su número.
La migración `V23` agrega el índice `ix_pacientes_creado_en` para ese cálculo.

## Arreadores y pagos de postulantes

La migración `V27` renombra las tablas históricas como
`postulantes_arreadores` y `postulantes_arreador_postulante`. También incorpora
`postulantes_arreador_escuela`, donde cada convenio define para el año actual
el precio por postulante, la comisión del arreador y el importe resultante para
la clínica.

Los catálogos `metodos_pago` y `postulantes_pago` permiten registrar varios
abonos por postulante y por método, conservando la fecha, el importe, el saldo
posterior y el usuario que realizó la carga.

Desde `V28`, **ARREADORES Y CONVENIOS** es un submódulo independiente. Cada
convenio tiene tarifas distintas para hombres y mujeres, mientras que la
comisión y el importe que queda para la clínica se cargan manualmente. La
pantalla `postulantes.php` conserva solamente la lista de postulantes,
asignaciones, pagos y saldos; `pacientes.php` permanece independiente.

`postulantes_arreador_escuela.activo` indica si el convenio está vigente (1) o
finalizado (0); el año no limita su uso. `uk_postulantes_arreador_escuela_anio`
impide repetir arreador, escuela y año.

El alta financiera se procesa de forma atómica: primero se valida el convenio y
el saldo, luego se crea o actualiza `postulantes_arreador_postulante` y finalmente
se insertan todos los registros de `postulantes_pago`. Si falla cualquier método
o importe, la transacción completa se revierte.

La migración `V29` agrega `pacientes.orden`, separado del id y del código. El
orden numera desde 1 a los pacientes activos de la misma escuela y el mismo día
de registro (el día en que ingresaron a `postulantes_arreador_postulante`, o su
alta si nunca ingresaron) y se recalcula desde `backend/codigos_pacientes.php`.
`pacientes.codigo` solo se guarda si se carga a mano; los informes siguen
mostrando `NNN-ID` cuando está vacío.

Desde `V33` el orden ya no está en `pacientes`: se guarda en
`postulantes_arreador_postulante.orden`, numerado por convenio y día de registro
desde el `orden_inicio` del convenio. Se recalcula al registrar un postulante,
al activarlo o desactivarlo y al cambiar el `orden_inicio`. Los informes usan el
orden del último registro del paciente para el código `NNN-ID`.

## Informe CARDIO

La migración `V51` incorpora **POSTULANTES > INFORME CARDIO** y la tabla
`postulantes_informes_cardio` (un registro por postulante y estudio, resultados
como JSON). Las plantillas están en `backend/informes_cardio_service.php`; la
primera es el electrocardiograma. Mientras un informe no se edite, sus valores
numéricos se generan al azar dentro del rango normal (con 10 puntos de margen en
cada extremo; QTc según sexo), de forma estable por postulante: la pantalla y
todas las impresiones muestran los mismos valores. Al guardar se conservan los
valores editados; «Restablecer automáticos» borra el registro.

La migración `V52` agrega la **ergometría** (`backend/informes_ergometria_service.php`
y `reportes/informe_ergometria.php`) y la columna `imagenes` (JSON con las rutas de
los trazados subidos a `uploads/informes_cardio/<id>/<ESTUDIO>/`). La prueba se
genera con protocolo Bruce: FC de reposo 70-90, FC pico entre la submáxima + 10 y
la máxima − 10 (220 − edad), PAS de reposo 100-130 y pico 140-180, PAD 70-80 y ST
por derivación dentro de valores normales. El cuadro «Resultados» y los gráficos de
tendencias se calculan desde la tabla de etapas. Los trazados (hojas 3 y 4 del
equipo) todavía no se generan: se suben como imágenes y se imprimen una por hoja;
sin imágenes se imprimen los del modelo de Word (`images/ergometria_trazado_hoja3.png`
y `hoja4.png`). Si el
registro tiene imágenes, «Restablecer automáticos» vacía los resultados y las conserva.

## Certificados

La migración `V55` convierte **INFORME GINECO** (`V53`) en **POSTULANTES > CERTIFICADOS**
(`certificados.php`): inspección ginecológica; certificación urológica, oftalmológica y por
traumatología; y evaluaciones por pediatría, otorrinolaringología, dermatología y cardiología.
Renombra los permisos, el menú y el rol existentes (`reportes.certificados.imprimir`,
`menu.postulantes.certificados`, `INFO_CERTIFICADOS_POSTULANTES`), así nadie pierde el acceso, y
agrega `reportes.certificados.editar`.

Los textos están en `backend/informes_certificados_service.php` (modelos de
`doc/certificados feos pero con formatos.docx` y `doc/informe ginecologia.docx`) y el diseño, igual
para todos, en `reportes/certificados_html.php`.

La migración `V56` agrega los profesionales que firman (`certificados_profesionales`: nombre y R.P.)
y el predeterminado de cada certificado (`certificados_profesionales_predeterminados`). Se eligen en el
cuadro de impresión y se administran ahí mismo con el permiso `reportes.certificados.editar`; sin
profesional sale la línea para firmar y sellar. Desde **INFORMES OJO** la certificación oftalmológica
sale con el predeterminado. La migración `V57` carga los profesionales de los sellos y ubica
**CERTIFICADOS** debajo de **RECIBOS** en el menú.

**Corrección RX** (Informe Aclaratorio) aclara que el postulante no tiene el material de osteosíntesis en la clavícula
derecha que figuraba por error en los informes RX de ACADEMIL. «Marcar todos» no la incluye. La
migración `V76` carga al Dr. Andrés Marecos (R.P. 8136) como su firmante predeterminado.

La tabla `postulantes_informes_certificados` guarda solo lo que se modificó: si el texto queda igual
a la plantilla no hay registro. El texto admite párrafos, listas, negrita, cursiva, subrayado y
alineación; el servidor descarta cualquier otro HTML. En Urología la opción «Testículos» cambia el
texto cuando falta el izquierdo o el derecho. La fecha del estudio se guarda como
`{fecha}`, por lo que sigue a la del postulante si después se corrige.

## Consultorio

`V59` crea las tablas, `V60` los permisos y menús, y `V61` las 21 plantillas de certificados.

| Tabla | Contenido |
|---|---|
| `especialidades`, `agendamiento_estados` | Catálogos. Los estados se reconocen por `codigo`, que no cambia |
| `agendamientos` | Citas y entradas. Un reagendamiento cancela la cita y crea otra enlazada |
| `consultas` | Una por agendamiento atendido, con inicio, fin y responsable |
| `consultas_borradores` | Ficha sin guardar, por consulta. Se borra al guardar o finalizar |
| `consultas_documentos` | Fichas, certificados y recetas: contenido final en JSON |
| `consultas_documentos_versiones` | Cada versión guardada, con autor, fecha y motivo |
| `certificado_plantillas` | Plantillas editables. Cada documento guarda su propia copia |

- El profesional responsable sale siempre de la sesión. Es profesional quien tiene un rol con
  `consultorio.atender`; uno que administra usuarios solo cuenta si cargó su número de registro.
- Un profesional ve en el historial sus propias consultas; con `consultorio.ver_todos`, todas.
- Los documentos no se borran: se anulan con un motivo o se rectifican con otra versión.
- Altas, cambios, impresiones y accesos al historial quedan en la auditoría (`backend/auditoria_service.php`).
- Los PDF salen de `reportes/consultorio.php` y su diseño está en `reportes/consultorio_html.php`,
  que también usa la vista previa.
- `pacientes.origen` distingue a los pacientes cargados en CONSULTORIO, para que no aparezcan ni
  numeren en POSTULANTES.

## Catálogos referenciales para nuevas instalaciones

Escuelas, menús, permisos, roles y sus permisos, convenios y arreadores, estudios
referenciales, métodos de pago, plantillas y catálogos geográficos/académicos se
modifican desde la aplicación, así que con el tiempo dejan de coincidir con lo que
crean las migraciones. Para que una instalación nueva quede igual que la base de
referencia se genera una migración de sincronización:

```powershell
C:\xampp\php\php.exe db\generar_migracion_referenciales.php
C:\xampp\php\php.exe db\migrar.php migrate
```

El generador lee la base configurada y crea `V<siguiente>__sincronizar_referenciales.sql`
con esos catálogos, conservando los mismos ids. Al aplicarla, solo corrige filas
distintas, agrega las faltantes y elimina las que sobran: en la base de referencia
no produce cambios, y en una instalación nueva deja los catálogos idénticos.
`V45` es la primera de estas sincronizaciones; conviene generar otra antes de
cada despliegue nuevo si los catálogos cambiaron.

No se copian datos operativos (pacientes, postulantes, pagos, atenciones, informes,
auditorías) ni usuarios: la instalación nueva arranca con el usuario `admin` de `V6`
y su contraseña temporal. Los archivos de `uploads/` (firmas, sellos, imágenes) se
copian aparte si se necesitan.
