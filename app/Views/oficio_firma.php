<?php
$firmanteService=new \App\Services\OficioFirmanteService($pdo);
$firmante=$data['firma_oficio']??[];
if(!$firmante)$firmante=$firmanteService->current((string)($data['fecha_emision']??date('Y-m-d')));
?>
<section class="office-section" id="oficio-firma-section" aria-labelledby="oficio-firma-title">
  <div class="section-head"><i class="section-mark"></i><h2 id="oficio-firma-title">Firma del jefe de unidad</h2><span>Firmante</span></div>
  <input type="hidden" name="oficio_firmante_id" id="oficio_firmante_id" value="<?= (int)($firmante['id']??0) ?>">
  <div class="office-signature-preview" style="display:flex;gap:20px;align-items:center;flex-wrap:wrap">
    <img data-office-seal src="oficio_firma_archivo.php?id=<?= (int)($firmante['id']??0) ?>&amp;tipo=sello" alt="Sello de la unidad" width="100" <?= $firmante?'':'hidden' ?>>
    <div><img data-office-signature src="oficio_firma_archivo.php?id=<?= (int)($firmante['id']??0) ?>" alt="Firma escaneada del jefe" style="max-width:200px;max-height:100px;object-fit:contain" <?= $firmante?'':'hidden' ?>>
      <div data-office-signer-name><strong><?= h($firmante['nombre']??'Sin jefe configurado para esta fecha') ?></strong></div>
      <div data-office-signer-detail><?= h(trim(($firmante['grado']??'').' · '.($firmante['cip']??''))) ?></div>
      <div data-office-signer-cargo><?= h($firmante['cargo']??'') ?></div>
    </div>
  </div>
  <p class="muted">El sello es común para los oficios. La firma corresponde al jefe vigente y se conserva con este oficio. El instructor del expediente se mantiene en las iniciales.</p>
  <div class="field-row" style="justify-content:flex-end">
    <button class="btn" id="oficio-firma-refresh" type="button">Actualizar firmante según fecha</button>
    <?php if(\App\Services\OficioFirmanteService::canManage()): ?><a class="btn" href="oficio_firmantes.php" target="_blank" rel="noopener">Configurar jefe y firma ↗</a><?php endif; ?>
  </div>
  <p id="oficio-firma-status" role="status"></p>
</section>
<script>
(() => {
  let request=0;
  const date=document.getElementById('fecha_emision'),box=document.getElementById('oficio-firma-section'),status=document.getElementById('oficio-firma-status');
  async function refresh(){const token=++request;try{const response=await fetch('oficio_firmante_actual.php?fecha='+encodeURIComponent(date.value),{credentials:'same-origin',cache:'no-store'});const data=await response.json();if(!response.ok||!data.ok)throw Error(data.message||'No se pudo cargar el firmante.');if(token!==request)return;const signer=data.firmante;document.getElementById('oficio_firmante_id').value=signer.id||0;box.querySelector('[data-office-signer-name]').textContent=signer.nombre||'Sin jefe configurado para esta fecha';box.querySelector('[data-office-signer-detail]').textContent=[signer.grado,signer.cip].filter(Boolean).join(' · ');box.querySelector('[data-office-signer-cargo]').textContent=signer.cargo||'';for(const [attr,type] of [['data-office-seal','sello'],['data-office-signature','firma']]){const img=box.querySelector('['+attr+']');img.hidden=!signer.id;if(signer.id)img.src='oficio_firma_archivo.php?id='+signer.id+'&tipo='+type;}status.textContent=signer.id?'Firmante actualizado. Guarda el oficio para conservar esta selección.':'Configura un jefe con vigencia para esta fecha.';}catch(error){status.textContent=error.message;}}
  date.addEventListener('change',refresh);document.getElementById('oficio-firma-refresh').addEventListener('click',refresh);
})();
</script>
