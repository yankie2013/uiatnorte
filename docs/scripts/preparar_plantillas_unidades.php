<?php
declare(strict_types=1);
// Derive paragraph/table patterns from the retained Word models. Never edit the originals.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$source=rtrim($argv[1]??'','/');
if(!is_dir($source))exit("Uso: php docs/scripts/preparar_plantillas_unidades.php /ruta/a/modelos\n");
$target=dirname(__DIR__,2).'/plantillas/unidades';if(!is_dir($target))mkdir($target,0775,true);
$w='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
$baseZip=new ZipArchive();if($baseZip->open($source.'/1 CONDUCTOR 1 MAYO2024.docx')!==true)throw new RuntimeException('Modelo base no encontrado.');
$base=new DOMDocument();$base->loadXML($baseZip->getFromName('word/document.xml'),LIBXML_NONET);$bx=new DOMXPath($base);$bx->registerNamespace('w',$w);
$baseParagraphs=iterator_to_array($bx->query('/w:document/w:body/w:p'));
$config=[
 'vehiculo'=>['1 CONDUCTOR 1 MAYO2024.docx',['titulo'=>1,'h1'=>2,'h2'=>3,'h3'=>32,'h4'=>39,'bullet'=>4,'medida'=>11,'texto2'=>16,'texto3'=>33,'texto4'=>40,'flecha'=>50,'texto5'=>51,'plano'=>59]],
 'fallecido'=>['1.2 CONDUCTOR 2 OCCISO MAYO2024.docx',['h1'=>0,'h2'=>1,'h3'=>32,'h4'=>36,'bullet'=>2,'medida'=>9,'texto2'=>14,'texto3'=>33,'texto4'=>37,'flecha'=>61,'texto5'=>62,'plano'=>70]],
 'peaton'=>['2 PEATON MAYO 2024.docx',['h1'=>0,'h2'=>1,'h3'=>11,'h4'=>12,'texto2'=>2,'texto3'=>19,'texto4'=>13]],
];
$manifest=[];
foreach($config as $model=>[$name,$roles]){
 $original=$source.'/'.$name;$output=$target.'/'.$model.'.docx';if(!copy($original,$output))throw new RuntimeException('No se pudo copiar el modelo.');
 $z=new ZipArchive();$z->open($output);$dom=new DOMDocument();$dom->loadXML($z->getFromName('word/document.xml'),LIBXML_NONET);$x=new DOMXPath($dom);$x->registerNamespace('w',$w);$body=$x->query('/w:document/w:body')->item(0);
 $paragraphs=iterator_to_array($x->query('w:p',$body));$properties=$x->query('w:sectPr',$body)->item(0)->cloneNode(true);$patterns=[];
 foreach(['titulo'=>1,'bullet'=>4,'medida'=>11,'flecha'=>50,'texto5'=>51,'plano'=>59] as $role=>$index)if(!isset($roles[$role]))$roles[$role]=['base',$index];
 foreach($roles as $role=>$index){
  $external=is_array($index);$src=$external?$baseParagraphs[$index[1]]:$paragraphs[$index];$xp=$external?$bx:$x;
  $p=$dom->createElementNS($w,'w:p');$props=$xp->query('w:pPr',$src)->item(0);if($props)$p->appendChild($dom->importNode($props,true));
  $run=$dom->createElementNS($w,'w:r');$props=$xp->query('w:r/w:rPr',$src)->item(0)??$xp->query('w:pPr/w:rPr',$src)->item(0);if($props)$run->appendChild($dom->importNode($props,true));
  $t=$dom->createElementNS($w,'w:t');$t->appendChild($dom->createTextNode('${'.$role.'}'));$run->appendChild($t);$p->appendChild($run);
  $sdt=$dom->createElementNS($w,'w:sdt');$pr=$dom->createElementNS($w,'w:sdtPr');$tag=$dom->createElementNS($w,'w:tag');$tag->setAttributeNS($w,'w:val',$role);$pr->appendChild($tag);$sdt->appendChild($pr);$content=$dom->createElementNS($w,'w:sdtContent');$content->appendChild($p);
  if(!$external)for($next=$index+1;isset($paragraphs[$next]);$next++){
   $blank=$paragraphs[$next];if(trim($blank->textContent)!==''||$x->query('.//w:drawing|.//w:pict|w:pPr/w:sectPr|w:pPr/w:numPr',$blank)->length)break;
   if(str_starts_with($x->evaluate('string(w:pPr/w:pStyle/@w:val)',$blank),'Ttulo'))break;
   $content->appendChild($blank->cloneNode(true));
  }
  $sdt->appendChild($content);$patterns[]=$sdt;
 }
 // Keep the exact table grids, row/cell geometry, borders, paragraph and run formats.
 $tables=iterator_to_array($x->query('w:tbl',$body));
 foreach(['peritaje'=>0,'papeletas'=>1] as $role=>$tableIndex){
  $table=isset($tables[$tableIndex])?$tables[$tableIndex]->cloneNode(true):$dom->importNode($bx->query('/w:document/w:body/w:tbl')->item($tableIndex),true);
  foreach($x->query('.//w:tc',$table) as $cell){
   $first=$x->query('w:p',$cell)->item(0);$p=$dom->createElementNS($w,'w:p');
   if($first){$props=$x->query('w:pPr',$first)->item(0);if($props)$p->appendChild($props->cloneNode(true));}
   $r=$dom->createElementNS($w,'w:r');if($first){$props=$x->query('w:r/w:rPr',$first)->item(0);if($props)$r->appendChild($props->cloneNode(true));}
   $r->appendChild($dom->createElementNS($w,'w:t',''));$p->appendChild($r);
   foreach(iterator_to_array($cell->childNodes) as $child)if($child instanceof DOMElement&&$child->localName!=='tcPr')$cell->removeChild($child);
   $cell->appendChild($p);
  }
  $sdt=$dom->createElementNS($w,'w:sdt');$pr=$dom->createElementNS($w,'w:sdtPr');$tag=$dom->createElementNS($w,'w:tag');$tag->setAttributeNS($w,'w:val','tabla_'.$role);$pr->appendChild($tag);$sdt->appendChild($pr);$content=$dom->createElementNS($w,'w:sdtContent');$content->appendChild($table);$sdt->appendChild($content);$patterns[]=$sdt;
 }
 while($body->firstChild)$body->removeChild($body->firstChild);foreach($patterns as $p)$body->appendChild($p);$body->appendChild($properties);$z->addFromString('word/document.xml',$dom->saveXML());
 $rels=new DOMDocument();$rels->loadXML($z->getFromName('word/_rels/document.xml.rels'),LIBXML_NONET);$remove=[];
 foreach(iterator_to_array($rels->documentElement->childNodes) as $rel)if($rel instanceof DOMElement&&preg_match('~/(image|oleObject|package|comments|commentsExtended|people|footnotes|endnotes)$~',$rel->getAttribute('Type'))){if($rel->getAttribute('TargetMode')!=='External')$remove[]='word/'.ltrim($rel->getAttribute('Target'),'/');$rels->documentElement->removeChild($rel);}
 $z->addFromString('word/_rels/document.xml.rels',$rels->saveXML());$furniture='';
 for($i=0;$i<$z->numFiles;$i++){ $n=$z->getNameIndex($i);if(preg_match('~word/_rels/(header|footer).*\.rels$~',$n))$furniture.=$z->getFromIndex($i);}
 foreach($remove as $n)if(!str_contains($furniture,basename($n)))$z->deleteName($n);
 // Remove separator references together with the discarded note parts.
 $settings=new DOMDocument();$settings->loadXML($z->getFromName('word/settings.xml'),LIBXML_NONET);
 $settingsPath=new DOMXPath($settings);$settingsPath->registerNamespace('w',$w);
 foreach(['footnote','endnote'] as $note)if($z->locateName('word/'.$note.'s.xml')===false){
  foreach(iterator_to_array($settingsPath->query('/w:settings/w:'.$note.'Pr/w:'.$note)) as $reference)$reference->parentNode->removeChild($reference);
 }
 $z->addFromString('word/settings.xml',$settings->saveXML());
 $z->addFromString('docProps/core.xml','<?xml version="1.0"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Unidades de tránsito</dc:title><dc:creator>UIAT Norte</dc:creator></cp:coreProperties>');
 if($z->locateName('docProps/thumbnail.jpeg')!==false)$z->deleteName('docProps/thumbnail.jpeg');
 foreach(['_rels/.rels','[Content_Types].xml'] as $part){$d=new DOMDocument();$d->loadXML($z->getFromName($part),LIBXML_NONET);foreach(iterator_to_array($d->documentElement->childNodes) as $entry)if($entry instanceof DOMElement){$path=ltrim($entry->getAttribute($part==='_rels/.rels'?'Target':'PartName'),'/');if($path!==''&&$z->locateName($path)===false)$d->documentElement->removeChild($entry);}$z->addFromString($part,$d->saveXML());}
 $z->close();$originalZip=new ZipArchive();$originalZip->open($original);
 $manifest[$model]=['modelo'=>$name,'sha256'=>hash_file('sha256',$original),'styles_sha256'=>hash('sha256',$originalZip->getFromName('word/styles.xml')),'numbering_sha256'=>hash('sha256',$originalZip->getFromName('word/numbering.xml')),'roles'=>$roles];$originalZip->close();echo "$model: modelo preparado.\n";
}
$baseZip->close();file_put_contents($target.'/modelos.json',json_encode($manifest,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n");
