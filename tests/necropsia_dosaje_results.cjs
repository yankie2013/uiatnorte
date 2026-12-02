const {JSDOM}=require('jsdom'),assert=require('node:assert/strict'),fs=require('node:fs');
const fields=['sangre','humor vítreo','orina'].map((specimen,index)=>`<section class="necropsy-specimen" data-specimen="${specimen}"><select data-dosaje-quality name="q${index}"><option value=""></option><option value="positivo">Positivo</option><option value="negativo">Negativo</option></select><label data-dosaje-amount-label><input data-dosaje-amount name="amount${index}"></label><p data-dosaje-reading></p><p data-dosaje-conclusion></p></section>`).join('');
const dom=new JSDOM(`<form method="post">${fields}<div class="actions"></div></form>`,{url:'https://example.test/documento_occiso_editar.php',runScripts:'outside-only'});const w=dom.window,d=w.document;w.eval(fs.readFileSync(__dirname+'/../assets/js/participant-document-form.js','utf8'));
for(const section of d.querySelectorAll('.necropsy-specimen')){
 const quality=section.querySelector('select'),amount=section.querySelector('input'),reading=section.querySelector('[data-dosaje-reading]'),conclusion=section.querySelector('[data-dosaje-conclusion]');
 quality.value='positivo';quality.dispatchEvent(new w.Event('change',{bubbles:true}));assert.equal(amount.required,true);assert.equal(amount.checkValidity(),false);
 amount.value='1.90';amount.dispatchEvent(new w.Event('input',{bubbles:true}));assert.equal(reading.textContent,`Lectura: Un gramo noventa centigramos de alcohol por litro de ${section.dataset.specimen}`);assert.equal(conclusion.textContent,'Conclusiones: La muestra analizada presenta 1.90 g 0/00 de Alcohol Etilico');
 amount.value='0';amount.dispatchEvent(new w.Event('input'));assert.equal(amount.checkValidity(),false);
 quality.value='negativo';quality.dispatchEvent(new w.Event('change',{bubbles:true}));assert.equal(amount.disabled,true);assert.equal(amount.value,'');assert.equal(reading.textContent,'');assert.equal(conclusion.textContent,'Conclusiones: La muestra analizada no presenta alcohol etilico');
 assert.equal(new w.FormData(amount.form).has(amount.name),false);
}
dom.window.close();console.log('PASS: live reading/conclusions for all specimens, positive requirements, invalid zero and negative clearing.');
