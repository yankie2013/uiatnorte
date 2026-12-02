const assert=require('node:assert/strict');
const {readFileSync}=require('node:fs');
const {JSDOM}=require('jsdom');
const api=require('../assets/js/lesion-import.js');
const source=`LESIONES TRAUMÁTICAS
Con el cadáver sobre la mesa de necropsias y adaptado a la posición anatómica se aprecian:
EXAMEN EXTERNO
• 01 Herida contusa de 1.5 x 1 cm², de bordes irregulares,
  localizado en región supraciliar derecha.
• 01 Excoriación de 4 x 3 cm², localizada en región frontal.
EXAMEN INTERNO
- Fractura de cráneo.`;
const groups=api.parse(source,true);
assert.equal(groups.length,2);assert.equal(groups[0].heading,'EXAMEN EXTERNO');assert.equal(groups[0].items.length,2);assert.match(groups[0].items[0],/1.5 x 1 cm².*supraciliar derecha\./);
assert.equal(api.parse(source,false).length,1);assert.equal(api.parse(source,false)[0].items.length,3);assert.equal(api.parse(source,false)[0].heading,'');
assert.equal(api.parse('HERIDA CONTUSA EN CUELLO',true)[0].heading,'','Uppercase injuries must not become anatomical headings.');
assert.equal(api.parse('- HERIDA CONTUSA EN CUELLO',true)[0].items[0],'HERIDA CONTUSA EN CUELLO');
assert.equal(api.parse('Herida de prueba.\nExcoriación de prueba.',true)[0].items.length,2);
assert.deepEqual(api.parse(api.serialize(groups),true),groups);
assert(!api.serialize(api.parse(source,false),false).includes('EXAMEN'));
const script=readFileSync(__dirname+'/../assets/js/lesion-import.js','utf8');
const tick=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
for(const field of ['lesiones_protocolo','lesiones_levantamiento']){
 const dom=new JSDOM(`<form method="post"><div class="multi" data-lesion-editor data-name="${field}"><div class="rows"></div><textarea name="${field}" hidden>- Lesión existente.</textarea></div></form>`,{runScripts:'outside-only',url:'https://example.test/uiatnorte/documento_occiso_editar.php?case_embed=1'});
 const w=dom.window,d=w.document;w.eval(script);const hidden=d.querySelector('[hidden][name]');const textarea=d.querySelector('.lesion-import>textarea');
 textarea.value=source;[...d.querySelectorAll('button')].find(button=>button.textContent==='Separar lesiones del texto').click();
 assert.equal(hidden.value,'- Lesión existente.','Import preview must not alter the record.');
 assert.equal(d.querySelectorAll('.lesion-import-preview .lesion-row textarea').length,3);
 [...d.querySelectorAll('button')].find(button=>button.textContent==='Incorporar lesiones').click();
 assert.equal(d.querySelectorAll('.lesion-groups .lesion-row textarea').length,4);
 if(field==='lesiones_protocolo')assert.match(hidden.value,/EXAMEN EXTERNO:/);else assert(!hidden.value.includes('EXAMEN'));
 // Replacement is explicit and review corrections persist into the source field.
 textarea.value='- Herida reemplazada.';[...d.querySelectorAll('button')].find(button=>button.textContent==='Separar lesiones del texto').click();
 d.querySelector('.lesion-import-preview textarea').value='Herida revisada.';d.querySelector('.lesion-import-preview textarea').dispatchEvent(new w.Event('input'));
 d.querySelector('.lesion-import>select').value='replace';[...d.querySelectorAll('button')].find(button=>button.textContent==='Incorporar lesiones').click();assert.equal(hidden.value,'- Herida revisada.');
 assert.equal(d.querySelectorAll('.lesion-groups .lesion-row textarea').length,1);
 // Image paste uses only the local worker/core/model and has the same review gate.
 let options,terminated=false;w.Tesseract={createWorker:async(lang,engine,config)=>{options=config;assert.equal(lang,'spa');return {recognize:async()=>({data:{text:source}}),terminate:async()=>{terminated=true;}};}};
 const paste=new w.Event('paste',{cancelable:true});Object.defineProperty(paste,'clipboardData',{value:{items:[{type:'image/png',getAsFile:()=>new w.File(['fake'],'image.png',{type:'image/png'})}]}});textarea.dispatchEvent(paste);await tick();await tick();
 assert.equal(paste.defaultPrevented,true);assert.equal(terminated,true);for(const key of ['workerPath','corePath','langPath'])assert.equal(new URL(options[key]).origin,'https://example.test');
 assert.equal(hidden.value,'- Herida revisada.','OCR must not overwrite data before review/apply.');assert.equal(d.querySelectorAll('.lesion-import-preview .lesion-row textarea').length,3);
 // Text is always inserted as values/textContent, never interpreted as HTML.
 textarea.value='- Lesión <img src=x onerror=alert(1)>.';[...d.querySelectorAll('button')].find(button=>button.textContent==='Separar lesiones del texto').click();assert.equal(d.querySelector('.lesion-import-preview img'),null);
 dom.window.close();
}
console.log('PASS: wrapping, counts, headings, flat acta mode, review, append/replace, editable OCR preview, local paths, no premature writes and escaped content.');
})().catch(error=>{console.error(error);process.exitCode=1;});
