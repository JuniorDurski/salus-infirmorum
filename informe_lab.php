<?php
include 'conexion.php';
require_once __DIR__ . '/backend/laboratorio_catalogo.php';
$usuarioAutenticado = requerirAutenticacion($conexion, 'reportes.imprimir');
$puedeEditarLab = tienePermiso($usuarioAutenticado, 'reportes.lab.editar');
$tituloPagina = 'Informe LAB';
include 'menu.php';
?>

<style>
.lab-editor { display: grid; gap: 16px; }
.lab-editor h3 { margin: 0; }
.lab-editor h4 { margin: 14px 0 0; color: var(--muted); font-size: .82rem; }
.lab-grupo { border: 1px solid var(--border); border-radius: 12px; padding: 15px; }
.lab-fila { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, 1.3fr) minmax(0, 1fr); gap: 4px 16px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border); }
.lab-fila:last-child { border-bottom: 0; padding-bottom: 0; }
.lab-fila label { margin: 0; overflow-wrap: anywhere; }
.lab-valor { display: flex; align-items: center; gap: 8px; }
.lab-valor input { flex: 1 1 0; min-width: 0; }
.lab-referencia { margin: 0; font-size: .78rem; white-space: pre-line; overflow-wrap: anywhere; max-height: 6.5em; overflow-y: auto; }
@media (max-width: 820px) {
    .lab-grupo { padding: 12px; }
    .lab-fila { grid-template-columns: minmax(0, 1fr); }
    .lab-valor input { font-size: 16px; min-height: 44px; }
}
</style>

<div class="page-header">
    <div><span class="eyebrow">Postulantes · Documentos</span><h1>Informe LAB</h1><p>Filtre postulantes y genere informes sin modificar sus plantillas PDF.</p></div>
</div>

<section class="card">
    <div class="field-grid filtros-informe">
        <div class="campo"><label for="txtBuscar">Nombre o documento</label><input type="search" id="txtBuscar" placeholder="Escriba para buscar…"></div>
        <div class="campo"><label for="f_designacion">Escuela</label><select id="f_designacion"><option value="">Cargando…</option></select></div>
        <div class="campo"><label for="f_fecha">Fecha de registro</label><input type="date" id="f_fecha" value="<?= htmlspecialchars((string) $conexion->query('SELECT CURDATE() AS hoy')->fetch_assoc()['hoy'], ENT_QUOTES, 'UTF-8') ?>"></div>
        <div class="campo campo-boton"><button type="button" class="btn-secondary" data-ver-todos>Ver todos</button></div>
    </div>
</section>

<section class="card" style="margin-top:12px">
    <div class="card-header"><div><h2>Resultados</h2><p class="help-text" id="resumen">Use los filtros para comenzar.</p></div>
        <div class="acciones-impresion" data-menu-impresion="Imprimir">
            <button type="button" class="btn-secondary btn-print" onclick="imprimirTodo()">Imprimir todos</button>
            <button type="button" class="btn-secondary btn-print" onclick="imprimirTarjeta()">Tarjetas Rh</button>
            <button type="button" class="btn-secondary btn-print" onclick="imprimirDrogas()">5 Drogas</button>
        </div>
    </div>
    <div class="table-wrap"><table class="data-table tabla-movil">
        <thead><tr><th>Paciente</th><th>Documento</th><th>Edad / sexo</th><th>Escuela</th><th>Rh</th><th></th></tr></thead>
        <tbody id="tabla"><tr><td colspan="6" class="empty-state">No se realizó ninguna búsqueda.</td></tr></tbody>
    </table></div>
</section>

<?php if ($puedeEditarLab): ?>
<dialog class="modal modal-medium" id="modalLab">
    <form id="frmLab" class="modal-form" novalidate>
        <div class="modal-header">
            <div><span class="eyebrow">Resultados de laboratorio</span><h2 id="labPostulante">Editar resultados</h2></div>
            <button class="icon-button" type="button" onclick="cerrarEditorLab()" aria-label="Cerrar">×</button>
        </div>
        <div class="modal-body">
            <p class="help-text" id="labAviso" style="margin-top:0"></p>
            <div class="lab-editor" id="labEditor"></div>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" type="button" onclick="cerrarEditorLab()">Cancelar</button>
            <button type="submit" id="btnGuardarLab">Guardar resultados</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<dialog class="modal modal-small" id="modalDrogas">
    <form id="frmDrogas" class="modal-form">
        <div class="modal-header">
            <div><span class="eyebrow">Informe LAB</span><h2>Imprimir 5 Drogas</h2></div>
            <button class="icon-button" type="button" onclick="modalDrogas.close()" aria-label="Cerrar">×</button>
        </div>
        <div class="modal-body">
            <div class="campo" style="margin:0">
                <label for="fechaDrogas">Fecha del informe</label>
                <input type="date" id="fechaDrogas" min="2000-01-01" max="2099-12-31" value="<?= htmlspecialchars((string) $conexion->query('SELECT CURDATE() AS hoy')->fetch_assoc()['hoy'], ENT_QUOTES, 'UTF-8') ?>" required>
                <p class="help-text" id="ayudaDrogas" style="margin:6px 0 0"></p>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" type="button" onclick="modalDrogas.close()">Cancelar</button>
            <button type="submit" class="btn-print">Imprimir</button>
        </div>
    </form>
