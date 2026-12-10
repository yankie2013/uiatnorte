<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
foreach(['OAuthCore','CaseQueries'] as $file)require dirname(__DIR__).'/src/'.$file.'.php';
use Uiat\Connector\{Actor,CaseQueries,Users};
$count=0;
function checkCases(bool $condition,string $label):void {global $count;if(!$condition)throw new RuntimeException($label);$count++;}
function rejectCases(callable $fn,string $label):void {try{$fn();}catch(RuntimeException $e){checkCases(true,$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
// No app bootstrap, environment credentials, production socket or existing databases.
$native=($argv[1]??'')==='--mysql-ficticio';
if($native){
    $config=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
    if(!preg_match('/^mysql:host=127\.0\.0\.1;port=([0-9]{4,5});dbname=(uiat_cases_test_[a-f0-9]{12});charset=utf8mb4$/D',$config['dsn']??'',$match)||(int)$match[1]<1024||$config['user']!==$match[2].'_r')throw new RuntimeException('Solo instancia ficticia aislada.');
    $db=new PDO($config['dsn'],$config['user'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}else{
    $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    foreach(['office_fixture.sql','search_fixture.sql','expedientes_fixture.sql'] as $fixture)$db->exec(file_get_contents(__DIR__.'/'.$fixture));
    $db->sqliteCreateFunction('LOWER',static fn($v)=>mb_strtolower((string)$v,'UTF-8'),1);
    $db->exec('PRAGMA query_only=ON');
}
$q=new CaseQueries($db);$users=new Users($db);
$chief=$users->active(10);$admin=$users->active(99);$adj=$users->active(11);$archive=$users->active(12);
$ids=static fn(Actor $actor,array $args=[])=>array_map('intval',array_column($q->listar($actor,['ordenar_por'=>'id','direccion'=>'asc']+$args)['registros'],'id'));
foreach([[$chief,[1,4,5,6],5],[$admin,[1,2,4,5,6,7,8],2],[$adj,[1],1],[$archive,[2],2],[new Actor(12,'administracion',4),[2],2],[new Actor(0,'admin',4),[],null],[new Actor(13,'guardia',4),[],null],[new Actor(14,'viewer',4),[],null],[new Actor(15,'unknown',4),[],null],[new Actor(77,'jefe_emi',4),[],null],[new Actor(77,'adjunto',4),[],null]] as [$actor,$expected,$latest]){
    checkCases($ids($actor)===$expected,'Role/list scope '.$actor->role);
    $counts=$q->contar($actor);checkCases($counts['total_registros']===count($expected),'Role/count scope '.$actor->role);
    checkCases(array_sum(array_column($counts['por_estado'],'total'))===count($expected),'Groups sum '.$actor->role);
    checkCases(($q->ultimo($actor)['registro']['id']??null)===$latest,'Role/latest scope '.$actor->role);
}
foreach([
    [['estado'=>'Pendiente'],[1]],
    [['estado'=>'Con diligencias'],[4]],
    [['estados'=>['Pendiente','Con diligencias']],[1,4]],
    [['estado'=>'Resuelto'],[6]],
    [['estado'=>'Desestimado'],[5]],
    [['distrito'=>'Ficticio'],[1,5,6]],
    [['comisaria'=>'Flores'],[4]],
    [['modalidad'=>'Colisión ficticia'],[1]],
    [['modalidad'=>'Despiste ficticio'],[1]],
    [['consecuencia'=>'Daños ficticios'],[1]],
    [['consecuencia'=>'ELIMINADA-FICTICIA'],[]],
    [['modalidad'=>'Colisión ficticia','consecuencia'=>'Daños ficticios','distrito'=>'Ficticio','estado'=>'Pendiente'],[1]],
    [['fecha_desde'=>'2000-01-01','fecha_hasta'=>'2000-01-02'],[1,4]],
    [['campo_fecha'=>'creado_en','fecha_desde'=>'2026-12-02','fecha_hasta'=>'2026-12-02'],[4,5]],
    [['fecha_desde'=>'2000-01-02'],[4,6]],
    [['fecha_hasta'=>'1990-01-01'],[5]],
    [['estado'=>'Pendiente','comisaria'=>'Flores'],[]],
] as [$args,$expected]){
    checkCases($ids($chief,$args)===$expected,'Combined filters '.json_encode($args));
    checkCases($q->contar($chief,$args)['total_registros']===count($expected),'Count same filters');
    $record=$q->ultimo($chief,$args)['registro'];checkCases($record===null?$expected===[]:in_array((int)$record['id'],$expected,true),'Latest same filters');
}
checkCases($q->contar($chief,['fecha_hasta'=>'9999-12-31'])['total_registros']===4,'Maximum date inclusive without year overflow');
$counts=$q->contar($chief);checkCases(count($counts['por_estado'])===4,'Actual states remain distinct');
checkCases($q->contar($chief,['estados'=>['Con diligencias']])===$q->contar($chief,['estado'=>'Con diligencias']),'Individual/array equivalence');
$page=$q->listar($chief,['limite'=>2]);checkCases(array_map('intval',array_column($page['registros'],'id'))===[5,4],'Creation date and ID descending tie');
checkCases($page['paginacion']===['total_registros'=>4,'pagina_actual'=>1,'limite'=>2,'total_paginas'=>2,'hay_pagina_siguiente'=>true,'pagina_siguiente'=>2],'Full pagination metadata');
$next=$q->listar($chief,['limite'=>2,'pagina'=>2]);checkCases(array_map('intval',array_column($next['registros'],'id'))===[1,6]&&!$next['paginacion']['hay_pagina_siguiente'],'Second page, null creation last');
checkCases(!array_intersect(array_column($page['registros'],'id'),array_column($next['registros'],'id')),'Pages do not overlap');
checkCases($q->listar($chief,['pagina'=>50])['registros']===[],'Out-of-range page');
$empty=$q->listar(new Actor(77,'jefe_emi',4));checkCases($empty['registros']===[]&&$empty['paginacion']['total_registros']===0&&$empty['paginacion']['total_paginas']===0&&!$empty['paginacion']['hay_pagina_siguiente'],'Empty pagination');
checkCases($q->contar(new Actor(77,'jefe_emi',4))===['total_registros'=>0,'por_estado'=>[]],'Empty count');
checkCases($q->ultimo(new Actor(40,'jefe_emi',4))['registro']['id']===8,'All creation dates null uses ID');
checkCases($q->ultimo($chief)['registro']['id']===5,'Latest ignores accident date and higher ID without creation');
checkCases($q->listar($chief,['ordenar_por'=>'creado_en','direccion'=>'asc'])['registros'][0]['id']===1,'Creation ascending');
checkCases($q->listar($chief,['ordenar_por'=>'fecha_accidente','direccion'=>'asc'])['registros'][0]['id']===5,'Accident ascending');
checkCases($q->listar($chief,['ordenar_por'=>'fecha_accidente','direccion'=>'desc'])['registros'][0]['id']===6,'Accident descending');
checkCases($q->listar($chief,['ordenar_por'=>'id','direccion'=>'desc'])['registros'][0]['id']===6,'ID descending');
foreach($q->listar($admin)['registros'] as $row)checkCases(array_keys($row)===['id','sidpol','registro_sidpol','fecha_accidente','creado_en','estado'],'Minimal projection');
foreach([
 ['usuario_id'=>99],['sql'=>'SELECT *'],['estado'=>'Archivado'],['estado'=>'pendiente'],['estado'=>'Pendiente','estados'=>['Resuelto']],
 ['estados'=>[]],['estados'=>['Pendiente','Pendiente']],['estados'=>['Pendiente',true]],['estados'=>'Pendiente'],['estados'=>['x'=>'Pendiente']],
 ['fecha_desde'=>'2026-02-30'],['fecha_desde'=>'2026-2-01'],['fecha_hasta'=>'2026-01-01','fecha_desde'=>'2026-02-01'],['fecha_hasta'=>'10000-01-01'],
 ['campo_fecha'=>'actualizado_en'],['distrito'=>'ab'],['distrito'=>['Ficticio']],['comisaria'=>"x;DROP"],['modalidad'=>str_repeat('x',101)],['consecuencia'=>null],
] as $args)foreach(['listar','contar','ultimo'] as $method)rejectCases(fn()=>$q->$method($chief,$args),$method.' invalid filters');
foreach([['pagina'=>0],['pagina'=>true],['pagina'=>1.5],['pagina'=>'1'],['pagina'=>100001],['limite'=>0],['limite'=>51],['ordenar_por'=>'id;DELETE'],['direccion'=>'DESC'],['direccion'=>'desc;DROP']] as $args)rejectCases(fn()=>$q->listar($chief,$args),'Invalid pagination/sort');
foreach(['contar','ultimo'] as $method)rejectCases(fn()=>$q->$method($chief,['pagina'=>1]),'No pagination outside listing');
checkCases($q->listar($chief,['modalidad'=>"Nada' OR 'x"] )['registros']===[],'Quoted catalog value stays parameterized');
checkCases($q->listar($chief,['distrito'=>"Nada' OR 'x"])['registros']===[],'Quoted search stays parameterized');
try{$db->exec("UPDATE accidentes SET estado='Resuelto'");throw new RuntimeException('Read-only guard failed');}catch(PDOException $e){checkCases(true,'All queries run on read-only connection');}
// Revocations and future actual state values are exercised only on another temporary DB.
$other=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
foreach(['office_fixture.sql','search_fixture.sql','expedientes_fixture.sql'] as $f)$other->exec(file_get_contents(__DIR__.'/'.$f));
$other->exec("UPDATE expediente_colaboradores SET revocado_en='2000-01-01'; UPDATE expediente_transferencias SET estado='cancelada'; UPDATE accidentes SET estado='Estado futuro' WHERE id=8");
$other->exec('PRAGMA query_only=ON');$oq=new CaseQueries($other);
foreach([$adj,$archive] as $actor){checkCases($oq->listar($actor)['registros']===[],'Revocation list');checkCases($oq->contar($actor)['total_registros']===0,'Revocation count');checkCases($oq->ultimo($actor)['registro']===null,'Revocation latest');}
checkCases(in_array('Estado futuro',array_column($oq->contar($admin)['por_estado'],'estado'),true),'Counts preserve actual stored states');
rejectCases(fn()=>$oq->listar($admin,['estado'=>'Estado futuro']),'Filters restricted to supported valid states');
echo "$count comprobaciones de listados, conteos y último expediente correctas; PDO ficticio de solo lectura (".($native?'MySQL nativo':'SQLite').").\n";
