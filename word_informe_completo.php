<?php
declare(strict_types=1);
require __DIR__.'/auth.php';require_login();require __DIR__.'/db.php';
require_once __DIR__.'/vendor/autoload.php';
require_once __DIR__.'/word_filename_helper.php';
use App\Support\Access;
use App\Services\InformeCompletoWordService;
ini_set('display_errors','0');
$case=(int)($_GET['accidente_id']??0);
if($case<=0){http_response_code(400);exit('Selecciona un expediente válido.');}
Access::requireWorkspaceCase($case);
$file=false;
try{
    $file=tempnam(sys_get_temp_dir(),'uiat_report_');if($file===false)throw new RuntimeException('No se pudo preparar el informe.');
    $result=(new InformeCompletoWordService())->generate($pdo,$case,$file);
    $name=uiat_docx_filename(['INFORME_COMPLETO','SIDPOL',$result['accident']['registro_sidpol']??$case],'INFORME_COMPLETO_'.$case);
    while(ob_get_level())ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="'.$name.'"');header('Content-Length: '.filesize($file));
    header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');readfile($file);
}catch(Throwable $e){error_log('Informe completo / '.$case.': '.$e->getMessage());http_response_code(500);header('Content-Type: text/plain; charset=utf-8');echo 'No se pudo generar el informe completo. Revisa que las plantillas de Datos Generales, unidades y análisis estén instaladas e inténtalo nuevamente.';}
finally{if($file!==false&&is_file($file))unlink($file);}
