const {JSDOM}=require('jsdom');
const {readFileSync}=require('node:fs');
const {join}=require('node:path');
const assert=require('node:assert/strict');
const clone=value=>JSON.parse(JSON.stringify(value));
const context={caseId:1,editable:true,csrf:'qa',saved:{},scene:{version:0,data:{referencia:'',posiciones:[],evidencias:[]}},positionCandidates:[{label:'Automóvil de placa de rodaje QA-123'}],vehicles:[],people:[],inspectionSources:[],accidentPlace:'Av. Prueba, distrito de Los Olivos',descriptionDefaults:{metodo:'Método predeterminado',perennizacion:'Planimétrica\nFotográfica\nDescriptiva'}};
const form=section=>`<form class="report-analysis" data-section="${section}"><h3>Análisis</h3><fieldset><div class="report-analysis-groups"></div></fieldset><p role="status"></p></form>`;
const dom=new JSDOM(`<script type="application/json" id="report-analysis-context">${JSON.stringify(context)}</script>${form('descripcion')}${form('evidencias')}`,{runScripts:'outside-only',url:'https://example.test/accidente_vista_tabs.php'});
const w=dom.window,doc=w.document;
w.HTMLDialogElement.prototype.showModal=function(){this.open=true;};w.HTMLDialogElement.prototype.close=function(){this.open=false;this.dispatchEvent(new w.Event('close'));};
const saves=[];let shared=clone(context.scene);
w.fetch=async(_,options)=>{
  const content=JSON.parse(options.body.get('contenido')),section=options.body.get('seccion');
  assert.equal(Number(options.body.get('escena_version')),shared.version,'Se envió una versión compartida obsoleta.');
  if(section==='descripcion'){const d=content.contenido;shared={version:shared.version+1,data:{referencia:d.inspeccion.referencia,posiciones:d.posiciones,evidencias:d.evidencias}};}
  else{const items=new Map(shared.data.evidencias.map(e=>[e.id,e]));content.evidencias.forEach(e=>items.set(e.id,{id:e.id,tipo:e.tipo,detalle:e.detalle,ubicacion:e.ubicacion}));shared={version:shared.version+1,data:{...shared.data,evidencias:[...items.values()]}};}
  saves.push({section,content});return{ok:true,json:async()=>({ok:true,version:1,scene:clone(shared)})};
};
for(const file of ['scene-fields.js','accidente-descripcion-editor.js','accidente-analisis-informe.js'])w.eval(readFileSync(join(__dirname,'../assets/js',file),'utf8'));
const click=(root,text)=>{const b=[...root.querySelectorAll('button')].find(n=>n.textContent===text);assert(b,'Falta '+text);b.click();};
const fill=(root,label,value)=>{const input=[...root.querySelectorAll('input,textarea,select')].find(n=>n.getAttribute('aria-label')===label||n.parentElement.firstChild.textContent===label);assert(input,'Falta campo '+label);input.value=value;input.dispatchEvent(new w.Event('input',{bubbles:true}));input.dispatchEvent(new w.Event('change',{bubbles:true}));return input;};
const tick=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
  for(const [raw,expected] of [['6','06.00 m.'],['5.6','05.60 m.'],['0.6','00.60 m.'],['0','00.00 m.']])assert.equal(w.SceneFields.meters(raw),expected);
  click(doc,'Completar descripción analítica');let dialog=doc.querySelector('dialog');
  fill(dialog,'7. Punto de Referencia (P.R.)','Poste 4');
  click(dialog,'Medidas');click(dialog,'Añadir medida');fill(dialog,'Qué se está midiendo','Calzada oeste');const measure=fill(dialog,'Medida (m.)','5.6');measure.dispatchEvent(new w.Event('blur'));assert.equal(measure.value,'05.60 m.');
  click(dialog,'Evidencias');click(dialog,'Añadir evidencia');fill(dialog,'Tipo de evidencia','Material');fill(dialog,'Qué evidencia se encontró','Fragmentos de faro');fill(dialog,'Dónde fue ubicada','Calzada oeste, junto al poste');
  click(dialog,'Posiciones finales');click(dialog,'Añadir posición');fill(dialog,'Vehículo o persona involucrada','Automóvil de placa de rodaje QA-123');fill(dialog,'Posición final y ubicación','Al norte, frente a la acera');
  click(dialog,'Zona de conflicto');click(dialog,'Añadir área');fill(dialog,'Tipo de zona','impacto');fill(dialog,'Descripción, medidas y ubicación respecto al punto de referencia','Área registrada respecto al poste');
  click(dialog,'Guardar descripción');await tick();assert.equal(doc.querySelector('dialog'),null);
  assert.equal(saves[0].content.contenido.medidas[0].valor,'05.60 m.');assert.equal(shared.data.evidencias.length,1);
  const evidenceId=shared.data.evidencias[0].id;assert(evidenceId);
  for(const title of ['5. Medidas de la vía','6. Condiciones climatéricas','7. Punto de Referencia (P.R.)','8. Referente a las Evidencias','9. Zona de conflicto','10. Posiciones finales'])assert(doc.querySelector('[data-section="descripcion"]').textContent.includes(title),'Falta estructura '+title);
  click(doc.querySelector('[data-section="evidencias"]'),'Añadir evidencia');dialog=doc.querySelector('dialog');
  const reuse=dialog.querySelector('select');assert(reuse.options[1].textContent.includes('Fragmentos de faro'),'No aparece la evidencia registrada desde descripción.');reuse.value=evidenceId;reuse.dispatchEvent(new w.Event('change'));
  const characteristic=dialog.querySelector('.report-characteristic-entry input');characteristic.value='Vidrio transparente';click(dialog.querySelector('.report-characteristic-entry'),'Añadir');
  fill(dialog,'¿A consecuencia de qué habría quedado?','Fragmentación registrada');fill(dialog,'¿Qué podría determinar?','Determinación del investigador');
  click(dialog,'Guardar evidencias');await tick();assert.equal(doc.querySelector('dialog'),null);
  assert.equal(saves[1].content.evidencias[0].id,evidenceId);assert.equal(shared.data.evidencias.length,1,'Reutilizar no debe duplicar.');
  // Modify the base location in description; analysis must immediately show it and retain extras.
  click(doc,'Completar descripción analítica');dialog=doc.querySelector('dialog');click(dialog,'Evidencias');fill(dialog,'Dónde fue ubicada','Nueva ubicación, frente al poste');click(dialog,'Guardar descripción');await tick();
  const analysisView=doc.querySelector('[data-section="evidencias"]');assert(analysisView.textContent.includes('Nueva ubicación, frente al poste'));assert(analysisView.textContent.includes('Vidrio transparente'));
  // Add a finding first from Analysis and ensure Description receives it in the same page.
  click(analysisView,'Añadir evidencia');dialog=doc.querySelector('dialog');fill(dialog,'Tipo de evidencia','Física');fill(dialog,'Detalle (mancha de sangre, masa cerebral, grasa, etc.)','Huella registrada');fill(dialog,'Lugar donde fue ubicada','Calzada este');
  dialog.querySelector('.report-characteristic-entry input').value='Longitud registrada';click(dialog.querySelector('.report-characteristic-entry'),'Añadir');
  fill(dialog,'¿A consecuencia de qué habría quedado?','Maniobra registrada');fill(dialog,'¿Qué podría determinar?','Análisis del investigador');click(dialog,'Guardar evidencias');await tick();
  assert.equal(shared.data.evidencias.length,2);assert(doc.querySelector('[data-section="descripcion"]').textContent.includes('Huella registrada'));
  assert.equal(saves[3].content.evidencias[0].caracteristicas,'Vidrio transparente','Se perdieron campos extra al sincronizar.');
  console.log('Editores: medidas, estructura 5–10, referencia, posiciones, selector de evidencias, sincronización sin recargar y campos extra: OK.');
  dom.window.close();
  // Actual ITP adapter: initial JSON, live reference/position fields, case changes and loading guard.
  const itpContext={snapshot:clone(shared),items:context.positionCandidates};
  const itpDom=new JSDOM(`<form><select id="accidente_id"><option value="1">Caso 1</option><option value="2">Caso 2</option></select><input name="punto_referencia"><input type="hidden" id="escena_json"><input type="hidden" id="escena_version"><div id="scene-positions"></div><div id="scene-evidence"></div></form><script type="application/json" id="itp-scene-context">${JSON.stringify(itpContext)}</script>`,{runScripts:'outside-only',url:'https://example.test/itp_nuevo.php'});
  const iw=itpDom.window,idoc=iw.document;let resolveRequest;
  iw.fetch=()=>new Promise(resolve=>{resolveRequest=resolve;});
  for(const file of ['scene-fields.js','itp-scene-fields.js'])iw.eval(readFileSync(join(__dirname,'../assets/js',file),'utf8'));
  assert.equal(JSON.parse(idoc.getElementById('escena_json').value).evidencias[0].id,evidenceId);
  const reference=idoc.querySelector('[name="punto_referencia"]');reference.value='Poste 8';reference.dispatchEvent(new iw.Event('input'));
  assert.equal(JSON.parse(idoc.getElementById('escena_json').value).referencia,'Poste 8');
  const position=idoc.querySelector('#scene-positions textarea');position.value='Al sur, junto al cruce';position.dispatchEvent(new iw.Event('input'));
  assert.equal(JSON.parse(idoc.getElementById('escena_json').value).posiciones[0].ubicacion,'Al sur, junto al cruce');
  const selectCase=idoc.getElementById('accidente_id');selectCase.value='2';selectCase.dispatchEvent(new iw.Event('change'));
  iw.alert=()=>{};const blocked=new iw.Event('submit',{cancelable:true});idoc.querySelector('form').dispatchEvent(blocked);assert(blocked.defaultPrevented,'No debe guardar mientras carga otra escena.');
  resolveRequest({ok:true,json:async()=>({ok:true,items:[{label:'Peatón QA'}],scene:{version:7,data:{referencia:'Otro poste',posiciones:[],evidencias:[]}}})});await tick();
  assert.equal(idoc.getElementById('escena_version').value,'7');assert.equal(reference.value,'Otro poste');assert.equal(JSON.parse(idoc.getElementById('escena_json').value).evidencias.length,0,'Se mezclaron evidencias entre casos.');
  const allowed=new iw.Event('submit',{cancelable:true});idoc.querySelector('form').dispatchEvent(allowed);assert(!allowed.defaultPrevented);itpDom.window.close();
  console.log('Formulario ITP: conserva IDs y comas, sincroniza referencia y posiciones y evita mezclar expedientes al cambiar de caso: OK.');
})().catch(error=>{console.error(error);process.exitCode=1;});
