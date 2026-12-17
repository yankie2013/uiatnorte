<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
use App\Repositories\InvolucradoPersonaRepository;
use App\Services\InvolucradoPersonaService;
use App\Services\PersonaNNService;
$p=App\Database\Database::connection();
if (!preg_match('/_(dev|test)$/',(string)$p->query('SELECT DATABASE()')->fetchColumn())) throw new RuntimeException('Solo ejecutar en desarrollo o pruebas.');
App\Support\Auth::startSession(); $before=$_SESSION;
function nnCheck(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$p->beginTransaction();
try {
    $actor=$p->query("SELECT * FROM usuarios WHERE activo=1 AND rol='admin' LIMIT 1")->fetch();
    $_SESSION['user']=$actor; $p->exec('SET @actor_id='.(int)$actor['id']);
    $cases=$p->query('SELECT id FROM accidentes_activos ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    nnCheck(count($cases)===2,'Se requieren dos expedientes de prueba.');
    $role=(int)$p->query('SELECT Id FROM participacion_persona WHERE Activo=1 AND COALESCE(RequiereVehiculo,0)=0 LIMIT 1')->fetchColumn();
    $repo=new InvolucradoPersonaRepository($p); $service=new InvolucradoPersonaService($repo);
    $identify=new PersonaNNService($p);
    $created=[];
    foreach ([$cases[0],$cases[0],$cases[1]] as $case) {
        $service->registrar(['accidente_id'=>$case,'no_identificada'=>'1','rol_id'=>$role,'lesion'=>'Fallecido','sexo'=>'Masculino','edad_aproximada'=>'35','observaciones'=>'Descripción NN prueba']);
        $query=$p->prepare('SELECT p.*,ip.id participante_id,ip.edad_snapshot FROM personas p JOIN involucrados_personas ip ON ip.persona_id=p.id WHERE ip.accidente_id=? AND p.es_nn=1 ORDER BY p.id DESC LIMIT 1');
        $query->execute([$case]); $created[]=$query->fetch();
    }
    [$a,$b,$c]=$created;
    nnCheck(count(array_unique(array_column($created,'id')))===3,'Cada NN tiene ID independiente.');
    nnCheck((int)$b['nn_numero']===(int)$a['nn_numero']+1,'Número consecutivo en el mismo expediente.');
    nnCheck((int)$c['nn_numero']===1,'Otro expediente empieza en NN 01.');
    nnCheck($a['num_doc']===null && (int)$a['edad_snapshot']===35 && str_starts_with($a['nombres'],'NN '),'Documento NULL, etiqueta y edad aproximada guardados.');
    $blocked=false;
    try {$service->registrar(['accidente_id'=>$cases[1],'persona_id'=>$a['id'],'rol_id'=>$role]);}catch(InvalidArgumentException){$blocked=true;}
    nnCheck($blocked,'No reutilizar NN entre expedientes.');
    // Failed saves must roll back their newly created NN, even inside a transaction.
    $count=(int)$p->query('SELECT COUNT(*) FROM personas')->fetchColumn();
    $blocked=false;try{$service->registrar(['accidente_id'=>$cases[0],'no_identificada'=>'1','rol_id'=>$role,'email'=>'incorrecto']);}catch(InvalidArgumentException){$blocked=true;}
    nnCheck($blocked && (int)$p->query('SELECT COUNT(*) FROM personas')->fetchColumn()===$count,'Registro inválido rechazado.');
    $service->registrar(['accidente_id'=>$cases[0],'no_identificada'=>'1','rol_id'=>$role]);
    $optional=$p->query('SELECT p.sexo,ip.edad_snapshot FROM personas p JOIN involucrados_personas ip ON ip.persona_id=p.id WHERE p.es_nn=1 ORDER BY p.id DESC LIMIT 1')->fetch();
    nnCheck($optional['sexo']===null && $optional['edad_snapshot']===null,'Sexo y edad desconocidos se conservan vacíos.');
    $p->exec('SET @actor_id=0');
    $blocked=false;try{$identify->identificar((int)$c['id'],['nombres'=>'Sin Permiso','apellido_paterno'=>'Prueba']);}catch(InvalidArgumentException){$blocked=true;}
    $p->exec('SET @actor_id='.(int)$actor['id']);
    nnCheck($blocked,'Identificar requiere permisos sobre la persona.');
    // A report remains attached to the same person on direct identification.
    $q=$p->prepare("INSERT INTO documento_rml(persona_id,numero,accidente_id,fecha) VALUES (?,'NN-PRUEBA',?,CURRENT_DATE)"); $q->execute([$a['id'],$cases[0]]); $report=(int)$p->lastInsertId();
    $identify->identificar((int)$a['id'],['tipo_doc'=>'OTRO','nombres'=>'Persona Identificada','apellido_paterno'=>'Prueba']);
    $q=$p->prepare('SELECT * FROM personas WHERE id=?');$q->execute([$a['id']]);$identified=$q->fetch();
    nnCheck((int)$identified['es_nn']===0 && $identified['nn_identificada_en']!==null && $identified['num_doc']===null,'Identifica sin documento.');
    $q=$p->prepare('SELECT persona_id FROM documento_rml WHERE id=?');$q->execute([$report]);nnCheck((int)$q->fetchColumn()===(int)$a['id'],'Conserva documentos e ID.');
    $blocked=false;try{$p->exec("UPDATE personas SET nombres='Otra identidad' WHERE id=".(int)$a['id']);}catch(PDOException){$blocked=true;}
    nnCheck($blocked,'La identidad queda protegida después de identificar.');
    // Link a second NN to the identified person, with an actual document.
    $p->exec("UPDATE personas SET num_doc='NNTEST123' WHERE id=".(int)$a['id']);
    $q=$p->prepare("INSERT INTO documento_rml(persona_id,numero,accidente_id,fecha) VALUES (?,'NN-VINCULO',?,CURRENT_DATE)");$q->execute([$b['id'],$cases[0]]);$linkedReport=(int)$p->lastInsertId();
    $blocked=false;try{$identify->identificar((int)$b['id'],['tipo_doc'=>'OTRO','num_doc'=>'NNTEST123','vincular_existente'=>'1']);}catch(PDOException){$blocked=true;}
    nnCheck($blocked,'Una participación duplicada se rechaza sin fusionar registros.');
    $q=$p->prepare('SELECT persona_id FROM documento_rml WHERE id=?');$q->execute([$linkedReport]);nnCheck((int)$q->fetchColumn()===(int)$b['id'],'Conflicto conserva los documentos del NN original.');
    $q=$p->prepare("INSERT INTO documento_rml(persona_id,numero,accidente_id,fecha) VALUES (?,'NN-OTRO-CASO',?,CURRENT_DATE)");$q->execute([$c['id'],$cases[1]]);$linkedReport=(int)$p->lastInsertId();
    $target=$identify->identificar((int)$c['id'],['tipo_doc'=>'OTRO','num_doc'=>'NNTEST123','vincular_existente'=>'1']);
    nnCheck($target===(int)$a['id'],'Vincula a persona existente.');
    $q=$p->prepare('SELECT persona_id,edad_snapshot FROM involucrados_personas WHERE id=?');$q->execute([$c['participante_id']]);$link=$q->fetch();
    nnCheck((int)$link['persona_id']===$target && (int)$link['edad_snapshot']===35,'Conserva participación y copia histórica al vincular.');
    $q=$p->prepare('SELECT persona_id FROM documento_rml WHERE id=?');$q->execute([$linkedReport]);nnCheck((int)$q->fetchColumn()===$target,'Traslada documentos a la persona identificada.');
    $q=$p->prepare("SELECT COUNT(*) FROM auditoria WHERE tabla='personas' AND registro_id=? AND JSON_UNQUOTE(JSON_EXTRACT(despues,'$.estado'))='Identificada'");$q->execute([$c['id']]);nnCheck((int)$q->fetchColumn()===1,'Identificación registrada en auditoría.');
    $expr=(new App\Support\DiligenciaEstado($p))->expression();
    $status=$p->prepare("SELECT fp.tipo, $expr AS estado FROM diligencias_pendientes_activos dp JOIN fallecidos_pendientes_personas fp ON fp.diligencia_id=dp.id WHERE fp.involucrado_persona_id=? ORDER BY fp.tipo");
    foreach([$a,$b,$c] as $person){
        $status->execute([$person['participante_id']]);$states=$status->fetchAll(PDO::FETCH_KEY_PAIR);
        nnCheck(count($states)===2 && $states['necropsia']==='Pendiente','Cada NN fallecido conserva su obligación de necropsia.');
        nnCheck($states['identificacion']===($person['id']===$b['id']?'Pendiente':'Realizado'),'Identificación/fusión completa solo su diligencia, sin mezclar NNs.');
    }
    echo "PASS: NN independientes, numeración por expediente, edad aproximada, identificación, vinculación, documentos, snapshots y auditoría.\n";
} finally {if($p->inTransaction())$p->rollBack();$_SESSION=$before;}
