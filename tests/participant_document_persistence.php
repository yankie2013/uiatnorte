<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
require dirname(__DIR__).'/vendor/autoload.php';
use App\Repositories\DocumentoOccisoRepository;
use App\Services\DocumentoOccisoService;
use App\Services\UnidadesInformeService;
use App\Services\UnidadesInformeOutline;
use App\Services\UnidadesInformeWordService;
function assertDocument(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
// An isolated database: no production record is touched during save verification.
// SQLite lacks MySQL's UPDATE ... LIMIT; the fixture's primary-key predicate is unique.
final class ParticipantFixtureConnection extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if(str_starts_with($query,'UPDATE documento_occiso SET'))$query=preg_replace('/ LIMIT 1$/','',$query);
        return parent::prepare($query,$options);
    }
}
$connection=new ParticipantFixtureConnection('sqlite::memory:');$connection->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$connection->exec('CREATE TABLE personas(id INTEGER PRIMARY KEY,nombres TEXT,apellido_paterno TEXT,apellido_materno TEXT)');
$connection->exec("INSERT INTO personas VALUES(71,'Persona','Prueba','')");
$connection->exec('CREATE TABLE accidentes_activos(id INTEGER PRIMARY KEY,fecha_accidente TEXT,lugar TEXT,registro_sidpol TEXT)');
$connection->exec("INSERT INTO accidentes_activos VALUES(50,'2026-11-30','Lugar de prueba','PRUEBA')");
$fields=(new ReflectionClass(DocumentoOccisoRepository::class))->getConstant('FIELDS');
$connection->exec('CREATE TABLE documento_occiso(id INTEGER PRIMARY KEY AUTOINCREMENT,persona_id INTEGER,accidente_id INTEGER,'.implode(',',array_map(static fn($field)=>$field.' TEXT',$fields)).')');
$connection->exec('CREATE VIEW documento_occiso_activos AS SELECT * FROM documento_occiso');
$service=new DocumentoOccisoService(new DocumentoOccisoRepository($connection));
$id=$service->crear(['persona_id'=>71,'accidente_id'=>50,'fecha_levantamiento'=>'2026-11-30','hora_levantamiento'=>'10:00','lesiones_levantamiento'=>"Lesión original\nSegunda lesión",'presuntivo_levantamiento'=>'Diagnóstico original','numero_pericial'=>'PERICIAL-ORIGINAL','fecha_pericial'=>'2026-11-30','numero_protocolo'=>'PROTOCOLO-ORIGINAL','lesiones_protocolo'=>"EXAMEN EXTERNO:\n- HERIDA CONTUSA EN CUELLO\n- Excoriación frontal.\nEXAMEN INTERNO:\n- Fractura de cráneo.",'tratamiento_epicrisis'=>'Tratamiento conservado']);
$loaded=$service->detalle($id);
$submitted=array_intersect_key($loaded,array_flip($fields));$submitted['lesiones_levantamiento']="Lesión corregida\nSegunda lesión";$submitted['presuntivo_levantamiento']='Diagnóstico corregido';
$service->actualizar($id,$submitted);$updated=$service->detalle($id);
assertDocument((int)$connection->query('SELECT COUNT(*) FROM documento_occiso')->fetchColumn()===1,'Editing must update the original document, not create another copy.');
foreach(['numero_pericial'=>'PERICIAL-ORIGINAL','numero_protocolo'=>'PROTOCOLO-ORIGINAL','tratamiento_epicrisis'=>'Tratamiento conservado'] as $field=>$value)assertDocument($updated[$field]===$value,'Editing one tab must preserve '.$field);
$specimens=$submitted+['dosaje_sangre_protocolo'=>'0.50 g/L','dosaje_humor_vitreo_protocolo'=>'0.35 g/L','dosaje_orina_protocolo'=>'0.70 g/L','dosaje_sin_muestra_protocolo'=>'Resultado anterior sin muestra'];
$service->actualizar($id,$specimens);$updated=$service->detalle($id);
foreach(\App\Support\DosajeNecropsia::LABELS as $field=>$label)assertDocument($updated[$field]===$specimens[$field],'Specimen result must round-trip independently: '.$label);
assertDocument($updated['dosaje_sin_muestra_protocolo']==='Resultado anterior sin muestra','Legacy dosage must not be silently assigned to a specimen.');
assertDocument(\App\Support\DosajeNecropsia::fields('0.00 g/L')['dosaje_sangre_protocolo']==='','Unspecified old results must not be inferred as blood.');
assertDocument(\App\Support\DosajeNecropsia::fromInput(['dosaje_protocolo'=>'Resultado antiguo'])==='Resultado antiguo','Older callers must preserve the existing text format.');
$structured=$submitted+['dosaje_sangre_protocolo_cualitativo'=>'positivo','dosaje_sangre_protocolo_cuantitativo'=>'1.90','dosaje_humor_vitreo_protocolo_cualitativo'=>'negativo','dosaje_orina_protocolo_cualitativo'=>'positivo','dosaje_orina_protocolo_cuantitativo'=>'2.10'];
$service->actualizar($id,$structured);$updated=$service->detalle($id);
assertDocument($updated['dosaje_sangre_protocolo_cuantitativo']==='1.90'&&$updated['dosaje_humor_vitreo_protocolo_cualitativo']==='negativo','Structured qualitative and quantitative results must persist.');
$service->actualizar($id,['section'=>'epicrisis','nosocomio_epicrisis'=>'Hospital de prueba','tratamiento_epicrisis'=>'Tratamiento conservado','fecha_fallecimiento_epicrisis'=>'2026-12-08','hora_alta_epicrisis'=>'07:30']);
$updated=$service->detalle($id);
assertDocument($updated['fecha_fallecimiento_epicrisis']==='2026-12-08'&&$updated['hora_alta_epicrisis']==='07:30','Death date and existing discharge/death time must persist together.');
assertDocument($updated['numero_protocolo']==='PROTOCOLO-ORIGINAL'&&$updated['dosaje_sangre_protocolo_cuantitativo']==='1.90','Epicrisis edit must preserve the necropsy protocol.');
try{$service->actualizar($id,['section'=>'epicrisis','fecha_fallecimiento_epicrisis'=>'2026-02-30']);throw new LogicException('Invalid death date accepted.');}catch(InvalidArgumentException $expected){}
$report=UnidadesInformeService::assemble(['id'=>50],[],[['id'=>71,'persona_id'=>71,'involucrado_id'=>12,'nombres'=>'Persona','apellido_paterno'=>'Prueba','rol_nombre'=>'Peatón','lesion'=>'Fallecido']],['occiso'=>[$updated]],[],[],[],['version'=>0,'data'=>[]]);
$unit=$report['units'][0];$outline=UnidadesInformeOutline::build($unit);
$epicrisis=array_values(array_filter($outline,static fn($block)=>$block['title']==='Epicrisis'))[0];
assertDocument(str_contains($epicrisis['text'],'Fecha de fallecimiento: 08DIC2026')&&str_contains($epicrisis['text'],'Hora de alta o fallecimiento: 07:30'),'Report and previews must expose the saved death date and time.');
$acta=array_values(array_filter($outline,static fn($block)=>$block['title']==='Acta de levantamiento de cadáver'))[0];
assertDocument(str_contains($acta['text'],'Lesión corregida')&&str_contains($acta['text'],'Diagnóstico corregido'),'Report must immediately use the saved source data.');
assertDocument($acta['source_edit']['id']===$id,'Report edit action must reopen the same source record.');
$lesionGroups=\App\Support\LesionText::groups($updated['lesiones_protocolo']);
assertDocument(count($lesionGroups)===2&&count($lesionGroups[0]['items'])===2,'Necropsy headings and individual injuries must survive saving.');
assertDocument(str_contains(\App\Support\LesionText::html($updated['lesiones_protocolo']),'<strong>EXAMEN EXTERNO</strong>'),'Participant view must show necropsy headings.');
assertDocument(!str_contains(\App\Support\LesionText::html('CABEZA:'."\n".'- <script>alert(1)</script>'),'<script>'),'Lesion content must be escaped.');

