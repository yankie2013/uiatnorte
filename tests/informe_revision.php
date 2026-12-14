<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\InformeRevisionService as Reviews;
use App\Database\Database;
function revisionCheck(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$p=Database::connection();$case=(int)$p->query('SELECT id FROM accidentes_activos ORDER BY id LIMIT 1')->fetchColumn();
revisionCheck($case>0,'Se requiere un expediente local para la prueba de lectura.');
// Shadow only the review/analysis store on this connection. No permanent data is modified.
$source=$p->prepare('SELECT accidente_id,seccion,contenido,version FROM accidente_analisis_informe WHERE accidente_id=?');$source->execute([$case]);$rows=$source->fetchAll(PDO::FETCH_ASSOC);
$p->exec('CREATE TEMPORARY TABLE accidente_analisis_informe (accidente_id INT NOT NULL,seccion VARCHAR(24) NOT NULL,contenido LONGTEXT NOT NULL,version INT NOT NULL DEFAULT 1,PRIMARY KEY(accidente_id,seccion)) ENGINE=InnoDB');
try{
    $insert=$p->prepare('INSERT INTO accidente_analisis_informe(accidente_id,seccion,contenido,version) VALUES(?,?,?,?)');foreach($rows as $row)$insert->execute(array_values($row));
    $p->prepare('DELETE FROM accidente_analisis_informe WHERE seccion=?')->execute([Reviews::SECTION]);
    $service=new Reviews($p);$states=$service->get($case);revisionCheck(count($states)>=13,'Seis apartados generales y siete análisis, más las unidades.');
    revisionCheck(!array_filter($states,static fn($s)=>$s['reviewed']),'Tener datos no equivale a estar revisado.');
    revisionCheck($states===$service->get($case),'Las huellas son estables sin cambios.');
    $key='analisis:integral';$actor=['id'=>987654,'nombre'=>'Revisor de prueba'];
    $after=$service->set($case,$key,true,$states[$key]['hash'],$actor);
    revisionCheck($after[$key]['reviewed']&&$service->get($case)[$key]['reviewed'],'Revisión persistida entre lecturas.');
    revisionCheck($after[$key]['by']===$actor['nombre']&&$after[$key]['at']!=='','Identidad y fecha de revisión.');
    $other='generales:presentacion';$after=$service->set($case,$other,true,$states[$other]['hash'],$actor);revisionCheck($after[$key]['reviewed']&&$after[$other]['reviewed'],'Marcar otra pestaña no borra las revisiones anteriores.');
    $p->prepare('INSERT INTO accidente_analisis_informe(accidente_id,seccion,contenido) VALUES(?,?,?) ON DUPLICATE KEY UPDATE contenido=VALUES(contenido),version=version+1')->execute([$case,'integral',json_encode(['parrafos'=>[['texto'=>'Contenido modificado para comprobar la revisión.']]])]);
    $changed=$service->get($case);revisionCheck(!$changed[$key]['reviewed']&&$changed[$other]['reviewed'],'Cambiar un apartado invalida su check y conserva otros apartados.');
    try{$service->set($case,$key,true,$states[$key]['hash'],$actor);throw new LogicException('Se aceptó contenido desactualizado.');}catch(RuntimeException $e){revisionCheck($e->getCode()===409,'Rechaza una revisión de contenido desactualizado.');}
    $after=$service->set($case,$key,true,$changed[$key]['hash'],$actor);revisionCheck($after[$key]['reviewed'],'Permite revisar la versión actual.');
    $after=$service->set($case,$key,false,$changed[$key]['hash'],$actor);revisionCheck(!$after[$key]['reviewed'],'Permite desmarcar la revisión.');
    try{$service->set($case,'unidad:ajena',true,'',$actor);throw new LogicException('Se aceptó una unidad ajena.');}catch(RuntimeException $e){revisionCheck($e->getMessage()==='Apartado no válido.','Solo permite apartados del expediente actual.');}
    $states=$service->get($case);
    foreach(Reviews::DESCRIPTION_PARTS as $part)revisionCheck(isset($states['descripcion:'.$part]),'Subapartado disponible: '.$part);
    try{$service->set($case,'analisis:descripcion',true,$states['analisis:descripcion']['hash'],$actor);throw new LogicException('Se confirmó una descripción con subapartados pendientes.');}catch(RuntimeException $e){revisionCheck(str_contains($e->getMessage(),'seis apartados'),'La revisión general exige las seis confirmaciones.');}
    foreach(Reviews::DESCRIPTION_PARTS as $part)$states=$service->set($case,'descripcion:'.$part,true,$states['descripcion:'.$part]['hash'],$actor);
    $states=$service->set($case,'analisis:descripcion',true,$states['analisis:descripcion']['hash'],$actor);
    revisionCheck($states['analisis:descripcion']['reviewed'],'La descripción puede confirmarse tras revisar sus seis apartados.');
    $states=$service->set($case,'descripcion:evidencias',false,$states['descripcion:evidencias']['hash'],$actor);
    revisionCheck(!$states['analisis:descripcion']['reviewed'],'Retirar una revisión interna deja pendiente la revisión general.');
    $states=$service->set($case,'descripcion:evidencias',true,$states['descripcion:evidencias']['hash'],$actor);
    revisionCheck(!$states['analisis:descripcion']['reviewed'],'La revisión general requiere nueva confirmación explícita.');
    $description=App\Services\AnalisisWordService::load($p,$case,'descripcion')[0]['contenido'];
    $description['medidas'][]=['detalle'=>'Medida de prueba para revisión','valor'=>'05.00 m.'];
    $p->prepare('INSERT INTO accidente_analisis_informe(accidente_id,seccion,contenido) VALUES(?,?,?) ON DUPLICATE KEY UPDATE contenido=VALUES(contenido),version=version+1')->execute([$case,'descripcion',json_encode(['contenido'=>$description])]);
    $changed=$service->get($case);
    revisionCheck(!$changed['descripcion:medidas']['reviewed'],'Cambiar medidas invalida su confirmación.');
    foreach(['inspeccion','vias','evidencias','conflicto','posiciones'] as $part)revisionCheck($changed['descripcion:'.$part]['reviewed'],'Cambiar medidas conserva la revisión de '.$part);
    echo "PASS: revisión explícita persistida, autor y fecha, apartados independientes, invalidación por cambios, conflicto y desmarcado. Sin cambios permanentes.\n";
}finally{if($p->inTransaction())$p->rollBack();$p->exec('DROP TEMPORARY TABLE accidente_analisis_informe');}
