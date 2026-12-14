<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap/app.php';
require dirname(__DIR__) . '/app/Support/DatosGeneralesInforme.php';

use function App\Support\DatosGeneralesInforme\{load, summary_lines_doc, summary_relato_doc, ordered_unit_people};

function checkDgi(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}

// Read-only query fixture: exercises the shared loader without a running MySQL server.
final class DgiStatement extends PDOStatement {
    private int $index = 0;
    public function __construct(private array $rows, private int $case, private bool $intervention = false) {}
    public function execute(?array $params = null): bool {
        checkDgi(array_values($params ?? []) === ($this->intervention ? [$this->case, \App\Support\InterventionSections::SECTION] : [$this->case]), 'Query must stay scoped to the requested case.');
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
        return $this->rows[$this->index++] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {return $this->rows;}
}
final class DgiConnection extends PDO {
    public array $fixtures;
    public function __construct(array $fixtures) {$this->fixtures = $fixtures;}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        preg_match('/\bFROM\s+(\w+)/i', $query, $match);
        $table = str_starts_with($query, 'SELECT m.id,') ? 'Manifestacion_activos' : ($match[1] ?? '');
        checkDgi(array_key_exists($table, $this->fixtures), 'Unexpected query: ' . $table);
        $intervention = str_contains($query, 'SELECT contenido, version FROM accidente_analisis_informe');
        $rows = $intervention ? array_values(array_filter($this->fixtures[$table], static fn($row)=>$row['seccion'] === \App\Support\InterventionSections::SECTION)) : $this->fixtures[$table];
        return new DgiStatement($rows, 50, $intervention);
    }
}
$person = static fn(int $id, string $role, ?int $vehicle, string $ut, string $lesion = 'Ileso'): array => [
    'involucrado_id'=>$id, 'persona_id'=>$id, 'vehiculo_id'=>$vehicle, 'rol_nombre'=>$role,
    'orden_participacion'=>$ut, 'orden_persona'=>(string) $id, 'lesion'=>$lesion,
    'nombres'=>'Persona ' . $id, 'apellido_paterno'=>'Prueba', 'edad'=>44, 'nacionalidad'=>'Peruana',
];
$fixtures = [
    'Manifestacion_activos'=>[],
    'documento_vehiculo_activos'=>[],
    'documento_dosaje'=>[],
    'actas_visualizacion_activos'=>[],
    'propietario_vehiculo_activos'=>[],
    'accidentes_activos'=>[['id'=>50, 'lugar'=>'Av. Prueba 100', 'distrito_nombre'=>'Los Olivos', 'comisaria_nombre'=>'PRO', 'nro_informe_policial'=>'075-2026', 'fiscalia_nombre'=>'Fiscalía de prueba', 'fecha_accidente'=>'2026-06-15 05:15:00']],
    'accidente_modalidad_activos'=>[['nombre'=>'Atropello'], ['nombre'=>'Fuga']],
    'accidente_consecuencia_activos'=>[['nombre'=>'Muerte']],
    'involucrados_vehiculos_activos'=>[
        ['inv_vehiculo_id'=>20, 'orden_participacion'=>'UT-2', 'vehiculo_id'=>8, 'veh_placa'=>'SPLACA8', 'veh_tipo'=>'Motocicleta'],
        ['inv_vehiculo_id'=>11, 'orden_participacion'=>'UT-1', 'vehiculo_id'=>7, 'veh_placa'=>'TEST-001', 'veh_tipo'=>'Camión'],
        ['inv_vehiculo_id'=>12, 'orden_participacion'=>'UT-1', 'vehiculo_id'=>9, 'veh_placa'=>'TEST-002', 'veh_tipo'=>'Remolque'],
    ],
    'involucrados_personas_activos'=>[
        $person(1, 'Pasajero', 7, 'UT-1', 'Fallecido'),
        $person(2, 'Conductor', 7, 'UT-1'),
        $person(3, 'Peatón', null, '', 'Fallecido'),
        $person(4, 'Testigo presencial', null, ''),
    ],
    'itp_activos'=>[['id'=>9, 'forma_via'=>'Carretera', 'configuracion_via1'=>'Recta y plana', 'ocurrencia_policial'=>"Primera línea\nSegunda línea <script>alert(1)</script>"]],
    'accidente_analisis_informe'=>[['seccion'=>'escena', 'version'=>1, 'contenido'=>json_encode(['referencia'=>'Referencia compartida', 'posiciones'=>[], 'evidencias'=>[]])]],
];
$db = new DgiConnection($fixtures);
$report = load($db, 50);
checkDgi(count($report['generalPairs']) === 12, 'Missing intervention fields.');
checkDgi(array_keys($report['summaryUnits']) === ['UT-1', 'UT-2'], 'Units must follow UT order.');
checkDgi(count($report['summaryUnits']['UT-1']['vehiculos']) === 2, 'Combined vehicle must retain both plates.');
checkDgi(ordered_unit_people($report['summaryUnits']['UT-1'])[0]['rol_nombre'] === 'Conductor', 'Driver must precede passengers.');
checkDgi(count($report['summaryPeatones']) === 1 && count($report['summaryOtrosSinUnidad']) === 0, 'Unlinked participants must be retained.');
checkDgi(str_contains($report['markers']['acc_unidades_participantes'], 'OCCISO'), 'Deceased participant label missing.');
checkDgi(str_contains($report['markers']['acc_unidades_participantes_relato'], 'sin conductor registrado'), 'Missing driver must be explicit.');
checkDgi(str_contains($report['markers']['acc_unidades_participantes'], 'SIN PLACA'), 'Missing plate must follow Word rules.');
checkDgi($report['markers']['itp_punto_referencia'] === 'Referencia compartida', 'Shared scene overlay was lost.');

