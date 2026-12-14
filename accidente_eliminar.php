<?php
require __DIR__.'/auth.php';require_login();require __DIR__.'/db.php';
use App\Support\Access;
use App\Support\WorkspacePage as Page;
$id=(int)($_POST['id']??$_GET['id']??0);
if(!Access::canDeleteExpediente($id)){http_response_code(403);exit('Solo el administrador o el JEFE EMI responsable puede eliminar este expediente.');}
$query=$pdo->prepare('SELECT id,registro_sidpol,lugar FROM accidentes_activos WHERE id=?');$query->execute([$id]);$case=$query->fetch();
if(!$case){http_response_code(404);exit('Expediente no encontrado.');}
$error='';$reason=trim((string)($_POST['motivo']??''));
if($_SERVER['REQUEST_METHOD']==='POST' && (string)($_POST['confirm']??'')==='1'){
    try{
        Access::checkCsrf();
        (new App\Services\ExpedienteAccessService($pdo))->change($id,'eliminar',0,$reason);
        header('Location: accidente_listar.php');exit;
    }catch(Throwable $e){$error=$e instanceof PDOException?'No se pudo eliminar el expediente. Revisa tus permisos y vuelve a intentarlo.':$e->getMessage();if($e instanceof PDOException)error_log('Eliminar expediente: '.$e->getMessage());}
}
Page::start('Eliminar expediente');Page::notice($error,true);
$h=static fn($v)=>Page::escape((string)$v);
echo '<section class="card" style="max-width:680px;margin:24px auto;padding:24px"><h2>Eliminar expediente '.$h($case['registro_sidpol']?:'#'.$id).'</h2><p>'.$h($case['lugar']).'</p><p>Dejará de aparecer en las listas activas. Se conservarán sus documentos y el historial; el administrador podrá restaurarlo.</p><form method="post"><input type="hidden" name="_csrf" value="'.$h(Access::csrf()).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="confirm" value="1"><label for="motivo">Motivo de la eliminación</label><textarea id="motivo" name="motivo" required rows="4" style="display:block;width:100%;margin:8px 0 16px">'.$h($reason).'</textarea><a href="accidente_listar.php">Cancelar</a> <button type="submit">Confirmar eliminación</button></form></section>';
Page::end();