</dialog>

<script>
const puedeEditarLab=<?= $puedeEditarLab ? 'true' : 'false' ?>;
const escuelasConInforme=<?= json_encode(array_keys(INFORMES_LABORATORIO), JSON_UNESCAPED_UNICODE) ?>;
let idsActuales=[];
let postulantesLab=[];
async function cargarEscuelas(){
    try{const data=await Salus.json('backend/designacionesDAO.php?q=listar');f_designacion.innerHTML='<option value="">Todas las escuelas</option>'+data.map(d=>`<option value="${d.id_escuela}">${Salus.escape(d.nombre)}</option>`).join('');}
    catch(error){Salus.toast(error.message,'error');}
}
async function buscar(){
    const params=new URLSearchParams({q:'buscar',texto:txtBuscar.value,designacion:f_designacion.value,fecha:f_fecha.value,orden:'orden_dia'});
    try{
        const data=await Salus.json('backend/postulantesDAO.php?'+params);postulantesLab=data;idsActuales=data.map(p=>p.id_postulante);resumen.textContent=`${data.length} postulante(s) encontrado(s)`;
        tabla.innerHTML=data.length?data.map(p=>`<tr>
            <td><strong>${Salus.escape(Salus.ordenNombre(p))}</strong><br><small>${Salus.escape(p.codigo_informe || '')}</small></td><td>${Salus.escape(Salus.cedula(p.ci))}</td>
            <td>${Salus.escape(p.edad)} años<br><small>${Salus.escape(p.sexo)}</small></td><td>${Salus.escape(p.escuela||'—')}</td>
            <td><span class="badge badge-muted">${Salus.escape(formatoGrupoSanguineo(p.grupo_sanguineo)||'—')}</span></td>
            <td><div class="table-actions">${puedeEditarLab?`<button type="button" class="btn-small btn-secondary" onclick="editarLab(${Number(p.id_postulante)})">Editar resultados</button>`:''}<button type="button" class="btn-small btn-secondary btn-print" title="Imprimir individualmente" onclick="imprimirUno(${Number(p.id_postulante)})"><span>Imprimir</span></button></div></td>
        </tr>`).join(''):'<tr><td colspan="6" class="empty-state">No hay coincidencias para esos filtros.</td></tr>';
    }catch(error){Salus.toast(error.message,'error');}
}
// Cada postulante sale con el informe de su escuela: el filtro solo define a quiénes se imprime.
function imprimirPorEscuela(postulantes){
    const ids=Salus.conInformeDeEscuela(postulantes,escuelasConInforme).map(p=>Number(p.id_postulante));
    if(ids.length)enviarInforme('reportes/index.php',ids);
}
function enviarInforme(action,ids,extra={}){
    if(!ids.length){Salus.toast('No hay postulantes para imprimir.','error');return;}
    const form=document.createElement('form');form.method='POST';form.action=action;form.target='_blank';
    ids.forEach((id,index)=>{const input=document.createElement('input');input.type='hidden';input.name=ids.length===1?'id':'ids[]';input.value=id;form.appendChild(input);});
    Object.entries(extra).forEach(([nombre,valor])=>{const input=document.createElement('input');input.type='hidden';input.name=nombre;input.value=valor;form.appendChild(input);});
    document.body.appendChild(form);form.submit();form.remove();
}
function imprimirTodo(){imprimirPorEscuela(postulantesLab);}
function imprimirTarjeta(){enviarInforme('reportes/informe_tipi.php',idsActuales);}
// El mismo informe que imprime la escuela DROGAS, para cualquier escuela o búsqueda, con la fecha que se elija.
function imprimirDrogas(){
    if(!idsActuales.length){Salus.toast('No hay postulantes para imprimir.','error');return;}
    ayudaDrogas.textContent=`Sale en el informe de ${idsActuales.length} postulante(s). Puede ser una fecha futura.`;
    modalDrogas.showModal();
}
frmDrogas.addEventListener('submit',event=>{
    event.preventDefault();
    enviarInforme('reportes/informe_drogas.php',idsActuales,{fecha_informe:fechaDrogas.value});
    modalDrogas.close();
});
function imprimirUno(id){imprimirPorEscuela(postulantesLab.filter(p=>Number(p.id_postulante)===Number(id)));}
// ---------- Edición de resultados ----------
const ORIGENES_LAB={vacio:['badge-muted','Sin cargar'],generado:['badge-warn','Generado'],cargado:['badge-success','Cargado']};
let postulanteLabActual=null;
const camposLab=()=>[...labEditor.querySelectorAll('input[data-examen]')];
const cambiadosLab=()=>camposLab().filter(campo=>campo.value.trim()!==campo.defaultValue.trim());

