<?php
declare(strict_types=1);
require __DIR__.'/auth.php';require_login();require __DIR__.'/db.php';require_once __DIR__.'/vendor/autoload.php';
use App\Support\Access;
use App\Support\InformeWordHtmlPreview;
use App\Services\InformeCompletoWordService;
ini_set('display_errors','0');
$case=(int)($_GET['accidente_id']??0);
if($case<=0){http_response_code(400);exit('Selecciona un expediente válido.');}
Access::requireWorkspaceCase($case);
header('Content-Type: text/html; charset=utf-8');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
$file=false;
try{
    $file=tempnam(sys_get_temp_dir(),'uiat_preview_');if($file===false)throw new RuntimeException('No se pudo preparar la vista previa.');
    (new InformeCompletoWordService())->generate($pdo,$case,$file);
    $html=(new InformeWordHtmlPreview())->render($file);
}catch(Throwable $e){error_log('Vista previa informe completo / '.$case.': '.$e->getMessage());http_response_code(500);$html='<p role="alert">No se pudo generar la vista previa del informe. Cierra esta ventana e inténtalo nuevamente.</p>';}
finally{if($file!==false&&is_file($file))unlink($file);}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Vista previa del informe completo</title><link rel="stylesheet" href="assets/css/informe-completo-preview.css?v=<?= filemtime(__DIR__.'/assets/css/informe-completo-preview.css') ?>"></head><body>
<header class="preview-toolbar"><div><h1>Informe Policial completo</h1><p>Contenido guardado del informe. La paginación y los sellos pueden variar en Word.</p></div><a href="word_informe_completo.php?accidente_id=<?= $case ?>" class="preview-download">Descargar Word</a></header>
<main class="complete-report-paper" aria-label="Contenido completo del informe"><?= $html ?></main></body></html>
