<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
use App\Services\{CaseSceneService, DescripcionAnaliticaService, AnalisisInformeService, ItpService};
use App\Repositories\ItpRepository;
function checkScene(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE accidente_analisis_informe(accidente_id INTEGER NOT NULL,seccion TEXT NOT NULL,contenido TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1,PRIMARY KEY(accidente_id,seccion))');
$db->exec('CREATE TABLE accidentes_activos(id INTEGER PRIMARY KEY,registro_sidpol TEXT,fecha_accidente TEXT,lugar TEXT,latitud REAL,longitud REAL)');
$db->exec("INSERT INTO accidentes_activos VALUES(1,'QA','2026-11-28','Lugar',NULL,NULL);INSERT INTO accidentes_activos VALUES(2,'OTRO','2026-11-28','Otro',NULL,NULL)");
$fields=['fecha_itp','hora_itp','ocurrencia_policial','llegada_lugar','localizacion_unidades','forma_via','punto_referencia','ubicacion_gps','evidencia_biologica','evidencia_fisica','evidencia_material'];
foreach([1,2] as $n)foreach(['descripcion','configuracion','material','señalizacion','ordenamiento','iluminacion','visibilidad','intensidad','fluidez','medidas','observaciones'] as $f)$fields[]=$f.'_via'.$n;
$db->exec('CREATE TABLE itp(id INTEGER PRIMARY KEY AUTOINCREMENT,accidente_id INTEGER,'.implode(',',array_map(fn($f)=>'`'.$f.'` TEXT',$fields)).')');
$db->exec('CREATE VIEW itp_activos AS SELECT * FROM itp');
$db->exec('CREATE TABLE involucrados_vehiculos_activos(accidente_id INTEGER,vehiculo_id INTEGER);CREATE TABLE involucrados_personas_activos(accidente_id INTEGER,id INTEGER)');
$scene=new CaseSceneService($db);$itps=new ItpService(new ItpRepository($db));
foreach(['6'=>'06.00 m.','5.6'=>'05.60 m.','0.6'=>'00.60 m.','0'=>'00.00 m.','12,35'=>'12.35 m.','05.60 m.'=>'05.60 m.'] as $raw=>$expected)checkScene(DescripcionAnaliticaService::meters((string)$raw)===$expected,'Formato incorrecto '.$raw);
foreach(['-2','abc','1.2.3','1e3','1000000'] as $bad){try{DescripcionAnaliticaService::meters($bad);throw new RuntimeException('Se aceptó medida inválida.');}catch(InvalidArgumentException){}}
checkScene(count(CaseSceneService::positionsFromText('- Automóvil: al norte, cerca del cruce, - Peatón: en la acera'))===2,'Una coma en la posición no debe crear otra unidad.');
$oldMeasures=DescripcionAnaliticaService::withDefaults(['vias'=>[['nombre'=>'Vía 1','medidas'=>'- Calzada oeste : 5.6 m, - Berma : 0.6 m.']]]);
checkScene($oldMeasures['medidas'][0]['valor']==='05.60 m.'&&$oldMeasures['medidas'][1]['valor']==='00.60 m.'&&$oldMeasures['vias'][0]['medidas']==='', 'No normalizó medidas anteriores de ITP.');
checkScene(DescripcionAnaliticaService::withDefaults($oldMeasures)===$oldMeasures,'Duplicó medidas al normalizar nuevamente.');
// Start in ITP; editing must commit both the record and case snapshot.
$shared=['referencia'=>'Poste N.º 4','posiciones'=>[['unidad'=>'Automóvil de placa de rodaje QA-123','ubicacion'=>'Al norte, frente al poste.']], 'evidencias'=>[['id'=>'ev_qa','tipo'=>'Material','detalle'=>'Fragmentos de faro','ubicacion'=>'Calzada oeste, junto a la acera.']]];
$input=['accidente_id'=>1,'fecha_itp'=>'2026-11-28','hora_itp'=>'10:30','escena_version'=>0,'escena_json'=>json_encode($shared)];
$id=$itps->create($input);$snapshot=$scene->get(1);
checkScene($snapshot['version']===1&&$snapshot['data']===$shared,'ITP no creó escena compartida.');
checkScene($itps->detalle($id)['punto_referencia']==='Poste N.º 4','Referencia no visible en ITP.');
$description=CaseSceneService::overlayDescription([], $snapshot['data']);
checkScene($description['evidencias'][0]['id']==='ev_qa'&&$description['posiciones']===$shared['posiciones'],'Descripción no reutiliza ITP.');
// Analysis chooses the same stable evidence and adds its own fields; no duplicate finding.
$analysis=['evidencias'=>[$shared['evidencias'][0]+['caracteristicas'=>'Vidrio transparente','consecuencia'=>'Fractura registrada','determinacion'=>'Hallazgo registrado']]];
$clean=AnalisisInformeService::validate($db,1,'evidencias',$analysis);
$db->beginTransaction();$snapshot=$scene->saveAnalysis(1,'evidencias',$clean,1);$db->commit();
checkScene(count($snapshot['data']['evidencias'])===1,'El análisis duplicó el hallazgo.');
// Description edits base information; analysis extras and commas must survive.
$description['evidencias'][0]['ubicacion']='Carril derecho, a 05.60 m. del poste.';
$description['posiciones'][0]['ubicacion']='Acera oeste, orientación norte.';
$description['inspeccion']['referencia']='Poste N.º 5';
$descClean=DescripcionAnaliticaService::validate($description);
$db->beginTransaction();$snapshot=$scene->saveAnalysis(1,'descripcion',['contenido'=>$descClean],2);$db->commit();
$overlay=CaseSceneService::overlayAnalysis($clean['evidencias'],$snapshot['data']);
checkScene($overlay[0]['ubicacion']===$description['evidencias'][0]['ubicacion']&&$overlay[0]['caracteristicas']==='Vidrio transparente','Se perdió la sincronización o el análisis adicional.');
$detail=$itps->detalle($id);checkScene(str_contains($detail['evidencia_material'],'05.60 m.')&&str_contains($detail['localizacion_unidades'],'Acera oeste, orientación norte.'),'ITP no muestra cambios desde Descripción.');
// A stale ITP must fail without writing its other fields or overwriting shared changes.
try{$itps->update($id,$input+['llegada_lugar'=>'NO DEBE GUARDARSE']);throw new RuntimeException('Se aceptó formulario obsoleto.');}catch(RuntimeException $e){checkScene($e->getCode()===409,'Conflicto inesperado: '.$e->getMessage());}
checkScene($db->query('SELECT llegada_lugar FROM itp')->fetchColumn()===null&&$scene->get(1)['version']===3,'Conflicto no hizo rollback.');
// Start with analysis without any ITP; both other modules see it immediately.
$new=['id'=>'ev_first_analysis','tipo'=>'Biológica','detalle'=>'Muestra registrada','ubicacion'=>'Acera'];
$newClean=AnalisisInformeService::validate($db,2,'evidencias',['evidencias'=>[$new+['caracteristicas'=>'Característica','consecuencia'=>'Consecuencia','determinacion'=>'Determinación']]]);
$db->beginTransaction();$fromAnalysis=$scene->saveAnalysis(2,'evidencias',$newClean,0);$db->commit();
checkScene($itps->defaultData(null,2)['escena']['data']['evidencias'][0]['id']==='ev_first_analysis','ITP nueva no reutiliza evidencia registrada primero en análisis.');
checkScene(CaseSceneService::overlayDescription([],$fromAnalysis['data'])['evidencias'][0]['detalle']==='Muestra registrada','Descripción no reutiliza evidencia de análisis.');
// Persisted IDs remain stable through ITP edits.
$shared=$snapshot['data'];$shared['evidencias'][0]['detalle']='Fragmentos de mica';
$itps->update($id,['escena_version'=>3,'escena_json'=>json_encode($shared),'hora_itp'=>'10:30']);
checkScene($scene->get(1)['version']===4&&$scene->get(1)['data']['evidencias'][0]['id']==='ev_qa','Editar ITP cambió el ID.');
// Clearing an inventory must not resurrect its old scalar fields on subsequent loads.
$empty=['referencia'=>'','posiciones'=>[],'evidencias'=>[]];$db->beginTransaction();$scene->save(1,$empty,4);$db->commit();
checkScene($scene->get(1)['data']===$empty&&$itps->detalle($id)['evidencia_material']==='','Se resucitó un hallazgo eliminado.');
checkScene($scene->get(2)['data']['evidencias'][0]['id']==='ev_first_analysis','Datos filtrados entre expedientes.');
echo "Medidas, sincronización ITP ↔ Descripción ↔ Análisis, IDs, campos extra, aislamiento y conflictos con rollback: OK.\n";
