<?php
require __DIR__.'/auth.php';
require_login();
require __DIR__.'/db.php';
use App\Support\Access;
use App\Support\InterventionSections;
header('Content-Type: application/json; charset=utf-8');
try {
    if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);throw new RuntimeException('Método no permitido.');}
    Access::checkCsrf();$case=(int)($_POST['accidente_id']??0);Access::requireEdit($case);
    $check=$pdo->prepare('SELECT id FROM accidentes_activos WHERE id=?');$check->execute([$case]);if(!$check->fetchColumn())throw new RuntimeException('Expediente no disponible.');
    $data=[];foreach(InterventionSections::TITLES as $key=>$title){$value=$_POST[$key]??'';if(!is_string($value)||strlen($value)>100000)throw new RuntimeException('Contenido no válido o demasiado extenso.');$data[$key]=implode("\n",InterventionSections::lines($value));}
    $current=InterventionSections::load($pdo,$case);
    foreach(['diligencias'=>'automaticDiligenciasOriginal','documentos'=>'automaticDocumentsOriginal'] as $key=>$source){
        $field='ajustes_'.$key;
        if(isset($_POST[$field])&&!is_string($_POST[$field]))throw new RuntimeException('Ajustes no válidos.');
        $data['automaticOverrides'][$key]=array_key_exists($field,$_POST)?InterventionSections::validateOverrides($_POST[$field],$current[$source]):($current['data']['automaticOverrides'][$key]??[]);
    }
    $version=(int)($_POST['version']??0);$json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    if($version===0){
        try{$s=$pdo->prepare('INSERT INTO accidente_analisis_informe (accidente_id,seccion,contenido) VALUES (?,?,?)');$s->execute([$case,InterventionSections::SECTION,$json]);}
        catch(PDOException $e){if($e->getCode()!=='23000')throw $e;http_response_code(409);throw new RuntimeException('Otro usuario guardó estos apartados. Copia tus cambios y recarga.');}
    }else{
        $s=$pdo->prepare('UPDATE accidente_analisis_informe SET contenido=?,version=version+1 WHERE accidente_id=? AND seccion=? AND version=?');$s->execute([$json,$case,InterventionSections::SECTION,$version]);if(!$s->rowCount()){http_response_code(409);throw new RuntimeException('Los apartados cambiaron. Copia tus cambios y recarga.');}
    }
    echo json_encode(['ok'=>true,'version'=>$version+1]);
}catch(Throwable $e){if($e->getCode()===409)http_response_code(409);if(http_response_code()<400)http_response_code(422);echo json_encode(['ok'=>false,'message'=>$e instanceof PDOException?'No se pudieron guardar los apartados.':$e->getMessage()],JSON_UNESCAPED_UNICODE);}