$file=tempnam(sys_get_temp_dir(),'participant-save-');
try{
    (new UnidadesInformeWordService())->generate($report,$unit,$file);$zip=new ZipArchive();$zip->open($file);$xml=$zip->getFromName('word/document.xml');$zip->close();
    $dom=new DOMDocument();$dom->loadXML($xml);$xp=new DOMXPath($dom);$xp->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    assertDocument($xp->query('//w:r[w:t="EXAMEN EXTERNO"]/w:rPr/w:b[@w:val="true"]')->length>0,'Word must format necropsy section headings in bold.');
    assertDocument($xp->query('//w:p[w:r/w:t="HERIDA CONTUSA EN CUELLO"]/w:pPr/w:ind[@w:hanging="240"]')->length>0,'Each necropsy injury must retain its aligned dash in Word.');
    assertDocument($xp->query('//w:r[w:t="Dosaje etílico:"]/w:rPr/w:b[@w:val="true"]')->length===1,'Dosaje must have one formatted main heading.');
    foreach(['Sangre:','Humor vítreo:','Orina:'] as $specimen)assertDocument($xp->query('//w:r[w:t="'.$specimen.'"]/w:rPr/w:b[@w:val="true"]')->length===1,'Each recorded specimen needs a bold subtitle.');
    foreach(['Dosaje etílico:','Sangre:','Humor vítreo:','Orina:','Cualitativo: Positivo','Cualitativo: Negativo','Un gramo noventa centigramos de alcohol por litro de sangre','La muestra analizada presenta 1.90 g 0/00 de Alcohol Etilico','La muestra analizada no presenta alcohol etilico'] as $result)assertDocument(str_contains($xml,$result),'Word must distinguish each specimen: '.$result);
    assertDocument(str_contains($xml,'Fecha de fallecimiento: 08DIC2026')&&str_contains($xml,'Hora de alta o fallecimiento: 07:30'),'Word must contain the saved epicrisis date and time.');
    assertDocument(str_contains($xml,'Lesión corregida')&&str_contains($xml,'Diagnóstico corregido')&&str_contains($xml,'PERICIAL-ORIGINAL'),'Word download must reuse the edited record and preserve other sections.');
    foreach(['Sangre: Negativo; Conclusiones: No presenta alcohol',''] as $rawDose){
        $variant=$unit;$variant['people'][0]['docs']['occiso'][0]['dosaje_protocolo']=$rawDose;
        (new UnidadesInformeWordService())->generate($report,$variant,$file);
        $zip=new ZipArchive();$zip->open($file);$variantXml=$zip->getFromName('word/document.xml');$zip->close();
        $checkDom=new DOMDocument();$checkDom->loadXML($variantXml);$checkPath=new DOMXPath($checkDom);$checkPath->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        assertDocument($checkPath->query('//w:t[text()="Orina:" or text()="Humor vítreo:"]')->length===0,'Unrecorded specimens must not appear in the Word template.');
        assertDocument($checkPath->query('//w:t[text()="Dosaje etílico:"]')->length===($rawDose===''?0:1),'Empty dosage sections must not print their title.');
    }
}finally{unlink($file);}
echo "PASS: source update, no duplicate record, preserved hidden tabs, refreshed report and Word download use the same saved data.\n";

