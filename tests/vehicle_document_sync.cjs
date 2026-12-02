const {JSDOM}=require('jsdom');
const fs=require('node:fs'),assert=require('node:assert/strict');
const script=fs.readFileSync('assets/js/participant-document-form.js','utf8');
for(const action of ['editar','nuevo']){
 const dom=new JSDOM(`<meta name="participant-csrf" content="token"><form method="post" id="formDocVeh"><input name="section" type="hidden" value="peritaje"><textarea name="danos_peritaje" hidden>Daño anterior</textarea><div class="cards-2col single-card-mode">${['propiedad','soat','revision','peritaje'].map(key=>`<div class="card" data-doc-section="${key}"><div class="card-h">${key}</div><div><input name="numero_${key}" value="original"></div></div>`).join('')}</div><div class="form-actions"><button type="button" onclick="history.back()">Cancelar</button><button type="submit">Guardar</button></div></form>`,{url:`https://example.test/documento_vehiculo_${action}.php?case_embed=1&accidente_id=50&section=peritaje`,runScripts:'outside-only'});
 const w=dom.window,d=w.document,form=d.querySelector('form');w.eval(script);
 assert.equal(d.querySelectorAll('[role=tab]').length,4);
 assert.equal(d.querySelector('[aria-selected=true]').textContent.startsWith('peritaje'),true);
 d.querySelector('[name=numero_peritaje]').value='NUEVO';
 d.querySelector('[name=danos_peritaje]').value='Daño A\nDaño B';
 d.querySelectorAll('[role=tab]')[1].click();d.querySelector('[name=numero_soat]').value='SOAT NUEVO';
 form.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
 const data=new w.FormData(form);assert.deepEqual(data.getAll('changed_fields[]').sort(),['','danos_peritaje','numero_peritaje','numero_soat'].sort());
 assert.equal(data.get('accidente_id'),'50');assert.equal(data.get('_csrf'),'token');
 assert.equal(d.querySelector('.form-actions button').getAttribute('onclick'),null);
 assert.equal(data.get('numero_propiedad'),'original');
 dom.window.close();
}
const dom=new JSDOM('<form method="post" id="frmEdit" class="grid"><div class="col-3"><input name="placa" value="TEST"></div><div class="col-4"><input name="largo_mm" value="4.30"></div><div class="col-12 row"><button type="submit">Guardar</button></div></form>',{url:'https://example.test/vehiculo_editar.php?section=medidas',runScripts:'outside-only'});
dom.window.eval(script);assert.equal(dom.window.document.querySelectorAll('[role=tab]').length,2);assert.equal(dom.window.document.querySelector('[aria-selected=true]').textContent.startsWith('Medidas'),true);assert.equal(new dom.window.FormData(dom.window.document.querySelector('form')).get('placa'),'TEST');dom.window.close();
console.log('PASS: shared vehicle editors, four document tabs, selected entry section, preserved fields, selective changes, case/CSRF context and cancellation.');
