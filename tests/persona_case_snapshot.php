<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
use App\Repositories\PersonaRepository;
use App\Repositories\InvolucradoPersonaRepository;
use App\Services\PersonaService;
use App\Services\PersonaCaseService;
use App\Services\InvolucradoPersonaService;
$p=App\Database\Database::connection();
if(!preg_match('/_(dev|test)$/',(string)$p->query('SELECT DATABASE()')->fetchColumn()))throw new RuntimeException('Solo desarrollo y pruebas.');
App\Support\Auth::startSession();$beforeSession=$_SESSION;
function checkCasePerson(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$p->beginTransaction();
try{
 $actor=$p->query("SELECT * FROM usuarios WHERE activo=1 AND rol='admin' LIMIT 1")->fetch();$_SESSION['user']=$actor;$p->exec('SET @actor_id='.(int)$actor['id']);
 $cases=$p->query('SELECT id FROM accidentes_activos ORDER BY id LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);checkCasePerson(count($cases)===3,'Se requieren tres expedientes de prueba.');
 $people=new PersonaService(new PersonaRepository($p));$repo=new InvolucradoPersonaRepository($p);$participants=new InvolucradoPersonaService($repo);$scope=new PersonaCaseService($p);
 $id=$people->create(['tipo_doc'=>'OTRO','num_doc'=>'CS'.bin2hex(random_bytes(5)),'nombres'=>'Prueba','apellido_paterno'=>'Historico','apellido_materno'=>'Contacto','domicilio'=>'Dirección anterior','celular'=>'900111222','numero_hijos'=>1]);
 $role=(int)$p->query('SELECT Id FROM participacion_persona WHERE Activo=1 AND COALESCE(RequiereVehiculo,0)=0 LIMIT 1')->fetchColumn();
 foreach([$cases[0],$cases[1]] as $case)$participants->registrar(['accidente_id'=>$case,'persona_id'=>$id,'rol_id'=>$role]);
 $q=$p->prepare('SELECT * FROM involucrados_personas WHERE accidente_id=? AND persona_id=?');$q->execute([$cases[0],$id]);$old=$q->fetch();
 $scope->update($id,(int)$cases[1],['domicilio'=>'Dirección nueva','domicilio_distrito'=>'Los Olivos']);
 $q->execute([$cases[0],$id]);checkCasePerson($old===$q->fetch(),'El expediente anterior se conserva completo, sin cambios.');
 $q->execute([$cases[1],$id]);$current=$q->fetch();checkCasePerson($current['domicilio_snapshot']===$people->find($id)['domicilio'],'El expediente actual y el último domicilio coinciden.');
 checkCasePerson($current['domicilio_distrito_snapshot']==='Los Olivos','El distrito se guarda en la copia actual.');
 $participants->registrar(['accidente_id'=>$cases[2],'persona_id'=>$id,'rol_id'=>$role]);$q->execute([$cases[2],$id]);$reused=$q->fetch();checkCasePerson($reused['domicilio_snapshot']===$current['domicilio_snapshot'],'Un nuevo expediente usa el último domicilio registrado.');
 $scope->update($id,(int)$cases[0],['celular'=>'900333444']);
 checkCasePerson($people->find($id)['domicilio']===$current['domicilio_snapshot'],'Editar solo teléfono en un expediente anterior no restaura el domicilio viejo en la ficha.');
 $q->execute([$cases[1],$id]);checkCasePerson($current===$q->fetch(),'Cambiar contacto en otro expediente no altera el actual.');
 $other=(int)$p->query('SELECT id FROM personas WHERE id<>'.(int)$id.' AND NOT EXISTS(SELECT 1 FROM involucrados_personas WHERE persona_id=personas.id AND accidente_id='.(int)$cases[1].') LIMIT 1')->fetchColumn();
 $blocked=false;try{$scope->update($other,(int)$cases[1],['domicilio'=>'No autorizado']);}catch(InvalidArgumentException){$blocked=true;}checkCasePerson($blocked,'No se edita una persona ajena al expediente.');
 echo "PASS: domicilio actual y ficha actualizados; expedientes anteriores intactos; reutilización con el último domicilio; cambios parciales y asociación validados.\n";
}finally{if($p->inTransaction())$p->rollBack();$_SESSION=$beforeSession;}
