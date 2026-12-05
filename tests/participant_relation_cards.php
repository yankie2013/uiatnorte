<?php
declare(strict_types=1);
namespace App\Support { class Access { public static function canEdit(int $id): bool {return false;} } }
namespace {
function h($value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function person_label(array $p):string{return (string)($p['nombres']??'Sin nombre');}
function person_heading_meta(array $p):string{return '';}
function needs_occ(array $p):bool{return ($p['lesion']??'')==='Fallecido';}
function is_conductor(array $p):bool{return ($p['rol_nombre']??'')==='Conductor';}
function is_pasajero_ocupante(array $p):bool{return false;}
function lesion_chip_class(string $s):string{return 'fatal';}
function summary_unit_heading(array $u):string{return $u['ut'];}
function role_key(array $p):string{return strtolower($p['rol_nombre']??'');}
function project_prefixed_record(array $row,string $prefix):array{$result=[];foreach($row as $key=>$value)if(str_starts_with($key,$prefix))$result[substr($key,strlen($prefix))]=$value;return $result;}
$driver=['involucrado_id'=>20,'persona_id'=>201,'nombres'=>'Conductor de prueba','rol_nombre'=>'Conductor','lesion'=>'Fallecido'];
$summaryUnits=[['ut'=>'UT-1','vehiculos'=>[['inv_vehiculo_id'=>1,'veh_id'=>9,'veh_placa'=>'PRUEBA','veh_tipo'=>'Moto']],'personas'=>[$driver]]];
$personas=[$driver];
$propietarios=[['id'=>10,'vehiculo_inv_id'=>1,'propietario_persona_id'=>101,'owner_nombres'=>'Propietario de prueba','placa'=>'PRUEBA','orden_participacion'=>'UT-1']];
$familiares=[['id'=>30,'fallecido_inv_id'=>20,'familiar_persona_id'=>301,'fam_nombres'=>'Familiar de prueba','parentesco'=>'Madre']];
$abogados=[];foreach([101=>'Defensa propietario',201=>'Defensa conductor',301=>'Defensa familiar'] as $pid=>$name)$abogados[]=['id'=>$pid,'persona_id'=>$pid,'nombres'=>$name,'es_actual'=>1];
$policias=[];$accidente_id=1;$manifestacionPersonaOptions=[];$vehiclesWithDriver=[];
ob_start();require dirname(__DIR__).'/partials/accidente_participantes_resumen.php';$html=ob_get_clean();
$dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);$xp=new \DOMXPath($dom);
$rows=$xp->query('//*[contains(concat(" ",normalize-space(@class)," ")," participant-relation-card ")]');
if($rows->length!==3)throw new \RuntimeException('Expected vehicle, driver and family rows.');
foreach([['PRUEBA','Propietario de prueba','Defensa propietario'],['Conductor de prueba','Defensa conductor'],['Familiar de prueba','Defensa familiar']] as $index=>$names){foreach($names as $name)if(!str_contains($rows->item($index)->textContent,$name))throw new \RuntimeException('Missing '.$name.' in row '.$index);}
if(str_contains($rows->item(0)->textContent,'Defensa conductor'))throw new \RuntimeException('Driver lawyer placed with owner.');
if(str_contains($rows->item(1)->textContent,'Familiar de prueba'))throw new \RuntimeException('Family must be in its own row.');
if(str_contains($html,'>Ver persona')||str_contains($html,'>Ver vehículo'))throw new \RuntimeException('Visible open buttons returned.');
echo "PASS: vehicle/owner/lawyer, driver/lawyer, deceased family/lawyer and clickable cards.\n";
}
