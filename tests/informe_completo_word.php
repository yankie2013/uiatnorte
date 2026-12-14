<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\UnidadesInformeService as U;
use App\Services\InformeCompletoWordService;
function fullCheck(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$GLOBALS['data']['responsable_documento']=['nombre'=>'Responsable de prueba','grado'=>'PNP','cip'=>'PRUEBA','unidad'=>'Unidad de prueba','telefono'=>'','email'=>''];
$dir=dirname(__DIR__).'/tmp/informe-completo-qa';if(!is_dir($dir))mkdir($dir,0775,true);
$t=new PhpOffice\PhpWord\TemplateProcessor(dirname(__DIR__).'/plantillas/word_informe_datos_generales.docx');
$markers=array_fill_keys($t->getVariables(),'Sin registrar');$markers['acc_unidades_participantes']='Unidad de prueba y peatón de prueba';$markers['itp_ocurrencia_policial']='OCURRENCIA_PRUEBA_COMPLETO';
$general=['markers'=>$markers,'intervention'=>['wordData'=>['antecedentes'=>'ANTECEDENTE_PRUEBA_COMPLETO','diligencias'=>'DILIGENCIA_PRUEBA_COMPLETO','documentos'=>'DOCUMENTO_PRUEBA_COMPLETO']]];
$vehicle=['involucrado_id'=>10,'vehiculo_id'=>100,'orden_participacion'=>'UT-1','participacion_tipo'=>'Unidad','tipo_nombre'=>'Automóvil','placa'=>'QA-COMPLETO','color'=>'Gris'];
$people=[['involucrado_id'=>1,'persona_id'=>1,'vehiculo_id'=>100,'rol_nombre'=>'Conductor','lesion'=>'Ileso','nombres'=>'CONDUCTOR_PRUEBA_COMPLETO','apellido_paterno'=>'Prueba','edad'=>35],['involucrado_id'=>2,'persona_id'=>2,'vehiculo_id'=>null,'rol_nombre'=>'Peatón','lesion'=>'Fallecido','nombres'=>'PEATON_PRUEBA_COMPLETO','apellido_paterno'=>'Prueba','edad'=>40]];
$report=U::assemble(['id'=>1,'registro_sidpol'=>'PRUEBA','responsable_documento'=>$GLOBALS['data']['responsable_documento']],[$vehicle],$people,[],[],[],[],['data'=>[],'version'=>0]);
$context=['accidente'=>['id'=>1,'lugar'=>'Lugar de prueba'],'vehicles'=>[100=>['placa'=>'QA-COMPLETO']],'people'=>[1=>['nombre'=>'CONDUCTOR_PRUEBA_COMPLETO','rol'=>'Conductor']]];
$analysis=[];foreach(InformeCompletoWordService::ANALYSIS_ORDER as $section){$data=match($section){'descripcion'=>['contenido'=>['vias'=>[['nombre'=>'VIA_PRUEBA_COMPLETO','descripcion'=>'Vía recta de prueba.','configuracion'=>'Recta','control'=>'Señalización de prueba']]]],'velocidad'=>['parrafos'=>[['texto'=>'VELOCIDAD_PRUEBA_COMPLETO']]],'danos-lesiones'=>['parrafos'=>[['texto'=>'DANOS_PRUEBA_COMPLETO']]],'evidencias'=>['evidencias'=>[['tipo'=>'Material','detalle'=>'EVIDENCIA_PRUEBA_COMPLETO','ubicacion'=>'Lugar de prueba','caracteristicas'=>'Marca de prueba','consecuencia'=>'Resultado de prueba','determinacion'=>'Determinación de prueba']]],'integral'=>['parrafos'=>[['texto'=>str_repeat('ANALISIS_INTEGRAL_PRUEBA_COMPLETO. ',35)]]],'causalidad'=>['factores'=>[['tipo'=>'Predominante','involucrado_id'=>1,'descripcion'=>'CAUSA_PRUEBA_COMPLETO']]],'infracciones'=>['infracciones'=>[['codigo'=>'M01','descripcion'=>'INFRACCION_PRUEBA_COMPLETO','involucrado_id'=>1]]],};$analysis[$section]=[$data,$context];}
$analysis['infracciones'][0]['anexos']=[['texto'=>'ANEXO_PRUEBA_COMPLETO: acta registrada'],['texto'=>'ANEXO_SEGUNDO_PRUEBA_COMPLETO: protocolo registrado']];
$photo=dirname(__DIR__).'/uploads/full-word-test-'.bin2hex(random_bytes(4)).'.png';file_put_contents($photo,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jVuoAAAAASUVORK5CYII='));
$analysis['descripcion'][0]['contenido']['vias'][0]['fotografia']='uploads/'.basename($photo);$analysis['descripcion'][0]['contenido']['vias'][0]['pie']='IMAGEN_PRUEBA_COMPLETO';
try{(new InformeCompletoWordService())->compose($general,$report,$analysis,$dir.'/completo.docx');}finally{unlink($photo);}
$zip=new ZipArchive();fullCheck($zip->open($dir.'/completo.docx')===true,'El DOCX debe abrirse.');
$w='http://schemas.openxmlformats.org/wordprocessingml/2006/main';$r='http://schemas.openxmlformats.org/package/2006/relationships';
foreach(range(0,$zip->numFiles-1) as $i){$name=$zip->getNameIndex($i);if(str_ends_with($name,'.xml')||str_ends_with($name,'.rels')){$d=new DOMDocument();fullCheck($d->loadXML($zip->getFromIndex($i),LIBXML_NONET),'XML válido: '.$name);}}
$doc=new DOMDocument();$doc->loadXML($zip->getFromName('word/document.xml'));$xp=new DOMXPath($doc);$xp->registerNamespace('w',$w);$text=$doc->textContent;
fullCheck(!str_contains($text,'${'),'No quedan marcadores sin resolver.');
foreach(['OCURRENCIA_PRUEBA_COMPLETO','ANTECEDENTE_PRUEBA_COMPLETO','CONDUCTOR_PRUEBA_COMPLETO','PEATON_PRUEBA_COMPLETO','VIA_PRUEBA_COMPLETO','VELOCIDAD_PRUEBA_COMPLETO','DANOS_PRUEBA_COMPLETO','EVIDENCIA_PRUEBA_COMPLETO','ANALISIS_INTEGRAL_PRUEBA_COMPLETO','CAUSA_PRUEBA_COMPLETO','ANEXO_PRUEBA_COMPLETO','ANEXO_SEGUNDO_PRUEBA_COMPLETO'] as $token)fullCheck(str_contains($text,$token),'Falta contenido: '.$token);
$last=-1;foreach(['TRANSCRIPCION DE LA OCURRENCIA POLICIAL','DATOS DE LA INTERVENCIÓN','DE LAS UNIDADES DE TRÁNSITO','DESCRIPCIÓN ANALÍTICA','ANÁLISIS DEL ACCIDENTE','DETERMINACIÓN DE VELOCIDAD','ANÁLISIS COMPARATIVO','ANÁLISIS DE EVIDENCIAS','ANÁLISIS INTEGRAL','CAUSALIDAD DEL ACCIDENTE','INFRACCIONES ADMINISTRATIVAS','DOCUMENTOS ANEXOS'] as $title){$position=mb_strpos($text,$title);fullCheck($position!==false&&$position>$last,'Orden del informe: '.$title);$last=$position;}
fullCheck(substr_count($text,'DE LAS UNIDADES DE TRÁNSITO')===1,'Un solo título para todas las unidades.');
$styles=new DOMDocument();$styles->loadXML($zip->getFromName('word/styles.xml'));$ids=[];foreach($styles->getElementsByTagNameNS($w,'style') as $s){$id=$s->getAttributeNS($w,'styleId');fullCheck(!isset($ids[$id]),'IDs de estilo únicos.');$ids[$id]=true;}
$nums=new DOMDocument();$nums->loadXML($zip->getFromName('word/numbering.xml'));$numIds=[];$abstract=[];foreach($nums->getElementsByTagNameNS($w,'num') as $n){$id=$n->getAttributeNS($w,'numId');fullCheck(!isset($numIds[$id]),'IDs de listas únicos.');$numIds[$id]=true;}foreach($nums->getElementsByTagNameNS($w,'abstractNum') as $n){$id=$n->getAttributeNS($w,'abstractNumId');fullCheck(!isset($abstract[$id]),'IDs abstractos únicos.');$abstract[$id]=true;}
foreach($xp->query('//w:numId/@w:val') as $id)fullCheck($id->value==='0'||isset($numIds[$id->value]),'Numeración resuelta.');
foreach($xp->query('//w:pStyle/@w:val') as $id)fullCheck(isset($ids[$id->value]),'Estilo resuelto.');
$chapters=[];foreach($xp->query('/w:document/w:body/w:p[w:pPr/w:numPr/w:ilvl[@w:val="0"]]') as $p)if(in_array(trim($p->textContent),['TRANSCRIPCION DE LA OCURRENCIA POLICIAL','DATOS DE LA INTERVENCIÓN','DE LAS UNIDADES DE TRÁNSITO','DESCRIPCIÓN ANALÍTICA','ANÁLISIS DEL ACCIDENTE','CAUSALIDAD DEL ACCIDENTE','DOCUMENTOS ANEXOS'],true))$chapters[]=$xp->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)',$p);
fullCheck(count($chapters)===7&&count(array_unique($chapters))===1,'Los siete capítulos comparten una lista multinivel nativa.');
fullCheck($xp->query('//w:altChunk')->length===0,'No usar altChunk ni depender de importación al abrir Word.');
fullCheck($xp->query('//w:jc[@w:val="both"]')->length>0,'Justificación original conservada.');
$rels=new DOMDocument();$rels->loadXML($zip->getFromName('word/_rels/document.xml.rels'));$relIds=[];foreach($rels->documentElement->childNodes as $rel)if($rel instanceof DOMElement)$relIds[$rel->getAttribute('Id')]=$rel;
foreach(['footnotes','endnotes','comments','styles','numbering','settings'] as $kind){$count=0;foreach($rels->documentElement->childNodes as $rel)if($rel instanceof DOMElement&&basename($rel->getAttribute('Type'))===$kind)$count++;fullCheck($count<=1,'Word admite una sola relación de tipo '.$kind);}
foreach(range(0,$zip->numFiles-1) as $i){$name=$zip->getNameIndex($i);if(!str_ends_with($name,'.rels'))continue;$d=new DOMDocument();$d->loadXML($zip->getFromIndex($i));$base=$name==='_rels/.rels'?'':dirname(dirname($name)).'/';foreach($d->documentElement->childNodes as $rel){if(!$rel instanceof DOMElement||$rel->getAttribute('TargetMode')==='External')continue;$target=$rel->getAttribute('Target');$pieces=[];foreach(explode('/',str_starts_with($target,'/')?substr($target,1):$base.$target) as $piece){if($piece==='..')array_pop($pieces);elseif($piece!=='.'&&$piece!=='')$pieces[]=$piece;}$resolved=implode('/',$pieces);fullCheck($zip->locateName($resolved)!==false,'Recurso interno disponible: '.$resolved);}}

$xp->registerNamespace('r','http://schemas.openxmlformats.org/officeDocument/2006/relationships');foreach($xp->query('//@r:embed|//@r:id|//@r:link') as $id)fullCheck(isset($relIds[$id->value]),'Recurso del documento resuelto: '.$id->value);
fullCheck($xp->query('//*[local-name()="blip"]')->length>0,'Fotografía conservada.');
fullCheck(substr_count($text,'DOCUMENTOS ANEXOS')===1,'El capítulo final de anexos no se duplica.');
fullCheck(mb_strpos($text,'ANEXO_PRUEBA_COMPLETO')>mb_strpos($text,'DOCUMENTOS ANEXOS'),'Los anexos registrados aparecen dentro del capítulo final.');
fullCheck(mb_strpos($text,'EL INSTRUCTOR')>mb_strpos($text,'ANEXO_SEGUNDO_PRUEBA_COMPLETO'),'El cierre va después del último anexo.');
fullCheck(str_contains($text,'Responsable de prueba')&&str_contains($text,'ES CONFORME')&&str_contains($text,'MONTENEGRO PERALES'),'Instructor del expediente y conformidad de la plantilla.');
fullCheck(!str_contains($text,'MERINO SANCHO'),'No se conserva un instructor ajeno al expediente.');
fullCheck($xp->query('/w:document/w:body/w:p[w:pPr/w:spacing[@w:line="2000"]]')->length===1,'El cierre reserva espacio real para los sellos.');
$zip->close();
$closing=$dir.'/cierre.docx';
(new App\Services\InformeCierreWordService())->generate(['nombre'=>'Otro instructor de prueba','grado'=>'ST1. PNP','cip'=>'QA-SEGUNDO','unidad'=>'UIAT Norte'],$closing,new DateTimeImmutable('2026-12-15T02:00:00+00:00'));
$closingZip=new ZipArchive();$closingZip->open($closing);$closingDoc=new DOMDocument();$closingDoc->loadXML($closingZip->getFromName('word/document.xml'));
fullCheck(str_contains($closingDoc->textContent,'Santa Rosa, 14 de diciembre de 2026.'),'La fecha del cierre usa el día de Lima.');
fullCheck(str_contains($closingDoc->textContent,'Otro instructor de prueba')&&str_contains($closingDoc->textContent,'QA-SEGUNDO')&&!str_contains($closingDoc->textContent,'Responsable de prueba'),'El perfil explícito prevalece sobre otros contextos abiertos.');$closingZip->close();
$analysis['infracciones'][0]['anexos']=[];
(new InformeCompletoWordService())->compose($general,$report,$analysis,$dir.'/sin-anexos.docx');
$empty=new ZipArchive();$empty->open($dir.'/sin-anexos.docx');$emptyDoc=new DOMDocument();$emptyDoc->loadXML($empty->getFromName('word/document.xml'));
fullCheck(substr_count($emptyDoc->textContent,'DOCUMENTOS ANEXOS')===1&&str_contains($emptyDoc->textContent,'Pendiente de registrar los documentos anexos.'),'El capítulo final se mantiene cuando todavía no hay anexos guardados.');
fullCheck(!str_contains($emptyDoc->textContent,'ANEXO_PRUEBA_COMPLETO'),'No se inventan anexos cuando la lista está vacía.');$empty->close();
echo "PASS: informe completo, orden, dos unidades, numeración multinivel continua, estilos, justificación, imagen y recursos Word.\n";
