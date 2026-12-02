<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
use App\Support\DosajeNecropsia as D;
function checkResult(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
checkResult(D::reading('1.90','sangre')==='Un gramo noventa centigramos de alcohol por litro de sangre','Requested reading mismatch.');
$positive=D::result('positivo','1,90','sangre');
checkResult(str_contains($positive,'Conclusiones: La muestra analizada presenta 1.90 g 0/00 de Alcohol Etilico'),'Requested positive conclusion mismatch.');
checkResult(D::result('negativo','1.90','sangre')==='Negativo; Conclusiones: La muestra analizada no presenta alcohol etilico','Negative result must not keep a stale quantitative value.');
$input=['dosaje_sangre_protocolo_cualitativo'=>'positivo','dosaje_sangre_protocolo_cuantitativo'=>'1.90','dosaje_humor_vitreo_protocolo_cualitativo'=>'negativo','dosaje_humor_vitreo_protocolo_cuantitativo'=>'0.50','dosaje_orina_protocolo_cualitativo'=>'positivo','dosaje_orina_protocolo_cuantitativo'=>'2.10'];
$text=D::fromInput($input);$values=D::fields($text);
checkResult($values['dosaje_sangre_protocolo_cualitativo']==='positivo'&&$values['dosaje_sangre_protocolo_cuantitativo']==='1.90','Positive result must round-trip.');
checkResult($values['dosaje_humor_vitreo_protocolo_cualitativo']==='negativo'&&$values['dosaje_humor_vitreo_protocolo_cuantitativo']==='','Negative must discard any stale amount.');
checkResult(str_contains($values['dosaje_orina_protocolo'],'por litro de orina'),'Reading must identify the correct specimen.');
foreach(['','0','-1','abc','1.999','1000'] as $invalid){try{D::result('positivo',$invalid,'sangre');throw new RuntimeException('Invalid amount accepted: '.$invalid);}catch(InvalidArgumentException $expected){}}
checkResult(D::fromInput(['dosaje_sangre_protocolo'=>'0.50 g/L'])==='Sangre: 0.50 g/L','Existing free-text results must remain readable.');
echo "PASS: qualitative results, exact 1.90 reading/conclusion, independent specimens, round-trip, stale-value removal, numeric validation and legacy compatibility.\n";

$section=D::section(['Sangre'=>'Positivo; Cuantitativo: 1.90; Lectura: Lectura registrada; Conclusiones: Conclusión registrada','Humor vítreo'=>'Negativo; Conclusiones: No presenta alcohol','Orina'=>'']);
checkResult(str_starts_with($section,"Dosaje etílico:\nSangre:\nCualitativo: Positivo"),'Main heading and specimen subtitles must be separate.');
checkResult(!str_contains($section,'Orina:'),'An unrecorded specimen must not be printed.');
checkResult(D::section(['Sangre'=>'','Humor vítreo'=>'','Orina'=>''])==='','No dosage title may appear without any recorded results.');
$html=D::html('Sangre: Negativo; Conclusiones: No presenta alcohol');
checkResult(str_contains($html,'<u>Dosaje etílico:</u>')&&str_contains($html,'<strong>Sangre:</strong>'),'System view must use title and subtitle formatting.');
checkResult(!str_contains($html,'Humor vítreo:')&&!str_contains($html,'Orina:'),'System view must hide unrecorded specimens.');
$old="Descripción de lesiones:\n- Lesión de prueba.\n\nAlcohol etílico en sangre: Positivo; Cuantitativo: 1.90\nAlcohol etílico en humor vítreo: Negativo";
$formatted=D::formatReportText($old);
checkResult(substr_count($formatted,'Dosaje etílico:')===1&&!str_contains($formatted,'Alcohol etílico en sangre:'),'Previously customized report text must receive the same dosage layout.');
checkResult(D::formatReportText($formatted)===$formatted,'Formatting must be idempotent.');
echo "PASS: dosage hierarchy, hidden empty samples, absent empty title and compatibility with existing report drafts.\n";
