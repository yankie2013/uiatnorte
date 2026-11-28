<?php
$sceneSnapshot = $data['escena'] ?? ['version'=>0,'data'=>['referencia'=>'','evidencias'=>[],'posiciones'=>[]]];
if (isset($data['escena_json'])) {
    $scenePosted=json_decode($data['escena_json'],true);
    if (is_array($scenePosted)) $sceneSnapshot=['version'=>(int)$data['escena_version'],'data'=>$scenePosted];
}
?>
<input type="hidden" name="escena_json" id="escena_json" value="<?= h(json_encode($sceneSnapshot['data'], JSON_UNESCAPED_UNICODE)) ?>">
<input type="hidden" name="escena_version" id="escena_version" value="<?= (int)$sceneSnapshot['version'] ?>">
<script type="application/json" id="itp-scene-context"><?= json_encode(['snapshot'=>$sceneSnapshot,'items'=>$itpLocalizationOptions],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?></script>
<script src="assets/js/scene-fields.js?v=<?= filemtime(__DIR__.'/../assets/js/scene-fields.js') ?>"></script>
<script src="assets/js/itp-scene-fields.js?v=<?= filemtime(__DIR__.'/../assets/js/itp-scene-fields.js') ?>" defer></script>