async function editarLab(id){
    const postulante=postulantesLab.find(p=>Number(p.id_postulante)===Number(id));
    if(!postulante)return;
    try{
        const detalle=await Salus.json('backend/informesLabDAO.php?'+new URLSearchParams({q:'detalle',id_postulante:id}));
        postulanteLabActual=Number(id);
        labPostulante.textContent=Salus.ordenNombre(postulante);
        const pendientes=detalle.resultados.filter(r=>r.origen!=='cargado').length;
        labAviso.textContent=(detalle.tiene_informe?'':'La escuela de este postulante no tiene informe propio: solo se muestran las 5 Drogas. ')
            +(pendientes?`${pendientes} de ${detalle.resultados.length} exámenes no tienen un resultado cargado por el laboratorio. Los que queden "Sin cargar" se completan con un valor generado al imprimir.`:'Todos los exámenes tienen un resultado cargado.');
        pintarEditorLab(detalle.resultados);
        modalLab.showModal();
        modalLab.querySelector('.modal-body').scrollTop=0;
    }catch(error){Salus.toast(error.message,'error');}
}
function pintarEditorLab(resultados){
    const atributo=texto=>Salus.escape(texto).replace(/"/g,'&quot;');
    const grupos=new Map();
    resultados.forEach(r=>{
        if(!grupos.has(r.examen))grupos.set(r.examen,new Map());
        const secciones=grupos.get(r.examen);
        if(!secciones.has(r.seccion))secciones.set(r.seccion,[]);
        secciones.get(r.seccion).push(r);
    });
    labEditor.innerHTML=[...grupos].map(([examen,secciones])=>`<section class="lab-grupo"><h3>${Salus.escape(examen)}</h3>${[...secciones].map(([seccion,filas])=>
        (seccion?`<h4>${Salus.escape(seccion)}</h4>`:'')+filas.map(r=>`<div class="lab-fila">
            <label for="${r.id}">${Salus.escape(r.nombre)}${r.unidad?` <small class="help-text">(${Salus.escape(r.unidad)})</small>`:''}</label>
            <div class="lab-valor"><input id="${r.id}" data-examen="${r.id}" maxlength="200" autocomplete="off" value="${atributo(r.valor)}"><span class="badge ${ORIGENES_LAB[r.origen][0]}">${ORIGENES_LAB[r.origen][1]}</span></div>
            <p class="help-text lab-referencia">${Salus.escape(r.referencia)}</p>
        </div>`).join('')).join('')}</section>`).join('');
}
function cerrarEditorLab(){
    if(cambiadosLab().length&&!confirm('Hay resultados sin guardar. ¿Cerrar de todos modos?'))return;
    modalLab.close();
}
if(puedeEditarLab){
    // La tecla Escape también avisa si hay cambios.
    modalLab.addEventListener('cancel',event=>{event.preventDefault();cerrarEditorLab();});
    frmLab.addEventListener('submit',async event=>{
        event.preventDefault();
        const cambiados=cambiadosLab();
        if(!cambiados.length){Salus.toast('No hay resultados modificados.','error');return;}
        const vacio=cambiados.find(campo=>!campo.value.trim());
        if(vacio){Salus.toast('Un resultado guardado no puede quedar vacío.','error');vacio.focus();return;}
        btnGuardarLab.disabled=true;
        try{
            await Salus.json('backend/informesLabDAO.php?q=guardar',{method:'POST',sinRedirigir:true,body:Salus.form({
                id_postulante:postulanteLabActual,
                resultados:JSON.stringify(Object.fromEntries(cambiados.map(campo=>[campo.dataset.examen,campo.value.trim()])))
            })});
            modalLab.close();
            Salus.toast('Resultados de laboratorio guardados.');
        }catch(error){Salus.toast(error.message,'error');}
        finally{btnGuardarLab.disabled=false;}
    });
}
Salus.filtrosAutomaticos([txtBuscar,f_designacion,f_fecha],buscar);
cargarEscuelas().then(buscar);
</script>
<?php include 'footer.php'; ?>
