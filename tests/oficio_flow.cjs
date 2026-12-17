const assert=require('node:assert/strict');
const fs=require('node:fs');
const {JSDOM}=require('jsdom');
(async()=>{
 const dom=new JSDOM(`<!doctype html><body class="office-premium"><form id="frmOficio">
 <input type="hidden" name="_csrf" value="token-conservado"><input type="hidden" name="diligencia_id" value="102">
 <div class="office-year-banner"><select id="oficial_ano_id" name="oficial_ano_id" required><option value="1" selected>2026 · Año oficial</option></select></div>
 <section class="office-section" data-accordion-section><div class="section-head"><h2>Datos del oficio</h2></div><input id="fecha_emision" name="fecha_emision" type="date" value="2026-12-17" required><select id="tipo" name="tipo"><option value="SOLICITAR" selected>Solicitar</option></select><input id="plantilla_nombre" name="plantilla_nombre" value="Protocolo de Necropsia"></section>
 <section class="office-section" data-accordion-section><div class="section-head"><h2>Destinatario</h2></div><input id="entidad" name="entidad_nombre" value="UTANFOR" required></section>
 <section class="office-section" data-accordion-section><div class="section-head"><h2>Asunto y contenido</h2></div><textarea name="asunto_texto">Texto conservado</textarea></section>
 <section class="office-section" id="caseLinksSection"><div class="section-head"><h2>Vinculos del caso</h2></div><select id="persona" name="involucrado_persona_id" required><option value="">Selecciona</option><option value="119" selected>NN 01</option></select></section>
 <section class="office-section"><div class="section-head"><h2>Firma del jefe de unidad</h2></div><input type="hidden" name="oficio_firmante_id" value="1"></section>
 <div class="office-actions"><button type="button">Cancelar</button><button type="submit">Guardar oficio</button></div></form></body>`,{runScripts:'outside-only',url:'https://preview.test/'});
 const w=dom.window,doc=w.document,form=doc.querySelector('form');
 w.HTMLElement.prototype.scrollIntoView=function(){};
 w.HTMLElement.prototype.getClientRects=function(){return this.hidden?[]:[{}];};
 w.openAccordionSection=()=>{};
 const data=()=>[...new w.FormData(form)].sort(([a],[b])=>a.localeCompare(b));const original=data();
 w.eval(fs.readFileSync('assets/js/oficio-flow.js','utf8'));
 const current=()=>doc.querySelector('.office-flow-tab[aria-current]').textContent;
 const next=()=>[...doc.querySelectorAll('button')].find(n=>n.textContent==='Continuar →');
 const tick=()=>new Promise(resolve=>setTimeout(resolve,0));
 assert.match(current(),/Datos/);next().click();assert.match(current(),/Destino/);
 doc.querySelector('#entidad').value='';next().click();assert.match(current(),/Destino/,'El campo requerido bloquea el avance');await tick();
 doc.querySelector('#entidad').value='UTANFOR';next().click();assert.match(current(),/Contenido/);
 doc.querySelector('[data-flow-back]').click();assert.match(current(),/Destino/);next().click();next().click();assert.match(current(),/Caso/);next().click();assert.match(current(),/Firma/);
 assert.deepEqual(data(),original,'Los pasos conservan todos los valores y los vínculos POST');
 assert.equal(doc.querySelectorAll('#plantilla_nombre').length,1);assert.equal(doc.querySelectorAll('#oficial_ano_id').length,1);
 assert.ok(doc.querySelector('.office-flow-header').contains(doc.querySelector('.office-year-banner')),'Año oficial fuera del panel de datos');
 doc.querySelector('#caseLinksSection').hidden=true;await tick();assert.equal(doc.querySelectorAll('.office-flow-tab').length,4,'No muestra vínculos innecesarios');
 doc.querySelector('#caseLinksSection').hidden=false;await tick();doc.querySelector('#persona').value='';doc.querySelector('#persona').reportValidity();assert.match(current(),/Caso/,'La validación nativa revela el paso que requiere corrección');await tick();
 doc.querySelector('#persona').value='119';
 assert.equal(doc.querySelectorAll('.is-flow-current').length,1,'Solo una sección activa');
 const submit=new w.Event('submit',{cancelable:true,bubbles:true});form.dispatchEvent(submit);assert.equal(submit.defaultPrevented,true,'Enter no omite los pasos');assert.match(current(),/Firma/);
 assert.deepEqual(data(),original);dom.window.close();
 console.log('PASS: validación por paso, retroceso, valores/CSRF/vínculos intactos, pasos condicionales, validación nativa y revisión final.');
})().catch(error=>{console.error(error);process.exit(1);});
