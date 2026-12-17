<?php
declare(strict_types=1);
require __DIR__.'/auth.php';require_login();require __DIR__.'/db.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: private, no-store');
$date=(string)($_GET['fecha']??date('Y-m-d'));$dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
if(!$dt||$dt->format('Y-m-d')!==$date){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Fecha inválida.']);exit;}
$rows=(new App\Services\OficioFirmanteService($pdo))->activeForDate($date);$row=$rows[0]??[];
echo json_encode(['ok'=>true,'firmante'=>App\Services\OficioFirmanteService::snapshot($row),'firmantes'=>array_map([App\Services\OficioFirmanteService::class,'snapshot'],$rows)],JSON_UNESCAPED_UNICODE);
