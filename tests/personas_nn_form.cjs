const {JSDOM}=require('jsdom');
const fs=require('node:fs'),assert=require('node:assert/strict');
const source=fs.readFileSync('involucrados_personas_nuevo.php','utf8');
const html=source.slice(source.indexOf('<form method="post"'),source.indexOf('<!-- MODAL XL: Persona -->')).replace(/<\?[\s\S]*?\?>/g,'');
const dom=new JSDOM(html,{runScripts:'outside-only'});
const w=dom.window,d=w.document;
w.eval(`function $(s){return document.querySelector(s)};function $all(s){return [...document.querySelectorAll(s)]};`+
 source.slice(source.indexOf('const camposFicha ='),source.indexOf('function cargarPersona(p)'))+
 source.slice(source.indexOf('function aplicarNoIdentificada()'),source.indexOf("$('#dni').addEventListener('input'")));
d.querySelector('#persona_id').value='123';d.querySelector('#nombres').value='Otra persona';
d.querySelector('[name="observaciones"]').value='Descripción conservada';
const toggle=d.querySelector('#no_identificada');
toggle.checked=true;toggle.dispatchEvent(new w.Event('change'));
assert.equal(d.querySelector('#persona_id').value,'0');
assert.equal(d.querySelector('#nombres').value,'');
assert.equal(d.querySelector('#dni').disabled,true);
assert.equal(d.querySelector('#btnBuscarDNI').disabled,true);
assert.equal(d.querySelector('[data-modalxl]').disabled,true);
assert.equal(d.querySelector('#edad').readOnly,false);
assert.equal(d.querySelector('#sexo').readOnly,false);
assert.equal(d.querySelector('#nnHelp').hidden,false);
assert.equal(d.querySelector('[name="observaciones"]').value,'Descripción conservada');
d.querySelector('#edad').value='45';d.querySelector('#sexo').value='F';
const data=new w.FormData(d.querySelector('form'));
assert.equal(data.get('no_identificada'),'1');assert.equal(data.get('edad_aproximada'),'45');assert.equal(data.get('sexo'),'F');
toggle.checked=false;toggle.dispatchEvent(new w.Event('change'));
assert.equal(d.querySelector('#dni').disabled,false);assert.equal(d.querySelector('#edad').readOnly,true);assert.equal(d.querySelector('#sexo').value,'');
console.log('PASS: modo NN limpia la identidad anterior, permite datos conocidos y conserva la participación.');
w.close();
