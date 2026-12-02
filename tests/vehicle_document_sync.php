<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\DocumentoVehiculoService;
use App\Repositories\DocumentoVehiculoRepository;
use App\Services\UnidadesInformeService as U;
use App\Services\UnidadesInformeOutline as Outline;
function vehicleCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
final class VehicleFixtureConnection extends PDO {
 public function prepare(string $query,array $options=[]):PDOStatement|false{return parent::prepare(str_replace('NOW()', 'CURRENT_TIMESTAMP', $query),$options);}
}
$db=new VehicleFixtureConnection('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE vehiculos(id INTEGER PRIMARY KEY,placa TEXT,color TEXT,anio TEXT)');
$db->exec("INSERT INTO vehiculos VALUES(100,'TEST','Gris','2020')");
$db->exec('CREATE TABLE involucrados_vehiculos_activos(id INTEGER PRIMARY KEY,vehiculo_id INTEGER,accidente_id INTEGER)');
$db->exec('INSERT INTO involucrados_vehiculos_activos VALUES(10,100,50)');
$fields=(new ReflectionClass(DocumentoVehiculoService::class))->getConstant('FIELDS');
$db->exec('CREATE TABLE documento_vehiculo(id INTEGER PRIMARY KEY AUTOINCREMENT,involucrado_vehiculo_id INTEGER,vehiculo_id INTEGER,actualizado_en TEXT,'.implode(',',array_map(static fn($f)=>$f.' TEXT',$fields)).')');
$db->exec('CREATE VIEW documento_vehiculo_activos AS SELECT * FROM documento_vehiculo');
$svc=new DocumentoVehiculoService(new DocumentoVehiculoRepository($db));
$id=$svc->crear(10,['numero_soat'=>'SOAT ORIGINAL','numero_propiedad'=>'TARJETA','numero_peritaje'=>'PERITAJE']);
// Two editors opened the same snapshot. A later peritaje save must preserve an intervening SOAT change.
$stale=$svc->contextoEditar($id);$svc->actualizar($id,['numero_soat'=>'SOAT ACTUAL','changed_fields'=>['numero_soat']]);
$svc->actualizar($id,array_replace($stale,['numero_peritaje'=>'PERITAJE ACTUAL','danos_peritaje'=>"Daño A\nDaño B",'changed_fields'=>['numero_peritaje','danos_peritaje']]));
$row=$svc->contextoEditar($id);
vehicleCheck($row['numero_soat']==='SOAT ACTUAL'&&$row['numero_propiedad']==='TARJETA','Peritaje must preserve unrelated and newer documents.');
vehicleCheck($row['danos_peritaje']==="Daño A\nDaño B",'Individual damages must round-trip.');
$again=$svc->crear(10,['numero_revision'=>'CITV','changed_fields'=>['numero_revision']]);
vehicleCheck($again===$id&&(int)$db->query('SELECT COUNT(*) FROM documento_vehiculo')->fetchColumn()===1,'Completing another document must reuse the source record.');
vehicleCheck($svc->contextoEditar($id)['numero_soat']==='SOAT ACTUAL','Completing CITV must preserve SOAT.');
$v=['id'=>100,'vehiculo_id'=>100,'involucrado_id'=>10,'placa'=>'TEST','color'=>'Gris','docs'=>[$svc->contextoEditar($id)]];
$v['sections']=U::vehicleSections($v);
$unit=['vehicles'=>[$v],'people'=>[],'owners'=>[],'pedestrians'=>[]];
$blocks=Outline::build($unit);
$find=static fn(string $title)=>array_values(array_filter($blocks,static fn($b)=>$b['title']===$title))[0];
vehicleCheck($find('Características')['source_edit']['id']===100,'Characteristics must edit the actual vehicle ID.');
vehicleCheck($find('Medidas')['source_edit']['section']==='medidas','Measures must select the shared measures tab.');
$doc=$find('Documentos');$damage=$find('Peritaje técnico y constatación de daños');
vehicleCheck($doc['source_edit']['id']===$id&&$damage['source_edit']['id']===$id,'Both report entries must use the same source document.');
vehicleCheck(str_contains($doc['text'],'SOAT ACTUAL')&&$damage['pairs']['Daños constatados']==="Daño A\nDaño B",'Report must consume current source values.');
$empty=\App\Support\ParticipantDocumentLink::forBlock(['kind'=>'vehiculo','title'=>'Documentos'],['involucrado_id'=>11,'vehiculo_id'=>101]);
vehicleCheck($empty['page']==='documento_vehiculo_nuevo.php'&&$empty['invol_id']===11,'Missing document link must target its own involvement.');
echo "PASS: source persistence, stale unrelated field preservation, no duplicate bundle, damage rows, shared source links and report refresh.\n";
