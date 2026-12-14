<?php
// $report comes from the same loader as word_informe_datos_generales.php.
$esc = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$m = $report['markers'];
$presentacion = \App\Support\DatosGeneralesInforme\presentation($m);
$renderPerson = static function (array $person) use ($esc, $editable): void {
    $role = \App\Support\DatosGeneralesInforme\summary_role_heading_doc($person);
    $text = \App\Support\DatosGeneralesInforme\participant_intervention_text_doc($person);
    ?>
    <div class="dgi-person"><div class="dgi-section-head"><h5><?= $esc($role) ?></h5><?php if($editable&&(int)($person['involucrado_id']??0)>0): ?><button type="button" class="btn-shell" data-dgi-edit-shell="persona-<?= (int)$person['involucrado_id'] ?>">Editar persona</button><button type="button" class="btn-shell" data-dgi-edit-shell="participacion-<?= (int)$person['involucrado_id'] ?>">Editar participación</button><?php endif; ?></div><p><?= $esc($text) ?></p></div>
    <?php
};
?>
<link rel="stylesheet" href="assets/css/datos-generales-informe.css?v=<?= filemtime(__DIR__.'/../assets/css/datos-generales-informe.css') ?>">
<script src="assets/js/datos-generales-informe.js?v=<?= filemtime(__DIR__.'/../assets/js/datos-generales-informe.js') ?>" defer></script>
<div class="tab-panel main-module-panel dgi-report">
  <div class="dgi-toolbar">
    <div><h2>Datos Generales Informe</h2><p>Información del expediente organizada según la plantilla del informe policial.</p></div>
    <div class="dgi-toolbar-actions">
      <button type="button" class="btn-shell" data-dgi-preview aria-haspopup="dialog">Preview</button>
      <a class="btn-shell btn-docx" href="word_informe_datos_generales.php?accidente_id=<?= $case ?>">Descargar Word</a>
    </div>
  </div>
  <div class="inner-tabs nav nav-tabs flex-nowrap" id="datos-generales-informe-tabs" role="tablist" aria-label="Apartados de datos generales">
    <?php foreach (['presentacion'=>'1. Presentación', 'ocurrencia'=>'2. Ocurrencia policial', 'situacion'=>'3. Situación', 'antecedentes'=>'4. Antecedentes', 'diligencias'=>'5. Diligencias efectuadas', 'documentos'=>'6. Documentos recibidos'] as $id=>$label): ?>
    <button class="nav-link <?= $id === 'presentacion' ? 'active' : '' ?>" id="dgi-<?= $id ?>-tab" data-bs-toggle="tab" data-bs-target="#dgi-<?= $id ?>" type="button" role="tab" aria-controls="dgi-<?= $id ?>" aria-selected="<?= $id === 'presentacion' ? 'true' : 'false' ?>"><?= $esc($label) ?></button>
    <?php endforeach; ?>
  </div>
      <form id="dgi-intervention-form" class="dgi-intervention-form" data-dgi-intervention action="accidente_intervencion_guardar.php" method="post">
        <input type="hidden" name="accidente_id" value="<?= $case ?>">
        <input type="hidden" name="_csrf" value="<?= $esc(\App\Support\Access::csrf()) ?>">
        <input type="hidden" name="version" value="<?= (int)$report['intervention']['version'] ?>">
      </form>
  <div class="tab-content mt-2">
    <section class="tab-pane fade show active" id="dgi-presentacion" role="tabpanel" aria-labelledby="dgi-presentacion-tab">
      <article class="dgi-paper">
        <div class="dgi-section-head"><h3>Presentación del informe</h3><?php if ($editable): ?><button type="button" class="btn-shell js-header-edit-general">Editar datos del expediente</button><?php endif; ?></div>
        <h4 class="dgi-report-title"><?= $esc($presentacion['titulo']) ?></h4>
        <dl class="dgi-fields">
          <div><dt>Asunto</dt><dd><?= $esc($presentacion['asunto']) ?></dd></div>
          <div><dt>Competencia</dt><dd><?= $esc($presentacion['competencia']) ?></dd></div>
        </dl>
        <p class="dgi-note">Se completa con el número de informe, los datos del accidente y los participantes registrados.</p>
      </article>
    </section>
    <section class="tab-pane fade" id="dgi-ocurrencia" role="tabpanel" aria-labelledby="dgi-ocurrencia-tab">
      <article class="dgi-paper">
        <div class="dgi-section-head"><h3>Transcripción de las ocurrencias policiales</h3>
          <?php if ($editable && !empty($report['itp']['id'])): ?><a class="btn-shell js-inline-open" data-participant-document href="itp_editar.php?id=<?= (int) $report['itp']['id'] ?>&amp;embed=1&amp;focus=ocurrencia_policial" data-workbench="itp-modal" data-frame="itp-modal-frame" data-presentation="modal" data-title="Editar ocurrencia policial">Editar ocurrencias</a><?php endif; ?>
        </div>
        <?php if (($m['itp_ocurrencia_policial'] ?? '-') !== '-'): ?>
          <div class="dgi-occurrence"><?php foreach(\App\Support\PoliceOccurrences::split($m['itp_ocurrencia_policial']) as $occurrence): ?><p><?= $esc($occurrence) ?></p><?php endforeach; ?></div>
        <?php else: ?>
          <p class="dgi-empty">No hay transcripción de la ocurrencia policial registrada. Complétala en la ITP del expediente.</p>
          <?php if($editable&&empty($report['itp']['id'])): ?><a class="btn-shell" data-participant-document data-document-title="Nueva ITP" href="itp_nuevo.php?accidente_id=<?= $case ?>&amp;focus=ocurrencia_policial">Completar ITP</a><?php endif; ?>
        <?php endif; ?>
      </article>
    </section>
    <section class="tab-pane fade" id="dgi-situacion" role="tabpanel" aria-labelledby="dgi-situacion-tab">
      <article class="dgi-paper dgi-situation-paper">
        <div class="dgi-section-head"><div class="dgi-situation-heading"><h3>II. DATOS DE LA INTERVENCIÓN</h3><h4>A. SITUACIÓN</h4></div><?php if ($editable): ?><button type="button" class="btn-shell js-header-edit-general">Editar datos del expediente</button><?php endif; ?></div>
        <?php
        $participantHeadings = [];
        foreach ($report['summaryUnits'] as $unit) {
            $participantHeadings[\App\Support\DatosGeneralesInforme\summary_unit_heading_doc($unit)] = true;
            foreach ($unit['personas'] as $person) $participantHeadings[\App\Support\DatosGeneralesInforme\summary_role_heading_doc($person)] = true;
        }
        foreach (array_merge($report['summaryPeatones'], $report['summaryOtrosSinUnidad']) as $person) {
            $participantHeadings[\App\Support\DatosGeneralesInforme\summary_role_heading_doc($person)] = true;
        }
        ?>
        <dl class="dgi-fields dgi-situation-fields">
        <?php foreach ($report['generalPairs'] as $label=>$value): ?>
          <div><dt><?= $esc($label) ?><?php if($editable): ?>
            <?php if(str_starts_with($label,'7.')): ?><button type="button" class="btn-shell dgi-row-edit" data-dgi-participants>Editar participantes</button>
            <?php elseif(str_starts_with($label,'8.')): ?><a class="btn-shell dgi-row-edit" data-participant-document data-document-title="Editar vía y zona · ITP" href="<?= !empty($report['itp']['id'])?'itp_editar.php?id='.(int)$report['itp']['id']:'itp_nuevo.php?accidente_id='.$case ?>&amp;focus=forma_via">Editar vía y zona</a>
            <?php else: ?><button type="button" class="btn-shell js-header-edit-general dgi-row-edit">Editar</button><?php endif; ?>
            <?php endif; ?></dt><dd><?php if (is_array($value)): ?><?php foreach ($value as $line): ?><div class="dgi-situation-line"><?php if (isset($participantHeadings[$line])): ?><strong><?= $esc($line) ?></strong><?php else: ?><?= $esc($line) ?><?php endif; ?></div><?php endforeach; ?><?php else: ?><?= $value === '-' ? '<span class="dgi-missing">Sin registrar</span>' : $esc($value) ?><?php endif; ?></dd></div>
        <?php endforeach; ?>
        </dl>
      </article>

    </section>
    <?php foreach(\App\Support\InterventionSections::TITLES as $key=>$title): ?>
    <section class="tab-pane fade" id="dgi-<?= $key ?>" role="tabpanel" aria-labelledby="dgi-<?= $key ?>-tab">
      <article class="dgi-paper dgi-intervention-section">
        <h3><?= $esc($title) ?></h3>
        <?php
        $automaticOriginals=match($key){'diligencias'=>$report['intervention']['automaticDiligenciasOriginal'],'documentos'=>$report['intervention']['automaticDocumentsOriginal'],default=>[]};
        $automaticTexts=match($key){'diligencias'=>$report['intervention']['automaticDiligencias'],'documentos'=>$report['intervention']['automaticDocuments'],default=>[]};
        $activeOverrides=[];foreach($automaticOriginals as $i=>$original)if($original!==$automaticTexts[$i])$activeOverrides[hash('sha256',$original)]=$automaticTexts[$i];
        ?>
        <?php if($automaticOriginals): ?><p class="dgi-note"><?= $editable?'Puedes editar la redacción de cada párrafo para este informe. «Restaurar original» recupera el texto del registro de origen.':'Párrafos registrados en el informe.' ?></p><?php endif; ?>
        <?php if($editable): ?>
          <div data-dgi-list-editor="<?= $key ?>">
            <input type="hidden" form="dgi-intervention-form" name="<?= $key ?>" value="<?= $esc($report['intervention']['data'][$key]??'') ?>">
            <?php if(in_array($key,['diligencias','documentos'],true)): ?><input type="hidden" form="dgi-intervention-form" name="ajustes_<?= $key ?>" data-automatic-overrides value="<?= $esc(json_encode((object)$activeOverrides,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)) ?>"><?php endif; ?>
            <ul class="dgi-dash-list dgi-paragraph-items" aria-label="Párrafos de <?= $esc(substr($title,3)) ?>">
              <?php foreach($automaticOriginals as $i=>$original): ?>
                <li data-automatic-hash="<?= hash('sha256',$original) ?>" data-automatic-original="<?= $esc($original) ?>"><span data-paragraph-text><?= $esc($automaticTexts[$i]) ?></span><span class="dgi-paragraph-controls"><button type="button" class="btn-shell" data-paragraph-edit>Editar</button><button type="button" class="btn-shell" data-paragraph-restore <?= $original===$automaticTexts[$i]?'hidden':'' ?>>Restaurar original</button></span></li>
              <?php endforeach; ?>
              <?php foreach(\App\Support\InterventionSections::lines((string)($report['intervention']['data'][$key]??'')) as $line): ?>
                <li><span data-paragraph-text><?= $esc($line) ?></span><span class="dgi-paragraph-controls"><button type="button" class="btn-shell" data-paragraph-edit>Editar</button><button type="button" class="btn-shell" data-paragraph-remove>Quitar</button></span></li>
              <?php endforeach; ?>
            </ul>
            <label class="dgi-note" for="dgi-intervention-<?= $key ?>" data-paragraph-label>Nuevo párrafo</label>
            <textarea id="dgi-intervention-<?= $key ?>" rows="2" data-paragraph-draft placeholder="Escribe el párrafo que deseas agregar…"></textarea>
            <button type="button" class="btn-shell dgi-paragraph-add" data-paragraph-add>+ Agregar párrafo</button> <button type="button" class="btn-shell" data-paragraph-cancel hidden>Cancelar edición</button>
          </div>
          <div class="dgi-intervention-actions"><button form="dgi-intervention-form" type="submit" class="btn-shell">Guardar cambios</button><span role="status" data-dgi-intervention-status></span></div>
        <?php else: ?>
          <ul class="dgi-dash-list"><?php foreach($automaticTexts as $text): ?><li><?= $esc($text) ?></li><?php endforeach; ?><?php foreach(\App\Support\InterventionSections::lines((string)($report['intervention']['data'][$key]??'')) as $line): ?><li><?= $esc($line) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
      </article>
    </section>
    <?php endforeach; ?>
    <section class="tab-pane fade" id="dgi-intervinientes" hidden>
      <article class="dgi-paper">
        <div class="dgi-section-head"><h3>Unidades participantes e intervinientes</h3><button class="btn-shell" type="button" data-dgi-participants>Ver participantes del expediente</button></div>
        <p class="dgi-note">Agrupados por unidad de tránsito. Los peatones y otros participantes sin unidad se muestran por separado.</p>
        <div class="dgi-units">
        <?php foreach ($report['summaryUnits'] as $unit): ?>
          <section class="dgi-unit"><h4><?= $esc(\App\Support\DatosGeneralesInforme\summary_unit_heading_doc($unit)) ?></h4><?php if($editable): ?><div class="dgi-unit-actions"><?php foreach($unit['vehiculos'] as $vehicle): ?><a class="btn-shell" data-participant-document data-document-title="Editar vehículo" href="vehiculo_editar.php?id=<?= (int)$vehicle['vehiculo_id'] ?>&amp;accidente_id=<?= $case ?>">Editar vehículo <?= $esc($vehicle['veh_placa']??'') ?></a><?php endforeach; ?></div><?php endif; ?>
          <?php
          $people = \App\Support\DatosGeneralesInforme\ordered_unit_people($unit);
          if (!$people) echo '<p class="dgi-empty">Sin intervinientes registrados para esta unidad.</p>';
          foreach ($people as $person) $renderPerson($person);
          ?>
          </section>
        <?php endforeach; ?>
        <?php foreach (['summaryPeatones'=>'Peatones', 'summaryOtrosSinUnidad'=>'Otros intervinientes sin unidad'] as $key=>$title): ?>
          <?php if ($report[$key]): ?><section class="dgi-unit"><h4><?= $esc($title) ?></h4><?php foreach ($report[$key] as $person) $renderPerson($person); ?></section><?php endif; ?>
        <?php endforeach; ?>
        <?php if (!$report['summaryUnits'] && !$report['summaryPeatones'] && !$report['summaryOtrosSinUnidad']): ?><p class="dgi-empty">No hay unidades ni intervinientes registrados en este expediente.</p><?php endif; ?>
        </div>
      </article>
    </section>
  </div>
</div>
