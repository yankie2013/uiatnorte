<?php
$firmanteService=new \App\Services\OficioFirmanteService($pdo);
$firmanteFecha=(string)($data['fecha_emision']??date('Y-m-d'));
$firmantesActivos=$firmanteService->activeForDate($firmanteFecha);
$firmante=$data['firma_oficio']??[];
if(!$firmante)$firmante=$firmantesActivos[0]??[];
$firmanteHistorico=$firmante&&!in_array((int)$firmante['id'],array_map('intval',array_column($firmantesActivos,'id')),true);
?>
<section class="office-section" id="oficio-firma-section" aria-labelledby="oficio-firma-title">
  <div class="section-head"><h2 id="oficio-firma-title">Firma del oficio</h2><span>Autorización</span></div>
  <div class="office-signer-picker">
    <div><label for="oficio_firmante_id">Oficial firmante *</label>
    <select name="oficio_firmante_id" id="oficio_firmante_id" required>
      <option value="">Selecciona un oficial activo</option>
      <?php if($firmanteHistorico): ?><option value="<?= (int)$firmante['id'] ?>" selected>Firma conservada · <?= h($firmante['nombre']) ?></option><?php endif; ?>
      <?php foreach($firmantesActivos as $opcion): ?><option value="<?= (int)$opcion['id'] ?>" <?= (int)($firmante['id']??0)===(int)$opcion['id']?'selected':'' ?>><?= h($opcion['grado'].' · '.$opcion['nombre'].' · '.$opcion['cip']) ?></option><?php endforeach; ?>
    </select><p class="muted">Selecciona un oficial activo y con vigencia para la fecha de emisión.</p></div>
    <?php if(\App\Services\OficioFirmanteService::canManage()): ?><a class="btn" href="oficio_firmantes.php?nuevo=1" target="_blank" rel="noopener">+ Agregar oficial</a><?php endif; ?>
  </div>
  <div class="office-signature-preview" style="display:flex;gap:20px;align-items:center;flex-wrap:wrap">
    <img data-office-seal src="oficio_firma_archivo.php?id=<?= (int)($firmante['id']??0) ?>&amp;tipo=sello" alt="Sello de la unidad" width="100" <?= $firmante?'':'hidden' ?>>
    <div><img data-office-signature src="oficio_firma_archivo.php?id=<?= (int)($firmante['id']??0) ?>" alt="Firma escaneada del oficial" style="max-width:200px;max-height:100px;object-fit:contain" <?= $firmante?'':'hidden' ?>>
      <div data-office-signer-name><strong><?= h($firmante['nombre']??'Selecciona un oficial firmante') ?></strong></div>
      <div data-office-signer-detail><?= h(trim(($firmante['grado']??'').' · '.($firmante['cip']??''))) ?></div>
      <div data-office-signer-cargo><?= h($firmante['cargo']??'') ?></div>
    </div>
  </div>
  <p class="muted">El oficio conservará la firma y los datos del oficial seleccionado. Los cambios posteriores del catálogo no alteran los oficios ya guardados.</p>
  <div class="field-row" style="justify-content:flex-end">
    <button class="btn" id="oficio-firma-refresh" type="button">Actualizar lista</button>
    <?php if(\App\Support\Access::admin()): ?><a class="btn" href="oficio_firmantes.php" target="_blank" rel="noopener">Administrar oficiales ↗</a><?php endif; ?>
  </div>
  <p id="oficio-firma-status" role="status" class="muted"></p>
</section>
<script>
(() => {
  let request=0;
  let officials=<?= json_encode(array_map([\App\Services\OficioFirmanteService::class,'snapshot'],$firmantesActivos),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?>;
  const historical=<?= json_encode($firmanteHistorico?$firmante:[],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?>;
  const date=document.getElementById('fecha_emision'),box=document.getElementById('oficio-firma-section'),status=document.getElementById('oficio-firma-status'),select=document.getElementById('oficio_firmante_id');
  const oldValid=()=>historical.id&&historical.vigente_desde<=date.value&&(!historical.vigente_hasta||historical.vigente_hasta>=date.value);
  function preview(){const signer=officials.find(row=>String(row.id)===select.value)||(oldValid()&&String(historical.id)===select.value?historical:{});
    box.querySelector('[data-office-signer-name]').textContent=signer.nombre||'Selecciona un oficial firmante';box.querySelector('[data-office-signer-detail]').textContent=[signer.grado,signer.cip].filter(Boolean).join(' · ');box.querySelector('[data-office-signer-cargo]').textContent=signer.cargo||'';
    for(const [attr,type] of [['data-office-seal','sello'],['data-office-signature','firma']]){const img=box.querySelector('['+attr+']');img.hidden=!signer.id;if(signer.id)img.src='oficio_firma_archivo.php?id='+encodeURIComponent(signer.id)+'&tipo='+type;}
  }
  async function refresh(){const token=++request,selected=select.value;try{
    const response=await fetch('oficio_firmante_actual.php?fecha='+encodeURIComponent(date.value),{credentials:'same-origin',cache:'no-store'});const data=await response.json();if(!response.ok||!data.ok)throw Error(data.message||'No se pudo cargar la lista.');if(token!==request)return;
    officials=data.firmantes||[];select.replaceChildren(new Option('Selecciona un oficial activo',''));
    for(const row of officials)select.add(new Option([row.grado,row.nombre,row.cip].filter(Boolean).join(' · '),row.id));
    if(oldValid()&&!officials.some(row=>String(row.id)===String(historical.id)))select.add(new Option('Firma conservada · '+historical.nombre,historical.id));
    select.value=[...select.options].some(o=>o.value===selected)?selected:String(officials[0]?.id||'');preview();status.textContent=officials.length?'Lista actualizada. Selecciona quién firmará este oficio.':'No hay oficiales activos para esta fecha. Agrega uno o revisa la vigencia.';
  }catch(error){status.textContent=error.message;}}
  select.addEventListener('change',()=>{preview();status.textContent='Firma seleccionada para este oficio.';});
  date.addEventListener('change',refresh);document.getElementById('oficio-firma-refresh').addEventListener('click',refresh);window.addEventListener('focus',refresh);
})();
</script>
