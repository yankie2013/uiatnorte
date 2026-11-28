(() => {
  'use strict';
  const context=JSON.parse(document.getElementById('itp-scene-context').textContent);
  const hidden=document.getElementById('escena_json'),version=document.getElementById('escena_version');
  const reference=document.querySelector('[name="punto_referencia"]'), form=hidden.form;
  let snapshot=context.snapshot, candidates=context.items,loading=false,failed=false,request=0;
  const roots=[document.getElementById('scene-positions'),document.getElementById('scene-evidence')];
  const sync=()=>{snapshot.data.referencia=reference.value;hidden.value=JSON.stringify(snapshot.data);version.value=snapshot.version;};
  const draw=()=>{
    reference.value=snapshot.data.referencia;roots.forEach(root=>root.replaceChildren());
    SceneFields.list(roots[0],snapshot.data.posiciones,'posiciones',candidates,sync);
    SceneFields.list(roots[1],snapshot.data.evidencias,'evidencias',[],sync);sync();
  };
  reference.addEventListener('input',sync);draw();
  const caseInput=document.getElementById('accidente_id');
  caseInput?.addEventListener('change',async()=>{
    const current=++request;loading=true;failed=true;
    try {
      const response=await fetch('itp_localizacion_opciones.php?accidente_id='+encodeURIComponent(caseInput.value));const result=await response.json();
      if(current!==request)return;
      if(!response.ok||!result.ok)throw new Error();
      snapshot=result.scene;candidates=result.items;draw();failed=false;
    } catch {if(current===request)roots[0].textContent='No se pudo cargar la escena. Vuelve a seleccionar el expediente.';}
    finally {if(current===request)loading=false;}
  });
  form.addEventListener('submit',event=>{if(loading||failed){event.preventDefault();alert('Espera a que se carguen los datos del expediente antes de guardar.');}else sync();});
})();
