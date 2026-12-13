<?php
declare(strict_types=1);
require __DIR__.'/auth.php';
require_login();
require __DIR__.'/db.php';
use App\Support\Access;
$id=(int)($_GET['id'] ?? $_POST['id'] ?? 0);
$query=$pdo->prepare('SELECT * FROM personas WHERE id=?');
$query->execute([$id]);
$person=$query->fetch();
if (!$person || empty($person['es_nn']) || !empty($person['nn_identificada_en'])) { http_response_code(404); exit('NN no disponible para identificar.'); }
$permission=$pdo->prepare('SELECT rbac_person(?)'); $permission->execute([$id]);
if (!$permission->fetchColumn()) { http_response_code(403); exit('No tienes permiso para identificar esta persona.'); }
$returnTo=App\Support\RegistrationReturn::resolve((string)($_POST['return_to'] ?? $_GET['return_to'] ?? ''),'accidente_vista_tabs.php?accidente_id='.(int)$person['nn_accidente_id']);
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        Access::checkCsrf();
        (new App\Services\PersonaNNService($pdo))->identificar($id,$_POST);
        App\Support\CaseParticipantEmbed::saved();
        header('Location: '.$returnTo); exit;
    } catch (Throwable $e) { $error=$e instanceof PDOException ? 'No se pudo guardar la identificación. Verifica permisos o posibles participaciones duplicadas. No se aplicaron cambios.' : $e->getMessage(); if ($e instanceof PDOException) error_log('Identificar NN: '.$e->getMessage()); }
}
function h($s):string {return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function value($key):string {return h($_POST[$key] ?? '');}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Identificar persona NN</title>
<style>body{font:15px/1.5 system-ui;background:#f5f8fc;color:#20334b;margin:0;padding:20px}.card{max-width:760px;margin:auto;background:white;padding:24px;border:1px solid #cbd8e8;border-radius:16px}h1{font-size:23px}label{display:block;margin:14px 0 5px}input,select{box-sizing:border-box;width:100%;padding:12px;border:1px solid #b8c8dc;border-radius:8px;font:inherit}button,a{display:inline-block;margin-top:20px;padding:10px 15px;border-radius:8px}button{background:#245edb;color:white;border:0;font:inherit;cursor:pointer}.error{color:#a02020}.hint{color:#536783}.check{width:auto}</style>
<?php if(App\Support\CaseParticipantEmbed::active()): ?><script src="assets/js/participant-embed.js" defer></script><?php endif ?>
</head><body><main class="card"><h1>Identificar <?=h(strtoupper($person['nombres']))?></h1><p class="hint">Expediente #<?=(int)$person['nn_accidente_id']?> · Se conservarán la participación, los documentos y el historial. Puedes identificar a la persona aunque aún no tengas su documento.</p>
<?php if($error): ?><p role="alert" class="error"><?=h($error)?></p><?php endif ?>
<form method="post"><input type="hidden" name="case_embed" value="<?=App\Support\CaseParticipantEmbed::active()?'1':'0'?>"><input type="hidden" name="_csrf" value="<?=h(Access::csrf())?>"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="return_to" value="<?=h($returnTo)?>">
<label for="tipo_doc">Tipo de documento</label><select name="tipo_doc" id="tipo_doc"><?php foreach(['DNI','CE','PAS','OTRO'] as $type): ?><option <?=($_POST['tipo_doc'] ?? 'DNI')===$type?'selected':''?>><?=$type?></option><?php endforeach ?></select>
<label for="num_doc">Documento (opcional)</label><input id="num_doc" name="num_doc" maxlength="15" value="<?=value('num_doc')?>">
<label for="nombres">Nombres</label><input id="nombres" name="nombres" maxlength="100" value="<?=value('nombres')?>">
<label for="apellido_paterno">Apellido paterno</label><input id="apellido_paterno" name="apellido_paterno" maxlength="50" value="<?=value('apellido_paterno')?>">
<label for="apellido_materno">Apellido materno (opcional)</label><input id="apellido_materno" name="apellido_materno" maxlength="50" value="<?=value('apellido_materno')?>">
<label><input class="check" type="checkbox" name="vincular_existente" value="1" <?=isset($_POST['vincular_existente'])?'checked':''?>> Vincular con la persona ya registrada con ese documento</label><p class="hint">Usa esta opción solo si verificaste que se trata de la misma persona. Sus documentos y participaciones se asociarán a la ficha existente.</p>
<a href="<?=h($returnTo)?>">Volver</a> <button>Guardar identificación</button></form></main></body></html>
