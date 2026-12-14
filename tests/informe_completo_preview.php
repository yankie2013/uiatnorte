<?php
declare(strict_types=1);
require __DIR__.'/informe_completo_word.php';
$preview=(new App\Support\InformeWordHtmlPreview())->render($dir.'/completo.docx');
$d=new DOMDocument();@$d->loadHTML('<?xml encoding="UTF-8"><main>'.$preview.'</main>',LIBXML_NONET);$x=new DOMXPath($d);$text=$d->textContent;
foreach(['ANTECEDENTE_PRUEBA_COMPLETO','CONDUCTOR_PRUEBA_COMPLETO','PEATON_PRUEBA_COMPLETO','VELOCIDAD_PRUEBA_COMPLETO','ANALISIS_INTEGRAL_PRUEBA_COMPLETO','ANEXO_SEGUNDO_PRUEBA_COMPLETO','Responsable de prueba','ES CONFORME'] as $token)fullCheck(str_contains($text,$token),'La vista previa incluye '.$token);
$labels=[];foreach($x->query('//*[contains(concat(" ",normalize-space(@class)," ")," word-chapter ")]/*[@class="word-label"]') as $label)$labels[]=trim($label->textContent);
fullCheck($labels===['I.','II.','III.','IV.','V.','VI.','VII.'],'La vista previa conserva los capítulos romanos: '.json_encode($labels));
fullCheck(strpos($text,'EL INSTRUCTOR')>strpos($text,'ANEXO_SEGUNDO_PRUEBA_COMPLETO'),'Sellos después de los anexos.');
fullCheck($x->query('//img[starts-with(@src,"data:image/")]')->length>0,'Fotografía embebida sin acceso externo.');
fullCheck($x->query('//*[local-name()="svg"]')->length===2,'Dos sellos en el cierre.');
fullCheck(!str_contains($preview,'<script')&&!str_contains($preview,'<input'),'Vista de solo lectura.');
fullCheck(!preg_match('/color:|font-size:|font-family:|margin-left:/',$preview),'La lectura no copia colores rojos, fuentes dispares ni sangrías de tabulaciones Word.');
fullCheck($x->query('//*[@class="word-field"]')->length>=10,'Los datos se presentan en columnas alineadas.');
fullCheck($x->query('//table[@class="word-details"]//th')->length>=8,'Peritaje con etiquetas y valores, sin columnas de guiones y dos puntos.');
fullCheck($x->query('//*[contains(@class,"word-heading")]')->length>7,'Subtítulos con jerarquía visible.');
file_put_contents($dir.'/preview.html','<!doctype html><html lang="es"><head><meta charset="utf-8"><link rel="stylesheet" href="../../assets/css/informe-completo-preview.css"></head><body><main class="complete-report-paper">'.$preview.'</main></body></html>');
echo "PASS: vista previa del DOCX, capítulos I–VII, contenido completo, fotografías y cierre.\n";
