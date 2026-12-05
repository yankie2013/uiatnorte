const {JSDOM}=require('jsdom');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const dom=new JSDOM('<div data-creatable-combobox data-suggest-on-type><input name="perito_peritaje" role="combobox"></div>',{runScripts:'outside-only'});
const w=dom.window,root=w.document.querySelector('div'),input=root.querySelector('input');
const name='ST3. PNP Valentín FERNÁNDEZ NOLASCO';
root.dataset.options=JSON.stringify([name,'SO1. PNP Otro Perito']);
w.HTMLElement.prototype.scrollIntoView=function(){};
w.eval(fs.readFileSync(require('node:path').join(__dirname,'../assets/js/documento_recibido_categoria.js'),'utf8'));
input.focus();
assert.equal(root.querySelector('.category-options').hidden,true,'Empty focus must not show saved names');
input.dispatchEvent(new w.KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true}));
assert.equal(root.querySelector('.category-options').hidden,true,'Empty arrow must not show saved names');
for (const term of ['Fernandez','Valentin','FERNÁNDEZ','nolasco']) {
 input.value=term;input.dispatchEvent(new w.Event('input'));
 const choices=root.querySelectorAll('.category-option');
 assert.equal(choices.length,1);assert.equal(choices[0].textContent,name);
}
input.dispatchEvent(new w.KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true}));
input.dispatchEvent(new w.KeyboardEvent('keydown',{key:'Enter',bubbles:true}));
assert.equal(input.value,name);assert.equal(input.getAttribute('aria-expanded'),'false');
input.value='Nombre de perito nuevo';input.dispatchEvent(new w.Event('input'));
assert.equal(root.querySelectorAll('.category-option').length,0);
assert.equal(input.value,'Nombre de perito nuevo');
input.value='   ';input.dispatchEvent(new w.Event('input'));
assert.equal(root.querySelector('.category-options').hidden,true,'Clearing the query hides suggestions');
dom.window.close();console.log('PASS: substring matching, accents, keyboard selection and free text.');
