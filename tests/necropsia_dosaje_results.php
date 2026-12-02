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
