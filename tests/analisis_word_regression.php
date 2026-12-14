<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
use App\Services\AnalisisWordService;
function assertAnalysisWord(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$dir=dirname(__DIR__).'/tmp/analisis-word-qa';if(!is_dir($dir))mkdir($dir,0775,true);
$context=['accidente'=>['lugar'=>'Av. de Prueba 123','distrito'=>'Los Olivos','registro_sidpol'=>'PRUEBA'], 'vehicles'=>[8=>['tipo'=>'Automóvil','placa'=>'TEST-123']], 'people'=>[9=>['nombre'=>'PERSONA DE PRUEBA','rol'=>'Conductor'],10=>['nombre'=>'PEATÓN DE PRUEBA','rol'=>'Peatón']]];
$paragraph=['texto'=>'Texto guardado con tildes, ñ, & y <símbolos>.'];
$fixtures=[
    'descripcion'=>['contenido'=>['inspeccion'=>['fecha'=>'2026-11-27','hora'=>'08:30','llegada'=>'Recepción de la escena del evento.','metodo'=>'Método registrado por el investigador.','perennizacion'=>"Descriptivo\nPlanimétrico\nFotográfico",'clima'=>'Condiciones climáticas registradas.'], 'vias'=>[['nombre'=>'Av. de Prueba','descripcion'=>'Descripción de la calzada y sus características.','configuracion'=>'Recta y plana','material'=>'Asfalto','control'=>'Marcas discontinuas & señalización vertical','ordenamiento'=>'De sur a norte','maniobrabilidad'=>'Porción circulable','iluminacion'=>'Natural','visibilidad'=>'Buena','intensidad'=>'Discontinua','fluidez'=>'Moderada','observaciones'=>'Observación guardada']], 'consideraciones'=>[$paragraph], 'aproximaciones'=>[['titulo'=>'Área de impacto','descripcion'=>'Ubicación relativa al punto de referencia.']], 'posiciones'=>[['unidad'=>'Automóvil TEST-123','ubicacion'=>'Posición final registrada.']]]],
    'velocidad'=>['riesgos'=>[$paragraph],'parrafos'=>array_fill(0,3,$paragraph),'estimaciones'=>[['vehiculo_id'=>8,'desplazamiento'=>'Estimación cualitativa registrada por el investigador.']]],
    'danos-lesiones'=>['consideraciones'=>[$paragraph],'parrafos'=>array_fill(0,2,$paragraph),'determinaciones'=>[$paragraph]],
    'evidencias'=>['evidencias'=>[['tipo'=>'Biológica','detalle'=>'Muestra registrada','ubicacion'=>'Ubicada sobre la calzada.','caracteristicas'=>"- De color rojo\n- De bordes irregulares\nÁrea: 0.50 × 0.50 m",'consecuencia'=>'Consecuencia consignada.','determinacion'=>'Determinación consignada.']]],
    'integral'=>['parrafos'=>array_fill(0,6,['texto'=>str_repeat('Narración integral del comportamiento de los participantes y la secuencia registrada. ',7)])],
    'causalidad'=>['factores'=>[['tipo'=>'Predominante','involucrado_id'=>9,'descripcion'=>$paragraph['texto']],['tipo'=>'Contributivo','involucrado_id'=>10,'descripcion'=>'Descripción del factor contributivo.']]],
    'infracciones'=>['evaluaciones'=>[['involucrado_id'=>9,'vehiculo_id'=>8,'incurso'=>'si','articulos'=>[['numero'=>'88','titulo'=>'Título registrado & conservado','contenido'=>"Contenido del artículo guardado.\nb) Segundo párrafo del artículo."]]],['involucrado_id'=>10,'vehiculo_id'=>'','incurso'=>'no','articulos'=>[]]],'informacion'=>[$paragraph],'anexos'=>[['texto'=>'Anexo registrado']]],
];
$fixtures['descripcion']['contenido']['vias'][0]['descripcion']=str_repeat('La vía cuenta con una calzada de circulación, aceras y separadores laterales descritos en la inspección. ',5);
$fixtures['descripcion']['contenido']['vias'][0]['material']='Pavimento de asfalto en buen estado de uso y conservación, con condiciones registradas en la inspección.';
$fixtures['descripcion']['contenido']['vias'][0]['control']='Marcas discontinuas & señalización vertical, separadores de carril y cruce peatonal señalizado.';
$fixtures['descripcion']['contenido']['vias'][]=['nombre'=>'Jr. Secundario','descripcion'=>'Segunda vía de referencia.','configuracion'=>'Recta y plana','material'=>'Asfalto en regular estado de conservación.','control'=>'Señalización horizontal','ordenamiento'=>'De este a oeste','maniobrabilidad'=>'Porción circulable de la vía','iluminacion'=>'Natural','visibilidad'=>'Buena','intensidad'=>'Continua','fluidez'=>'Moderada'];
$fixtures['descripcion']['contenido']['aproximaciones'][]=['titulo'=>'Segunda área de conflicto','descripcion'=>'Segunda aproximación registrada.'];
$fixtures['descripcion']['contenido']['posiciones'][]=['unidad'=>'Peatón','ubicacion'=>'Posición final de la persona involucrada.'];
function readWord(string $file):array {
    $z=new ZipArchive();assertAnalysisWord($z->open($file)===true,'DOCX inválido.');$d=new DOMDocument();
    assertAnalysisWord($d->loadXML($z->getFromName('word/document.xml'),LIBXML_NONET),'XML inválido.');
    $x=new DOMXPath($d);$x->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $text='';foreach($x->query('//w:body//w:t') as $n)$text.=$n->textContent."\n";
    assertAnalysisWord($x->query('//w:sectPr')->length===1,'Debe conservar una sección.');
    assertAnalysisWord($x->query('//w:headerReference')->length>0,'Debe conservar la cabecera y marca de agua.');
    assertAnalysisWord(!str_contains($text,'${'),'Quedaron marcadores visibles.');
    foreach(['B5S-187','4709-JC','BDL-756','Giancarlo','Vicente POLICARPO'] as $sample)assertAnalysisWord(!str_contains($text,$sample),'Se filtró texto de ejemplo.');
    for($i=0;$i<$z->numFiles;$i++){ $name=$z->getNameIndex($i);if(str_ends_with($name,'.xml')||str_ends_with($name,'.rels')){ $xml=new DOMDocument();assertAnalysisWord($xml->loadXML($z->getFromIndex($i),LIBXML_NONET),'Parte XML no válida: '.$name); }}
    $settings=new DOMDocument();$settings->loadXML($z->getFromName('word/settings.xml'));
    $settingsPath=new DOMXPath($settings);$settingsPath->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    assertAnalysisWord($settingsPath->evaluate('string(/w:settings/w:updateFields/@w:val)')==='false','No debe solicitar actualización de campos al abrir.');
    assertAnalysisWord($settingsPath->query('/w:settings/w:updateFields/preceding-sibling::w:footnotePr|/w:settings/w:updateFields/preceding-sibling::w:endnotePr|/w:settings/w:updateFields/preceding-sibling::w:hdrShapeDefaults')->length===0,'Orden inválido de updateFields.');
    assertAnalysisWord($settingsPath->query('//w:doNotExpandShiftReturn/preceding-sibling::w:compatSetting')->length===0,'Orden inválido de compatibilidad.');
    foreach(['footnote','endnote'] as $note)if($z->locateName('word/'.$note.'s.xml')===false){
        assertAnalysisWord($settingsPath->query('/w:settings/w:'.$note.'Pr/w:'.$note)->length===0,'Referencia a notas inexistentes.');
        assertAnalysisWord($x->query('//w:'.$note.'Reference')->length===0,'Contenido de nota inexistente.');
    }
    foreach($x->query('//w:p[starts-with(w:pPr/w:pStyle/@w:val,"Ttulo")]') as $heading)assertAnalysisWord((int)$x->evaluate('string(w:pPr/w:spacing/@w:before)',$heading)>=240,'Debe separar los apartados numerados.');
    $x->registerNamespace('w14','http://schemas.microsoft.com/office/word/2010/wordml');
    assertAnalysisWord($x->query('//w:body//w:p/@w14:paraId')->length===0,'Los patrones no deben repetir identificadores de párrafo.');
    $z->close();return [$text,$d];
}
foreach($fixtures as $section=>$data){
    $file="$dir/$section.docx";(new AnalisisWordService())->generate($section,$data,$context,$file);[$text]=readWord($file);
    assertAnalysisWord(str_contains($text,preg_replace('/^(?:I|A)\.\s*/u','',AnalisisWordService::TITLES[$section])),'Falta título: '.$section);
    if($section==='descripcion')assertAnalysisWord(str_contains($text,'Av. de Prueba 123, distrito de Los Olivos')&&str_contains($text,'Marcas discontinuas & señalización vertical'),'Faltan distrito o señalización.');
    if($section==='infracciones')assertAnalysisWord(str_contains($text,'no se encuentra incurso')&&str_contains($text,'Artículo 88.-'),'Falta evaluación o artículo.');
    if($section==='evidencias')assertAnalysisWord(str_contains($text,'De color rojo')&&!str_contains($text,'Esta evidencia fue localizada en:'),'Características o ubicación incorrectas.');
    if($section==='velocidad')assertAnalysisWord(str_contains($text,'D.S. Nº06-2009-MTC')&&str_contains($text,'Texto guardado')&&str_contains($text,'TEST-123'),'Faltan introducción, párrafos o vehículo.');
    (new AnalisisWordService())->generate($section,[],$context,"$dir/empty-$section.docx");readWord("$dir/empty-$section.docx");
    echo "$section: OK (completo y vacío).\n";
}
$seed=AnalisisWordService::descriptionFromItp(['fecha_itp'=>'2026-11-27','forma_via'=>'Vía principal','señalizacion_via1'=>'Señalización existente','descripcion_via1'=>'Calzada','localizacion_unidades'=>'Peatón: Ubicación final']);
assertAnalysisWord($seed['vias'][0]['control']==='Señalización existente'&&count($seed['vias'])===1&&$seed['posiciones'][0]['unidad']==='Peatón','Importación ITP incorrecta.');
(new AnalisisWordService())->generate('infracciones',['infracciones'=>[['involucrado_id'=>9,'vehiculo_id'=>8,'codigo'=>'Artículo 90.- Reglas generales','descripcion'=>'Contenido anterior']]],$context,"$dir/legacy.docx");[$text]=readWord("$dir/legacy.docx");assertAnalysisWord(str_contains($text,'Artículo 90.- Reglas generales')&&str_contains($text,'Contenido anterior'),'Se perdieron infracciones anteriores.');
$photoDir=dirname(__DIR__).'/uploads';if(!is_dir($photoDir))mkdir($photoDir,0775,true);
$photo=tempnam($photoDir,'qa_analysis_');$im=imagecreatetruecolor(300,180);imagefill($im,0,0,imagecolorallocate($im,65,105,140));imagepng($im,$photo);imagedestroy($im);
try{
    $photoData=$fixtures['descripcion'];$photoData['contenido']['vias'][0]['fotografia']='uploads/'.basename($photo);$photoData['contenido']['vias'][0]['pie']='Fotografía del expediente de prueba.';
    (new AnalisisWordService())->generate('descripcion',$photoData,$context,"$dir/descripcion-foto.docx");readWord("$dir/descripcion-foto.docx");
    $z=new ZipArchive();$z->open("$dir/descripcion-foto.docx");assertAnalysisWord($z->locateName('word/media/analisis-foto-1.png')!==false,'Falta fotografía propia.');$z->close();
}finally{unlink($photo);}
echo "Importación ITP, compatibilidad y fotografía: OK.\n";
// Exercise the same persisted-data loader used by the download, without touching MySQL.
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
foreach([
'CREATE TABLE accidentes_activos(id INTEGER, lugar TEXT, registro_sidpol TEXT, cod_dep TEXT, cod_prov TEXT, cod_dist TEXT)',
'CREATE TABLE ubigeo_distrito(cod_dep TEXT,cod_prov TEXT,cod_dist TEXT,nombre TEXT)',
'CREATE TABLE accidente_analisis_informe(accidente_id INTEGER,seccion TEXT,contenido TEXT,version INTEGER NOT NULL DEFAULT 1,PRIMARY KEY(accidente_id,seccion))',
'CREATE TABLE involucrados_vehiculos_activos(accidente_id INTEGER,vehiculo_id INTEGER,id INTEGER)',
'CREATE TABLE vehiculos(id INTEGER,placa TEXT,tipo_id INTEGER)',
'CREATE TABLE tipos_vehiculo(id INTEGER,nombre TEXT)',
'CREATE TABLE involucrados_personas_activos(id INTEGER,accidente_id INTEGER,vehiculo_id INTEGER,persona_id INTEGER,rol_id INTEGER)',
'CREATE TABLE personas(id INTEGER,nombres TEXT,apellido_paterno TEXT,apellido_materno TEXT)',
'CREATE TABLE participacion_persona(Id INTEGER,Nombre TEXT)',
'CREATE TABLE itp_activos(id INTEGER,accidente_id INTEGER,fecha_itp TEXT,hora_itp TEXT,forma_via TEXT,descripcion_via1 TEXT,señalizacion_via1 TEXT,localizacion_unidades TEXT)',
] as $sql)$db->exec($sql);
$db->exec("INSERT INTO accidentes_activos VALUES(1,'Lugar guardado','PRUEBA','15','01','17');INSERT INTO ubigeo_distrito VALUES('15','01','17','Los Olivos');INSERT INTO tipos_vehiculo VALUES(2,'Automóvil');INSERT INTO vehiculos VALUES(8,'TEST-123',2);INSERT INTO involucrados_vehiculos_activos VALUES(1,8,80);INSERT INTO personas VALUES(7,'Persona','Prueba','QA');INSERT INTO participacion_persona VALUES(1,'Conductor');INSERT INTO involucrados_personas_activos VALUES(9,1,8,7,1);INSERT INTO itp_activos VALUES(3,1,'2026-11-26','08:00','Vía anterior','Anterior','Anterior','');INSERT INTO itp_activos VALUES(4,1,'2026-11-27','08:30','Vía actual','Descripción actual','Marcas actuales','Peatón: Lugar');");
[$loaded,$loadedContext]=AnalisisWordService::load($db,1,'descripcion');
assertAnalysisWord($loaded['contenido']['vias'][0]['control']==='Marcas actuales'&&$loadedContext['accidente']['distrito']==='Los Olivos','Debe cargar ITP más reciente y distrito.');
$insert=$db->prepare('INSERT INTO accidente_analisis_informe(accidente_id,seccion,contenido) VALUES(?,?,?)');
foreach($fixtures as $section=>$fixture)$insert->execute([1,$section,json_encode($fixture,JSON_UNESCAPED_UNICODE)]);
foreach($fixtures as $section=>$fixture){[$loaded,$loadedContext]=AnalisisWordService::load($db,1,$section);if ($section==='descripcion') {assertAnalysisWord($loaded['contenido']['vias']===$fixture['contenido']['vias'],'Cambió vías.');assertAnalysisWord(count($loaded['contenido']['evidencias'])===count($fixtures['evidencias']['evidencias']),'No reutilizó evidencias.');} elseif ($section==='evidencias') {foreach ($loaded['evidencias'] as &$item) unset($item['id']);unset($item);assertAnalysisWord($loaded===$fixture,'Cambió el análisis de evidencia.');} else assertAnalysisWord($loaded===$fixture,'El loader cambió el contenido guardado: '.$section);assertAnalysisWord($loadedContext['vehicles'][8]['placa']==='TEST-123'&&$loadedContext['people'][9]['rol']==='Conductor','Falta contexto de vehículo o persona.');}
$db->exec("DELETE FROM accidente_analisis_informe WHERE seccion='infracciones'");
$db->prepare("UPDATE accidente_analisis_informe SET contenido=? WHERE seccion='causalidad'")->execute([json_encode(['infracciones'=>[['codigo'=>'88','descripcion'=>'Legacy','involucrado_id'=>9]]])]);
[$loaded]=AnalisisWordService::load($db,1,'infracciones');assertAnalysisWord($loaded['infracciones'][0]['descripcion']==='Legacy','No cargó infracciones legacy de causalidad.');
try{AnalisisWordService::load($db,999,'integral');throw new RuntimeException('Aceptó expediente inexistente.');}catch(RuntimeException $e){assertAnalysisWord($e->getMessage()==='Expediente no disponible.','Fallo inesperado con expediente inexistente.');}
require dirname(__DIR__).'/word_filename_helper.php';assertAnalysisWord(str_ends_with(uiat_docx_filename(['Análisis','velocidad','PRUEBA'],'analisis'),'.docx'),'Nombre de descarga incorrecto.');
echo "Carga persistida de siete apartados, contexto, ITP reciente, legacy y expediente inexistente: OK.\n";
// Native Word style/list regression: formatting must survive through the actual generator.
$manifest=json_decode(file_get_contents(dirname(__DIR__).'/plantillas/analisis/modelos.json'),true,32,JSON_THROW_ON_ERROR);
$w='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
$paragraphByText=static function(DOMXPath $xpath,string $text):DOMElement {
    foreach($xpath->query('/w:document/w:body/w:p') as $p){$value='';foreach($xpath->query('w:r/w:t',$p) as $t)$value.=$t->textContent;if($value===$text)return $p;}
    throw new RuntimeException('No se encontró el párrafo: '.$text);
};
foreach(array_keys($fixtures) as $section){
    $reference=new ZipArchive();$reference->open(dirname(__DIR__).'/plantillas/analisis/'.$section.'.docx');
    $generated=new ZipArchive();$generated->open("$dir/$section.docx");
    assertAnalysisWord(hash('sha256',$reference->getFromName('word/styles.xml'))===$manifest[$section]['styles_sha256'],'Se alteraron estilos al preparar '.$section);
    assertAnalysisWord(hash('sha256',$reference->getFromName('word/numbering.xml'))===$manifest[$section]['numbering_sha256'],'Se alteró numeración al preparar '.$section);
    foreach(['word/styles.xml','word/fontTable.xml'] as $part)assertAnalysisWord($reference->getFromName($part)===$generated->getFromName($part),'Se alteró '.$part.' en '.$section);
    $sourceNumbering=new DOMDocument();$sourceNumbering->loadXML($reference->getFromName('word/numbering.xml'));
    $outputNumbering=new DOMDocument();$outputNumbering->loadXML($generated->getFromName('word/numbering.xml'));
    $sourceXp=new DOMXPath($sourceNumbering);$sourceXp->registerNamespace('w',$w);$outputXp=new DOMXPath($outputNumbering);$outputXp->registerNamespace('w',$w);
    foreach($sourceXp->query('/w:numbering/w:abstractNum|/w:numbering/w:num') as $sourceNode){
        $attribute=$sourceNode->localName==='num'?'numId':'abstractNumId';$id=$sourceNode->getAttributeNS($w,$attribute);
        $outputNode=$outputXp->query('/w:numbering/w:'.$sourceNode->localName.'[@w:'.$attribute.'="'.$id.'"]')->item(0);
        assertAnalysisWord($outputNode && $sourceNode->C14N()===$outputNode->C14N(),'Se cambió la definición original '.$attribute.'='.$id.' de '.$section);
    }
    $document=new DOMDocument();$document->loadXML($generated->getFromName('word/document.xml'));$xpath=new DOMXPath($document);$xpath->registerNamespace('w',$w);
    $nativeLists=new \App\Support\WordListInstances($generated);
    $title=$paragraphByText($xpath,preg_replace('/^(?:I|A)\.\s*/u','',AnalisisWordService::TITLES[$section]));
    $numbering=$nativeLists->resolve($title);
    assertAnalysisWord($numbering!==null,'Título sin numeración nativa: '.$section);
    assertAnalysisWord($xpath->query('w:pPr/w:numPr/w:numId[@w:val="0"]',$title)->length===0,'Título con numeración desactivada: '.$section);
    if($section==='descripcion'){
        foreach([
            'DESCRIPCIÓN ANALÍTICA'=>['Ttulo1',0], 'INSPECCIÓN TÉCNICO POLICIAL'=>['Ttulo2',1],
            'Llegada al lugar del evento'=>['Ttulo3',2], 'Zona de conflicto'=>['Ttulo3',2],
            'Teniendo en consideración lo siguiente:'=>['Ttulo4',3], 'Se establece por aproximación:'=>['Ttulo4',3],
            'Medidas de la vía'=>['Ttulo3',2], 'Punto de Referencia (P.R.)'=>['Ttulo3',2], 'Referente a las Evidencias'=>['Ttulo3',2],
            'Área de impacto'=>['Ttulo5',4], 'Posiciones finales'=>['Ttulo3',2], 'Automóvil TEST-123'=>['Ttulo4',3], 'Peatón'=>['Ttulo4',3],
        ] as $text=>[$style,$level]){
            $p=$paragraphByText($xpath,$text);assertAnalysisWord($xpath->evaluate('string(w:pPr/w:pStyle/@w:val)',$p)===$style,'Nivel de estilo incorrecto: '.$text);
            $list=$nativeLists->resolve($p);assertAnalysisWord($list && $list['level']===$level,'Nivel de lista incorrecto: '.$text);
        }
        $attributeRows=[];
        foreach($xpath->query('/w:document/w:body/w:p') as $p)if($xpath->query('w:r/w:tab',$p)->length)$attributeRows[]=$p;
        assertAnalysisWord(count($attributeRows)===18,'Deben existir nueve atributos por cada vía.');
        $ids=[];
        foreach($attributeRows as $i=>$p){$list=$nativeLists->resolve($p);$ids[intdiv($i,9)][]=$list['id'];assertAnalysisWord($list['level']===0,'Atributo fuera del nivel alfabético.');}
        assertAnalysisWord(count(array_unique($ids[0]))===1 && count(array_unique($ids[1]))===1 && $ids[0][0]!==$ids[1][0],'Las listas a–i deben reiniciar por vía.');
        foreach(['Ubicación relativa al punto de referencia.'=>'1418','Posición final registrada.'=>'1176'] as $text=>$left){$p=$paragraphByText($xpath,$text);assertAnalysisWord($xpath->evaluate('string(w:pPr/w:ind/@w:left)',$p)===$left,'Sangría de cuerpo incorrecta: '.$text);}
    }
    $reference->close();$generated->close();
}
(new AnalisisWordService())->generate('integral',['parrafos'=>[['texto'=>"Primera línea\nSegunda línea"]]],$context,"$dir/native-linebreak.docx");
$z=new ZipArchive();$z->open("$dir/native-linebreak.docx");$d=new DOMDocument();$d->loadXML($z->getFromName('word/document.xml'));$x=new DOMXPath($d);$x->registerNamespace('w',$w);
assertAnalysisWord($x->query('//w:p[w:r/w:br]')->length===1 && $x->query('//w:p[w:r/w:br]/w:pPr/w:numPr/w:numId[@w:val="22"]')->length===1,'Shift+Enter debe conservarse dentro de un único párrafo numerado.');$z->close();
echo "Estilos fuente, numeración multinivel, títulos 1–5, sangrías, tabulaciones, reinicio por vía y Shift+Enter: OK.\n";
$defaults=\App\Services\DescripcionAnaliticaService::INSPECTION_DEFAULTS;
$normalized=\App\Services\DescripcionAnaliticaService::validate(['inspeccion'=>['metodo'=>" \n",'perennizacion'=>'']]);
assertAnalysisWord($normalized['inspeccion']['metodo']===$defaults['metodo'] && $normalized['inspeccion']['perennizacion']===$defaults['perennizacion'],'Faltan predeterminados al guardar campos vacíos.');
$custom=\App\Services\DescripcionAnaliticaService::validate(['inspeccion'=>['metodo'=>'Método personalizado.','perennizacion'=>'Técnica personalizada.']]);
assertAnalysisWord($custom['inspeccion']['metodo']==='Método personalizado.' && $custom['inspeccion']['perennizacion']==='Técnica personalizada.','Se sobrescribió contenido personalizado.');
[$defaultText]=readWord("$dir/empty-descripcion.docx");
foreach([$defaults['metodo'],'Planimétrica','Fotográfica','Descriptiva'] as $text)assertAnalysisWord(str_contains($defaultText,$text),'Falta predeterminado en Word: '.$text);
[$customText]=readWord("$dir/descripcion.docx");
assertAnalysisWord(str_contains($customText,'Método registrado por el investigador.')&&!str_contains($customText,$defaults['metodo']),'El Word sustituyó un método personalizado.');
echo "Puntos 2 y 3: predeterminados en campos vacíos y conservación de textos personalizados OK.\n";
// Complete ten-point description, including shared findings and typed conflict areas.
$structured=$fixtures['descripcion'];
$structured['contenido']['inspeccion']['referencia']='Poste N.º 4, en la acera oeste.';
$structured['contenido']['medidas']=[['detalle'=>'Calzada oeste','valor'=>'6'],['detalle'=>'Acera este','valor'=>'5.6'],['detalle'=>'Berma','valor'=>'0.6']];
$structured['contenido']['evidencias']=[['id'=>'ev_word_1','tipo'=>'Biológica','detalle'=>'Hallazgo biológico registrado.','ubicacion'=>'Ubicación biológica registrada.'],['id'=>'ev_word_2','tipo'=>'Material','detalle'=>'Fragmentos de faro.','ubicacion'=>'En la calzada oeste.'],['id'=>'ev_word_3','tipo'=>'Física','detalle'=>'Huella registrada.','ubicacion'=>'Carril derecho.']];
$structured['contenido']['aproximaciones']=array_map(fn($type)=>['tipo'=>$type,'titulo'=>'','descripcion'=>'Ubicación registrada con relación al punto de referencia.'],['impacto','despiste','volcadura','caida']);
$structured['contenido']['posiciones'][]=['unidad'=>'Peatón','ubicacion'=>'En la acera oeste, orientación norte.'];
$structured['contenido']=\App\Services\DescripcionAnaliticaService::validate($structured['contenido']);
(new AnalisisWordService())->generate('descripcion',$structured,$context,"$dir/descripcion-estructura.docx");
[$text]=readWord("$dir/descripcion-estructura.docx");
foreach(['Medidas de la vía','Calzada oeste : 06.00 m.','Acera este : 05.60 m.','Berma : 00.60 m.','Punto de Referencia (P.R.)','Referente a las Evidencias','Evidencia Biológica','Evidencia Material','Evidencia Física','Punto de despiste','Área de volcadura','Área de caída','Posiciones finales'] as $expected)assertAnalysisWord(str_contains($text,$expected),'Falta estructura o formato: '.$expected);
echo "Descripción 1–10, medidas normalizadas, punto de referencia, tres tipos de evidencias y cuatro zonas: OK.\n";
// Conflict areas follow the supplied police outline, not separate empty type groups.
$conflict=$fixtures['descripcion'];
$conflict['contenido']['aproximaciones']=[['tipo'=>'caida','titulo'=>'Área de caída del conductor de la unidad TEST-123','descripcion'=>'Primera área registrada.'],['tipo'=>'impacto','titulo'=>'Área de impacto de las unidades TEST-123 y TEST-456','descripcion'=>'Segunda área registrada.']];
(new AnalisisWordService())->generate('descripcion',$conflict,$context,"$dir/conflicto-formato.docx");
[$text,$conflictDom]=readWord("$dir/conflicto-formato.docx");
assertAnalysisWord(strpos($text,'Teniendo en consideración lo siguiente:')<strpos($text,'Se establece por aproximación:'),'Orden incorrecto de apartados a y b.');
assertAnalysisWord(strpos($text,'Área de caída del conductor')<strpos($text,'Área de impacto de las unidades TEST'),'Debe conservar el orden registrado de áreas.');
assertAnalysisWord(!str_contains($text,'Punto de despiste'),'No debe añadir tipos de áreas sin registrar.');
$xpath=new DOMXPath($conflictDom);$xpath->registerNamespace('w',$w);
$archive=new ZipArchive();$archive->open("$dir/conflicto-formato.docx");
$lists=new \App\Support\WordListInstances($archive);
$first=$lists->resolve($paragraphByText($xpath,'Área de caída del conductor de la unidad TEST-123'));
$second=$lists->resolve($paragraphByText($xpath,'Área de impacto de las unidades TEST-123 y TEST-456'));
assertAnalysisWord($first===$second&&$first['level']===4,'Áreas numeradas de forma consecutiva en el mismo nivel nativo.');
$archive->close();
echo "Zona de conflicto: apartados a/b, áreas consecutivas y orden registrado OK.\n";
