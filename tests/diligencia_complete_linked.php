<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
use App\Repositories\DiligenciaPendienteRepository;
use App\Services\DiligenciaPendienteService;
use App\Support\Auth;
use App\Support\DiligenciaActas;
use App\Support\DiligenciaDocumentLink;
function verifyCompletion(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$p = App\Database\Database::connection();
Auth::startSession();
$sessionBefore = $_SESSION;
$p->beginTransaction();
try {
    $actor=$p->query("SELECT * FROM usuarios WHERE activo=1 AND rol='admin' LIMIT 1")->fetch();
    verifyCompletion((bool)$actor, 'Se necesita un administrador de prueba.');
    $_SESSION['user']=$actor;
    $p->exec('SET @actor_id='.(int)$actor['id']);
    $service=new DiligenciaPendienteService(new DiligenciaPendienteRepository($p));
    $tested=[];
    $configs=['oficio'=>['table'=>'oficios_activos'],'citacion'=>['table'=>'citacion_activos']]+DiligenciaActas::TYPES;
    foreach($configs as $kind=>$config){
        $doc=$p->query("SELECT d.id,d.accidente_id FROM {$config['table']} d JOIN accidentes_activos a ON a.id=d.accidente_id LIMIT 1")->fetch();
        if(!$doc)continue;
        $caseId=(int)$doc['accidente_id'];
        $input=$service->defaultData();
        $input['accidente_id']=$caseId;
        $input['contenido']='Prueba temporal de realización de acción';
        $input['accion']='Coordinar';
        $id=$service->crear($input);
        $blocked=false;
        try { DiligenciaDocumentLink::completeLinked($p,$id,$caseId,$kind); }
        catch(InvalidArgumentException $e){$blocked=true;}
        verifyCompletion($blocked,'No completar sin documento vinculado: '.$kind);
        if(isset(DiligenciaActas::TYPES[$kind])) DiligenciaActas::attach($p,$id,$caseId,$kind,(int)$doc['id']);
        else DiligenciaDocumentLink::attach($p,$id,$caseId,$kind,(int)$doc['id']);
        DiligenciaDocumentLink::completeLinked($p,$id,$caseId,$kind);
        $row=$service->detalle($id)['row'];
        verifyCompletion($row['estado']==='Realizado' && trim((string)$row['documento_realizado'])!=='','Debe guardar resultado y estado: '.$kind);
        $first=$row['documento_realizado'];
        DiligenciaDocumentLink::completeLinked($p,$id,$caseId,$kind);
        verifyCompletion($service->detalle($id)['row']['documento_realizado']===$first,'Reintento sin duplicar resultado');
        $blocked=false;
        try { DiligenciaDocumentLink::completeLinked($p,$id,-1,$kind); } catch(InvalidArgumentException $e){$blocked=true;}
        verifyCompletion($blocked,'Rechazar expediente incorrecto');
        $tested[]=$kind;
    }
    verifyCompletion(in_array('oficio',$tested,true) && in_array('citacion',$tested,true) && count($tested)>2,'Se requieren oficios, citaciones y actas de prueba.');
    echo 'PASS: documentos vinculados, resultado, estado, reintentos y expediente: '.implode(', ',$tested).".\n";
} finally {
    $p->rollBack();
    $_SESSION=$sessionBefore;
    $p->exec('SET @actor_id='.(int)($sessionBefore['user']['id']??0));
}
