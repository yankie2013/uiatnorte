<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
$p=App\Database\Database::connection();
if(!preg_match('/_(dev|test)$/',(string)$p->query('SELECT DATABASE()')->fetchColumn()))throw new RuntimeException('Solo desarrollo/pruebas.');
App\Support\Auth::startSession();$session=$_SESSION;$p->beginTransaction();
try{
 $actor=$p->query("SELECT * FROM usuarios WHERE activo=1 AND rol='admin' LIMIT 1")->fetch(PDO::FETCH_ASSOC);$_SESSION['user']=$actor;$p->exec('SET @actor_id='.(int)$actor['id']);
 $source=$p->query("SELECT a.*,d.nombre AS distrito FROM accidentes_activos a JOIN ubigeo_distrito d ON d.cod_dep=a.cod_dep AND d.cod_prov=a.cod_prov AND d.cod_dist=a.cod_dist WHERE a.cod_dep='15' AND a.cod_prov='01' AND a.cod_dist='17' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
 if(!$source)throw new RuntimeException('Fixture Los Olivos requerido.');
 $source['registro_sidpol']=null;$r=new App\Repositories\AccidenteRepository($p);$id=$r->insertAccidente($source);
 $task=(int)$p->query("SELECT diligencia_id FROM municipalidad_camaras_pendientes WHERE accidente_id=$id")->fetchColumn();if(!$task)throw new RuntimeException('No generó pendiente.');
 $entity=null;foreach($p->query('SELECT id,nombre FROM oficio_entidad')->fetchAll(PDO::FETCH_ASSOC) as $row)if(App\Services\MunicipalidadCamarasPendiente::matchesDistrict($row['nombre'],$source['distrito'])){$entity=$row['id'];break;}
 if(!$entity)throw new RuntimeException('Falta municipalidad de prueba.');
 $asunto=$p->query("SELECT id FROM oficio_asunto WHERE tipo='SOLICITAR' AND nombre LIKE '%video%' LIMIT 1")->fetchColumn();
 $number=(int)$p->query('SELECT COALESCE(MAX(numero),0)+1 FROM oficios WHERE anio=2026')->fetchColumn();
 $template=$p->query('SELECT * FROM oficios LIMIT 1')->fetch(PDO::FETCH_ASSOC);
 $office=(new App\Repositories\OficioRepository($p))->create(array_replace($template,['accidente_id'=>$id,'numero'=>$number,'anio'=>2026,'fecha_emision'=>'2026-12-17','entidad_id_destino'=>$entity,'asunto_id'=>$asunto,'estado'=>'BORRADOR','involucrado_vehiculo_id'=>null,'involucrado_persona_id'=>null]));
 $auto=new App\Services\DiligenciaOficioAutoLink($p);$auto->syncOficio($office);
 $repo=new App\Repositories\DiligenciaPendienteRepository($p);
 if($repo->find($task)['estado']!=='En proceso')throw new RuntimeException('No pasó a en proceso.');
 $p->prepare("INSERT INTO documentos_recibidos(accidente_id,referencia_oficio_id,numero_documento,asunto,entidad_persona,tipo_documento,fecha) VALUES (?,?,?,'QA','QA Municipalidad','Informe',CURRENT_DATE)")->execute([$id,$office,'QA-MUNICIPAL']);$auto->syncOficio($office);
 if($repo->find($task)['estado']!=='Realizado')throw new RuntimeException('No reconoció respuesta.');
 echo "PASS: MySQL con permisos reales, registro de expediente, municipalidad exacta, solicitud y respuesta; transacción revertida.\n";
}finally{$p->rollBack();$_SESSION=$session;$p->exec('SET @actor_id='.(int)($session['user']['id']??0));}
