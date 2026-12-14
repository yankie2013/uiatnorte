// NODE_PATH=/tmp/uiat-dgi-qa/node_modules node tests/participant_document_form.cjs
const {JSDOM}=require('jsdom');
const {readFileSync}=require('node:fs');
const assert=require('node:assert/strict');
const script=readFileSync(__dirname+'/../assets/js/participant-document-form.js','utf8');
const definitions={
 doc_lc:['clase','categoria','numero','expedido_por','vigente_desde','vigente_hasta','restricciones'],
 documento_rml:['numero','fecha','incapacidad_medico','atencion_facultativo','observaciones'],
 documento_dosaje:['numero','numero_registro','fecha','hora','resultado_cualitativo','resultado_cuantitativo','observaciones'],
 documento_manifestacion:['fecha','horario_inicio','hora_termino','modalidad'],
};
const field=name=>`<div class="col-6"><label>${name}</label><input name="${name}" value="dato-${name}"></div>`;
for(const [stem,names] of Object.entries(definitions))for(const action of ['nuevo','editar']){
 const dom=new JSDOM(`<meta name="participant-csrf" content="test-token"><form method="post" class="${stem==='documento_dosaje'?'grid':'card'}"><input type="hidden" name="persona_id" value="71">${stem==='documento_dosaje'?'':'<div class="grid">'}${names.map(field).join('')}${stem==='documento_dosaje'?'':'</div>'}<div class="actions"><button type="submit">Guardar</button></div></form>`,{runScripts:'outside-only',url:`https://example.test/${stem}_${action}.php?case_embed=1`});
 const w=dom.window,d=w.document,form=d.querySelector('form');
 const before=Object.fromEntries(new w.FormData(form));w.eval(script);
 const tabs=[...d.querySelectorAll('[role=tab]')];assert.equal(tabs.length,2,`${stem} ${action} needs two tabs`);
 tabs[1].click();assert.equal(tabs[1].getAttribute('aria-selected'),'true');assert.equal(d.querySelector('.participant-next').hidden,true);
 tabs[0].dispatchEvent(new w.KeyboardEvent('keydown',{key:'ArrowRight',bubbles:true}));assert.equal(tabs[1].getAttribute('aria-selected'),'true');
 for(const [name,value] of Object.entries(before))assert.equal(new w.FormData(form).get(name),value,`${stem}: tabs must preserve ${name}`);
 assert.equal(new w.FormData(form).get('_csrf'),'test-token');assert.equal(new w.FormData(form).get('case_embed'),'1');
 // Native invalid handling must reveal the tab containing the first invalid field.
 const invalid=d.querySelector(`[name="${names[0]}"]`);invalid.required=true;invalid.value='';form.checkValidity();assert.equal(tabs[0].getAttribute('aria-selected'),'true');
 dom.window.close();
}
for(const action of ['nuevo','editar']) for(const section of ['', 'levantamiento', 'protocolo', 'epicrisis', 'pericial']) {
 const cards=[['levantamiento','fecha_levantamiento'],['protocolo','numero_protocolo'],['epicrisis','nosocomio_epicrisis'],['pericial','numero_pericial']];
 const card=([key,name])=>`<div class="card"><div class="card-h">${key}</div>${field(name)}</div>`;
 const html=`<form method="post"><input type="hidden" name="persona_id" value="71"><input type="hidden" name="section" value="${section}"><div class="cols"><div class="col">${[cards[0],cards[3]].map(card).join('')}</div><div class="col">${[cards[1],cards[2]].map(card).join('')}</div></div><div class="actions"><button type="submit">Guardar</button></div></form>`;
 const dom=new JSDOM(html,{runScripts:'outside-only',url:`https://example.test/documento_occiso_${action}.php?case_embed=1`});const w=dom.window,d=w.document,form=d.querySelector('form');w.eval(script);
 const tabs=[...d.querySelectorAll('[role=tab]')];assert.equal(tabs.length,section?1:4);
 const data=new w.FormData(form);
 for(const [key,name] of cards) assert.equal(data.get(name),!section||key===section?'dato-'+name:null,'A focused form must submit only its own section: '+name);
 assert.equal(data.get('persona_id'),'71');assert.equal(data.get('section'),section);
 if(!section) {const first=form.elements.namedItem('fecha_levantamiento');first.value='CAMBIO';tabs[0].click();tabs[3].click();assert.equal(new w.FormData(form).get('fecha_levantamiento'),'CAMBIO');}
 else {assert.match(d.querySelector('[aria-selected=true]').textContent,new RegExp(section==='pericial'?'pericial':section==='protocolo'?'Protocolo':section==='epicrisis'?'Epicrisis':'Levantamiento'));assert.equal(d.querySelector('.participant-previous').hidden,true);assert.equal(d.querySelector('.participant-next').hidden,true);}
 assert.equal(form.querySelectorAll('button[type=submit]').length,1);assert.equal(form.querySelector('.cols'),null);
 dom.window.close();
}
// A validation response can drop query parameters; server metadata retains modal mode.
{
 const dom=new JSDOM('<meta name="participant-embedded" content="1"><form method="post"><div class="grid">'+field('fecha')+field('modalidad')+'</div><div class="actions"></div></form>',{runScripts:'outside-only',url:'https://example.test/documento_manifestacion_nuevo.php'});dom.window.eval(script);assert.equal(dom.window.document.querySelector('[name=case_embed]').value,'1');dom.window.close();
}
console.log('PASS: 10 form variants, tab navigation, initial section, value preservation, validation, CSRF and modal retry context.');
