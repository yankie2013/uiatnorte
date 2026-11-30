<?php
declare(strict_types=1);
require __DIR__.'/auth.php';require_login();require __DIR__.'/db.php';
require_once __DIR__.'/word_filename_helper.php';
if(is_file(__DIR__.'/vendor/autoload.php'))require_once __DIR__.'/vendor/autoload.php';
if(!class_exists(\PhpOffice\PhpWord\PhpWord::class)&&is_file(__DIR__.'/PHPWord-1.4.0/vendor/autoload.php'))require_once __DIR__.'/PHPWord-1.4.0/vendor/autoload.php';
use App\Support\Access;
use App\Services\UnidadesInformeService;
use App\Services\UnidadesInformeWordService;
$case=(int)($_GET['accidente_id']??0);Access::requireWorkspaceCase($case);
$key=(string)($_GET['unidad']??'');$tmp=false;
try {
    $report=(new UnidadesInformeService($pdo))->load($case);
    $unit=null;foreach($report['units'] as $candidate)if($candidate['key']===$key){$unit=$candidate;break;}
    if(!$unit){http_response_code(404);throw new RuntimeException('Selecciona una unidad vigente de este expediente.');}
    $tmp=tempnam(sys_get_temp_dir(),'uiat_unit_');if($tmp===false)throw new RuntimeException('No se pudo preparar el documento.');
    (new UnidadesInformeWordService())->generate($report,$unit,$tmp);
    $name=uiat_docx_filename(['UNIDADES', $unit['label'], $unit['plates']?:UnidadesInformeService::name($unit['people'][0]??[]), 'SIDPOL', $report['accident']['registro_sidpol']??$case],'UNIDAD_'.$case);
    while(ob_get_level())ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="'.$name.'"');header('Content-Length: '.filesize($tmp));
    header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');readfile($tmp);
} catch(Throwable $e) {
    error_log('Word unidades / '.$case.': '.$e->getMessage());
    if(http_response_code()<400)http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo http_response_code()===404?'La unidad seleccionada no pertenece a este expediente.':'No se pudo generar el documento de la unidad. Vuelve a intentarlo.';
} finally {if($tmp!==false&&is_file($tmp))unlink($tmp);}
