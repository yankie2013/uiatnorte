<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
use App\Services\ZonaConflictoConsideraciones as Z;
function checkConflict(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$vehicles=[['involucrado_id'=>80,'tipo'=>'Camioneta rural','placa'=>'TEST-1'],['involucrado_id'=>81,'tipo'=>'Automóvil','placa'=>'TEST-2']];
$people=[['id'=>9,'rol'=>'Conductor','nombres'=>'Conductor'],['id'=>10,'rol'=>'Peatón','nombres'=>'Peatón de prueba']];
$narratives=['vehiculo'=>[80=>['sentido'=>'Realizaba su desplazamiento por la calzada este, de sur a norte.']],'persona'=>[10=>['desplazamiento'=>'Por la acera norte.']]];
$automatic=Z::automatic($vehicles,$people,$narratives);
$items=Z::compose($automatic,[['texto'=>mb_strtolower(Z::FIRST)],['texto'=>'Consideración adicional.'],['texto'=>Z::LAST]]);
checkConflict(count($items)===6,'Debe incluir dos vehículos, un peatón y una consideración adicional.');
checkConflict($items[0]['texto']===Z::FIRST&&$items[5]['texto']===Z::LAST,'Extremos fijos y ordenados.');
checkConflict(str_contains($items[1]['texto'],'de la camioneta rural de placa de rodaje TEST-1, por la calzada este, de sur a norte.'),'Reutiliza sentido e identifica la unidad.');
checkConflict(str_contains($items[2]['texto'],'pendiente de registrar'),'No inventa desplazamientos ausentes.');
checkConflict(str_contains($items[3]['texto'],'del peatón Peatón de prueba, por la acera norte.'),'Reutiliza desplazamiento del peatón, sin duplicar al conductor.');
checkConflict(count(Z::compose([],[]))===2,'Inspección y secuencia siempre presentes sin unidades.');
$narratives['vehiculo'][80]['sentido']='Por la calzada oeste.';
checkConflict(Z::automatic($vehicles,$people,$narratives)[1]!==$automatic[1],'Los movimientos actualizados cambian los elementos considerados.');
echo "PASS: guiones fijos, movimientos por involucrado, peatones, pendientes, adicionales y actualización.\n";
$dir=dirname(__DIR__).'/tmp/analisis-word-qa';if(!is_dir($dir))mkdir($dir,0775,true);
$file=$dir.'/conflicto-automatico.docx';
(new App\Services\AnalisisWordService())->generate('descripcion',['contenido'=>['consideraciones'=>[['texto'=>Z::FIRST],['texto'=>'Adicional de prueba.']]]],['conflictConsiderations'=>$automatic],$file);
$zip=new ZipArchive();$zip->open($file);$dom=new DOMDocument();$dom->loadXML($zip->getFromName('word/document.xml'));$zip->close();
$xp=new DOMXPath($dom);$xp->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
$text=[];foreach($xp->query('//w:p') as $p){$line='';foreach($xp->query('.//w:t',$p) as $t)$line.=$t->textContent;$text[]=$line;}
$first=array_search(Z::FIRST,$text,true);$last=array_search(Z::LAST,$text,true);
checkConflict($first!==false&&$last!==false&&$first<$last,'Word incluye extremos en orden.');
checkConflict(count(array_filter($text,fn($line)=>$line===Z::FIRST))===1,'Word no duplica inspección heredada.');
checkConflict(array_search('Adicional de prueba.',$text,true)<$last,'Adicionales antes del último guion.');
echo "PASS: Word mantiene orden y no duplica guiones fijos.\n";
// The report editor stores its visible text in apartados, even when base fields are empty.
$edited=['vehiculo'=>[80=>['apartados'=>['sentido-de-circulacion-base'=>['texto'=>'Por la calzada registrada en el apartado.']]]],
    'persona'=>[10=>['desplazamiento'=>'Texto anterior.','apartados'=>['sentido-de-desplazamiento-base'=>['texto'=>'Por la acera guardada en b.']]]]];
$visible=Z::automatic($vehicles,$people,$edited);
checkConflict(str_contains($visible[1]['texto'],'por la calzada registrada en el apartado.'),'Lee edición visible de vehículo sin texto base.');
checkConflict(str_contains($visible[3]['texto'],'por la acera guardada en b.')&&!str_contains($visible[3]['texto'],'Texto anterior'),'Prioriza b. del peatón sobre texto base anterior.');
$edited['persona'][10]['apartados']['sentido-de-desplazamiento-base']=null;
checkConflict(str_contains(Z::automatic($vehicles,$people,$edited)[3]['texto'],'Texto anterior.'),'Restaurar apartado recupera texto base.');
echo "PASS: ediciones de apartados, precedencia y restauración de movimientos.\n";
