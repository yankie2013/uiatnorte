<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
if(is_file(dirname(__DIR__).'/vendor/autoload.php'))require_once dirname(__DIR__).'/vendor/autoload.php';
if(!class_exists(\PhpOffice\PhpWord\PhpWord::class))require_once dirname(__DIR__).'/PHPWord-1.4.0/vendor/autoload.php';
use App\Services\UnidadesInformeService as U;
use App\Services\UnidadesInformeWordService;
function checkUnits(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
$vehicle=static fn(int $inv,int $id,string $ut,string $type='Unidad'):array=>['involucrado_id'=>$inv,'vehiculo_id'=>$id,'orden_participacion'=>$ut,'participacion_tipo'=>$type,'tipo_nombre'=>$type==='Combinado vehicular 2'?'Semirremolque':'Automóvil','placa'=>'TEST-'.$id,'largo_mm'=>'4.30','ancho_mm'=>'1.70','alto_mm'=>'1.50','color'=>'Gris','marca_nombre'=>'Marca de prueba'];
$person=static fn(int $inv,int $id,?int $veh,string $role,string $condition):array=>['involucrado_id'=>$inv,'persona_id'=>$id,'id'=>$id,'vehiculo_id'=>$veh,'rol_nombre'=>$role,'lesion'=>$condition,'nombres'=>'Persona '.$id,'apellido_paterno'=>'Prueba','edad'=>50,'domicilio'=>'Domicilio actual','snapshot_guardado'=>1,'edad_snapshot'=>24,'domicilio_snapshot'=>'Domicilio del expediente'];
$vehicles=[$vehicle(10,100,'UT-1'),$vehicle(20,200,'UT-2','Combinado vehicular 1'),$vehicle(21,201,'UT-2','Combinado vehicular 2')];
$people=[$person(1,1,100,'Conductor','Ileso'),$person(2,2,100,'Ocupante','Herido'),$person(3,3,200,'Conductor','Fallecido'),$person(4,4,201,'Pasajero','Herido'),$person(5,5,null,'Peatón','Occiso'),$person(6,6,100,'Testigo presencial','Ileso')];
$docs=['lc'=>[['id'=>1,'persona_id'=>1,'numero'=>'LICENCIA-PRUEBA']], 'dosaje'=>[['id'=>2,'persona_id'=>3,'numero'=>'DOSAJE-PRUEBA','resultado_cuantitativo'=>'0.00']], 'rml'=>[['id'=>3,'persona_id'=>2,'numero'=>'RML-PRUEBA']], 'manifestacion'=>[['id'=>4,'persona_id'=>1,'fecha'=>'2026-11-30']], 'occiso'=>[['id'=>5,'persona_id'=>3,'numero_pericial'=>'PERICIAL-PRUEBA','presuntivo_levantamiento'=>'Diagnóstico registrado','lesiones_levantamiento'=>"Lesión 1\nLesión 2"]], 'abogados'=>[]];
$vehicleDocs=[['id'=>1,'involucrado_vehiculo_id'=>10,'numero_soat'=>'SOAT-PRUEBA','danos_peritaje'=>"Daño A\nDaño B"], ['id'=>2,'involucrado_vehiculo_id'=>999,'vehiculo_id'=>100,'numero_soat'=>'OTRO-EXPEDIENTE']];
$owners=[['id'=>1,'vehiculo_inv_id'=>10,'tipo_propietario'=>'JURIDICA','razon_social'=>'Empresa de prueba','ruc'=>'20123456789','rep_nombres'=>'Representante','rep_apellido_paterno'=>'Prueba','propietario_persona_id'=>null,'representante_persona_id'=>80]];
$families=[['fallecido_inv_id'=>5,'familiar_persona_id'=>90,'nombres'=>'Familiar','apellido_paterno'=>'Prueba','parentesco'=>'Hijo']];
$saved=['version'=>2,'data'=>['vehiculo'=>['10'=>['sentido'=>'De norte a sur','recorrido'=>'Ruta verificada <script>alert(1)</script>']],'persona'=>['1'=>['record'=>'Récord registrado']]]];
$report=U::assemble(['id'=>50,'registro_sidpol'=>'PRUEBA'],$vehicles,$people,$docs,$vehicleDocs,$owners,$families,$saved);
checkUnits(count($report['units'])===3,'Expected one car, one combined unit and one pedestrian.');
[$car,$combined,$pedestrian]=$report['units'];
checkUnits(count($combined['vehicles'])===2,'Combined components must remain together.');
checkUnits(array_column($car['people'],'involucrado_id')===[1,2],'Car must contain its driver and injured occupant, excluding witness.');
checkUnits(array_column($combined['people'],'involucrado_id')===[3,4],'Combined unit must retain people linked to either component.');
checkUnits($car['people'][0]['edad']===24 && $car['people'][0]['domicilio']==='Domicilio del expediente','Historical snapshot must be respected.');
checkUnits(count($car['vehicles'][0]['docs'])===1,'Document associated with another case must not leak through shared vehicle ID.');
checkUnits(count($pedestrian['people'][0]['families'])===1,'Deceased pedestrian needs own family.');
checkUnits(count($car['people'][0]['docs']['lc'])===1 && !$car['people'][1]['docs']['lc'],'Personal documents must stay with their owner.');
$deadBlocks=U::personSections($combined['people'][0]);$titles=array_column($deadBlocks,'title');
checkUnits(in_array('Acta de levantamiento de cadáver',$titles,true)&&in_array('Protocolo de necropsia',$titles,true),'Deceased person must expose their diligences.');
checkUnits(!in_array('Certificado médico legal',$titles,true),'Do not show living-person medical section for deceased.');
$injuredTitles=array_column(U::personSections($car['people'][1]),'title');
checkUnits(in_array('Informe de Medicina Legal',$injuredTitles,true)&&!in_array('Licencia de conducir',$injuredTitles,true),'Injured occupant gets RML without driver-specific licence.');
// Passenger/occupant sections follow condition without driver-only material.
foreach(['Pasajero','Ocupante'] as $role){
    $base=$car['people'][1];$base['rol_nombre']=$role;$base['lesion']='Ileso';
    $base['docs']['abogados']=[['nombres'=>'Abogado']];
    checkUnits(array_column(U::personSections($base),'title')===['Generales de ley','Manifestación'],'Uninjured '.$role.' must only show law details and statement.');
    $base['lesion']='Lesionada';$medicalSections=U::personSections($base);
    checkUnits(array_column($medicalSections,'title')===['Generales de ley','Manifestación','Informe de Medicina Legal'],'Injured '.$role.' must have the medical report only.');
    $medical=$medicalSections[2];
    foreach(['Número del informe','Atención facultativa','Incapacidad médico legal','Lesiones ocasionadas','Oficio que solicitó el informe médico','Nosocomio donde fue atendido'] as $field)checkUnits(array_key_exists($field,$medical['pairs']),'Missing editable medical field: '.$field);
    $personUnit=['vehicles'=>[],'people'=>[$base],'owners'=>[]];
    $medicalOutline=\App\Services\UnidadesInformeOutline::build($personUnit);
    $medicalBlock=array_values(array_filter($medicalOutline,static fn($b)=>$b['title']==='Informe de Medicina Legal'))[0];
    checkUnits($medicalBlock['type']==='pairs','Medical fields must remain individually editable.');
    $base['narrative']['apartados'][$medicalBlock['key']]=['campos'=>['Lesiones ocasionadas'=>'Lesión registrada','Oficio que solicitó el informe médico'=>'Oficio 123','Nosocomio donde fue atendido'=>'Hospital de prueba']];
    $personUnit['people']=[$base];$filled=\App\Services\UnidadesInformeOutline::build($personUnit);
    checkUnits(array_values(array_filter($filled,static fn($b)=>$b['title']==='Informe de Medicina Legal'))[0]['pairs']['Nosocomio donde fue atendido']==='Hospital de prueba','Medical field edits must reload.');
    $base['lesion']='Occiso';$base['docs']['occiso']=[];
    $deceasedTitles=array_column(U::personSections($base),'title');
    foreach(['Acta de levantamiento de cadáver','Informe pericial de recepción de cadáver','Protocolo de necropsia','Epicrisis','Dosaje etílico'] as $title)checkUnits(in_array($title,$deceasedTitles,true),'Missing deceased document: '.$title);
    foreach(['Licencia de conducir','Antecedentes policiales','Requisitorias','Informe de Medicina Legal'] as $title)checkUnits(!in_array($title,$deceasedTitles,true),'Inapplicable deceased passenger section: '.$title);
}
// Save to actual PDO storage, including optimistic concurrency and wrong-case rejection.
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE accidente_analisis_informe(accidente_id INTEGER,seccion TEXT,contenido TEXT,version INTEGER DEFAULT 1,PRIMARY KEY(accidente_id,seccion))');
$pdo->exec('CREATE TABLE involucrados_vehiculos_activos(id INTEGER,accidente_id INTEGER)');
$pdo->exec('CREATE TABLE involucrados_personas_activos(id INTEGER,accidente_id INTEGER)');
$pdo->exec('INSERT INTO involucrados_vehiculos_activos VALUES(10,50),(99,51)');
$pdo->exec('INSERT INTO involucrados_personas_activos VALUES(1,50)');
$service=new U($pdo);checkUnits($service->save(50,'vehiculo',10,0,['sentido'=>'De norte a sur','recorrido'=>'Ruta verificada'])===1,'First save failed.');
checkUnits($service->save(50,'persona',1,1,['record'=>'Récord completo'])===2,'Second save failed.');
checkUnits($service->saved(50)['data']['vehiculo'][10]['sentido']==='De norte a sur','Saving another record must preserve existing texts.');
try{$service->save(50,'vehiculo',10,1,['sentido'=>'Conflicto']);throw new Exception('Stale version accepted');}catch(RuntimeException $e){checkUnits($e->getCode()===409,'Stale save must return conflict');}
try{$service->save(50,'vehiculo',99,2,[]);throw new Exception('Cross-case save accepted');}catch(InvalidArgumentException $e){}
try{$service->save(50,'vehiculo',10,2,['inventado'=>'Dato']);throw new Exception('Unknown field accepted');}catch(InvalidArgumentException $e){}
try{$service->save(50,'persona',1,2,['record'=>str_repeat('x',20001)]);throw new Exception('Oversized text accepted');}catch(InvalidArgumentException $e){}
checkUnits(U::imagePath('../.env')===null && U::imagePath('https://example.com/image.jpg')===null,'Only local upload photos can be shown.');
// Numbered outline is shared by the report and the Word; drafts override one section only.
// All report variants use the same manifestation narrative and scoped lawyer.
$manifestContext=['responsable_documento'=>['unidad'=>'Unidad de Investigación de Accidentes de Tránsito Norte'],'fiscal_nombre'=>'Fiscal de prueba','fiscal_cargo'=>'Fiscal adjunto','fiscalia_nombre'=>'Fiscalía de prueba'];
$manifestRow=['id'=>7,'persona_id'=>1,'fecha'=>'2023-09-02','horario_inicio'=>'16:30:00'];
$manifestLawyer=['persona_id'=>1,'nombres'=>'Abogado','apellido_paterno'=>'Prueba','registro'=>'63307','celular'=>'950609655','email'=>'abogado@example.test','domicilio_procesal'=>'Dirección procesal de prueba'];
foreach(['Conductor','Ocupante','Peatón'] as $role){
    $subject=$person(1,1,100,$role,'Ileso');$subject['report_context']=$manifestContext;
    $subject['docs']=['manifestacion'=>[$manifestRow],'abogados'=>[$manifestLawyer,['persona_id'=>999,'nombres'=>'NO CORRESPONDE']]];
    $unit=['vehicles'=>[],'people'=>[$subject],'owners'=>[]];
    $manifestBlocks=\App\Services\UnidadesInformeOutline::build($unit);
    $manifest=array_values(array_filter($manifestBlocks,static fn($b)=>$b['title']==='Manifestación'))[0];
    checkUnits(str_starts_with($manifest['text'],'Recibida el 02SET2023 a las 16:30 horas, en la oficina de la Unidad'),'Manifestation must follow the requested opening for every role.');
    foreach(['Abogado Prueba','registro 63307','950609655','abogado@example.test','Dirección procesal de prueba','Fiscal de prueba','Fiscal adjunto de Fiscalía de prueba'] as $expected)checkUnits(str_contains($manifest['text'],$expected),'Missing manifestation detail: '.$expected);
    foreach($manifestBlocks as $candidate)if($candidate['title']==='Abogado defensor')checkUnits(!str_contains($candidate['text'],'Abogado Prueba'),'Lawyer details included in the manifestation must not repeat in a separate block.');
    checkUnits(!str_contains($manifest['text'],'NO CORRESPONDE'),'Manifestation must exclude another person’s lawyer.');
}
$owner=['id'=>1,'manifestaciones'=>[$manifestRow],'abogados'=>[$manifestLawyer],'report_context'=>$manifestContext];
$ownerOutline=\App\Services\UnidadesInformeOutline::build(['vehicles'=>[],'people'=>[],'owners'=>[$owner]]);
checkUnits(!in_array('Abogado del propietario o representante',array_column($ownerOutline,'title'),true),'Owner lawyer details must not repeat after the manifestation.');
$withoutManifest=$owner;$withoutManifest['manifestaciones']=[];
checkUnits(in_array('Abogado del propietario o representante',array_column(\App\Services\UnidadesInformeOutline::build(['vehicles'=>[],'people'=>[],'owners'=>[$withoutManifest]]),'title'),true),'Lawyer details must remain available when no manifestation is recorded.');
checkUnits(str_contains(array_values(array_filter($ownerOutline,static fn($b)=>$b['title']==='Manifestación'))[0]['text'],'Abogado Prueba'),'Owner manifestations must use the shared format.');
$relative=$person(3,3,100,'Conductor','Fallecido');$relative['families']=[['familiar_persona_id'=>1,'manifestaciones'=>[$manifestRow],'abogados'=>[$manifestLawyer],'report_context'=>$manifestContext]];
$relativeOutline=\App\Services\UnidadesInformeOutline::build(['vehicles'=>[],'people'=>[$relative],'owners'=>[]]);
checkUnits(array_values(array_filter($relativeOutline,static fn($b)=>$b['title']==='Manifestación del familiar'))[0]['source_edit']['persona_id']===1,'Family manifestation must open the relative’s record, not the deceased participant.');
checkUnits(str_contains(array_values(array_filter($relativeOutline,static fn($b)=>$b['title']==='Manifestación del familiar'))[0]['text'],'Abogado Prueba'),'Family manifestations must use the shared format.');
$deathOutline=\App\Services\UnidadesInformeOutline::build($combined);
$acta=array_values(array_filter($deathOutline,static fn($block)=>$block['title']==='Acta de levantamiento de cadáver'))[0];
checkUnits($acta['source_edit']['page']==='documento_occiso_editar.php'&&$acta['source_edit']['id']===5&&$acta['source_edit']['section']==='levantamiento','Report must open the same deceased document in its requested section.');

$reception=array_values(array_filter($deathOutline,static fn($block)=>$block['title']==='Informe pericial de recepción de cadáver'))[0];
checkUnits(str_starts_with($reception['text'],'N.° PERICIAL-PRUEBA, de fecha '),'Reception report must use the supplied narrative format and saved number.');
checkUnits(str_contains($reception['text'],'expedido por la DITANFOR-Lima')&&str_contains($reception['text'],'correspondiente a Q.E.V.F. '.U::name($combined['people'][0])),'Reception report must identify the deceased participant.');
checkUnits(str_starts_with($acta['text'],'Diligencia llevada a cabo el '),'Levantamiento must use the supplied narrative format.');
checkUnits(str_contains($acta['text'],"Descripción de lesiones:\n- Lesión 1\n- Lesión 2"),'Levantamiento injuries must appear as individual bullets.');
checkUnits(str_contains($acta['text'],"Diagnóstico presuntivo de muerte\n“Diagnóstico registrado”"),'Levantamiento must use the saved diagnosis, never a sample diagnosis.');
$outline=\App\Services\UnidadesInformeOutline::build($car);
$numbered=[];foreach($outline as $b)$numbered[$b['title']]=$b['number'];
checkUnits($numbered['Características']==='1.'&&$numbered['Medidas']==='2.'&&$numbered['Documentos']==='5.','Vehicle report numbering is missing.');
checkUnits(in_array('7.',array_column($outline,'number'),true),'Driver must follow the six vehicle sections.');
$law=array_values(array_filter($outline,static fn($b)=>$b['title']==='Generales de ley'))[0];
checkUnits($law['type']==='text'&&str_contains($law['text'],'Persona 1')&&str_contains($law['text'],'24 años'),'Generales de ley must be a generated paragraph using the historical snapshot.');
$carDraft=$car;
$carDraft['people'][0]['narrative']['apartados'][$law['key']]=['texto'=>'Generales completadas para este informe.'];
$changed=\App\Services\UnidadesInformeOutline::build($carDraft);
checkUnits(in_array('Generales completadas para este informe.',array_column($changed,'text'),true),'Saved paragraph override not applied.');
$service->save(50,'persona',1,2,['apartados'=>[$law['key']=>['texto'=>'Generales completadas']]]);
checkUnits($service->saved(50)['data']['persona'][1]['apartados'][$law['key']]['texto']==='Generales completadas','Report section did not persist.');
$service->save(50,'persona',1,3,['apartados'=>[$law['key']=>null]]);
checkUnits(!isset($service->saved(50)['data']['persona'][1]['apartados'][$law['key']]),'Restoring expedition data must remove the override.');
$service->save(50,'vehiculo',10,4,['apartados'=>['caracteristicas-base'=>['campos'=>['Color'=>'Azul']]]]);
checkUnits($service->saved(50)['data']['vehiculo'][10]['apartados']['caracteristicas-base']['campos']['Color']==='Azul','Structured field edit did not persist.');
try{U::validateDrafts(['bad key'=>['texto'=>'x']]);throw new Exception('Invalid key accepted');}catch(InvalidArgumentException $e){}
try{U::validateDrafts(['key'=>['texto'=>str_repeat('x',20001)]]);throw new Exception('Long draft accepted');}catch(InvalidArgumentException $e){}
$characteristics=array_values(array_filter($outline,static fn($b)=>$b['title']==='Características'))[0];
$colorDraft=$car;$colorDraft['vehicles'][0]['narrative']['apartados'][$characteristics['key']]=['campos'=>['Color'=>'Azul']];
$colorBlocks=\App\Services\UnidadesInformeOutline::build($colorDraft);
$colorBlock=array_values(array_filter($colorBlocks,static fn($b)=>$b['title']==='Características'))[0];
checkUnits($colorBlock['pairs']['Color']==='Gris'&&$colorBlock['legacy_draft']['campos']['Color']==='Azul','Vehicle source data must take precedence while preserving previous report drafts.');
$ticket=array_values(array_filter($outline,static fn($b)=>$b['title']==='Detalles de papeletas impuestas'))[0];
checkUnits($ticket['type']==='table'&&$ticket['columns']===['Entidad','Papeleta','Fecha PIT','Falta'],'Papeletas must use the report table.');
$ticketRows=[['Entidad'=>'Entidad de prueba','Papeleta'=>'123','Fecha PIT'=>'2026-11-30','Falta'=>'G-01']];
$ticketDraft=$car;$ticketDraft['people'][0]['narrative']['apartados'][$ticket['key']]=['filas'=>$ticketRows];
$ticketBlocks=\App\Services\UnidadesInformeOutline::build($ticketDraft);
checkUnits(array_values(array_filter($ticketBlocks,static fn($b)=>$b['title']==='Detalles de papeletas impuestas'))[0]['rows']===$ticketRows,'Saved table rows not restored.');
checkUnits(U::validateDrafts([$ticket['key']=>['filas'=>$ticketRows]])[$ticket['key']]['filas']===$ticketRows,'Valid table draft rejected.');
$pdo->exec('CREATE TABLE propietario_vehiculo_activos(id INTEGER,accidente_id INTEGER)');$pdo->exec('INSERT INTO propietario_vehiculo_activos VALUES(1,50),(2,51)');
checkUnits($service->save(50,'propietario',1,5,['apartados'=>['generales-base'=>['texto'=>'Propietario del informe']]])===6,'Owner report section must be editable.');
try{$service->save(50,'propietario',2,6,[]);throw new Exception('Cross-case owner accepted');}catch(InvalidArgumentException $e){}
$case=50;$editable=true;$csrf='fixture';ob_start();require dirname(__DIR__).'/partials/unidades_informe_vista.php';$html=ob_get_clean();
checkUnits(!str_contains($html,'<script>alert(1)</script>')&&str_contains($html,'&lt;script&gt;'),'Narrative must be HTML escaped.');
checkUnits(!str_contains($html,'Testigo presencial'),'Witnesses must not appear in unit report.');
checkUnits(str_contains($html,'uri-document-list')&&str_contains($html,'<li>Certificado SOAT N.º SOAT-PRUEBA'),'Documents must display as a dash list in the report view.');
checkUnits(substr_count($html,'data-unit-panel=')===3,'Expected one panel per actual unit/person.');
$dir=dirname(__DIR__).'/tmp/unidades-informe-qa';if(!is_dir($dir))mkdir($dir,0775,true);
file_put_contents($dir.'/fixture.html','<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><base href="../../"><style>body{font-family:Arial,sans-serif;padding:18px;background:#f3f7fc;max-width:1100px;margin:auto}.btn-shell{display:inline-flex;border:1px solid #cbdcf0;border-radius:9px;padding:9px 13px;text-decoration:none;color:#315d91;background:#fff;font:inherit;font-size:12px;cursor:pointer}button:disabled{opacity:.5}</style><body>'.$html.'</body></html>');
$editable=false;ob_start();require dirname(__DIR__).'/partials/unidades_informe_vista.php';$readonly=ob_get_clean();checkUnits(!str_contains($readonly,'data-participant-document'),'Read-only viewers must not see source editors.');
checkUnits(!str_contains($readonly,'data-edit-block='),'Read-only viewers must not see editors.');
foreach($report['units'] as $i=>$unit){
    $path=$dir.'/unidad-'.($i+1).'.docx';(new UnidadesInformeWordService())->generate($report,$unit,$path);
    $zip=new ZipArchive();checkUnits($zip->open($path)===true,'Invalid generated Word.');
    for($j=0;$j<$zip->numFiles;$j++)if(str_ends_with($zip->getNameIndex($j),'.xml')){$dom=new DOMDocument();checkUnits($dom->loadXML($zip->getFromIndex($j),LIBXML_NONET),'Invalid Word XML.');}
    $text=strip_tags($zip->getFromName('word/document.xml'));
    checkUnits(!str_contains($text,'${'),'Word contains unfilled markers.');
    if($i===0)checkUnits(str_contains($text,'De norte a sur')&&str_contains($text,'LICENCIA-PRUEBA')&&!str_contains($text,'OTRO-EXPEDIENTE'),'Word must contain saved text and own documents.');
    if($i===1)checkUnits(str_contains($text,'TEST-200')&&str_contains($text,'TEST-201')&&str_contains($text,'PERICIAL-PRUEBA'),'Combined Word must contain both vehicles and deceased data.');
    $model=new ZipArchive();$model->open(dirname(__DIR__).'/plantillas/unidades/'.UnidadesInformeWordService::model($unit).'.docx');
    foreach(['word/styles.xml','word/theme/theme1.xml','word/header1.xml','word/footer1.xml'] as $part)checkUnits($zip->getFromName($part)===$model->getFromName($part),'Source formatting changed: '.$part);
    $doc=new DOMDocument();$doc->loadXML($zip->getFromName('word/document.xml'));$x=new DOMXPath($doc);$x->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    if($i===0){
        $documentParagraph=$x->query('//w:p[w:r/w:t[contains(.,"Certificado SOAT N.º SOAT-PRUEBA")]]')->item(0);
        checkUnits($documentParagraph!==null,'Vehicle document paragraph missing.');
        checkUnits($x->query('w:r/w:t[text()="-"]',$documentParagraph)->length===1&&$x->query('w:r/w:tab',$documentParagraph)->length===1,'Vehicle documents must use aligned dashes.');
        checkUnits($x->evaluate('string(w:pPr/w:ind/@w:hanging)',$documentParagraph)==='240','Document continuation lines need hanging indentation.');
    }
    if($i===0){
        $damageA=$x->query('//w:tr[w:tc/w:p/w:r/w:t="Daño A"]')->item(0);
        $damageB=$x->query('//w:tr[w:tc/w:p/w:r/w:t="Daño B"]')->item(0);
        checkUnits($damageA!==null&&$damageB!==null&&!$damageA->isSameNode($damageB),'Each damage must use a separate table row.');
        foreach([$damageA,$damageB] as $row)checkUnits($x->query('w:tc/w:p/w:r/w:t[text()="-"]',$row)->length===1,'Each damage must have its own aligned dash.');
    }
    if($i===1){
        foreach(['Lesión 1','Lesión 2'] as $injury){
            $paragraph=$x->query('//w:p[w:r/w:t="'.$injury.'"]')->item(0);
            checkUnits($paragraph!==null,'Each injury must have its own paragraph.');
            checkUnits($x->evaluate('string(w:pPr/w:ind/@w:hanging)',$paragraph)==='240'&&$x->query('w:r/w:tab',$paragraph)->length===1,'Injury continuation lines must align using hanging indentation and a tab.');
        }
        foreach(['Descripción de lesiones:','Diagnóstico presuntivo de muerte'] as $subtitle){
            checkUnits($x->query('//w:r[w:t="'.$subtitle.'"]/w:rPr/w:b[@w:val="true"]')->length>0,'Acta subtitles must be bold.');
        }
    }
    $source=new DOMDocument();$source->loadXML($model->getFromName('word/document.xml'));$sx=new DOMXPath($source);$sx->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    checkUnits($x->query('//w:sectPr')->item(0)->C14N()===$sx->query('//w:sectPr')->item(0)->C14N(),'Page margins/header references must match the model.');
    $headingIds=[];
    foreach($x->query('//w:body/w:p[w:pPr/w:numPr]') as $paragraph){
        $style=$x->evaluate('string(w:pPr/w:pStyle/@w:val)',$paragraph);
        if(str_starts_with($style,'Ttulo')){checkUnits((int)$x->evaluate('string(w:pPr/w:spacing/@w:before)',$paragraph)>=240,'Numbered headings need a visible gap from the preceding section.');$headingIds[]=$x->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)',$paragraph);checkUnits(!preg_match('/^(?:[IVX]+|[A-Z]|[0-9]+)[.)]\s/u',$paragraph->textContent),'Heading must use Word numbering, not typed prefixes.');}
    }
    checkUnits(count(array_unique($headingIds))===1,'All heading levels must share a real multilevel list.');
    $nums=new DOMDocument();$nums->loadXML($zip->getFromName('word/numbering.xml'));
    checkUnits($nums->documentElement->lastChild->localName==='numIdMacAtCleanup','Numbering cleanup marker must follow all list instances.');
    $x->registerNamespace('w14','http://schemas.microsoft.com/office/word/2010/wordml');
    checkUnits($x->query('//w:body//w:p/@w14:paraId')->length===0,'Repeated patterns must not carry source paragraph IDs.');
    $settings=new DOMDocument();$settings->loadXML($zip->getFromName('word/settings.xml'));
    $settingsPath=new DOMXPath($settings);$settingsPath->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    checkUnits($settingsPath->evaluate('string(/w:settings/w:updateFields/@w:val)')==='false','Unit downloads must not request automatic field updates on open.');
    foreach(['footnote','endnote'] as $note){
        if($zip->locateName('word/'.$note.'s.xml')===false){
            checkUnits($settingsPath->query('/w:settings/w:'.$note.'Pr/w:'.$note)->length===0,'Settings must not refer to missing '.$note.' separators.');
            checkUnits($x->query('//w:'.$note.'Reference')->length===0,'Document must not refer to missing '.$note.' content.');
        }
    }
    checkUnits($settingsPath->query('/w:settings/w:updateFields/preceding-sibling::w:hdrShapeDefaults|/w:settings/w:updateFields/preceding-sibling::w:footnotePr|/w:settings/w:updateFields/preceding-sibling::w:endnotePr')->length===0,'updateFields must precede shape defaults and note properties.');
    checkUnits($settingsPath->query('//w:doNotExpandShiftReturn/preceding-sibling::w:compatSetting')->length===0,'Compatibility flags must precede compatSetting.');
    $model->close();
    $zip->close();
}
echo "PASS: unit grouping, linked people, snapshots, documents, deceased/ injured sections, persistence, conflict, scope, escaping, read-only view and three Word exports.\n";
