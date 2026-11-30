<?php
declare(strict_types=1);
require __DIR__.'/auth.php';require_login();require __DIR__.'/db.php';
use App\Support\Access;
use App\Services\UnidadesInformeService;
header('Content-Type: application/json; charset=utf-8');
try {
    if ($_SERVER['REQUEST_METHOD']!=='POST') {http_response_code(405);throw new RuntimeException('Método no permitido.');}
    Access::checkCsrf();$case=(int)($_POST['accidente_id']??0);Access::requireWorkspaceCase($case);
    if (!Access::canEdit($case)) {http_response_code(403);throw new RuntimeException('No tienes permiso para editar este expediente.');}
    $data=json_decode((string)($_POST['contenido']??''),true,16,JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new InvalidArgumentException('Contenido no válido.');
    $version=(new UnidadesInformeService($pdo))->save($case,(string)($_POST['tipo']??''),(int)($_POST['registro_id']??0),(int)($_POST['version']??-1),$data);
    echo json_encode(['ok'=>true,'version'=>$version],JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($e->getCode()===409) http_response_code(409);
    if (http_response_code()<400) http_response_code(422);
    if ($e instanceof PDOException) error_log('Guardar unidades informe: '.$e->getMessage());
    echo json_encode(['ok'=>false,'message'=>$e instanceof PDOException?'No se pudieron guardar los textos. Verifica la conexión y vuelve a intentarlo.':$e->getMessage()],JSON_UNESCAPED_UNICODE);
}
