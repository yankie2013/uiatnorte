<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Repositories/ActaRepository.php';
require dirname(__DIR__).'/app/Services/ActaService.php';
class ActaReceiverFixture extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {return parent::prepare(preg_replace('/ LIMIT 1$/','',$query),$options);}
}
$pdo=new ActaReceiverFixture('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->sqliteCreateFunction('FIELD',static function($value,...$values){$i=array_search($value,$values);return $i===false?0:$i+1;});
$schema=[
 'personas'=>'id INTEGER PRIMARY KEY,tipo_doc TEXT,num_doc TEXT,nombres TEXT,apellido_paterno TEXT,apellido_materno TEXT,domicilio TEXT,celular TEXT,email TEXT',
 'accidentes_activos'=>'id INTEGER PRIMARY KEY,registro_sidpol TEXT,lugar TEXT,cod_dep TEXT,cod_prov TEXT,cod_dist TEXT',
 'ubigeo_distrito'=>'cod_dep TEXT,cod_prov TEXT,cod_dist TEXT,nombre TEXT',
 'vehiculos'=>'id INTEGER PRIMARY KEY,placa TEXT,color TEXT,anio INTEGER,serie_vin TEXT,nro_motor TEXT,marca_id INTEGER,modelo_id INTEGER,tipo_id INTEGER,categoria_id INTEGER,carroceria_id INTEGER,largo_mm TEXT,ancho_mm TEXT,alto_mm TEXT',
 'marcas_vehiculo'=>'id INTEGER,nombre TEXT','modelos_vehiculo'=>'id INTEGER,nombre TEXT','tipos_vehiculo'=>'id INTEGER,nombre TEXT','categoria_vehiculos'=>'id INTEGER,descripcion TEXT','carroceria_vehiculo'=>'id INTEGER,nombre TEXT',
 'involucrados_vehiculos_activos'=>'id INTEGER PRIMARY KEY,accidente_id INTEGER,vehiculo_id INTEGER,orden_participacion TEXT,tipo TEXT',
 'involucrados_personas_activos'=>'id INTEGER PRIMARY KEY,accidente_id INTEGER,vehiculo_id INTEGER,persona_id INTEGER,rol_id INTEGER,lesion TEXT',
 'participacion_persona'=>'Id INTEGER,Nombre TEXT',
 'propietario_vehiculo_activos'=>'id INTEGER PRIMARY KEY,accidente_id INTEGER,vehiculo_inv_id INTEGER,tipo_propietario TEXT,ruc TEXT,razon_social TEXT,domicilio_fiscal TEXT,rol_legal TEXT,propietario_persona_id INTEGER,representante_persona_id INTEGER',
 'actas'=>'id INTEGER PRIMARY KEY AUTOINCREMENT,accidente_id INTEGER,tipo TEXT,involucrado_vehiculo_id INTEGER,conductor_involucrado_persona_id INTEGER,propietario_vehiculo_id INTEGER,fecha_entrega TEXT,hora_inicio TEXT,hora_culminacion TEXT,estado TEXT,observaciones TEXT',
 'acta_entrega_receptores'=>'acta_id INTEGER PRIMARY KEY,tipo TEXT,nombre TEXT,tipo_documento TEXT,numero_documento TEXT,calidad TEXT,domicilio TEXT',
];
foreach($schema as $table=>$columns)$pdo->exec("CREATE TABLE $table ($columns)");
$pdo->exec('CREATE VIEW actas_activos AS SELECT * FROM actas');
$pdo->exec("INSERT INTO accidentes_activos(id,registro_sidpol,lugar) VALUES(50,'PRUEBA','Lugar de prueba')");
$pdo->exec("INSERT INTO personas(id,tipo_doc,num_doc,nombres,apellido_paterno) VALUES(1,'DNI','12345678','Conductor','Prueba'),(3,'DNI','87654321','Representante','Prueba')");
$pdo->exec("INSERT INTO vehiculos(id,placa) VALUES(10,'PRUEBA')");
$pdo->exec("INSERT INTO involucrados_vehiculos_activos VALUES(100,50,10,'UT-1','Unidad')");
$pdo->exec("INSERT INTO participacion_persona VALUES(1,'Conductor')");
$pdo->exec("INSERT INTO involucrados_personas_activos VALUES(200,50,10,1,1,'Ileso')");
$ownerSql="INSERT INTO propietario_vehiculo_activos(id,accidente_id,vehiculo_inv_id,tipo_propietario,propietario_persona_id) VALUES(300,50,100,'NATURAL',1)";$pdo->exec($ownerSql);
$repo=new App\Repositories\ActaRepository($pdo);$service=new App\Services\ActaService($repo);
function verifyReceiver(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$input=['accidente_id'=>50,'involucrado_vehiculo_id'=>100,'hora_inicio'=>'10:00'];
$id=$service->create($input);$owner=$repo->find($id);verifyReceiver($owner['receptor']['tipo']==='propietario','Owner must be the default');
$pdo->exec('DELETE FROM propietario_vehiculo_activos');
$id=$service->create($input);$driver=$repo->find($id);verifyReceiver($driver['receptor']['tipo']==='conductor'&&$driver['receptor']['calidad']==='Conductor'&&$driver['propietario_vehiculo_id']===null,'Driver receives without becoming owner');
$pdo->exec($ownerSql);$pdo->exec("UPDATE involucrados_personas_activos SET lesion='Fallecido'");
foreach(['propietario','conductor'] as $mode){try{$service->create($input+['receptor_tipo'=>$mode]);throw new RuntimeException('Deceased receiver accepted');}catch(InvalidArgumentException $expected){verifyReceiver(str_contains($expected->getMessage(),'fallecida'),'Wrong rejection');}}
$manual=$input+['receptor_tipo'=>'otra','receptor_nombre'=>'Familiar de prueba','receptor_dni'=>'01234567','receptor_calidad'=>'Hijo','receptor_domicilio'=>'Domicilio de prueba'];
$id=$service->create($manual);$record=$repo->find($id);verifyReceiver($record['receptor']['nombre']==='Familiar de prueba'&&$record['receptor']['numero_documento']==='01234567'&&(int)$record['propietario_vehiculo_id']===300,'Manual recipient and actual owner must persist separately');
$service->update($id,$manual);verifyReceiver($service->defaults($repo->find($id),50)['receptor_calidad']==='Hijo','Editing must retain recipient');
foreach(['receptor_dni'=>'123','receptor_calidad'=>'','receptor_nombre'=>''] as $field=>$value){$bad=$manual;$bad[$field]=$value;try{$service->create($bad);throw new RuntimeException('Invalid receiver accepted');}catch(InvalidArgumentException $expected){}}
$pdo->exec("UPDATE propietario_vehiculo_activos SET tipo_propietario='JURIDICA',propietario_persona_id=NULL,representante_persona_id=3,razon_social='Empresa de prueba',rol_legal='Gerente'");
$opts=$service->recipientOptions(50,100);verifyReceiver($opts['propietario']['nombre']==='Representante Prueba'&&$opts['propietario']['calidad']==='Gerente de Empresa de prueba','Juridical owner uses its actual representative');
$id=$service->create($input);verifyReceiver($repo->find($id)['receptor']['nombre']==='Representante Prueba','Representative can receive');
verifyReceiver(count($repo->listByAccidente(50))===4,'Listing must include all recipient snapshots');
$legacyId=(int)$pdo->query('SELECT MIN(id) FROM actas')->fetchColumn();
$pdo->exec('DELETE FROM acta_entrega_receptores WHERE acta_id='.$legacyId);
$legacy=$repo->find($legacyId);verifyReceiver($legacy!==null&&$legacy['receptor']===null,'Historical actas remain readable without a receiver snapshot');
echo "PASS: owner default, driver fallback, deceased rejection, manual recipient, DNI/quality validation, edit persistence and juridical representative.\n";
