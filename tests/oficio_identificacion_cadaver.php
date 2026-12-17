<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';require dirname(__DIR__).'/vendor/autoload.php';
use App\Support\IdentificacionCadaver as Ident;
function identCheck(bool $yes,string $message):void{if(!$yes)throw new RuntimeException($message);}
$input=['protocolo_numero'=>'PROTO-2026-PRUEBA','fecha_ingreso'=>'2026-12-15','morgue'=>'Morgue de prueba & referencia'];
identCheck(Ident::matches('Identificación de cadáver'),'Reconoce categoría con tildes');
foreach(Ident::FIELDS as $key=>$label){$bad=$input;$bad[$key]='';try{Ident::validate($bad);throw new RuntimeException('Aceptó campo vacío '.$key);}catch(InvalidArgumentException){}}
$bad=$input;$bad['fecha_ingreso']='2026-02-30';try{Ident::validate($bad);throw new RuntimeException('Aceptó fecha imposible');}catch(InvalidArgumentException){}
$oficio=['numero'=>1234,'anio'=>2026,'fecha_emision'=>'2026-12-16','nombre_oficial_ano'=>'NOMBRE DEL AÑO VIGENTE','fall_nombres'=>'NN 02','grado_cargo_nombre'=>'Director','persona_destino_manual'=>'Destinatario de prueba','entidad_nombre'=>'ENTIDAD DE PRUEBA','fecha_accidente'=>'2026-12-12 04:50:00','lugar'=>'Av. de prueba 123'];
$profile=['nombre'=>'Instructor de Prueba','grado'=>'ST3. PNP','cip'=>'12345678','cargo'=>'INSTRUCTOR','unidad'=>'DEPIAT NORTE'];
$values=Ident::values($oficio,$input,$profile);
identCheck($values['oficio_fecha']==='16 de diciembre de 2026'&&$values['fecha_ingreso_abrev']==='15DIC2026'&&$values['accidente_fecha_abrev']==='12DIC2026','Distingue fecha de emisión, ingreso y accidente');
identCheck($values['accidente_hora']===' a las 04:50 horas, aproximadamente','Recupera hora del accidente');
$t=new App\Support\ResponsibleTemplateProcessor(dirname(__DIR__).'/plantillas/identificacion_cadaver_UTANFOR.docx',$profile);
foreach($t->getVariables() as $key){identCheck(array_key_exists($key,$values),'Variable configurada: '.$key);$t->setValue($key,htmlspecialchars((string)$values[$key],ENT_XML1|ENT_QUOTES,'UTF-8'));}
$dir=dirname(__DIR__).'/tmp/identificacion-cadaver-qa';if(!is_dir($dir))mkdir($dir,0775,true);$file=$dir.'/identificacion-prueba.docx';$t->saveAs($file);
$zip=new ZipArchive();$zip->open($file);$xml=$zip->getFromName('word/document.xml');
foreach(['${','2019010101002530','16JUL2019','SEGOVIA','BRICEÑO','CORRUPCION Y LA IMPUNIDAD','Túpac Amaru'] as $old)identCheck(!str_contains($xml,$old),'Elimina datos del modelo: '.$old);
foreach(['NN 02','PROTO-2026-PRUEBA','16 de diciembre de 2026','15DIC2026','12DIC2026','Destinatario de prueba','Instructor de Prueba','NOMBRE DEL AÑO VIGENTE'] as $expected)identCheck(str_contains($xml,$expected),'Contenido actualizado: '.$expected);
for($i=0;$i<$zip->numFiles;$i++){if(str_ends_with($zip->getNameIndex($i),'.xml')||str_ends_with($zip->getNameIndex($i),'.rels')){$dom=new DOMDocument();identCheck($dom->loadXML($zip->getFromIndex($i),LIBXML_NONET),'XML válido');}}
$source=new ZipArchive();$source->open(dirname(__DIR__).'/plantillas/identificacion_cadaver_UTANFOR.docx');foreach(['word/header2.xml','word/footer1.xml'] as $part)identCheck($zip->getFromName($part)===$source->getFromName($part),'Conserva membrete y pie: '.$part);$source->close();$zip->close();
echo "PASS: campos requeridos, fechas independientes, NN, destinatario, responsable, Word y eliminación de datos antiguos.\n";
$p=App\Database\Database::connection();
$p->exec('CREATE TEMPORARY TABLE municipalidad_camaras_pendientes(accidente_id INT,diligencia_id INT,distrito_nombre VARCHAR(120))');
$p->exec('CREATE TEMPORARY TABLE fallecidos_pendientes_personas(accidente_id INT,involucrado_persona_id INT,tipo VARCHAR(20),diligencia_id INT)');
$p->exec('CREATE TEMPORARY TABLE peritajes_pendientes_vehiculos(accidente_id INT,vehiculo_id INT,involucrado_vehiculo_id INT,diligencia_id INT)');
$p->exec('CREATE TEMPORARY TABLE oficios_activos AS SELECT * FROM oficios WHERE 0');$r=new App\Repositories\OficioRepository($p);$service=new App\Services\OficioService($r);
$meta=(new ReflectionMethod($service,'downloadMetaForAsunto'))->invoke($service,'Identificación de cadáver','Con protocolo de necropsia','SOLICITAR');identCheck(str_contains($meta['url'],'word_oficio_identificacion_cadaver.php'),'Prioridad de la descarga correcta');
$row=$p->query('SELECT * FROM oficios ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);identCheck((bool)$row,'Existe oficio para probar persistencia temporal');
// Session-local shadows exercise the real save transaction without changing records.
$columns=$p->query('SHOW COLUMNS FROM oficios')->fetchAll(PDO::FETCH_ASSOC);$schema=[];foreach($columns as $col)$schema[]='`'.$col['Field'].'` '.$col['Type'].' NULL';
$p->exec('CREATE TEMPORARY TABLE oficios ('.implode(',',$schema).') ENGINE=InnoDB');
$p->exec('CREATE TEMPORARY TABLE oficio_identificacion_cadaver (oficio_id INT PRIMARY KEY,datos LONGTEXT NOT NULL) ENGINE=InnoDB');
try{
    $cols=implode(',',array_map(fn($key)=>'`'.$key.'`',array_keys($row)));$p->prepare('INSERT INTO oficios ('.$cols.') VALUES ('.implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row));
    $payload=$row+['persona_destino_manual'=>null,'involucrado_persona_id'=>null];$payload['identificacion_cadaver']=$input;
    $r->saveWithTemplate($payload,'',(int)$row['id']);identCheck($r->identificacionCadaverDatos((int)$row['id'])===$input,'Guarda campos en la transacción del oficio');
    identCheck($service->defaultData($row)['identificacion_cadaver']===$input,'Edición recupera campos');
    $payload['identificacion_cadaver']['protocolo_numero']='PROTO-CORREGIDO';$r->saveWithTemplate($payload,'',(int)$row['id']);identCheck($r->identificacionCadaverDatos((int)$row['id'])['protocolo_numero']==='PROTO-CORREGIDO','Actualiza datos sin duplicar');
    $payload['identificacion_cadaver']=[];$r->saveWithTemplate($payload,'',(int)$row['id']);identCheck($r->identificacionCadaverDatos((int)$row['id'])===[],'Cambiar de plantilla retira datos específicos');
}finally{$p->exec('DROP TEMPORARY TABLE oficio_identificacion_cadaver');$p->exec('DROP TEMPORARY TABLE oficios');}
echo "PASS: almacenamiento, edición y cambio de plantilla comprobados en tablas temporales; sin cambios permanentes.\n";