// Victim classification applies to both the Word marker and the screen subject.
foreach (['Herido', 'Lesionado', 'Lesionada', 'Fallecido', 'Occiso', 'Occisa'] as $condition) {
    $victim = $person(30, 'Peatón', null, '', $condition);
    checkDgi(str_contains(summary_relato_doc([], [$victim], []), 'en agravio'), 'Eligible victim missing: ' . $condition);
    $witness = $person(31, 'Testigo presencial', null, '', $condition);
    checkDgi(summary_relato_doc([], [], [$witness]) === '-', 'Witness must not be named as victim.');
}
foreach (['Ileso', '', null] as $condition) {
    $uninjured = $person(32, 'Peatón', null, '');
    $uninjured['lesion'] = $condition;
    checkDgi(summary_relato_doc([], [$uninjured], []) === '-', 'Person without injury must not be named as victim.');
}
checkDgi(!str_contains($report['markers']['acc_unidades_participantes_relato'], 'Persona 4'), 'Witness leaked into the subject.');
checkDgi(!str_contains($report['markers']['acc_unidades_participantes'], 'Persona 4'), 'Witness must not appear in report units.');
// Multiple vehicles retain their own drivers, passengers and occupants.
$groupedDb = new DgiConnection($fixtures);
$groupedDb->fixtures['involucrados_vehiculos_activos'] = [$fixtures['involucrados_vehiculos_activos'][1], $fixtures['involucrados_vehiculos_activos'][0]];
$groupedDb->fixtures['involucrados_personas_activos'][] = $person(5, 'Conductor', 8, 'UT-2', 'Lesionado');
$groupedDb->fixtures['involucrados_personas_activos'][] = $person(6, 'Ocupante', 8, 'UT-2', 'Occiso');
$groupedDb->fixtures['involucrados_personas_activos'][] = $person(7, 'Pasajero', 8, 'UT-2', 'Herido');
$groupedDb->fixtures['involucrados_personas_activos'][] = $person(8, 'Testigo', 8, 'UT-2', 'Herido');
$grouped = load($groupedDb, 50);
checkDgi(array_column(ordered_unit_people($grouped['summaryUnits']['UT-1']), 'involucrado_id') === [2, 1], 'UT-1 lost its own driver or passenger.');
checkDgi(array_column(ordered_unit_people($grouped['summaryUnits']['UT-2']), 'involucrado_id') === [5, 6, 7], 'UT-2 must retain only its linked driver, occupant and passenger.');
$unitText = $grouped['markers']['acc_unidades_participantes'];
foreach (['Conductor: Ileso', 'Conductor: Lesionado', 'Ocupante: OCCISO (Fallecido)', 'Pasajero: Lesionado', 'Peatón: OCCISO (Fallecido)'] as $label) {
    checkDgi(str_contains($unitText, $label), 'Missing participant role and condition: ' . $label);
}
checkDgi(!str_contains($unitText, 'Testigo'), 'Linked witnesses must also be excluded.');
// Reported case: four deceased occupants and one injured occupant in one vehicle.
$occupantDb = new DgiConnection($fixtures);
$occupantDb->fixtures['involucrados_vehiculos_activos'] = [$fixtures['involucrados_vehiculos_activos'][1]];
$occupantDb->fixtures['involucrados_personas_activos'] = [$person(2, 'Conductor', 7, 'UT-1')];
foreach ([40=>'Fallecido', 41=>'Fallecido', 42=>'Occiso', 43=>'Fallecida', 44=>'Lesionado'] as $id=>$condition) {
    $occupantDb->fixtures['involucrados_personas_activos'][] = $person($id, 'Ocupante', 7, 'UT-1', $condition);
}
$occupantDb->fixtures['involucrados_personas_activos'][] = $person(45, 'Testigo presencial', 7, 'UT-1', 'Herido');
$occupantDb->fixtures['involucrados_personas_activos'][] = $person(46, 'Pasajero', 7, 'UT-1', 'Ileso');
$occupantReport = load($occupantDb, 50);
$subject = $occupantReport['markers']['acc_unidades_participantes_relato'];
foreach ([40,41,42,43,44] as $id) checkDgi(substr_count($subject, 'Persona ' . $id . ' ') === 1, 'Linked occupant must appear once: ' . $id);
checkDgi(substr_count($subject, ', fallecido') === 4 && substr_count($subject, ', lesionado') === 1, 'All four deceased and one injured occupant must appear.');
checkDgi(!str_contains($subject, 'Persona 45 ') && !str_contains($subject, 'Persona 46 '), 'Witnesses and uninjured passengers must not appear as victims.');
checkDgi(str_contains($subject, 'conducido por Persona 2 '), 'Driver must remain in the subject.');
checkDgi(substr_count($subject, 'en agravio de ') === 1, 'Victim introduction must appear only once.');
checkDgi(substr_count($subject, 'de los ocupantes ') === 1, 'Occupant role must introduce the group only once.');
checkDgi(!str_contains($subject, 'Ocupante Q.E.V.F.'), 'Role must not be repeated before each victim.');
$mixedRoles = summary_relato_doc([], [$person(60, 'Peatón', null, '', 'Herido')], [
    $person(61, 'Ocupante', null, '', 'Fallecido'), $person(62, 'Ocupante', null, '', 'Herido'),
    $person(63, 'Pasajero', null, '', 'Lesionado'),
]);
checkDgi(substr_count($mixedRoles, 'en agravio ') === 1, 'Mixed roles must share one victim introduction.');
foreach (['del peatón ', 'de los ocupantes ', 'del pasajero '] as $label) checkDgi(str_contains($mixedRoles, $label), 'Missing singular/plural role group: ' . $label);
$presentation = \App\Support\DatosGeneralesInforme\presentation($occupantReport['markers']);
checkDgi(str_contains($presentation['asunto'], ', hecho ocurrido el '), 'Missing subject transition.');
checkDgi(str_contains($presentation['asunto'], 'hecho ocurrido el 15JUN2026 a las 05:15 horas aproximadamente,'), 'Subject date and time must use a las and aproximadamente.');
checkDgi(!str_contains($presentation['asunto'], 'aprox.'), 'Subject must not contain the abbreviated approximation.');
checkDgi(substr_count($presentation['asunto'], 'aproximadamente') === 1, 'Approximation must appear only once.');
checkDgi(\App\Support\DatosGeneralesInforme\fecha_hora_asunto_doc('2026-01-31 02:20:00') === '31ENE2026 a las 02:20 horas', 'Reported date formatting failed.');
$wordTemplate = new ZipArchive();
checkDgi($wordTemplate->open(dirname(__DIR__) . '/plantillas/word_informe_datos_generales.docx') === true, 'Word template cannot be read.');
checkDgi(str_contains($wordTemplate->getFromName('word/document.xml'), ', hecho ocurrido el '), 'Word must use the same subject transition.');
$wordTemplate->close();
// Duplicated associations must not duplicate a victim in the subject.
$unit = $occupantReport['summaryUnits']['UT-1'];
$duplicateSubject = summary_relato_doc([$unit, $unit], [], []);
checkDgi(substr_count($duplicateSubject, 'Persona 40 ') === 1, 'Victim repeated across associations.');
// Vehicles use an article and conjunction; a combined unit has one driver mention.
$twoVehicleSubject = $grouped['markers']['acc_unidades_participantes_relato'];
checkDgi(str_contains($twoVehicleSubject, ' y la Motocicleta'), 'Second vehicle must use y la.');
$combinedUnit = [
    'vehiculos'=>[
        ['veh_tipo'=>'Remolcador', 'veh_placa'=>'TRACTOR-01', 'veh_participacion'=>'Combinado vehicular 1'],
        ['veh_tipo'=>'Semirremolque', 'veh_placa'=>'TRAILER-02', 'veh_participacion'=>'Combinado vehicular 2'],
    ],
    'personas'=>[$person(70, 'Conductor', 10, 'UT-2')],
];
$combinedSubject = summary_relato_doc([$grouped['summaryUnits']['UT-1'], $combinedUnit], [], []);
checkDgi(str_contains($combinedSubject, ' y el combinado vehicular, con remolcador de placa TRACTOR-01 y semirremolque de placa TRAILER-02, conducido por Persona 70 '), 'Combined unit must describe both components and its driver together.');
checkDgi(substr_count($combinedSubject, 'conducido por Persona 70 ') === 1, 'Combined driver must appear once.');
$onlyMotorcycle = summary_relato_doc([$grouped['summaryUnits']['UT-2']], [], []);
checkDgi(str_starts_with($onlyMotorcycle, 'la Motocicleta'), 'First vehicle must also use its correct article.');
$motorcycleMarkers = $occupantReport['markers'];
$motorcycleMarkers['acc_unidades_participantes_relato'] = $onlyMotorcycle;
checkDgi(str_contains(\App\Support\DatosGeneralesInforme\presentation($motorcycleMarkers)['asunto'], 'participó la Motocicleta'), 'Presentation must not prepend an extra article.');
$render = static function (array $report, bool $editable): string {
    $case = 50;
    ob_start();
    require dirname(__DIR__) . '/partials/datos_generales_informe_vista.php';
    return ob_get_clean();
};
$html = $render($report, true);
checkDgi(!str_contains($html, 'Persona 4'), 'Witness must not appear in the report view.');
checkDgi(substr_count($html, 'role="tabpanel"') === 6, 'Intervinientes must only be accessible from its modal.');
$tabDom=new DOMDocument();@$tabDom->loadHTML('<?xml encoding="UTF-8">'.$html);$tabXp=new DOMXPath($tabDom);
foreach(['antecedentes','diligencias','documentos'] as $key){
    checkDgi($tabXp->query('//*[@id="datos-generales-informe-tabs"]/button[@data-bs-target="#dgi-'.$key.'"]')->length===1,'Intervention section must have a tab beside Situation.');
    checkDgi($tabXp->query('//*[@id="dgi-situacion"]//*[@id="dgi-intervention-'.$key.'"]')->length===0,'Extra intervention fields must not be inside Situation.');
    checkDgi($tabXp->query('//*[@id="dgi-'.$key.'"]//input[@form="dgi-intervention-form" and @name="'.$key.'"]')->length===1,'Each tab must contain its own field linked to the shared save form.');
}
checkDgi(str_contains($html, 'TEST-001/TEST-002'), 'Combined vehicle missing from view.');
checkDgi(!str_contains($html, '<script>alert(1)</script>') && str_contains($html, '&lt;script&gt;'), 'Report content must be escaped.');
checkDgi(str_contains($html, 'Editar ocurrencia') && str_contains($html, 'js-header-edit-general'), 'Existing editing entry points missing.');
checkDgi(str_contains($html,'data-dgi-edit-shell="persona-2"')&&str_contains($html,'vehiculo_editar.php?id=7'),'Participant and vehicle edits must target their original records.');
checkDgi(str_contains($html,'focus=forma_via')&&str_contains($html,'data-participant-document'),'Road and occurrence edits must use the ITP source editor.');
$syncedDb=new DgiConnection($fixtures);
$syncedDb->fixtures['itp_activos'][0]['ocurrencia_policial']='Ocurrencia actualizada en ITP';
$syncedDb->fixtures['itp_activos'][0]['forma_via']='Avenida';
$syncedDb->fixtures['involucrados_personas_activos'][1]['nombres']='Nombre actualizado';
$synced=load($syncedDb,50);
checkDgi($synced['markers']['itp_ocurrencia_policial']==='Ocurrencia actualizada en ITP','Report and Word markers must reload the same ITP value.');
checkDgi(stripos($synced['markers']['acc_unidades_participantes'],'Nombre actualizado')!==false,'Participant updates must reach report and Word markers.');
checkDgi(str_contains($render($synced,true),'Ocurrencia actualizada en ITP'),'Report preview must reflect source changes.');
$multiDb=new DgiConnection($fixtures);
$multiDb->fixtures['itp_activos']=[['id'=>10,'ocurrencia_policial'=>"Segunda ocurrencia\n\n\nTercera ocurrencia"],['id'=>9,'ocurrencia_policial'=>'Primera ocurrencia']];
$multi=load($multiDb,50);
checkDgi(\App\Support\PoliceOccurrences::split($multi['markers']['itp_ocurrencia_policial'])===['Primera ocurrencia','Segunda ocurrencia','Tercera ocurrencia'],'All ITP occurrences must appear in chronological record order.');
if(!class_exists(\PhpOffice\PhpWord\TemplateProcessor::class))require dirname(__DIR__).'/vendor/autoload.php';
$tmpOccurrence=tempnam(sys_get_temp_dir(),'uiat_occurrences_');
try {
    \App\Support\DatosGeneralesInforme\save_template_doc_dg(dirname(__DIR__).'/plantillas/word_informe_datos_generales.docx',$tmpOccurrence,$multi['markers']);
    $z=new ZipArchive();$z->open($tmpOccurrence);$xml=$z->getFromName('word/document.xml');$z->close();
    $dom=new DOMDocument();checkDgi($dom->loadXML($xml,LIBXML_NONET),'Occurrence export must be valid OOXML.');
    $xp=new DOMXPath($dom);$xp->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');$found=[];
    foreach($xp->query('//w:p') as $paragraph)foreach(['Primera ocurrencia','Segunda ocurrencia','Tercera ocurrencia'] as $item)if(str_contains($paragraph->textContent,$item)){
        $found[]=$item;checkDgi($xp->evaluate('string(w:pPr/w:jc/@w:val)',$paragraph)==='both','Each occurrence must use justified template paragraphs.');
    }
    checkDgi($found===['Primera ocurrencia','Segunda ocurrencia','Tercera ocurrencia'],'Word must contain successive distinct occurrence paragraphs.');
} finally {unlink($tmpOccurrence);}
$sectionsDb=new DgiConnection($fixtures);
$sectionData=['antecedentes'=>"Primer antecedente & verificación.\nSegundo antecedente.", 'diligencias'=>'Inspección efectuada.', 'documentos'=>'Documento recibido.'];
$sectionsDb->fixtures['accidente_analisis_informe'][]=['seccion'=>\App\Support\InterventionSections::SECTION,'version'=>3,'contenido'=>json_encode($sectionData)];
$sectionsReport=load($sectionsDb,50);
checkDgi($sectionsReport['intervention']['data']===$sectionData&&$sectionsReport['intervention']['version']===3,'Saved intervention lists and version must reload.');
checkDgi(str_contains($render($sectionsReport,true),'Primer antecedente &amp; verificación.'),'Saved form content must be escaped.');
checkDgi(\App\Support\InterventionSections::lines("- Uno\n\n– Dos")===['Uno','Dos'],'Dash input must produce separate list items without duplicate bullets.');
$tmpSections=tempnam(sys_get_temp_dir(),'uiat_sections_');
try {
    copy(dirname(__DIR__).'/plantillas/word_informe_datos_generales.docx',$tmpSections);
    \App\Support\InterventionSections::appendWord($tmpSections,$sectionData);
    $z=new ZipArchive();$z->open($tmpSections);$dom=new DOMDocument();$dom->loadXML($z->getFromName('word/document.xml'));$numbers=$z->getFromName('word/numbering.xml');$z->close();
    $xp=new DOMXPath($dom);$xp->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    foreach(['ANTECEDENTES','DILIGENCIAS EFECTUADAS','DOCUMENTOS RECIBIDOS'] as $title) {
        checkDgi($xp->query('//w:p[w:r/w:t="'.$title.'"]/w:pPr/w:pStyle[@w:val="Ttulo2"]')->length===1,'Section heading must retain native multilevel template style.');
    }
    $items=$xp->query('//w:p[w:pPr/w:numPr][w:r/w:t="Primer antecedente & verificación." or w:r/w:t="Segundo antecedente." or w:r/w:t="Inspección efectuada." or w:r/w:t="Documento recibido."]');
    checkDgi($items->length===4,'All saved entries must become native list paragraphs.');
    foreach($items as $item){checkDgi($xp->evaluate('string(w:pPr/w:spacing/@w:after)',$item)==='0','Intervention lists must have no space after each paragraph.');checkDgi($xp->evaluate('string(w:pPr/w:jc/@w:val)',$item)==='both','List must be justified.');checkDgi($xp->evaluate('string(w:pPr/w:ind/@w:hanging)',$item)==='397','List must use hanging indentation.');}
    checkDgi(str_contains($numbers,'w:val="-"'),'Numbering definition must use a dash.');
}finally{unlink($tmpSections);}
$manifestDb=new DgiConnection($fixtures);
$manifestRow=['id'=>1,'nombres'=>'Giancarlo','apellido_paterno'=>'MERINO','apellido_materno'=>'SANCHO','rol_descripcion'=>'conductor del vehículo de placa ABC-123','modalidad'=>'Presencial','fecha'=>'2026-12-02','horario_inicio'=>'10:00:00'];
$manifestDb->fixtures['Manifestacion_activos']=[$manifestRow];
$manifestReport=load($manifestDb,50);
$automatic=$manifestReport['intervention']['manifestations'];
checkDgi(count($automatic)===1&&str_contains($automatic[0],'Giancarlo MERINO SANCHO, conductor del vehículo de placa ABC-123, de manera presencial, realizada el día 02DIC2026 a las 10:00 horas'),'Saved manifestation must supply name, role, vehicle, modality and time.');
checkDgi(str_contains($manifestReport['intervention']['wordData']['diligencias'],$automatic[0]),'Word must include synchronized manifestations.');
checkDgi(!str_contains((string)($manifestReport['intervention']['data']['diligencias']??''),'Se recibió'),'Generated entries must not be persisted as manual paragraphs.');
checkDgi(str_contains($render($manifestReport,true),$automatic[0]),'Synchronized paragraph must appear in Diligencias.');
$manifestDb->fixtures['Manifestacion_activos'][0]['modalidad']='Virtual';
$manifestDb->fixtures['Manifestacion_activos'][0]['rol_descripcion']='testigo';
$updatedManifest=load($manifestDb,50);
checkDgi(str_contains($updatedManifest['intervention']['manifestations'][0],'testigo, de manera virtual'),'Source edits and other roles must synchronize.');
$manifestDb->fixtures['Manifestacion_activos']=[];
checkDgi(load($manifestDb,50)['intervention']['manifestations']===[],'Removed or unsaved manifestations must not remain.');
$ownerBase=['propietario_persona_id'=>20,'representante_persona_id'=>21,'unidad_id'=>1,'orden_participacion'=>'UT-1','placa'=>'ABC-123'];
$ownerTexts=\App\Support\InterventionSections::ownerDescriptions([$ownerBase]);
checkDgi($ownerTexts[20]==='propietario del vehículo de placa de rodaje ABC-123','Owner must include vehicle plate.');
$ownerTexts=\App\Support\InterventionSections::ownerDescriptions([$ownerBase,array_replace($ownerBase,['unidad_id'=>2,'placa'=>'DEF-456'])]);
checkDgi($ownerTexts[20]==='propietario del combinado vehicular de placas de rodaje ABC-123 y DEF-456','Combined vehicle must include both plates.');
checkDgi(str_contains($ownerTexts[21],'ABC-123 y DEF-456'),'Representative must include both plates too.');
$ownerTexts=\App\Support\InterventionSections::ownerDescriptions([array_replace($ownerBase,['orden_participacion'=>'']),array_replace($ownerBase,['unidad_id'=>2,'orden_participacion'=>'','placa'=>'DEF-456'])]);
checkDgi(!str_contains($ownerTexts[20],'combinado'),'Vehicles without a shared transit unit must not be combined.');
$inspection=\App\Support\InterventionSections::inspectionText(['lugar'=>'Av. Prueba 100','fecha_itp'=>'2026-12-02','hora_itp'=>'10:00:00','fiscal_nombre'=>'Fiscal de prueba','fiscalia_nombre'=>'Fiscalía de Tránsito']);
checkDgi(str_contains($inspection,'Av. Prueba 100, el día 02DIC2026 a las 10:00 horas, con presencia del fiscal Fiscal de prueba, de la Fiscalía de Tránsito'),'ITP must include place, inspection date/time and prosecutor context.');
checkDgi(str_contains($report['intervention']['wordData']['diligencias'],'Inspección Técnico Policial'),'Saved ITP must be included in Word.');
$noItp=new DgiConnection($fixtures);$noItp->fixtures['itp_activos']=[];
checkDgi(!str_contains(load($noItp,50)['intervention']['wordData']['diligencias'],'Inspección Técnico Policial'),'Missing ITP must not create a performed inspection.');
checkDgi(!str_contains(\App\Support\InterventionSections::inspectionText([]),'con presencia'),'Missing prosecutor must not create a name or presence.');
$videoDb=new DgiConnection($fixtures);
$videoDb->fixtures['actas_visualizacion_activos']=[['id'=>10,'fecha_visualizacion'=>'2026-12-02','hora_inicio'=>'10:35:00']];
$videoReport=load($videoDb,50);
$expectedVideo='Se realizó el acta de visualización de videos de cámaras de video, el día 02DIC2026 a las 10:35 horas.';
checkDgi(in_array($expectedVideo,$videoReport['intervention']['automaticDiligencias'],true),'Saved video act must synchronize date and start time.');
checkDgi(str_contains($videoReport['intervention']['wordData']['diligencias'],$expectedVideo),'Word must include the video act paragraph.');
checkDgi(str_contains($render($videoReport,true),$expectedVideo),'Diligencias tab must include the video act paragraph.');
$videoDb->fixtures['actas_visualizacion_activos']=[];
checkDgi(!str_contains(load($videoDb,50)['intervention']['wordData']['diligencias'],'acta de visualización'),'Missing/deleted video acts must not appear.');
$documentsDb=new DgiConnection($fixtures);
$documentsDb->fixtures['documento_vehiculo_activos']=[
 ['id'=>1,'numero_peritaje'=>'P-01','fecha_peritaje'=>'2026-12-02','vehiculo_tipo'=>'Automóvil','placa'=>'ABC-123'],
 ['id'=>2,'numero_peritaje'=>'P-02','fecha_peritaje'=>'2026-12-03','vehiculo_tipo'=>'Camión','placa'=>'DEF-456'],
 ['id'=>3,'numero_peritaje'=>'P-03','fecha_peritaje'=>'2026-12-04','vehiculo_tipo'=>'Remolque','placa'=>'GHI-789'],
 ['id'=>4,'numero_soat'=>'SOAT-ONLY','placa'=>'JKL-000'],
];
$documentsDb->fixtures['documento_dosaje']=[
 ['id'=>1,'numero'=>'D-01','numero_registro'=>'R-01','nombres'=>'Persona','apellido_paterno'=>'UNO','resultado_cualitativo'=>'Negativo','resultado_cuantitativo'=>'0.00'],
 ['id'=>2,'numero'=>'D-02','numero_registro'=>'R-02','nombres'=>'Persona','apellido_paterno'=>'DOS','resultado_cualitativo'=>'Positivo','resultado_cuantitativo'=>'1.25'],
 ['id'=>3,'numero'=>'D-03','nombres'=>'Persona','apellido_paterno'=>'TRES','resultado_cualitativo'=>'No concluyente','resultado_cuantitativo'=>null],
];
$documentsReport=load($documentsDb,50);$automaticDocuments=$documentsReport['intervention']['automaticDocuments'];
checkDgi(count($automaticDocuments)===6,'All three vehicle certificates and all three dosage certificates must appear; SOAT-only record must not become a peritaje.');
foreach(['ABC-123','DEF-456','GHI-789'] as $plate)checkDgi(str_contains(implode(' ',$automaticDocuments),$plate),'Every vehicle plate must be included.');
checkDgi(str_contains($automaticDocuments[0],'Nro. P-01, de fecha 02DIC2026, correspondiente al vehículo tipo Automóvil de placa de rodaje ABC-123'),'Peritaje must use certificate number, date, type and plate.');
checkDgi(str_contains($automaticDocuments[3],'Nro. D-01 (registro Nro. R-01), correspondiente a la persona de Persona UNO, con el resultado "Negativo", cantidad cero gramos cero centigramos de alcohol por litro de sangre (0.00 g/L)'),'Negative result must retain zero in words and figures.');
checkDgi(str_contains($automaticDocuments[4],'"Positivo"')&&str_contains($automaticDocuments[4],'veinticinco centigramos')&&str_contains($automaticDocuments[4],'1.25 g/L'),'Positive result must use actual quantitative result.');
checkDgi(!str_contains($automaticDocuments[5],'0.00')&&!str_contains($automaticDocuments[5],'cantidad'),'Missing quantity must not be replaced with zero.');
checkDgi(str_contains($documentsReport['intervention']['wordData']['documentos'],$automaticDocuments[4]),'Word must receive the same synchronized certificates.');
checkDgi(str_contains($render($documentsReport,true),htmlspecialchars($automaticDocuments[3],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),'Documents tab must render the synchronized certificates.');
checkDgi(!str_contains((string)($documentsReport['intervention']['data']['documentos']??''),'D-01'),'Automatic certificates must not be copied to manual paragraphs.');
$adjustedDb=new DgiConnection($documentsDb->fixtures);
$original=$automaticDocuments[0];$hash=hash('sha256',$original);$edited='Certificado verificado y redactado para el informe & constancia <especial>.';
$adjustedDb->fixtures['accidente_analisis_informe'][]=['seccion'=>\App\Support\InterventionSections::SECTION,'version'=>1,'contenido'=>json_encode(['documentos'=>'Párrafo adicional manual.','automaticOverrides'=>['documentos'=>[$hash=>$edited]]])];
$adjusted=load($adjustedDb,50);
checkDgi($adjusted['intervention']['automaticDocuments'][0]===$edited&&$adjusted['intervention']['automaticDocumentsOriginal'][0]===$original,'Edited automatic paragraph must retain its original separately.');
checkDgi(substr_count($adjusted['intervention']['wordData']['documentos'],$edited)===1&&!str_contains($adjusted['intervention']['wordData']['documentos'],$original),'Word must contain the edited paragraph once, replacing the generated wording.');
checkDgi(str_contains($adjusted['intervention']['wordData']['documentos'],'Párrafo adicional manual.'),'Manual paragraphs remain alongside edited automatic paragraphs.');
$adjustedHtml=$render($adjusted,true);checkDgi(str_contains($adjustedHtml,'data-automatic-hash="'.$hash.'"')&&str_contains($adjustedHtml,'Restaurar original')&&str_contains($adjustedHtml,htmlspecialchars($edited,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),'Automatic paragraphs must offer edit and restore with safe escaped content.');
checkDgi(\App\Support\InterventionSections::applyOverrides([$original],[])===[$original],'Removing an override restores the source wording.');
checkDgi(\App\Support\InterventionSections::applyOverrides([$original.' actualizado'],[$hash=>$edited])===[$original.' actualizado'],'An adjustment must not overwrite a changed source.');
checkDgi(\App\Support\InterventionSections::validateOverrides(json_encode([$hash=>$edited]),[$original])===[$hash=>$edited],'Only valid adjustments for current source paragraphs may be saved.');
try{\App\Support\InterventionSections::validateOverrides(json_encode([$hash=>$edited]),[$original.' actualizado']);throw new LogicException('Stale source accepted.');}catch(RuntimeException $e){checkDgi($e->getCode()===409,'Stale source must cause a conflict.');}
$tmpAdjusted=tempnam(sys_get_temp_dir(),'uiat_adjusted_');
try{
 copy(dirname(__DIR__).'/plantillas/word_informe_datos_generales.docx',$tmpAdjusted);
 \App\Support\InterventionSections::appendWord($tmpAdjusted,$adjusted['intervention']['wordData']);
 $z=new ZipArchive();$z->open($tmpAdjusted);$doc=new DOMDocument();$doc->loadXML($z->getFromName('word/document.xml'),LIBXML_NONET);$z->close();
 checkDgi(str_contains($doc->textContent,$edited)&&!str_contains($doc->textContent,$original),'Actual DOCX must include the adjusted wording without the original duplicate.');
}finally{unlink($tmpAdjusted);}
$readonly = $render($report, false);
checkDgi(!str_contains($readonly, 'Editar ocurrencia') && !str_contains($readonly, 'js-header-edit-general'), 'Read-only report must not offer editing.');

if (getenv('DGI_QA_HTML')) {
    file_put_contents(getenv('DGI_QA_HTML'), '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font-family:Arial,sans-serif;padding:16px;background:#f5f8fc}.tab-pane{display:none}.tab-pane.active{display:block}.nav{display:flex;gap:8px}button,a.btn-shell{padding:9px 13px;border:1px solid #dce7f4;border-radius:9px;background:white;color:#24568d;text-decoration:none}.nav-link.active{background:#e5f0ff}</style><body>' . str_replace('href="assets/', 'href="../../assets/', $html) . '<script>document.querySelectorAll("[data-bs-toggle=tab]").forEach(b=>b.onclick=()=>{document.querySelectorAll(".tab-pane").forEach(p=>p.classList.remove("active"));document.querySelectorAll(".nav-link").forEach(t=>t.classList.remove("active"));b.classList.add("active");document.querySelector(b.dataset.bsTarget).classList.add("active")})</script></body></html>');
}
foreach (['involucrados_vehiculos_activos', 'involucrados_personas_activos', 'itp_activos'] as $key) $db->fixtures[$key] = [];
$empty = load($db, 50);
checkDgi(str_contains($render($empty, false), 'No hay unidades ni intervinientes'), 'Missing empty participants state.');
checkDgi(str_contains($render($empty, false), 'No hay transcripción'), 'Missing empty occurrence state.');
$db->fixtures['accidentes_activos'] = [];
try {load($db, 50); throw new RuntimeException('Missing case was accepted.');} catch (OutOfBoundsException $e) {}
echo "PASS: shared loader, Word compatibility, participant grouping, ordering, missing data, escaping and editing permissions.\n";
