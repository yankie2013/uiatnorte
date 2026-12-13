<?php
use App\Services\UnidadesInformeService as UIR;
use App\Services\UnidadesInformeOutline as Outline;
$esc=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$editBlocks=[];
?>
<link rel="stylesheet" href="assets/css/unidades-informe.css?v=<?= filemtime(__DIR__.'/../assets/css/unidades-informe.css') ?>">
<div class="tab-panel main-module-panel uri-report" data-case-id="<?= $case ?>" data-version="<?= (int)$report['version'] ?>" data-csrf="<?= $esc($csrf) ?>">
  <header class="uri-heading"><h2>Unidades participantes</h2></header>
  <?php if(!$report['units']): ?><p class="uri-empty">Todavía no hay unidades participantes registradas.</p><?php else: ?>
  <div class="inner-tabs nav nav-tabs flex-nowrap uri-unit-nav" role="tablist" aria-label="Unidades de tránsito">
    <?php foreach($report['units'] as $index=>$unit): ?><button class="nav-link" type="button" id="uri-tab-<?= $esc($unit['key']) ?>" role="tab" aria-controls="uri-panel-<?= $esc($unit['key']) ?>" aria-selected="<?= $index===0?'true':'false' ?>" tabindex="<?= $index===0?'0':'-1' ?>" data-unit-key="<?= $esc($unit['key']) ?>"><strong><?= $esc($unit['vehicles']?$unit['label']:($unit['people'][0]['rol_nombre']??'Involucrado')) ?></strong><span><?= $esc($unit['plates']?:UIR::name($unit['people'][0]??[])) ?></span></button><?php endforeach; ?>
  </div>
  <?php foreach($report['units'] as $index=>$unit): ?>
  <article class="uri-unit-panel" id="uri-panel-<?= $esc($unit['key']) ?>" role="tabpanel" aria-labelledby="uri-tab-<?= $esc($unit['key']) ?>" data-unit-panel="<?= $esc($unit['key']) ?>" <?= $index===0?'':'hidden' ?>>
    <div class="uri-unit-toolbar"><span><?= $esc($unit['label'].($unit['plates']!==''?' · '.$unit['plates']:'')) ?></span><button type="button" class="btn-shell" data-report-preview="unit" aria-haspopup="dialog">Preview</button><a class="btn-shell btn-docx uri-download" href="word_unidades_informe.php?accidente_id=<?= $case ?>&amp;unidad=<?= $esc(rawurlencode($unit['key'])) ?>">Descargar Word</a></div>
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
          <?php if($editable&&$block['type']!=='image'): ?>
            <div class="uri-section-actions">
            <?php if(!empty($block['source_edit'])): ?>
              <?php $sourceEdit=$block['source_edit'];$sourceUrl=$sourceEdit['page'].'?'.http_build_query(array_filter(['id'=>$sourceEdit['id']?:null,'persona_id'=>$sourceEdit['persona_id']?:null,'invol_id'=>$sourceEdit['invol_id']??null,'accidente_id'=>$case,'section'=>$sourceEdit['section']?:null],static fn($v)=>$v!==null)); ?>
              <a class="uri-source-edit btn-shell" href="<?= $esc($sourceUrl) ?>" data-participant-document data-document-title="<?= $esc(($sourceEdit['id']?'Editar · ':'Nuevo · ').$block['title']) ?>"><?= $sourceEdit['id']?'Editar datos':'Completar datos' ?></a>
            <?php endif; ?>
            <?php if(empty($block['source_edit']['synchronized'])): ?><button type="button" class="uri-edit-section" data-edit-block="<?= $esc($blockId) ?>"><?= !empty($block['source_edit'])?'Ajustar texto':($empty?'Completar':'Editar') ?></button><?php endif; ?>
            </div>
          <?php endif; ?></div>
          <?php if($editable&&!empty($block['source_edit'])&&!empty($block['edited'])): ?><p class="uri-source-note">Este apartado tiene cambios propios del informe. En «Ajustar texto» puedes volver a usar los datos del expediente.</p><?php endif; ?>
          <?php if($editable&&!empty($block['legacy_draft'])): ?><details class="uri-source-note"><summary>Texto anterior del informe (referencia)</summary><p>Ahora este apartado utiliza los datos del vehículo y sus documentos. Puedes incorporar cualquier detalle anterior desde «Editar datos».</p><pre style="white-space:pre-wrap"><?= $esc(implode("\n",array_map(static fn($value)=>is_array($value)?implode("\n",array_map(static fn($label,$text)=>$label.': '.$text,array_keys($value),array_values($value))):(string)$value,$block['legacy_draft']))) ?></pre></details><?php endif; ?>
          <div class="uri-block-content">
          <?php if($block['type']==='pairs'): ?><dl class="uri-report-pairs"><?php foreach($block['pairs'] as $label=>$value): ?><div><dt><?= $esc($label) ?></dt><dd><?php if($block['title']==='Peritaje técnico y constatación de daños'&&$label==='Daños constatados'&&trim((string)$value)!==''): ?><ul class="uri-injury-list"><?php foreach(UIR::dashLines((string)$value) as $damage): ?><li><?= $esc($damage) ?></li><?php endforeach; ?></ul><?php else: ?><?= trim((string)$value)!==''?$esc($value):'<span class="uri-missing">Sin registrar</span>' ?><?php endif; ?></dd></div><?php endforeach; ?></dl>
          <?php elseif($block['type']==='table'): ?>
            <div class="uri-table-wrap"><table class="uri-papeletas"><thead><tr><?php foreach($block['columns'] as $column): ?><th scope="col"><?= $esc($column) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach($block['rows'] as $row): ?><tr><?php foreach($block['columns'] as $column): ?><td><?= $esc($row[$column]??'') ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
            <?php if(!$block['rows']): ?><p class="uri-missing">Pendiente de completar.</p><?php endif; ?>
          <?php elseif($block['type']==='image'): ?><?php if(UIR::imagePath($block['path'])): ?><img class="uri-photo" src="<?= $esc($block['path']) ?>" alt="<?= $esc($block['title']) ?>" loading="lazy"><?php else: ?><p class="uri-missing">Fotografía no disponible.</p><?php endif; ?>
          <?php elseif($block['title']==='Documentos'&&!$empty): ?>
            <ul class="uri-injury-list uri-document-list"><?php foreach(UIR::dashLines($block['text']) as $document): ?><li><?= $esc($document) ?></li><?php endforeach; ?></ul>
          <?php elseif(in_array($block['title'],['Acta de levantamiento de cadáver','Protocolo de necropsia'],true)): ?>
            <?php foreach(preg_split('/\R\s*\R/',$block['text']) as $paragraph): ?>
              <?php $lines=explode("\n",$paragraph,2);$subtitle=count($lines)===2&&in_array($lines[0],['Descripción de lesiones:','Diagnóstico presuntivo de muerte','Dosaje etílico:'],true); ?>
              <?php if($subtitle&&$lines[0]==='Dosaje etílico:'): ?>
                <div class="necropsy-dosaje-display"><p class="uri-report-text"><strong><u><?= $esc($lines[0]) ?></u></strong></p>
                <?php foreach(explode("\n",$lines[1]) as $dosajeLine): ?>
                  <?php if(in_array($dosajeLine,['Sangre:','Humor vítreo:','Orina:','Sin muestra especificada:'],true)): ?><p class="uri-report-text dosaje-specimen-title"><strong><?= $esc($dosajeLine) ?></strong></p>
                  <?php else: ?><p class="uri-report-text"><?= $esc($dosajeLine) ?></p><?php endif; ?>
                <?php endforeach; ?></div>
              <?php elseif($subtitle&&$lines[0]==='Descripción de lesiones:'): ?>
                <p class="uri-report-text"><strong><u><?= $esc($lines[0]) ?></u></strong></p>
                <?php foreach(\App\Support\LesionText::groups($lines[1]) as $lesionGroup): ?>
                  <?php if($block['title']==='Protocolo de necropsia'&&$lesionGroup['heading']!==''): ?><p class="uri-report-text"><strong><?= $esc($lesionGroup['heading']) ?></strong></p><?php endif; ?>
                  <ul class="uri-injury-list"><?php foreach($lesionGroup['items'] as $injury): ?><li><?= $esc($injury) ?></li><?php endforeach; ?></ul>
                <?php endforeach; ?>
              <?php else: ?>
                <p class="uri-report-text"><?php if($subtitle): ?><strong><u><?= $esc($lines[0]) ?></u></strong><br><?= $esc($lines[1]) ?><?php else: ?><?= $esc($paragraph) ?><?php endif; ?></p>
              <?php endif; ?>
            <?php endforeach; ?>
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
<script src="assets/js/unidades-informe.js?v=<?= filemtime(__DIR__.'/../assets/js/unidades-informe.js') ?>" defer></script>

<link rel="stylesheet" href="assets/css/informe-preview.css?v=<?= filemtime(__DIR__.'/../assets/css/informe-preview.css') ?>">
<script src="assets/js/informe-preview.js?v=<?= filemtime(__DIR__.'/../assets/js/informe-preview.js') ?>" defer></script>
