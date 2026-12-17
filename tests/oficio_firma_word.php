<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';require dirname(__DIR__).'/vendor/autoload.php';
function checkOfficeSignature(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$signer=['id'=>999,'nombre'=>'JEFE DE PRUEBA COMPARTIDO','grado'=>'COMANDANTE PNP','cip'=>'OA-000000','cargo'=>'JEFE DE LA UNIDAD DE INVESTIGACIÓN','unidad'=>'UIAT NORTE','firma_archivo'=>'plantillas/firmas/jefe_2026.png','sello_archivo'=>'plantillas/firmas/sello_unidad.png','vigente_desde'=>'2026-01-01','vigente_hasta'=>'2026-12-31'];
$instructor=['nombre'=>'Instructor de Prueba','grado'=>'ST3. PNP','cip'=>'12345678','cargo'=>'Instructor','unidad'=>'UIAT NORTE'];
$dir=dirname(__DIR__).'/tmp/oficio-firma-qa';if(!is_dir($dir))mkdir($dir,0775,true);
$files=array_merge(glob(dirname(__DIR__).'/plantillas/oficio*.docx'),[dirname(__DIR__).'/plantillas/resultado_dosaje.docx',dirname(__DIR__).'/plantillas/identificacion_cadaver_UTANFOR.docx']);
foreach($files as $file){
 $name=basename($file);$t=new App\Support\ResponsibleTemplateProcessor($file,$instructor);foreach($t->getVariables() as $var)$t->setValue($var,htmlspecialchars('PRUEBA '.str_replace('_',' ',$var),ENT_XML1|ENT_QUOTES,'UTF-8'));$t->useOfficeSignature($signer);$target=$dir.'/'.$name;$t->saveAs($target);
 $z=new ZipArchive();$z->open($target);$d=new DOMDocument();checkOfficeSignature($d->loadXML($z->getFromName('word/document.xml'),LIBXML_NONET),'XML válido '.$name);$x=new DOMXPath($d);$x->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
 checkOfficeSignature($x->query('//w:sdt[w:sdtPr/w:tag[@w:val="uiat_oficio_firma"]]')->length===1,'Un bloque de firma '.$name);
 $text='';foreach($x->query('//w:t') as $node)$text.=$node->textContent;
 checkOfficeSignature(substr_count($text,$signer['nombre'])===1,'Jefe único '.$name);
 foreach(['DELGADO','SEGOVIA','SUASNABAR','firma_nombre','firma_iniciales','333163','337651','284580'] as $old)checkOfficeSignature(!str_contains($text,$old),'Retira firmante anterior '.$old.' de '.$name);
 checkOfficeSignature(str_contains($text,'JDPC/idp'),'Distingue jefe e instructor '.$name);
 $x->registerNamespace('wp','http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing');$x->registerNamespace('wpg','http://schemas.microsoft.com/office/word/2010/wordprocessingGroup');$x->registerNamespace('wps','http://schemas.microsoft.com/office/word/2010/wordprocessingShape');$x->registerNamespace('pic','http://schemas.openxmlformats.org/drawingml/2006/picture');$x->registerNamespace('a','http://schemas.openxmlformats.org/drawingml/2006/main');
 $signature='//w:sdt[w:sdtPr/w:tag[@w:val="uiat_oficio_firma"]]';
 checkOfficeSignature($x->query($signature.'//w:tbl')->length===0&&$x->query($signature.'//wp:inline')->length===0,'Firma sin celdas ni imágenes en línea '.$name);
 checkOfficeSignature($x->query($signature.'//wp:anchor[@locked="0"]')->length===1&&$x->query($signature.'/w:sdtPr/w:lock')->length===0,'Grupo editable y movible '.$name);
 checkOfficeSignature($x->query($signature.'//wp:anchor[@behindDoc="0"]')->length===1&&$x->query($signature.'//wp:anchor/wp:wrapNone')->length===1,'Bloque flotante delante del texto '.$name);
 checkOfficeSignature($x->query($signature.'//wpg:wgp')->length===1&&$x->query($signature.'//pic:pic')->length===2,'Imágenes agrupadas para mover juntas '.$name);
 checkOfficeSignature($x->query($signature.'//wps:wsp[wps:cNvPr[@name="Raya de firma sobre el CIP"]]')->length===1,'Raya vectorial de firma '.$name);
 $rule=$x->evaluate('number('.$signature.'//wps:wsp[wps:cNvPr[@name="Raya de firma sobre el CIP"]]/wps:spPr/a:xfrm/a:off/@y)');
 $code=$x->evaluate('number('.$signature.'//wps:wsp[wps:cNvPr[@name="Código y datos del jefe"]]/wps:spPr/a:xfrm/a:off/@y)');
 checkOfficeSignature($rule<$code,'Raya ubicada encima del código '.$name);
 for($i=0;$i<$z->numFiles;$i++)if(preg_match('/\.(xml|rels)$/',$z->getNameIndex($i))){$part=new DOMDocument();checkOfficeSignature($part->loadXML($z->getFromIndex($i),LIBXML_NONET),'Parte válida '.$name);}
 $z->close();echo $name,": firma compartida, sello único y autor separado OK.\n";
}
echo "PASS: todas las plantillas de oficio usan el mismo firmante sin textos de jefes anteriores.\n";
