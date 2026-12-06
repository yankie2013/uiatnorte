<?php
require __DIR__.'/auth.php';require_login();require __DIR__.'/db.php';
use App\Support\Access;
use App\Support\AccidentNavigation;
use App\Support\WorkspacePage as Page;
function responsible_label(?string $name, ?string $grade = null): string {
    return trim(trim((string)$grade).' '.trim((string)$name)) ?: 'Sin asignar';
}

$id=(int)($_GET['id']??$_POST['id']??0);$error='';$ok='';
$archiveRole=in_array(Access::role(), ['secretaria','administracion'], true);
$archiveListUrl=AccidentNavigation::listUrl(is_string($_GET['lista']??null) ? $_GET['lista'] : '') ?? 'accidente_listar.php';
if ($archiveListUrl === 'accidente_listar.php' && is_array($_SESSION['accidente_listar_ultimo_filtro'] ?? null)) {
    $rememberedListUrl=AccidentNavigation::listUrl('accidente_listar.php?'.http_build_query($_SESSION['accidente_listar_ultimo_filtro']));
    if ($rememberedListUrl !== null && $rememberedListUrl !== 'accidente_listar.php') $archiveListUrl=$rememberedListUrl;
}
if (Access::role()==='guardia' && $_SERVER['REQUEST_METHOD']==='POST') {
    http_response_code(403);
    exit('El buscador general es de consulta para el comandante de guardia.');
}
if($_SERVER['REQUEST_METHOD']==='POST') { require __DIR__.'/expediente_estado.php'; exit; }
if($id && ($_GET['modal']??'')==='1') {
    header('Content-Type: text/html; charset=utf-8');
    require __DIR__.'/app/Views/expedientes/card.php';
    exit;
}
Page::start($archiveRole && $id ? 'Ficha de archivo' : 'Buscador general', 'assets/css/gestion-busqueda.css?v=' . filemtime(__DIR__.'/assets/css/gestion-busqueda.css'),
    $archiveRole && $id ? AccidentNavigation::breadcrumbs($archiveListUrl, 'Expediente #'.$id) : null
);Page::notice($error,true);
if($id) {
    if ($archiveRole) $caseCardBackUrl=$archiveListUrl;
    require __DIR__.'/app/Views/expedientes/card.php';
    Page::end();exit;
}
$q=trim((string)($_GET['q']??''));$filter=(string)($_GET['filtro']??'todos');
$districtFilter=is_string($_GET['distrito']??null) ? trim($_GET['distrito']) : '';
$stationFilter=max(0,(int)($_GET['comisaria_id']??0));
$districtJoin=' LEFT JOIN ubigeo_distrito ud ON ud.cod_dep=a.cod_dep AND ud.cod_prov=a.cod_prov AND ud.cod_dist=a.cod_dist ';
$districts=$pdo->query("SELECT DISTINCT CONCAT(ud.cod_dep,'-',ud.cod_prov,'-',ud.cod_dist) codigo,ud.nombre FROM accidentes_activos a $districtJoin WHERE ud.nombre IS NOT NULL ORDER BY ud.nombre")->fetchAll();
$stations=$pdo->query('SELECT id,nombre FROM comisarias ORDER BY nombre')->fetchAll();
echo '<section class="general-search-panel" aria-label="Filtros de búsqueda"><form method="get" class="general-search-form"><label class="general-search-query">Buscar expedientes<input placeholder="SIDPOL, lugar, responsable, nombres, apellidos o placa" name="q" value="'.Page::escape($q).'"></label><label>Mostrar<select name="filtro">';
$options=Access::role()==='guardia'
    ? ['todos'=>'Todos','mios'=>'Mis registros']
    : ['todos'=>'Todos','mios'=>'Bajo mi responsabilidad','colaboracion'=>'Mis colaboraciones'];
