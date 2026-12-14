<?php
declare(strict_types=1);
require __DIR__.'/auth.php';require_login();require __DIR__.'/db.php';
use App\Support\Access;
use App\Services\InformeRevisionService;
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: private, no-store');
try{
    $method=$_SERVER['REQUEST_METHOD'];if(!in_array($method,['GET','POST'],true)){http_response_code(405);throw new RuntimeException('Método no permitido.');}
    $case=(int)($method==='POST'?($_POST['accidente_id']??0):($_GET['accidente_id']??0));
    if($case<=0)throw new RuntimeException('Expediente no válido.');
    Access::requireWorkspaceCase($case);$service=new InformeRevisionService($pdo);
    if($method==='POST'){
        Access::checkCsrf();Access::requireEdit($case);
        if(!in_array($_POST['revisado']??null,['0','1'],true))throw new RuntimeException('Estado de revisión no válido.');
        $states=$service->set($case,(string)($_POST['apartado']??''),$_POST['revisado']==='1',(string)($_POST['hash']??''),Access::actor());
    }else $states=$service->get($case);
    echo json_encode(['ok'=>true,'states'=>$states,'conflictConsiderations'=>$service->conflictConsiderations,'editable'=>Access::canEdit($case)],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(Throwable $e){if($e->getCode()===409)http_response_code(409);if(http_response_code()<400)http_response_code(422);error_log('Revisión informe / '.($case??0).': '.$e->getMessage());echo json_encode(['ok'=>false,'message'=>$e instanceof PDOException?'No se pudo guardar la revisión. Inténtalo nuevamente.':$e->getMessage()],JSON_UNESCAPED_UNICODE);}
