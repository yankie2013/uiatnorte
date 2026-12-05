const {JSDOM}=require('jsdom');const fs=require('fs'),path=require('path'),assert=require('node:assert/strict');
const dom=new JSDOM('<form></form><textarea id="raw"></textarea><input id="reviewed" type="checkbox"><button id="apply"></button>',{runScripts:'outside-only'});
const w=dom.window,d=w.document;
w.eval(fs.readFileSync(path.join(__dirname,'../assets/js/vehicle-damage-ocr.js'),'utf8'));
const api=w.UIATDamageOCR;
const text=`POLICÍA NACIONAL DEL PERÚ
Nro. 3935 Fecha 12/11/2026
INFORMACIÓN DEL ACCIDENTE: CHOQUE
1. SISTEMA ELÉCTRICO: Afectado (faro posterior derecho roto).
2. SISTEMA DE FRENOS: Daños: No presenta.
3. SISTEMA DE DIRECCIÓN: Daños: No presenta.
4. SISTEMA DE TRANSMISIÓN: Al efectuarse la inspección técnica mecánica,
se advierte que el pedal del sistema de embrague presenta ausencia de
resistencia al ser accionado manualmente con el pie, desplazándose sin ofrecer
la presión habitual para su funcionamiento.
5. SISTEMA DE SUSPENSIÓN: Daños: No presenta.
6. PLANTA MOTRIZ: Daños: No presenta.
7. OTROS: Vehículo revisado – Inoperativo.`;
const parsed=api.parseSystems(text);
assert.equal(Object.keys(parsed).length,7);
assert.equal(parsed.sistema_electrico_peritaje,'Afectado (faro posterior derecho roto).');
assert.equal(parsed.sistema_frenos_peritaje,'No presenta.');
assert(parsed.sistema_transmision_peritaje.includes('la presión habitual para su funcionamiento.'));
assert(!parsed.sistema_transmision_peritaje.includes('SUSPENSIÓN'));
assert.equal(parsed.otros_peritaje,'Vehículo revisado – Inoperativo.');
assert.equal(Object.keys(api.parseSystems('POLICÍA NACIONAL DEL PERÚ; Nro. 3935')).length,0);
const form=d.querySelector('form');
for(const [name] of api.systemLabels){const input=d.createElement('input');input.name=name;form.append(input);}
form.elements.namedItem('sistema_frenos_peritaje').value='Valor existente';
const raw=d.getElementById('raw');raw.value=text;
const review=api.review(form,raw,d.getElementById('reviewed'),d.getElementById('apply'));review.render();
assert(review.hasSystems());assert.equal(review.apply(),6);
assert.equal(form.elements.namedItem('sistema_frenos_peritaje').value,'Valor existente');
assert.equal(form.elements.namedItem('sistema_electrico_peritaje').value,parsed.sistema_electrico_peritaje);
const check=d.querySelector('[data-system="sistema_frenos_peritaje"]');check.checked=true;
const edit=d.querySelector('[data-system-value="sistema_frenos_peritaje"]');edit.value='Corrección revisada';review.apply();
assert.equal(form.elements.namedItem('sistema_frenos_peritaje').value,'Corrección revisada');
raw.value='POLICÍA NACIONAL DEL PERÚ: información general';review.render();assert(review.looksLikeFullDocument());assert(!review.hasSystems());
console.log('PASS: seven systems, multiline transmission, header exclusion, review edits and preserving existing fields.');dom.window.close();