if(Access::admin())$options['eliminados']='Eliminados';
foreach($options as $k=>$v)echo '<option value="'.$k.'" '.($filter===$k?'selected':'').'>'.$v.'</option>';echo '</select></label>';
echo '<label>Distrito<select name="distrito"><option value="">Todos los distritos</option>';
foreach($districts as $district) echo '<option value="'.Page::escape($district['codigo']).'" '.($districtFilter===$district['codigo']?'selected':'').'>'.Page::escape($district['nombre']).'</option>';
echo '</select></label><label>Comisaría<select name="comisaria_id"><option value="">Todas las comisarías</option>';
foreach($stations as $station) echo '<option value="'.(int)$station['id'].'" '.($stationFilter===(int)$station['id']?'selected':'').'>'.Page::escape($station['nombre']).'</option>';
echo '</select></label><div class="actions"><button>Buscar</button><a class="button search-clear" href="gestion_expedientes.php">Limpiar filtros</a></div></form></section>';
if($q==='' && $districtFilter==='' && !$stationFilter){Page::notice('Ingresa un dato o selecciona un distrito o una comisaría para buscar expedientes.');Page::end();exit;}
$where=$filter==='eliminados' && Access::admin()?'a.eliminado_en IS NOT NULL':'a.eliminado_en IS NULL';$params=[];
if($districtFilter!==''){$where.=" AND CONCAT(ud.cod_dep,'-',ud.cod_prov,'-',ud.cod_dist)=?";$params[]=$districtFilter;}
if($stationFilter){$where.=' AND a.comisaria_id=?';$params[]=$stationFilter;}
if($filter==='mios'){
 if(Access::role()==='guardia'){$where.=' AND EXISTS(SELECT 1 FROM comunicaciones_guardia cg WHERE cg.accidente_id=a.id AND cg.creado_por=? AND cg.eliminado_en IS NULL)';}
 elseif($archiveRole){$where.=" AND EXISTS(SELECT 1 FROM expediente_transferencias t WHERE t.accidente_id=a.id AND t.destino_id=? AND t.tipo='archivo' AND t.estado='aceptada')";}
 else{$where.=' AND a.responsable_id=?';}
 $params[]=Access::id();
}
if($filter==='colaboracion'){$where.=' AND EXISTS(SELECT 1 FROM expediente_colaboradores c WHERE c.accidente_id=a.id AND c.usuario_id=? AND c.revocado_en IS NULL)';$params[]=Access::id();}
if($q!==''){$where.=" AND (a.registro_sidpol LIKE ? OR a.lugar LIKE ? OR u.nombre LIKE ? OR EXISTS(SELECT 1 FROM involucrados_personas ip JOIN personas p ON p.id=ip.persona_id WHERE ip.accidente_id=a.id AND CONCAT_WS(' ',p.nombres,p.apellido_paterno,p.apellido_materno) LIKE ?) OR EXISTS(SELECT 1 FROM involucrados_vehiculos iv JOIN vehiculos v ON v.id=iv.vehiculo_id WHERE iv.accidente_id=a.id AND v.placa LIKE ?))";for($i=0;$i<5;$i++)$params[]='%'.$q.'%';}
$page=max(1,(int)($_GET['pagina']??1));$offset=($page-1)*50;
$s=$pdo->prepare("SELECT a.*,u.nombre responsable,u.grado responsable_grado,c.nombre jurisdiccion,ud.nombre distrito_nombre FROM accidentes a LEFT JOIN usuarios u ON u.id=a.responsable_id LEFT JOIN comisarias c ON c.id=a.comisaria_id $districtJoin WHERE $where ORDER BY a.id DESC LIMIT 51 OFFSET $offset");$s->execute($params);$rows=$s->fetchAll();$more=count($rows)>50;$rows=array_slice($rows,0,50);
$resultDetails=\App\Support\GeneralSearchResultDetails::load($pdo,array_column($rows,'id'));
require __DIR__.'/partials/gestion_busqueda_resultados.php';
?>
<div class="case-modal-backdrop" id="case-modal" hidden aria-hidden="true"><div class="case-modal-dialog" role="dialog" aria-modal="true" aria-label="Detalle del expediente" tabindex="-1"><div class="case-modal-loading" role="status">Cargando expediente…</div></div></div>
<script>
(()=>{
 const modal=document.getElementById('case-modal'),dialog=modal?.querySelector('.case-modal-dialog');if(!modal||!dialog)return;
 let previousFocus=null,requestController=null;
 const close=()=>{modal.classList.remove('is-open');modal.setAttribute('aria-hidden','true');document.body.style.overflow='';setTimeout(()=>{modal.hidden=true;dialog.innerHTML='<div class="case-modal-loading" role="status">Cargando expediente…</div>';},180);const url=new URL(location.href);url.searchParams.delete('id');url.searchParams.delete('modal');history.replaceState({},'',url);previousFocus?.focus();};
 const open=async(id,push=true)=>{requestController?.abort();requestController=new AbortController();previousFocus=document.activeElement;modal.hidden=false;modal.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';dialog.innerHTML='<div class="case-modal-loading" role="status">Cargando expediente…</div>';requestAnimationFrame(()=>modal.classList.add('is-open'));dialog.focus();if(push){const url=new URL(location.href);url.searchParams.set('id',id);history.pushState({caseModal:true},'',url);}
  try{const response=await fetch('gestion_expedientes.php?id='+encodeURIComponent(id)+'&modal=1',{headers:{'X-Requested-With':'XMLHttpRequest'},signal:requestController.signal});if(!response.ok)throw new Error();dialog.innerHTML=await response.text();}
  catch(error){if(error.name==='AbortError')return;dialog.innerHTML='<div class="case-modal-error">No se pudo cargar el expediente. <button type="button" data-case-modal-retry="'+id+'">Reintentar</button></div>';}
 };
 document.addEventListener('click',event=>{const link=event.target.closest('.js-case-modal-trigger');if(link){event.preventDefault();open(link.dataset.caseId);return;}if(event.target.closest('[data-case-modal-close]')||event.target===modal){close();return;}const retry=event.target.closest('[data-case-modal-retry]');if(retry)open(retry.dataset.caseModalRetry,false);});
 document.addEventListener('keydown',event=>{if(event.key==='Escape'&&!modal.hidden)close();});
 window.addEventListener('popstate',()=>{const id=new URL(location.href).searchParams.get('id');if(id)open(id,false);else if(!modal.hidden)close();});
})();
</script>
<?php Page::end();