// Completing a pending section updates the same record and only that section.
$sectionId=$service->crear(['persona_id'=>71,'accidente_id'=>50,'section'=>'levantamiento','fecha_levantamiento'=>'2026-12-12','lugar_levantamiento'=>'Lugar original','numero_protocolo'=>'NO DEBE GUARDARSE']);
$initial=$service->detalle($sectionId);
assertDocument($initial['numero_protocolo']===null,'Creating a scoped section must ignore other section fields.');
assertDocument(\App\Support\OccisoSections::action($initial,'protocolo')==='Registrar protocolo de necropsia','Pending protocol has a register action.');
$service->actualizar($sectionId,['section'=>'protocolo','numero_protocolo'=>'PROTO-NUEVO','fecha_levantamiento'=>'2000-01-01']);
$afterProtocol=$service->detalle($sectionId);
assertDocument($afterProtocol['fecha_levantamiento']==='2026-12-12' && $afterProtocol['lugar_levantamiento']==='Lugar original','Registering protocol must preserve the lifting act.');
assertDocument(\App\Support\OccisoSections::action($afterProtocol,'protocolo')==='Editar protocolo de necropsia','Registered protocol has an edit action.');
$service->actualizar($sectionId,['section'=>'epicrisis','nosocomio_epicrisis'=>'Hospital de prueba']);
$afterEpicrisis=$service->detalle($sectionId);
assertDocument($afterEpicrisis['numero_protocolo']==='PROTO-NUEVO' && $afterEpicrisis['lugar_levantamiento']==='Lugar original','Epicrisis must preserve protocol and lifting.');
assertDocument(!\App\Support\OccisoSections::hasData($afterEpicrisis,'pericial'),'Other pending sections remain pending.');
$service->actualizar($sectionId,['section'=>'epicrisis','nosocomio_epicrisis'=>'']);
assertDocument(!\App\Support\OccisoSections::hasData($service->detalle($sectionId),'epicrisis'),'Clearing the selected section does not change other sections.');
$blocked=false;try{$service->actualizar($sectionId,['section'=>'desconocida']);}catch(InvalidArgumentException){$blocked=true;}
assertDocument($blocked,'Invalid document sections are rejected.');
echo "PASS: completar secciones pendientes en el mismo registro sin sobrescribir las demás.\n";
