<div class="c12" id="identificacionCadaverFields" hidden>
  <div class="preview">
    <h4>Identificación plena de cadáver</h4>
    <p class="muted">Se utilizarán el NN o fallecido seleccionado y los datos del accidente. Completa los datos del documento de la morgue; la fecha del oficio es la fecha de emisión indicada arriba.</p>
    <div class="grid">
      <?php foreach(\App\Support\IdentificacionCadaver::FIELDS as $key=>$label): ?>
      <div class="<?= $key==='morgue'?'c12':'c6' ?>">
        <label for="identificacion_<?= h($key) ?>"><?= h($label) ?>*</label>
        <input id="identificacion_<?= h($key) ?>" name="identificacion_cadaver[<?= h($key) ?>]" type="<?= $key==='fecha_ingreso'?'date':'text' ?>" maxlength="300" value="<?= h($data['identificacion_cadaver'][$key]??($key==='morgue'?'Morgue Central de Lima':'')) ?>" disabled>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<script>
function toggleIdentificacionCadaverFields(){
  const box=document.getElementById('identificacionCadaverFields');
  const text=asuntoTexto().normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
  const active=(document.getElementById('tipo')?.value||'SOLICITAR')==='SOLICITAR'&&text.includes('identificacion')&&text.includes('cadaver');
  box.hidden=!active;box.querySelectorAll('input').forEach(input=>{input.disabled=!active;input.required=active;});
}
(() => {
  let loaded='',request=0;
  async function reuseProtocol(){
    const box=document.getElementById('identificacionCadaverFields');if(box.hidden)return;
    const person=document.getElementById('involucrado_persona_id').value,caseId=document.getElementById('accidente_id').value;
    if(!person||!caseId||loaded===caseId+':'+person)return;
    loaded=caseId+':'+person;const token=++request,input=document.getElementById('identificacion_protocolo_numero');
    const current=input.value;
    try{
      const url=new URL(location.href);url.searchParams.set('ajax','identificacion_cadaver_referencia');url.searchParams.set('accidente_id',caseId);url.searchParams.set('inv_id',person);
      const response=await fetch(url,{credentials:'same-origin',cache:'no-store'});const data=await response.json();
      if(!response.ok||!data.ok)throw Error(data.msg||'No se pudo consultar el protocolo.');
      if(token!==request||document.getElementById('involucrado_persona_id').value!==person||input.value!==current)return;
      if(!current||input.dataset.reused===current){input.value=data.item.protocolo_numero||'';input.dataset.reused=input.value;}
    }catch(error){loaded='';console.error(error);}
  }
  document.addEventListener('DOMContentLoaded',()=>{toggleIdentificacionCadaverFields();reuseProtocol();});
  document.addEventListener('change',event=>{if(['plantilla_nombre','tipo','asunto_id','involucrado_persona_id','accidente_id'].includes(event.target.id)){toggleIdentificacionCadaverFields();reuseProtocol();}});
})();
</script>
