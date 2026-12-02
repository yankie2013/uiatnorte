<?php $dosajeValues=$it??$old??[]; ?>
<div class="necropsy-dosaje"><strong>Dosaje de alcohol etílico</strong><div class="g3">
<?php foreach(\App\Support\DosajeNecropsia::LABELS as $dosajeField=>$dosajeLabel): ?>
  <section class="necropsy-specimen" data-specimen="<?= h(mb_strtolower($dosajeLabel)) ?>">
    <strong>En <?= h(mb_strtolower($dosajeLabel)) ?></strong>
    <label>Cualitativo<select name="<?= h($dosajeField) ?>_cualitativo" data-dosaje-quality><option value="">Sin registrar</option><?php foreach(['positivo'=>'Positivo','negativo'=>'Negativo'] as $value=>$label): ?><option value="<?= $value ?>" <?= ($dosajeValues[$dosajeField.'_cualitativo']??'')===$value?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label>
    <label data-dosaje-amount-label>Cuantitativo<input type="text" inputmode="decimal" name="<?= h($dosajeField) ?>_cuantitativo" data-dosaje-amount value="<?= h($dosajeValues[$dosajeField.'_cuantitativo']??'') ?>" placeholder="Ej.: 1.90" pattern="[0-9]{1,3}([.,][0-9]{1,2})?" maxlength="6"></label>
    <p class="dosaje-reading" data-dosaje-reading></p><p class="dosaje-conclusion" data-dosaje-conclusion aria-live="polite"></p>
    <?php if(!empty($dosajeValues[$dosajeField])&&empty($dosajeValues[$dosajeField.'_cualitativo'])): ?><label>Resultado anterior<input name="<?= h($dosajeField) ?>_anterior" value="<?= h($dosajeValues[$dosajeField]) ?>" maxlength="255"></label><?php endif; ?>
  </section>
<?php endforeach; ?>
</div></div>
