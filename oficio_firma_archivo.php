<?php
declare(strict_types=1);
require __DIR__.'/auth.php';require_login();require __DIR__.'/db.php';
use App\Services\OficioFirmanteService as Firmas;
try{
    if(isset($_GET['extraida'])){$path=($_SESSION['oficio_firma_extraidas']??[])[(int)$_GET['extraida']]??'';}
    else{$row=(new Firmas($pdo))->find((int)($_GET['id']??0));$path=$row[($_GET['tipo']??'')==='sello'?'sello_archivo':'firma_archivo']??'';}
    $file=Firmas::path($path);$type=getimagesize($file)['mime'];header('Content-Type: '.$type);header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');readfile($file);
}catch(Throwable){http_response_code(404);}
