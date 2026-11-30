<?php
use App\Services\UnidadesInformeService as UIR;
use App\Services\UnidadesInformeOutline as Outline;
$esc=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$editBlocks=[];
?>
<link rel="stylesheet" href="assets/css/unidades-informe.css?v=2">
<div class="tab-panel main-module-panel uri-report" data-case-id="<?= $case ?>" data-version="<?= (int)$report['version'] ?>" data-csrf="<?= $esc($csrf) ?>">
  <header class="uri-heading"><h2>Unidades participantes</h2></header>
  <?php if(!$report['units']): ?><p class="uri-empty">Todavía no hay unidades participantes registradas.</p><?php else: ?>
  <div class="inner-tabs nav nav-tabs flex-nowrap uri-unit-nav" role="tablist" aria-label="Unidades de tránsito">
    <?php foreach($report['units'] as $index=>$unit): ?><button class="nav-link" type="button" id="uri-tab-<?= $esc($unit['key']) ?>" role="tab" aria-controls="uri-panel-<?= $esc($unit['key']) ?>" aria-selected="<?= $index===0?'true':'false' ?>" tabindex="<?= $index===0?'0':'-1' ?>" data-unit-key="<?= $esc($unit['key']) ?>"><strong><?= $esc($unit['vehicles']?$unit['label']:($unit['people'][0]['rol_nombre']??'Involucrado')) ?></strong><span><?= $esc($unit['plates']?:UIR::name($unit['people'][0]??[])) ?></span></button><?php endforeach; ?>
  </div>
  <?php foreach($report['units'] as $index=>$unit): ?>
  <article class="uri-unit-panel" id="uri-panel-<?= $esc($unit['key']) ?>" role="tabpanel" aria-labelledby="uri-tab-<?= $esc($unit['key']) ?>" data-unit-panel="<?= $esc($unit['key']) ?>" <?= $index===0?'':'hidden' ?>>
    <div class="uri-unit-toolbar"><span><?= $esc($unit['label'].($unit['plates']!==''?' · '.$unit['plates']:'')) ?></span><a class="btn-shell btn-docx uri-download" href="word_unidades_informe.php?accidente_id=<?= $case ?>&amp;unidad=<?= $esc(rawurlencode($unit['key'])) ?>">Descargar Word</a></div>
    <div class="uri-paper">
      <h3 class="uri-document-title">I. DE LAS UNIDADES DE TRÁNSITO</h3>
      <?php foreach(Outline::build($unit) as $block): ?>
        <?php if($block['type']==='heading'): ?><h4 class="uri-outline-heading uri-level-<?= (int)$block['level'] ?>"><?= $esc(trim($block['number'].' '.$block['title'])) ?></h4><?php continue; endif; ?>
        <?php
        $blockId=$block['kind'].'-'.$block['recordId'].'-'.$block['key'];
        $values=match($block['type']){'pairs'=>$block['pairs'],'table'=>$block['rows'],default=>$block['text']??''};
        $empty=is_array($values)?!array_filter($values,static fn($v)=>is_array($v)?(bool)$v:trim((string)$v)!==''):trim($values)==='';
        if($block['type']!=='image'&&$editable)$editBlocks[$blockId]=['kind'=>$block['kind'],'recordId'=>$block['recordId'],'key'=>$block['key'],'title'=>trim($block['number'].' '.$block['title']),'type'=>$block['type'],'values'=>$values,'generated'=>$block['generated'],'columns'=>$block['columns']??[]];
        ?>
        <section class="uri-report-section uri-level-<?= (int)$block['level'] ?>" data-block-id="<?= $esc($blockId) ?>">
          <div class="uri-block-heading"><h5><?= $esc(trim($block['number'].' '.$block['title'])) ?></h5>
          <?php if($editable&&$block['type']!=='image'): ?><button type="button" class="uri-edit-section" data-edit-block="<?= $esc($blockId) ?>"><?= $empty?'Completar':'Editar' ?></button><?php endif; ?></div>
          <div class="uri-block-content">
          <?php if($block['type']==='pairs'): ?><dl class="uri-report-pairs"><?php foreach($block['pairs'] as $label=>$value): ?><div><dt><?= $esc($label) ?></dt><dd><?= trim((string)$value)!==''?$esc($value):'<span class="uri-missing">Sin registrar</span>' ?></dd></div><?php endforeach; ?></dl>
          <?php elseif($block['type']==='table'): ?>
            <div class="uri-table-wrap"><table class="uri-papeletas"><thead><tr><?php foreach($block['columns'] as $column): ?><th scope="col"><?= $esc($column) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach($block['rows'] as $row): ?><tr><?php foreach($block['columns'] as $column): ?><td><?= $esc($row[$column]??'') ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
            <?php if(!$block['rows']): ?><p class="uri-missing">Pendiente de completar.</p><?php endif; ?>
          <?php elseif($block['type']==='image'): ?><?php if(UIR::imagePath($block['path'])): ?><img class="uri-photo" src="<?= $esc($block['path']) ?>" alt="<?= $esc($block['title']) ?>" loading="lazy"><?php else: ?><p class="uri-missing">Fotografía no disponible.</p><?php endif; ?>
          <?php else: ?><p class="uri-report-text <?= $empty?'uri-missing':'' ?>"><?= $empty?'Pendiente de completar.':$esc($block['text']) ?></p><?php endif; ?>
          </div>
        </section>
      <?php endforeach; ?>
    </div>
  </article>
  <?php endforeach;endif; ?>
  <?php if($editable): ?>
  <dialog class="uri-report-dialog" aria-labelledby="uri-editor-title">
    <form class="uri-section-form">
      <header><h3 id="uri-editor-title">Editar apartado</h3><button type="button" class="uri-dialog-close" aria-label="Cerrar editor">×</button></header>
      <p class="uri-editor-note">Los cambios se guardan en este apartado del informe y se incluyen en su descarga Word.</p>
      <div class="uri-dialog-fields"></div>
      <p class="uri-save-status" role="status" aria-live="polite"></p>
      <footer><button type="button" class="btn-shell uri-generated">Usar datos del expediente</button><span></span><button type="button" class="btn-shell uri-cancel">Cancelar</button><button type="submit" class="btn-shell uri-save">Guardar apartado</button></footer>
    </form>
  </dialog>
  <?php endif; ?>
</div>
<script type="application/json" id="uri-report-context"><?= json_encode($editBlocks,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?></script>
<script src="assets/js/unidades-informe.js?v=2" defer></script>
